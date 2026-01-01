<?php
/**
 * Provisioning Manager
 * Handles service provisioning workflows (install, suspend, resume, cancel)
 * Integrates with JobQueue for asynchronous processing
 */

class ProvisioningManager {
    private $pdo;
    private $jobQueue;
    private $auditLog;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->jobQueue = new JobQueue();
        $this->auditLog = new AuditLog();
    }
    
    /**
     * Create a new service provisioning request
     */
    public function createProvisioningRequest(int $customerId, int $planId, array $serviceData): array {
        try {
            $this->pdo->beginTransaction();
            
            // Validate customer and plan
            if (!$this->validateCustomer($customerId)) {
                throw new InvalidArgumentException("Invalid customer ID: {$customerId}");
            }
            
            if (!$this->validatePlan($planId)) {
                throw new InvalidArgumentException("Invalid plan ID: {$planId}");
            }
            
            // Create service record
            $stmt = $this->pdo->prepare("
                INSERT INTO services (
                    customer_id, 
                    plan_id, 
                    status, 
                    service_data, 
                    created_at, 
                    updated_at
                ) VALUES (?, ?, 'pending', ?, NOW(), NOW())
            ");
            
            $stmt->execute([
                $customerId,
                $planId,
                json_encode($serviceData)
            ]);
            
            $serviceId = $this->pdo->lastInsertId();
            
            // Create provisioning request
            $requestId = $this->generateRequestId();
            
            $stmt = $this->pdo->prepare("
                INSERT INTO provisioning_requests (
                    request_id,
                    service_id,
                    customer_id,
                    plan_id,
                    request_type,
                    status,
                    request_data,
                    created_at
                ) VALUES (?, ?, ?, ?, 'install', 'pending', ?, NOW())
            ");
            
            $stmt->execute([
                $requestId,
                $serviceId,
                $customerId,
                $planId,
                json_encode([
                    'service_data' => $serviceData,
                    'requested_by' => $serviceData['requested_by'] ?? 'system',
                    'notes' => $serviceData['notes'] ?? ''
                ])
            ]);
            
            // Log the action
            $this->auditLog->log(
                'CREATE',
                'provisioning_request',
                $requestId,
                "Provisioning request created for service {$serviceId}",
                [
                    'customer_id' => $customerId,
                    'plan_id' => $planId,
                    'service_id' => $serviceId
                ]
            );
            
            $this->pdo->commit();
            
            // Queue the provisioning job
            $jobId = $this->jobQueue->addJob(
                'provision_service',
                [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'customer_id' => $customerId,
                    'plan_id' => $planId,
                    'service_data' => $serviceData
                ],
                JobQueue::PRIORITY_NORMAL,
                0, // No delay
                [], // No dependencies
                600 // 10 minute timeout for provisioning
            );
            
            log_message('INFO', 'Provisioning request created', [
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'job_id' => $jobId
            ]);
            
            return [
                'success' => true,
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'job_id' => $jobId,
                'status' => 'pending'
            ];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Failed to create provisioning request: ' . $e->getMessage());
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Suspend a service
     */
    public function suspendService(int $serviceId, string $reason = 'Non-payment', ?int $customerId = null): array {
        try {
            // Get service details
            $service = $this->getService($serviceId);
            if (!$service) {
                throw new InvalidArgumentException("Service not found: {$serviceId}");
            }
            
            if ($service['status'] !== 'active') {
                throw new InvalidArgumentException("Service is not active, cannot suspend");
            }
            
            // Create suspension request
            $requestId = $this->generateRequestId();
            
            $stmt = $this->pdo->prepare("
                INSERT INTO provisioning_requests (
                    request_id,
                    service_id,
                    customer_id,
                    plan_id,
                    request_type,
                    status,
                    request_data,
                    created_at
                ) VALUES (?, ?, ?, ?, 'suspend', 'pending', ?, NOW())
            ");
            
            $stmt->execute([
                $requestId,
                $serviceId,
                $service['customer_id'],
                $service['plan_id'],
                json_encode([
                    'reason' => $reason,
                    'suspended_by' => $customerId ?? 'system',
                    'previous_status' => $service['status']
                ])
            ]);
            
            // Update service status to suspending
            $this->updateServiceStatus($serviceId, 'suspending');
            
            // Log the action
            $this->auditLog->log(
                'UPDATE',
                'service',
                $serviceId,
                "Service suspension initiated: {$reason}",
                ['request_id' => $requestId, 'reason' => $reason]
            );
            
            // Queue the suspension job
            $jobId = $this->jobQueue->addJob(
                'suspend_service',
                [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'reason' => $reason,
                    'customer_id' => $service['customer_id']
                ],
                JobQueue::PRIORITY_HIGH, // Suspensions are high priority
                0, // No delay
                [], // No dependencies
                300 // 5 minute timeout
            );
            
            log_message('INFO', 'Service suspension initiated', [
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'reason' => $reason,
                'job_id' => $jobId
            ]);
            
            return [
                'success' => true,
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'job_id' => $jobId,
                'status' => 'suspending'
            ];
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to suspend service: ' . $e->getMessage());
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Resume a suspended service
     */
    public function resumeService(int $serviceId, ?int $customerId = null): array {
        try {
            // Get service details
            $service = $this->getService($serviceId);
            if (!$service) {
                throw new InvalidArgumentException("Service not found: {$serviceId}");
            }
            
            if ($service['status'] !== 'suspended') {
                throw new InvalidArgumentException("Service is not suspended, cannot resume");
            }
            
            // Create resumption request
            $requestId = $this->generateRequestId();
            
            $stmt = $this->pdo->prepare("
                INSERT INTO provisioning_requests (
                    request_id,
                    service_id,
                    customer_id,
                    plan_id,
                    request_type,
                    status,
                    request_data,
                    created_at
                ) VALUES (?, ?, ?, ?, 'resume', 'pending', ?, NOW())
            ");
            
            $stmt->execute([
                $requestId,
                $serviceId,
                $service['customer_id'],
                $service['plan_id'],
                json_encode([
                    'resumed_by' => $customerId ?? 'system',
                    'previous_status' => $service['status']
                ])
            ]);
            
            // Update service status to resuming
            $this->updateServiceStatus($serviceId, 'resuming');
            
            // Log the action
            $this->auditLog->log(
                'UPDATE',
                'service',
                $serviceId,
                "Service resumption initiated",
                ['request_id' => $requestId]
            );
            
            // Queue the resumption job
            $jobId = $this->jobQueue->addJob(
                'resume_service',
                [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'customer_id' => $service['customer_id']
                ],
                JobQueue::PRIORITY_HIGH, // Resumptions are high priority
                0, // No delay
                [], // No dependencies
                300 // 5 minute timeout
            );
            
            log_message('INFO', 'Service resumption initiated', [
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'job_id' => $jobId
            ]);
            
            return [
                'success' => true,
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'job_id' => $jobId,
                'status' => 'resuming'
            ];
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to resume service: ' . $e->getMessage());
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Cancel a service
     */
    public function cancelService(int $serviceId, string $reason = 'Customer request', ?int $customerId = null): array {
        try {
            // Get service details
            $service = $this->getService($serviceId);
            if (!$service) {
                throw new InvalidArgumentException("Service not found: {$serviceId}");
            }
            
            if (in_array($service['status'], ['cancelled', 'terminating'])) {
                throw new InvalidArgumentException("Service is already cancelled or terminating");
            }
            
            // Create cancellation request
            $requestId = $this->generateRequestId();
            
            $stmt = $this->pdo->prepare("
                INSERT INTO provisioning_requests (
                    request_id,
                    service_id,
                    customer_id,
                    plan_id,
                    request_type,
                    status,
                    request_data,
                    created_at
                ) VALUES (?, ?, ?, ?, 'cancel', 'pending', ?, NOW())
            ");
            
            $stmt->execute([
                $requestId,
                $serviceId,
                $service['customer_id'],
                $service['plan_id'],
                json_encode([
                    'reason' => $reason,
                    'cancelled_by' => $customerId ?? 'system',
                    'previous_status' => $service['status']
                ])
            ]);
            
            // Update service status to terminating
            $this->updateServiceStatus($serviceId, 'terminating');
            
            // Log the action
            $this->auditLog->log(
                'UPDATE',
                'service',
                $serviceId,
                "Service cancellation initiated: {$reason}",
                ['request_id' => $requestId, 'reason' => $reason]
            );
            
            // Queue the cancellation job
            $jobId = $this->jobQueue->addJob(
                'cancel_service',
                [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'reason' => $reason,
                    'customer_id' => $service['customer_id']
                ],
                JobQueue::PRIORITY_NORMAL,
                0, // No delay
                [], // No dependencies
                600 // 10 minute timeout for cancellation
            );
            
            log_message('INFO', 'Service cancellation initiated', [
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'reason' => $reason,
                'job_id' => $jobId
            ]);
            
            return [
                'success' => true,
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'job_id' => $jobId,
                'status' => 'terminating'
            ];
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to cancel service: ' . $e->getMessage());
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Change service plan
     */
    public function changeServicePlan(int $serviceId, int $newPlanId, ?int $customerId = null): array {
        try {
            // Get service details
            $service = $this->getService($serviceId);
            if (!$service) {
                throw new InvalidArgumentException("Service not found: {$serviceId}");
            }
            
            if ($service['plan_id'] === $newPlanId) {
                throw new InvalidArgumentException("Service already has this plan");
            }
            
            // Validate new plan
            if (!$this->validatePlan($newPlanId)) {
                throw new InvalidArgumentException("Invalid new plan ID: {$newPlanId}");
            }
            
            // Create plan change request
            $requestId = $this->generateRequestId();
            
            $stmt = $this->pdo->prepare("
                INSERT INTO provisioning_requests (
                    request_id,
                    service_id,
                    customer_id,
                    plan_id,
                    request_type,
                    status,
                    request_data,
                    created_at
                ) VALUES (?, ?, ?, ?, 'plan_change', 'pending', ?, NOW())
            ");
            
            $stmt->execute([
                $requestId,
                $serviceId,
                $service['customer_id'],
                $newPlanId,
                json_encode([
                    'old_plan_id' => $service['plan_id'],
                    'new_plan_id' => $newPlanId,
                    'changed_by' => $customerId ?? 'system'
                ])
            ]);
            
            // Update service status to plan_changing
            $this->updateServiceStatus($serviceId, 'plan_changing');
            
            // Log the action
            $this->auditLog->log(
                'UPDATE',
                'service',
                $serviceId,
                "Service plan change initiated",
                [
                    'request_id' => $requestId,
                    'old_plan_id' => $service['plan_id'],
                    'new_plan_id' => $newPlanId
                ]
            );
            
            // Queue the plan change job
            $jobId = $this->jobQueue->addJob(
                'plan_change',
                [
                    'service_id' => $serviceId,
                    'request_id' => $requestId,
                    'old_plan_id' => $service['plan_id'],
                    'new_plan_id' => $newPlanId,
                    'customer_id' => $service['customer_id']
                ],
                JobQueue::PRIORITY_NORMAL,
                0, // No delay
                [], // No dependencies
                600 // 10 minute timeout
            );
            
            log_message('INFO', 'Service plan change initiated', [
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'old_plan_id' => $service['plan_id'],
                'new_plan_id' => $newPlanId,
                'job_id' => $jobId
            ]);
            
            return [
                'success' => true,
                'request_id' => $requestId,
                'service_id' => $serviceId,
                'job_id' => $jobId,
                'status' => 'plan_changing'
            ];
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to change service plan: ' . $e->getMessage());
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get provisioning request status
     */
    public function getRequestStatus(string $requestId): ?array {
        try {
            $stmt = $this->pdo->prepare("
                SELECT pr.*, 
                       s.status as service_status,
                       c.name as customer_name,
                       p.name as plan_name
                FROM provisioning_requests pr
                LEFT JOIN services s ON pr.service_id = s.id
                LEFT JOIN customers c ON pr.customer_id = c.id
                LEFT JOIN plans p ON pr.plan_id = p.id
                WHERE pr.request_id = ?
            ");
            
            $stmt->execute([$requestId]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$request) {
                return null;
            }
            
            // Get job status if job_id exists
            if ($request['job_id']) {
                $jobStatus = $this->jobQueue->getJobStatus($request['job_id']);
                $request['job_status'] = $jobStatus;
            }
            
            return $request;
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to get request status: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Get service details
     */
    private function getService(int $serviceId): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM services WHERE id = ?");
        $stmt->execute([$serviceId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Update service status
     */
    private function updateServiceStatus(int $serviceId, string $status): bool {
        $stmt = $this->pdo->prepare("
            UPDATE services 
            SET status = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        return $stmt->execute([$status, $serviceId]);
    }
    
    /**
     * Validate customer exists
     */
    private function validateCustomer(int $customerId): bool {
        $stmt = $this->pdo->prepare("SELECT id FROM customers WHERE id = ?");
        $stmt->execute([$customerId]);
        return $stmt->fetch() !== false;
    }
    
    /**
     * Validate plan exists
     */
    private function validatePlan(int $planId): bool {
        $stmt = $this->pdo->prepare("SELECT id FROM plans WHERE id = ?");
        $stmt->execute([$planId]);
        return $stmt->fetch() !== false;
    }
    
    /**
     * Generate unique request ID
     */
    private function generateRequestId(): string {
        return 'REQ-' . date('Ymd') . '-' . strtoupper(uniqid());
    }
    
    /**
     * Get provisioning requests for a customer
     */
    public function getCustomerRequests(int $customerId, ?string $status = null, int $limit = 25): array {
        $sql = "
            SELECT pr.*, 
                   s.status as service_status,
                   p.name as plan_name
            FROM provisioning_requests pr
            LEFT JOIN services s ON pr.service_id = s.id
            LEFT JOIN plans p ON pr.plan_id = p.id
            WHERE pr.customer_id = ?
        ";
        
        $params = [$customerId];
        
        if ($status) {
            $sql .= " AND pr.status = ?";
            $params[] = $status;
        }
        
        $sql .= " ORDER BY pr.created_at DESC LIMIT ?";
        $params[] = $limit;
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
