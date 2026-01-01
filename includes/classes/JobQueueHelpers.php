<?php
/**
 * JobQueue Helpers
 * Additional helper methods for the JobQueue class
 */

trait JobQueueHelpers {
    
    /**
     * Get the next job that's ready to run
     */
    private function getNextReadyJob(): ?array {
        $this->pdo->beginTransaction();
        
        try {
            // Find jobs that are ready to run (pending, not delayed, and all dependencies satisfied)
            $stmt = $this->pdo->prepare("
                SELECT jq.* 
                FROM job_queue jq
                WHERE jq.status = 'pending'
                AND (jq.delay_until IS NULL OR jq.delay_until <= NOW())
                AND NOT EXISTS (
                    SELECT 1 
                    FROM job_dependencies jd 
                    JOIN job_queue dep ON jd.depends_on_job_id = dep.id 
                    WHERE jd.job_id = jq.id 
                    AND dep.status != 'completed'
                )
                ORDER BY 
                    jq.priority ASC,
                    jq.created_at ASC
                LIMIT 1
                FOR UPDATE SKIP LOCKED
            ");
            
            $stmt->execute();
            $job = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$job) {
                $this->pdo->commit();
                return null;
            }
            
            // Mark job as claimed
            $updateStmt = $this->pdo->prepare("
                UPDATE job_queue 
                SET status = 'claimed', 
                    claimed_at = NOW(),
                    updated_at = NOW()
                WHERE id = ? 
                AND status = 'pending'
            ");
            $updateStmt->execute([$job['id']]);
            
            if ($updateStmt->rowCount() === 0) {
                // Another process claimed the job, try again
                $this->pdo->rollBack();
                return $this->getNextReadyJob();
            }
            
            $this->pdo->commit();
            return $job;
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Failed to get next job: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Check if a job is stuck (running for too long)
     */
    private function isJobStuck(array $job): bool {
        if ($job['status'] !== 'running') {
            return false;
        }
        
        $timeout = $job['timeout_seconds'] ?? $this->job_timeout;
        $started = strtotime($job['started_at'] ?? 'now');
        
        return (time() - $started) > $timeout;
    }
    
    /**
     * Handle job timeout
     */
    private function handleJobTimeout(array $job): array {
        $jobId = $job['id'];
        $retryCount = $job['retry_count'] ?? 0;
        $maxRetries = $job['max_retries'] ?? $this->max_retry_attempts;
        
        if ($retryCount < $maxRetries) {
            // Calculate exponential backoff (1m, 2m, 4m, 8m, etc.)
            $delay = $this->retry_delay_base * pow(2, $retryCount);
            
            $this->updateJobStatus($jobId, 'pending', 'Job timed out, retrying...', [
                'retry_count' => $retryCount + 1,
                'next_retry' => date('Y-m-d H:i:s', time() + $delay)
            ]);
            
            return [
                'success' => false,
                'message' => 'Job timed out, will retry',
                'retry_count' => $retryCount + 1,
                'next_retry' => $delay
            ];
        } else {
            $this->updateJobStatus($jobId, 'failed', 'Job timed out after maximum retries', [
                'retry_count' => $retryCount,
                'failed_at' => date('Y-m-d H:i:s')
            ]);
            
            return [
                'success' => false,
                'error' => 'Job timed out after maximum retries',
                'retry_count' => $retryCount
            ];
        }
    }
    
    /**
     * Handle job failure with retry logic
     */
    private function handleJobFailure(array $job, string $errorMessage): array {
        $jobId = $job['id'];
        $jobType = $job['job_type'];
        $retryCount = $job['retry_count'] ?? 0;
        $maxRetries = $job['max_retries'] ?? $this->max_retry_attempts;
        
        log_message('ERROR', 'Job failed', [
            'job_id' => $jobId,
            'job_type' => $jobType,
            'error' => $errorMessage,
            'retry_count' => $retryCount,
            'max_retries' => $maxRetries
        ]);
        
        if ($retryCount < $maxRetries) {
            // Calculate exponential backoff
            $delay = $this->retry_delay_base * pow(2, $retryCount);
            
            $this->updateJobStatus($jobId, 'pending', 'Job failed, will retry', [
                'error_message' => $errorMessage,
                'retry_count' => $retryCount + 1,
                'next_retry' => date('Y-m-d H:i:s', time() + $delay)
            ]);
            
            return [
                'success' => false,
                'message' => 'Job failed, will retry',
                'retry_count' => $retryCount + 1,
                'next_retry' => $delay
            ];
        } else {
            // Max retries reached, mark as failed
            $this->updateJobStatus($jobId, 'failed', 'Job failed after maximum retries', [
                'error_message' => $errorMessage,
                'retry_count' => $retryCount,
                'failed_at' => date('Y-m-d H:i:s')
            ]);
            
            return [
                'success' => false,
                'error' => 'Job failed after maximum retries',
                'retry_count' => $retryCount
            ];
        }
    }
    
    /**
     * Trigger jobs that depend on the given job
     */
    private function triggerDependentJobs(int $jobId): void {
        try {
            $stmt = $this->pdo->prepare("
                SELECT jq.* 
                FROM job_queue jq
                JOIN job_dependencies jd ON jq.id = jd.job_id
                WHERE jd.depends_on_job_id = ?
                AND jq.status = 'pending'
            ");
            $stmt->execute([$jobId]);
            $dependentJobs = $stmt->fetchAll();
            
            foreach ($dependentJobs as $job) {
                // Check if all dependencies are met
                $depStmt = $this->pdo->prepare("
                    SELECT COUNT(*) as pending_deps
                    FROM job_dependencies jd
                    JOIN job_queue dep ON jd.depends_on_job_id = dep.id
                    WHERE jd.job_id = ?
                    AND dep.status != 'completed'
                ");
                $depStmt->execute([$job['id']]);
                $result = $depStmt->fetch();
                
                if ($result['pending_deps'] === 0) {
                    // All dependencies are met, mark as ready
                    $this->updateJobStatus($job['id'], 'pending', 'All dependencies met', [
                        'dependencies_met' => true
                    ]);
                }
            }
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to trigger dependent jobs: ' . $e->getMessage());
        }
    }
    
    /**
     * Update job status and log the change
     */
    private function updateJobStatus(int $jobId, string $status, ?string $message = null, ?array $metadata = null): bool {
        try {
            $this->pdo->beginTransaction();
            
            // Update job status
            $stmt = $this->pdo->prepare("
                UPDATE job_queue 
                SET status = ?,
                    updated_at = NOW()
                    " . ($status === 'running' ? ', started_at = NOW()' : '') . "
                    " . (in_array($status, ['completed', 'failed']) ? ', completed_at = NOW()' : '') . "
                    " . ($message ? ', error_message = ?' : '') . "
                    " . ($metadata ? ', metadata = JSON_MERGE_PRESERVE(COALESCE(metadata, '{}'), ?)' : '') . "
                WHERE id = ?
            ");
            
            $params = [$status];
            if ($message) $params[] = $message;
            if ($metadata) $params[] = json_encode($metadata);
            $params[] = $jobId;
            
            $stmt->execute($params);
            
            // Log the status change
            $logStmt = $this->pdo->prepare("
                INSERT INTO job_audit_log 
                (job_id, from_status, to_status, message, metadata, created_at)
                VALUES (?, (SELECT status FROM job_queue WHERE id = ?), ?, ?, ?, NOW())
            ");
            
            $logStmt->execute([
                $jobId,
                $jobId,
                $status,
                $message ?? 'Status changed',
                $metadata ? json_encode($metadata) : null
            ]);
            
            $this->pdo->commit();
            return true;
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Failed to update job status: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get the current queue depth
     */
    private function getQueueDepth(): int {
        $stmt = $this->pdo->query("
            SELECT COUNT(*) as count 
            FROM job_queue 
            WHERE status IN ('pending', 'claimed')
        ");
        
        return (int) $stmt->fetchColumn();
    }
    
    /**
     * Update job processing metrics
     */
    private function updateMetrics(bool $success, float $duration): void {
        // Update in-memory metrics
        $this->metrics['jobs_processed']++;
        
        if (!$success) {
            $this->metrics['jobs_failed']++;
        }
        
        // Update running average
        $this->metrics['avg_process_time'] = 
            (($this->metrics['jobs_processed'] - 1) * $this->metrics['avg_process_time'] + $duration) / 
            $this->metrics['jobs_processed'];
            
        // Update max duration
        if ($duration > $this->metrics['max_process_time']) {
            $this->metrics['max_process_time'] = $duration;
        }
    }
    
    /**
     * Clean up old completed jobs
     */
    private function cleanupOldJobs(int $daysToKeep = 30): int {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM job_queue 
                WHERE status IN ('completed', 'failed')
                AND updated_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            
            $stmt->execute([$daysToKeep]);
            $deleted = $stmt->rowCount();
            
            if ($deleted > 0) {
                log_message('INFO', 'Cleaned up ' . $deleted . ' old jobs');
            }
            
            return $deleted;
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to clean up old jobs: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Store job result (placeholder - implement based on storage backend)
     */
    private function storeJobResult(int $pid, array $result): void {
        // Implement result storage (e.g., in database, Redis, or file system)
        // This is a placeholder - you'll need to implement based on your needs
        $filename = sys_get_temp_dir() . "/job_result_{$pid}.json";
        file_put_contents($filename, json_encode($result));
    }
    
    /**
     * Get job result (placeholder - implement based on storage backend)
     */
    private function getJobResult(int $pid): array {
        // Implement result retrieval
        // This is a placeholder - you'll need to implement based on your needs
        $filename = sys_get_temp_dir() . "/job_result_{$pid}.json";
        
        if (file_exists($filename)) {
            $result = json_decode(file_get_contents($filename), true);
            unlink($filename); // Clean up
            return $result;
        }
        
        return [
            'success' => false,
            'error' => 'Job result not found',
            'message' => 'The job result could not be retrieved'
        ];
    }
}
