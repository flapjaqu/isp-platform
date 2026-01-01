<?php
/**
 * Job Queue System
 * Manages asynchronous job processing for provisioning and other background tasks
 */

require_once __DIR__ . '/JobQueueHelpers.php';

class JobQueue {
    use JobQueueHelpers;
    private $pdo;
    private $max_concurrent_jobs = 5;
    private $job_timeout = 300; // 5 minutes
    private $max_retry_attempts = 3;
    private $retry_delay_base = 60; // 1 minute base delay for retries
    private $metrics = [
        'jobs_processed' => 0,
        'jobs_failed' => 0,
        'avg_process_time' => 0,
        'max_process_time' => 0,
        'queue_depth' => 0
    ];
    
    // Job priority constants
    const PRIORITY_HIGH = 1;
    const PRIORITY_NORMAL = 5;
    const PRIORITY_LOW = 10;
    
    public function __construct() {
        $this->pdo = get_db_connection();
    }
    
    /**
     * Add job to queue
     */
    /**
     * Add a new job to the queue
     * 
     * @param string $job_type Type of job (e.g., 'provision_service')
     * @param array $job_data Job data as an array
     * @param int $priority Priority level (1-10, where 1 is highest)
     * @param int $delay Delay in seconds before job becomes available
     * @param array $dependencies Array of job IDs that must complete first
     * @param int $timeout Job timeout in seconds (0 for default)
     * @param int $max_retries Maximum retry attempts (0 to use default)
     * @return int|bool Job ID on success, false on failure
     */
    public function addJob(
        string $job_type, 
        array $job_data, 
        int $priority = self::PRIORITY_NORMAL,
        int $delay = 0, 
        array $dependencies = [],
        int $timeout = 0,
        int $max_retries = null
    ) {
        $this->pdo->beginTransaction();
        
        try {
            // Validate priority
            $priority = max(1, min(10, $priority));
            
            // Set default timeout if not specified
            $timeout = $timeout > 0 ? $timeout : $this->job_timeout;
            
            // Set max retries
            $max_retries = $max_retries !== null ? $max_retries : $this->max_retry_attempts;
            
            // Insert the job
            $stmt = $this->pdo->prepare("
                INSERT INTO job_queue (
                    job_type, 
                    job_data, 
                    priority, 
                    status, 
                    delay_until, 
                    created_at,
                    timeout_seconds,
                    max_retries,
                    retry_count
                ) VALUES (?, ?, ?, 'pending', 
                    DATE_ADD(NOW(), INTERVAL ? SECOND), 
                    NOW(),
                    ?,
                    ?,
                    0
                )
            ");
            
            $stmt->execute([
                $job_type, 
                json_encode($job_data), 
                $priority, 
                $delay,
                $timeout,
                $max_retries
            ]);
            
            $job_id = $this->pdo->lastInsertId();
            
            // Add dependencies if any
            if (!empty($dependencies)) {
                $depStmt = $this->pdo->prepare("
                    INSERT INTO job_dependencies (job_id, depends_on_job_id)
                    VALUES (?, ?)
                ");
                
                foreach ($dependencies as $dep_job_id) {
                    $depStmt->execute([$job_id, $dep_job_id]);
                }
            }
            
            $this->pdo->commit();
            
            log_message('INFO', 'Job added to queue', [
                'job_id' => $job_id,
                'job_type' => $job_type,
                'priority' => $priority,
                'dependencies' => $dependencies,
                'timeout' => $timeout,
                'max_retries' => $max_retries
            ]);
            
            return $job_id;
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Failed to add job to queue: ' . $e->getMessage(), [
                'exception' => $e
            ]);
            return false;
        }
    }
    
    /**
     * Process pending jobs with advanced features
     * 
     * @return array Processing statistics
     */
    public function processJobs(): array {
        $startTime = microtime(true);
        $stats = [
            'processed' => 0,
            'failed' => 0,
            'skipped' => 0,
            'total_processed' => 0,
            'total_failed' => 0,
            'execution_time' => 0,
            'jobs' => []
        ];
        
        try {
            // Get the current queue depth for metrics
            $stats['queue_depth'] = $this->getQueueDepth();
            
            // Process jobs until we hit the concurrency limit or run out of jobs
            while ($stats['total_processed'] + $stats['total_failed'] < $this->max_concurrent_jobs) {
                // Get next job that's ready to run and has all dependencies satisfied
                $job = $this->getNextReadyJob();
                
                if (!$job) {
                    break; // No more jobs to process
                }
                
                $jobStart = microtime(true);
                $jobResult = $this->processJob($job);
                $jobTime = microtime(true) - $jobStart;
                
                // Update metrics
                $this->updateMetrics($jobResult['success'], $jobTime);
                
                // Track job result
                $jobStats = [
                    'job_id' => $job['id'],
                    'job_type' => $job['job_type'],
                    'status' => $jobResult['success'] ? 'completed' : 'failed',
                    'duration' => round($jobTime, 4),
                    'message' => $jobResult['message'] ?? ''
                ];
                
                if ($jobResult['success']) {
                    $stats['processed']++;
                    $stats['total_processed']++;
                } else {
                    $stats['failed']++;
                    $stats['total_failed']++;
                    $jobStats['error'] = $jobResult['error'] ?? 'Unknown error';
                }
                
                $stats['jobs'][] = $jobStats;
                
                // Check if we've been running too long (prevent timeouts)
                if ((microtime(true) - $startTime) > ($this->job_timeout * 0.8)) {
                    log_message('INFO', 'Approaching job timeout, stopping job processing');
                    break;
                }
            }
            
            // Clean up old completed jobs
            $this->cleanupOldJobs();
            
            // Update execution time
            $stats['execution_time'] = round(microtime(true) - $startTime, 4);
            
            // Log processing summary
            log_message('INFO', 'Job queue processing completed', $stats);
            
            return $stats;
            
        } catch (Exception $e) {
            $errorMsg = 'Job queue processing failed: ' . $e->getMessage();
            log_message('ERROR', $errorMsg, [
                'exception' => $e,
                'trace' => $e->getTraceAsString()
            ]);
            
            return [
                'processed' => $stats['processed'],
                'failed' => $stats['failed'],
                'error' => $errorMsg,
                'execution_time' => round(microtime(true) - $startTime, 4)
            ];
        }
    }
    
    /**
     * Process individual job with enhanced error handling and retries
     */
    private function processJob(array $job): array {
        $jobId = $job['id'];
        $jobType = $job['job_type'];
        $maxRetries = $job['max_retries'] ?? $this->max_retry_attempts;
        $retryCount = $job['retry_count'] ?? 0;
        $timeout = $job['timeout_seconds'] ?? $this->job_timeout;
        
        try {
            // Check if job has timed out
            if ($this->isJobStuck($job)) {
                return $this->handleJobTimeout($job);
            }
            
            // Mark job as running
            $this->updateJobStatus($jobId, 'running', 'Job started', [
                'started_at' => date('Y-m-d H:i:s'),
                'pid' => getmypid()
            ]);
            
            // Decode job data
            $jobData = json_decode($job['job_data'], true) ?? [];
            
            // Execute the job with timeout
            $result = $this->executeWithTimeout(
                $timeout,
                [$this, 'executeJob'],
                [$jobType, $jobData, $job]
            );
            
            // Handle job result
            if ($result['success']) {
                $this->updateJobStatus($jobId, 'completed', $result['message'] ?? 'Job completed successfully', [
                    'completed_at' => date('Y-m-d H:i:s'),
                    'result' => $result['details'] ?? null
                ]);
                
                // Trigger any dependent jobs
                $this->triggerDependentJobs($jobId);
                
                return [
                    'success' => true,
                    'message' => $result['message'] ?? 'Job completed successfully'
                ];
            } else {
                return $this->handleJobFailure($job, $result['message'] ?? 'Job execution failed');
            }
            
        } catch (Exception $e) {
            return $this->handleJobFailure($job, 'Job processing error: ' . $e->getMessage());
        }
    }
    
    /**
     * Execute a callable with a timeout
     */
    private function executeWithTimeout(int $timeout, callable $callback, array $args = []) {
        if ($timeout <= 0) {
            return call_user_func_array($callback, $args);
        }
        
        $pid = pcntl_fork();
        
        if ($pid === -1) {
            throw new RuntimeException('Could not fork process');
        } elseif ($pid) {
            // Parent process
            $status = null;
            $start = time();
            
            while (true) {
                $result = pcntl_wait($status, WNOHANG);
                
                if ($result === -1 || $result === $pid) {
                    // Child process finished
                    break;
                }
                
                // Check for timeout
                if ((time() - $start) >= $timeout) {
                    posix_kill($pid, SIGKILL);
                    throw new RuntimeException('Job execution timed out');
                }
                
                // Small delay to prevent CPU hogging
                usleep(100000); // 100ms
            }
            
            // Get the result from shared memory or a temporary file
            // (implementation depends on your setup)
            return $this->getJobResult($pid);
            
        } else {
            // Child process
            try {
                $result = call_user_func_array($callback, $args);
                // Store result in shared memory or a temporary file
                $this->storeJobResult(getmypid(), $result);
                exit(0);
            } catch (Exception $e) {
                // Store error in shared memory or a temporary file
                $this->storeJobResult(getmypid(), [
                    'success' => false,
                    'message' => $e->getMessage(),
                    'error' => get_class($e)
                ]);
                exit(1);
            }
        }
    }
    }
    
    /**
     * Execute job based on type
     */
    private function executeJob(string $job_type, array $job_data, array $job_meta = []) {
        try {
            switch ($job_type) {
                case 'provision_service':
                    return $this->executeProvisioningJob($job_data);
                    
                case 'suspend_service':
                    return $this->executeSuspensionJob($job_data);
                    
                case 'resume_service':
                    return $this->executeResumptionJob($job_data);
                    
                case 'cancel_service':
                    return $this->executeCancellationJob($job_data);
                    
                case 'plan_change':
                    return $this->executePlanChangeJob($job_data);
                    
                case 'send_notification':
                    return $this->executeNotificationJob($job_data);
                    
                case 'generate_report':
                    return $this->executeReportJob($job_data);
                    
                case 'backup_data':
                    return $this->executeBackupJob($job_data);
                    
                default:
                    throw new RuntimeException("Unknown job type: {$job_type}");
            }
        } catch (Exception $e) {
            log_message('ERROR', "Job execution failed: " . $e->getMessage(), [
                'job_type' => $job_type,
                'job_data' => $job_data,
                'exception' => $e
            ]);
            
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'error' => get_class($e)
            ];
        }
    }
    
    /**
     * Execute provisioning job
     */
    private function executeProvisioningJob($job_data) {
        require_once __DIR__ . '/ProvisioningManager.php';
        
        $provisioning = new ProvisioningManager();
        $serviceId = $job_data['service_id'];
        $requestId = $job_data['request_id'] ?? null;
        
        try {
            // Update request status to processing
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'processing', updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            // Simulate provisioning process (replace with actual provisioning logic)
            $this->simulateProvisioning($serviceId);
            
            // Update service status to active
            $stmt = $this->pdo->prepare("
                UPDATE services 
                SET status = 'active', activated_at = NOW(), updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$serviceId]);
            
            // Update request status to completed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'completed', completed_at = NOW(), updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            return [
                'success' => true,
                'message' => 'Service provisioned successfully',
                'details' => [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'activated_at' => date('Y-m-d H:i:s')
                ]
            ];
            
        } catch (Exception $e) {
            // Update request status to failed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'failed', error_message = ?, updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$e->getMessage(), $requestId]);
            }
            
            return [
                'success' => false,
                'message' => 'Provisioning failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Execute suspension job
     */
    private function executeSuspensionJob($job_data) {
        require_once __DIR__ . '/ProvisioningManager.php';
        
        $provisioning = new ProvisioningManager();
        $serviceId = $job_data['service_id'];
        $requestId = $job_data['request_id'] ?? null;
        $reason = $job_data['reason'] ?? 'Non-payment';
        
        try {
            // Update request status to processing
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'processing', updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            // Simulate suspension process (replace with actual suspension logic)
            $this->simulateSuspension($serviceId, $reason);
            
            // Update service status to suspended
            $stmt = $this->pdo->prepare("
                UPDATE services 
                SET status = 'suspended', suspended_at = NOW(), updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$serviceId]);
            
            // Update request status to completed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'completed', completed_at = NOW(), updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            return [
                'success' => true,
                'message' => 'Service suspended successfully',
                'details' => [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'reason' => $reason,
                    'suspended_at' => date('Y-m-d H:i:s')
                ]
            ];
            
        } catch (Exception $e) {
            // Update request status to failed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'failed', error_message = ?, updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$e->getMessage(), $requestId]);
            }
            
            return [
                'success' => false,
                'message' => 'Suspension failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Execute resumption job
     */
    private function executeResumptionJob($job_data) {
        require_once __DIR__ . '/ProvisioningManager.php';
        
        $provisioning = new ProvisioningManager();
        $serviceId = $job_data['service_id'];
        $requestId = $job_data['request_id'] ?? null;
        
        try {
            // Update request status to processing
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'processing', updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            // Simulate resumption process (replace with actual resumption logic)
            $this->simulateResumption($serviceId);
            
            // Update service status to active
            $stmt = $this->pdo->prepare("
                UPDATE services 
                SET status = 'active', resumed_at = NOW(), updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$serviceId]);
            
            // Update request status to completed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'completed', completed_at = NOW(), updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            return [
                'success' => true,
                'message' => 'Service resumed successfully',
                'details' => [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'resumed_at' => date('Y-m-d H:i:s')
                ]
            ];
            
        } catch (Exception $e) {
            // Update request status to failed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'failed', error_message = ?, updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$e->getMessage(), $requestId]);
            }
            
            return [
                'success' => false,
                'message' => 'Resumption failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Execute cancellation job
     */
    private function executeCancellationJob($job_data) {
        require_once __DIR__ . '/ProvisioningManager.php';
        
        $provisioning = new ProvisioningManager();
        $serviceId = $job_data['service_id'];
        $requestId = $job_data['request_id'] ?? null;
        $reason = $job_data['reason'] ?? 'Customer request';
        
        try {
            // Update request status to processing
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'processing', updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            // Simulate cancellation process (replace with actual cancellation logic)
            $this->simulateCancellation($serviceId, $reason);
            
            // Update service status to cancelled
            $stmt = $this->pdo->prepare("
                UPDATE services 
                SET status = 'cancelled', cancelled_at = NOW(), updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$serviceId]);
            
            // Update request status to completed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'completed', completed_at = NOW(), updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            return [
                'success' => true,
                'message' => 'Service cancelled successfully',
                'details' => [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'reason' => $reason,
                    'cancelled_at' => date('Y-m-d H:i:s')
                ]
            ];
            
        } catch (Exception $e) {
            // Update request status to failed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'failed', error_message = ?, updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$e->getMessage(), $requestId]);
            }
            
            return [
                'success' => false,
                'message' => 'Cancellation failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Execute plan change job
     */
    private function executePlanChangeJob($job_data) {
        require_once __DIR__ . '/ProvisioningManager.php';
        
        $provisioning = new ProvisioningManager();
        $serviceId = $job_data['service_id'];
        $requestId = $job_data['request_id'] ?? null;
        $oldPlanId = $job_data['old_plan_id'];
        $newPlanId = $job_data['new_plan_id'];
        
        try {
            // Update request status to processing
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'processing', updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            // Simulate plan change process (replace with actual plan change logic)
            $this->simulatePlanChange($serviceId, $oldPlanId, $newPlanId);
            
            // Update service plan
            $stmt = $this->pdo->prepare("
                UPDATE services 
                SET plan_id = ?, status = 'active', updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$newPlanId, $serviceId]);
            
            // Update request status to completed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'completed', completed_at = NOW(), updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$requestId]);
            }
            
            return [
                'success' => true,
                'message' => 'Service plan changed successfully',
                'details' => [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'old_plan_id' => $oldPlanId,
                    'new_plan_id' => $newPlanId,
                    'changed_at' => date('Y-m-d H:i:s')
                ]
            ];
            
        } catch (Exception $e) {
            // Update request status to failed
            if ($requestId) {
                $stmt = $this->pdo->prepare("
                    UPDATE provisioning_requests 
                    SET status = 'failed', error_message = ?, updated_at = NOW() 
                    WHERE request_id = ?
                ");
                $stmt->execute([$e->getMessage(), $requestId]);
            }
            
            return [
                'success' => false,
                'message' => 'Plan change failed: ' . $e->getMessage()
            ];
        }
    }
    
    // Simulation methods (replace with actual network integration)
    private function simulateProvisioning($serviceId) {
        log_message('INFO', "Simulating provisioning for service {$serviceId}");
        usleep(500000); // 0.5 second delay
    }
    
    private function simulateSuspension($serviceId, $reason) {
        log_message('INFO', "Simulating suspension for service {$serviceId}: {$reason}");
        usleep(300000); // 0.3 second delay
    }
    
    private function simulateResumption($serviceId) {
        log_message('INFO', "Simulating resumption for service {$serviceId}");
        usleep(300000); // 0.3 second delay
    }
    
    private function simulateCancellation($serviceId, $reason) {
        log_message('INFO', "Simulating cancellation for service {$serviceId}: {$reason}");
        usleep(400000); // 0.4 second delay
    }
    
    private function simulatePlanChange($serviceId, $oldPlanId, $newPlanId) {
        log_message('INFO', "Simulating plan change for service {$serviceId}: {$oldPlanId} -> {$newPlanId}");
        usleep(400000); // 0.4 second delay
    }
    
    /**
     * Execute notification job
     */
    private function executeNotificationJob($job_data) {
        $recipient = $job_data['recipient'];
        $subject = $job_data['subject'];
        $message = $job_data['message'];
        $type = $job_data['type'] ?? 'email';
        
        // Simplified notification - in production would use actual email service
        log_message('INFO', 'Notification sent', [
            'recipient' => $recipient,
            'subject' => $subject,
            'type' => $type
        ]);
        
        return [
            'success' => true,
            'message' => 'Notification sent successfully',
            'details' => ['recipient' => $recipient, 'type' => $type]
        ];
    }
    
    /**
     * Execute report job
     */
    private function executeReportJob($job_data) {
        $report_type = $job_data['report_type'];
        $parameters = $job_data['parameters'] ?? [];
        
        // Generate report based on type
        switch ($report_type) {
            case 'billing_summary':
                return $this->generateBillingReport($parameters);
                
            case 'service_usage':
                return $this->generateUsageReport($parameters);
                
            case 'network_status':
                return $this->generateNetworkReport($parameters);
                
            default:
                return ['success' => false, 'message' => 'Unknown report type: ' . $report_type];
        }
    }
        
        return [
            'success' => true,
            'message' => 'Backup completed successfully',
            'details' => ['type' => $backup_type, 'target' => $target]
        ];
    }
    
    /**
     * Generate billing report
     */
    private function generateBillingReport($parameters) {
        $billing = new Billing();
        $period = $parameters['period'] ?? 'month';
        $stats = $billing->getBillingStats($period);
        
        return [
            'success' => true,
            'message' => 'Billing report generated',
            'details' => $stats
        ];
    }
    
    /**
     * Generate usage report
     */
    private function generateUsageReport($parameters) {
        // Simplified usage report generation
        $usage_data = [
            'total_customers' => 100,
            'active_services' => 150,
            'average_usage' => '75GB'
        ];
        
        return [
            'success' => true,
            'message' => 'Usage report generated',
            'details' => $usage_data
        ];
    }
    
    /**
     * Generate network report
     */
    private function generateNetworkReport($parameters) {
        // Simplified network report generation
        $network_data = [
            'online_equipment' => 45,
            'offline_equipment' => 2,
            'average_latency' => '12ms',
            'packet_loss' => '0.1%'
        ];
        
        return [
            'success' => true,
            'message' => 'Network report generated',
            'details' => $network_data
        ];
    }
    
    /**
     * Update job status
     */
    private function updateJobStatus($job_id, $status, $message = null, $details = null) {
        $stmt = $this->pdo->prepare("
            UPDATE job_queue 
            SET status = ?, 
                message = ?, 
                details = ?, 
                updated_at = NOW(),
                completed_at = CASE WHEN ? IN ('completed', 'failed') THEN NOW() ELSE completed_at END
            WHERE id = ?
        ");
        $stmt->execute([$status, $message, $details ? json_encode($details) : null, $status, $job_id]);
    }
    
    /**
     * Handle job failure
     */
    private function handleJobFailure($job_id, $error_message) {
        // Get current job details
        $stmt = $this->pdo->prepare("SELECT * FROM job_queue WHERE id = ?");
        $stmt->execute([$job_id]);
        $job = $stmt->fetch();
        
        if (!$job) {
            return;
        }
        
        $retry_count = $job['retry_count'] + 1;
        $max_retries = $job['max_retries'] ?? 3;
        
        if ($retry_count < $max_retries) {
            // Retry the job
            $delay = min(300 * $retry_count, 3600); // Exponential backoff, max 1 hour
            
            $stmt = $this->pdo->prepare("
                UPDATE job_queue 
                SET status = 'pending', 
                    retry_count = ?, 
                    delay_until = DATE_ADD(NOW(), INTERVAL ? SECOND),
                    message = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$retry_count, $delay, $error_message, $job_id]);
            
            log_message('WARNING', 'Job retry scheduled', [
                'job_id' => $job_id,
                'retry_count' => $retry_count,
                'delay' => $delay,
                'error' => $error_message
            ]);
            
        } else {
            // Mark as failed
            $this->updateJobStatus($job_id, 'failed', $error_message, [
                'retry_count' => $retry_count,
                'final_failure' => true
            ]);
            
            log_message('ERROR', 'Job failed permanently', [
                'job_id' => $job_id,
                'retry_count' => $retry_count,
                'error' => $error_message
            ]);
        }
    }
    
    /**
     * Clean up old completed jobs
     */
    private function cleanupOldJobs() {
        $retention_days = 30;
        
        $stmt = $this->pdo->prepare("
            DELETE FROM job_queue 
            WHERE status IN ('completed', 'failed') 
            AND completed_at < DATE_SUB(NOW(), INTERVAL ? DAY)
        ");
        $stmt->execute([$retention_days]);
        
        $deleted = $stmt->rowCount();
        
        if ($deleted > 0) {
            log_message('INFO', 'Old jobs cleaned up', ['deleted' => $deleted]);
        }
    }
    
    /**
     * Get job statistics
     */
    public function getJobStats() {
        $stmt = $this->pdo->prepare("
            SELECT 
                status,
                COUNT(*) as count,
                AVG(TIMESTAMPDIFF(SECOND, created_at, COALESCE(completed_at, NOW()))) as avg_duration
            FROM job_queue 
            WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY status
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }
    
    /**
     * Get pending jobs count
     */
    public function getPendingJobsCount() {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as count 
            FROM job_queue 
            WHERE status = 'pending' 
            AND (delay_until IS NULL OR delay_until <= NOW())
        ");
        $stmt->execute();
        return $stmt->fetch()['count'];
    }
    
    /**
     * Get running jobs count
     */
    public function getRunningJobsCount() {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as count 
            FROM job_queue 
            WHERE status = 'running'
        ");
        $stmt->execute();
        return $stmt->fetch()['count'];
    }
    
    /**
     * Cancel job
     */
    public function cancelJob($job_id) {
        $stmt = $this->pdo->prepare("
            UPDATE job_queue 
            SET status = 'cancelled', 
                completed_at = NOW(),
                updated_at = NOW()
            WHERE id = ? AND status IN ('pending', 'running')
        ");
        $stmt->execute([$job_id]);
        
        return $stmt->rowCount() > 0;
    }
    
    /**
     * Retry failed job
     */
    public function retryJob($job_id) {
        $stmt = $this->pdo->prepare("
            UPDATE job_queue 
            SET status = 'pending', 
                retry_count = 0,
                delay_until = NOW(),
                message = NULL,
                updated_at = NOW()
            WHERE id = ? AND status = 'failed'
        ");
        $stmt->execute([$job_id]);
        
        return $stmt->rowCount() > 0;
    }
    
    /**
     * Get job details
     */
    public function getJob($job_id) {
        $stmt = $this->pdo->prepare("SELECT * FROM job_queue WHERE id = ?");
        $stmt->execute([$job_id]);
        return $stmt->fetch();
    }
    
    /**
     * Get jobs with pagination
     */
    public function getJobs($status = null, $page = 1, $limit = 25) {
        $offset = ($page - 1) * $limit;
        $where = [];
        $params = [];
        
        if ($status) {
            $where[] = "status = ?";
            $params[] = $status;
        }
        
        $sql = "SELECT * FROM job_queue";
        if (!empty($where)) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }
        $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        
        $params[] = $limit;
        $params[] = $offset;
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    /**
     * Get job count
     */
    public function getJobCount($status = null) {
        $where = [];
        $params = [];
        
        if ($status) {
            $where[] = "status = ?";
            $params[] = $status;
        }
        
        $sql = "SELECT COUNT(*) as count FROM job_queue";
        if (!empty($where)) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch()['count'];
    }
    
    /**
     * Get enhanced job metrics
     */
    public function getMetrics(): array {
        return [
            'jobs_processed' => $this->metrics['jobs_processed'],
            'jobs_failed' => $this->metrics['jobs_failed'],
            'success_rate' => $this->metrics['jobs_processed'] > 0 
                ? (($this->metrics['jobs_processed'] - $this->metrics['jobs_failed']) / $this->metrics['jobs_processed']) * 100 
                : 0,
            'avg_process_time' => $this->metrics['avg_process_time'],
            'max_process_time' => $this->metrics['max_process_time'],
            'queue_depth' => $this->getQueueDepth(),
            'max_concurrent_jobs' => $this->max_concurrent_jobs,
            'job_timeout' => $this->job_timeout
        ];
    }
    
    /**
     * Get detailed job status with dependencies and audit log
     */
    public function getJobStatus(int $jobId): ?array {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    jq.*,
                    (
                        SELECT COUNT(*) 
                        FROM job_dependencies jd 
                        JOIN job_queue dep ON jd.depends_on_job_id = dep.id 
                        WHERE jd.job_id = jq.id 
                        AND dep.status != 'completed'
                    ) as pending_dependencies
                FROM job_queue jq
                WHERE jq.id = ?
            ");
            
            $stmt->execute([$jobId]);
            $job = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$job) {
                return null;
            }
            
            // Get audit log if table exists
            try {
                $logStmt = $this->pdo->prepare("
                    SELECT * FROM job_audit_log 
                    WHERE job_id = ? 
                    ORDER BY created_at DESC
                ");
                $logStmt->execute([$jobId]);
                $job['audit_log'] = $logStmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                // Table might not exist yet if migration hasn't run
                $job['audit_log'] = [];
            }
            
            return $job;
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to get job status: ' . $e->getMessage());
            return null;
        }
    }
}

?>
