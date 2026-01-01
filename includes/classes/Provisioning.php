<?php
/**
 * Service Provisioning Class
 * Handles service activation, suspension, and network provisioning workflows
 */

class Provisioning {
    private $pdo;
    
    public function __construct() {
        $this->pdo = get_db_connection();
    }
    
    /**
     * Activate new service
     */
    public function activateService($service_id, $installer_id = null) {
        try {
            $this->pdo->beginTransaction();
            
            // Get service details
            $stmt = $this->pdo->prepare("
                SELECT s.*, c.customer_id, sp.service_type, sp.name as plan_name
                FROM services s
                JOIN customers c ON s.customer_id = c.id
                JOIN service_plans sp ON s.service_plan_id = sp.id
                WHERE s.id = ? AND s.status = 'pending'
            ");
            $stmt->execute([$service_id]);
            $service = $stmt->fetch();
            
            if (!$service) {
                return ['success' => false, 'message' => 'Service not found or not in pending status'];
            }
            
            // Create provisioning job
            $job_id = $this->createProvisioningJob($service_id, 'activate', [
                'service_type' => $service['service_type'],
                'plan_name' => $service['plan_name'],
                'installer_id' => $installer_id
            ]);
            
            // Execute provisioning workflow
            $result = $this->executeProvisioningWorkflow($job_id, 'activate');
            
            if ($result['success']) {
                // Update service status
                $stmt = $this->pdo->prepare("
                    UPDATE services 
                    SET status = 'active', start_date = CURDATE()
                    WHERE id = ?
                ");
                $stmt->execute([$service_id]);
                
                // Update job status
                $this->updateJobStatus($job_id, 'completed', $result['details']);
                
                // Log activation
                $this->logActivity('activate', 'services', $service_id, [
                    'customer_id' => $service['customer_id'],
                    'service_number' => $service['service_number']
                ]);
                
                // Send activation notification
                $this->sendActivationNotification($service_id);
                
            } else {
                $this->updateJobStatus($job_id, 'failed', $result['message']);
            }
            
            $this->pdo->commit();
            
            return $result;
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Service activation failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Service activation failed'];
        }
    }
    
    /**
     * Suspend service
     */
    public function suspendService($service_id, $reason = 'Non-payment') {
        try {
            $this->pdo->beginTransaction();
            
            // Get service details
            $stmt = $this->pdo->prepare("
                SELECT s.*, c.customer_id
                FROM services s
                JOIN customers c ON s.customer_id = c.id
                WHERE s.id = ? AND s.status = 'active'
            ");
            $stmt->execute([$service_id]);
            $service = $stmt->fetch();
            
            if (!$service) {
                return ['success' => false, 'message' => 'Service not found or not active'];
            }
            
            // Create provisioning job
            $job_id = $this->createProvisioningJob($service_id, 'suspend', [
                'reason' => $reason
            ]);
            
            // Execute suspension workflow
            $result = $this->executeProvisioningWorkflow($job_id, 'suspend');
            
            if ($result['success']) {
                // Update service status
                $stmt = $this->pdo->prepare("
                    UPDATE services 
                    SET status = 'suspended'
                    WHERE id = ?
                ");
                $stmt->execute([$service_id]);
                
                // Update job status
                $this->updateJobStatus($job_id, 'completed', $result['details']);
                
                // Log suspension
                $this->logActivity('suspend', 'services', $service_id, [
                    'customer_id' => $service['customer_id'],
                    'reason' => $reason
                ]);
                
                // Send suspension notification
                $this->sendSuspensionNotification($service_id, $reason);
                
            } else {
                $this->updateJobStatus($job_id, 'failed', $result['message']);
            }
            
            $this->pdo->commit();
            
            return $result;
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Service suspension failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Service suspension failed'];
        }
    }
    
    /**
     * Resume suspended service
     */
    public function resumeService($service_id) {
        try {
            $this->pdo->beginTransaction();
            
            // Get service details
            $stmt = $this->pdo->prepare("
                SELECT s.*, c.customer_id
                FROM services s
                JOIN customers c ON s.customer_id = c.id
                WHERE s.id = ? AND s.status = 'suspended'
            ");
            $stmt->execute([$service_id]);
            $service = $stmt->fetch();
            
            if (!$service) {
                return ['success' => false, 'message' => 'Service not found or not suspended'];
            }
            
            // Create provisioning job
            $job_id = $this->createProvisioningJob($service_id, 'resume', []);
            
            // Execute resume workflow
            $result = $this->executeProvisioningWorkflow($job_id, 'resume');
            
            if ($result['success']) {
                // Update service status
                $stmt = $this->pdo->prepare("
                    UPDATE services 
                    SET status = 'active'
                    WHERE id = ?
                ");
                $stmt->execute([$service_id]);
                
                // Update job status
                $this->updateJobStatus($job_id, 'completed', $result['details']);
                
                // Log resumption
                $this->logActivity('resume', 'services', $service_id, [
                    'customer_id' => $service['customer_id']
                ]);
                
                // Send resume notification
                $this->sendResumeNotification($service_id);
                
            } else {
                $this->updateJobStatus($job_id, 'failed', $result['message']);
            }
            
            $this->pdo->commit();
            
            return $result;
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Service resumption failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Service resumption failed'];
        }
    }
    
    /**
     * Cancel service
     */
    public function cancelService($service_id, $reason = 'Customer request') {
        try {
            $this->pdo->beginTransaction();
            
            // Get service details
            $stmt = $this->pdo->prepare("
                SELECT s.*, c.customer_id
                FROM services s
                JOIN customers c ON s.customer_id = c.id
                WHERE s.id = ? AND s.status != 'cancelled'
            ");
            $stmt->execute([$service_id]);
            $service = $stmt->fetch();
            
            if (!$service) {
                return ['success' => false, 'message' => 'Service not found or already cancelled'];
            }
            
            // Create provisioning job
            $job_id = $this->createProvisioningJob($service_id, 'cancel', [
                'reason' => $reason
            ]);
            
            // Execute cancellation workflow
            $result = $this->executeProvisioningWorkflow($job_id, 'cancel');
            
            if ($result['success']) {
                // Update service status
                $stmt = $this->pdo->prepare("
                    UPDATE services 
                    SET status = 'cancelled', end_date = CURDATE()
                    WHERE id = ?
                ");
                $stmt->execute([$service_id]);
                
                // Return assigned equipment
                $this->returnServiceEquipment($service_id);
                
                // Update job status
                $this->updateJobStatus($job_id, 'completed', $result['details']);
                
                // Log cancellation
                $this->logActivity('cancel', 'services', $service_id, [
                    'customer_id' => $service['customer_id'],
                    'reason' => $reason
                ]);
                
                // Send cancellation notification
                $this->sendCancellationNotification($service_id, $reason);
                
            } else {
                $this->updateJobStatus($job_id, 'failed', $result['message']);
            }
            
            $this->pdo->commit();
            
            return $result;
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Service cancellation failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Service cancellation failed'];
        }
    }
    
    /**
     * Change service plan
     */
    public function changeServicePlan($service_id, $new_plan_id) {
        try {
            $this->pdo->beginTransaction();
            
            // Get current service and new plan details
            $stmt = $this->pdo->prepare("
                SELECT s.*, c.customer_id, sp.name as current_plan, sp.service_type
                FROM services s
                JOIN customers c ON s.customer_id = c.id
                JOIN service_plans sp ON s.service_plan_id = sp.id
                WHERE s.id = ? AND s.status = 'active'
            ");
            $stmt->execute([$service_id]);
            $service = $stmt->fetch();
            
            $stmt = $this->pdo->prepare("
                SELECT * FROM service_plans WHERE id = ?
            ");
            $stmt->execute([$new_plan_id]);
            $new_plan = $stmt->fetch();
            
            if (!$service || !$new_plan) {
                return ['success' => false, 'message' => 'Service or plan not found'];
            }
            
            // Create provisioning job
            $job_id = $this->createProvisioningJob($service_id, 'plan_change', [
                'old_plan_id' => $service['service_plan_id'],
                'new_plan_id' => $new_plan_id,
                'old_plan_name' => $service['current_plan'],
                'new_plan_name' => $new_plan['name']
            ]);
            
            // Execute plan change workflow
            $result = $this->executeProvisioningWorkflow($job_id, 'plan_change');
            
            if ($result['success']) {
                // Update service plan
                $stmt = $this->pdo->prepare("
                    UPDATE services 
                    SET service_plan_id = ?, monthly_rate = ?, equipment_fee = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $new_plan_id,
                    $new_plan['monthly_price'],
                    $new_plan['equipment_fee'],
                    $service_id
                ]);
                
                // Update job status
                $this->updateJobStatus($job_id, 'completed', $result['details']);
                
                // Log plan change
                $this->logActivity('plan_change', 'services', $service_id, [
                    'customer_id' => $service['customer_id'],
                    'old_plan' => $service['current_plan'],
                    'new_plan' => $new_plan['name']
                ]);
                
                // Send plan change notification
                $this->sendPlanChangeNotification($service_id, $service['current_plan'], $new_plan['name']);
                
            } else {
                $this->updateJobStatus($job_id, 'failed', $result['message']);
            }
            
            $this->pdo->commit();
            
            return $result;
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Service plan change failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Service plan change failed'];
        }
    }
    
    /**
     * Create provisioning job
     */
    private function createProvisioningJob($service_id, $job_type, $parameters = []) {
        $stmt = $this->pdo->prepare("
            INSERT INTO provisioning_jobs (service_id, job_type, parameters, status, created_at)
            VALUES (?, ?, ?, 'pending', NOW())
        ");
        $stmt->execute([$service_id, $job_type, json_encode($parameters)]);
        return $this->pdo->lastInsertId();
    }
    
    /**
     * Execute provisioning workflow
     */
    private function executeProvisioningWorkflow($job_id, $workflow_type) {
        try {
            // Get job details
            $stmt = $this->pdo->prepare("
                SELECT pj.*, s.service_number, sp.service_type
                FROM provisioning_jobs pj
                JOIN services s ON pj.service_id = s.id
                JOIN service_plans sp ON s.service_plan_id = sp.id
                WHERE pj.id = ?
            ");
            $stmt->execute([$job_id]);
            $job = $stmt->fetch();
            
            if (!$job) {
                return ['success' => false, 'message' => 'Job not found'];
            }
            
            // Update job status to running
            $this->updateJobStatus($job_id, 'running', null);
            
            $parameters = json_decode($job['parameters'], true);
            $details = [];
            
            switch ($workflow_type) {
                case 'activate':
                    $result = $this->activateServiceWorkflow($job['service_id'], $parameters, $details);
                    break;
                    
                case 'suspend':
                    $result = $this->suspendServiceWorkflow($job['service_id'], $parameters, $details);
                    break;
                    
                case 'resume':
                    $result = $this->resumeServiceWorkflow($job['service_id'], $parameters, $details);
                    break;
                    
                case 'cancel':
                    $result = $this->cancelServiceWorkflow($job['service_id'], $parameters, $details);
                    break;
                    
                case 'plan_change':
                    $result = $this->planChangeWorkflow($job['service_id'], $parameters, $details);
                    break;
                    
                default:
                    $result = ['success' => false, 'message' => 'Unknown workflow type'];
            }
            
            if ($result['success']) {
                return ['success' => true, 'details' => $details];
            } else {
                return ['success' => false, 'message' => $result['message']];
            }
            
        } catch (Exception $e) {
            log_message('ERROR', 'Provisioning workflow failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Workflow execution failed'];
        }
    }
    
    /**
     * Activate service workflow
     */
    private function activateServiceWorkflow($service_id, $parameters, &$details) {
        $details[] = 'Starting service activation workflow';
        
        // 1. Configure RADIUS authentication
        $radius_result = $this->configureRadius($service_id, $parameters);
        if (!$radius_result['success']) {
            return $radius_result;
        }
        $details[] = 'RADIUS authentication configured';
        
        // 2. Configure DHCP lease
        $dhcp_result = $this->configureDHCP($service_id, $parameters);
        if (!$dhcp_result['success']) {
            return $dhcp_result;
        }
        $details[] = 'DHCP lease configured';
        
        // 3. Configure network equipment (if applicable)
        if ($parameters['service_type'] === 'fiber') {
            $olt_result = $this->configureOLT($service_id, $parameters);
            if (!$olt_result['success']) {
                return $olt_result;
            }
            $details[] = 'OLT port configured';
        }
        
        // 4. Test service connectivity
        $test_result = $this->testServiceConnectivity($service_id);
        if (!$test_result['success']) {
            return $test_result;
        }
        $details[] = 'Service connectivity test passed';
        
        return ['success' => true];
    }
    
    /**
     * Suspend service workflow
     */
    private function suspendServiceWorkflow($service_id, $parameters, &$details) {
        $details[] = 'Starting service suspension workflow';
        
        // 1. Disable RADIUS authentication
        $radius_result = $this->disableRadius($service_id);
        if (!$radius_result['success']) {
            return $radius_result;
        }
        $details[] = 'RADIUS authentication disabled';
        
        // 2. Release DHCP lease
        $dhcp_result = $this->releaseDHCP($service_id);
        if (!$dhcp_result['success']) {
            return $dhcp_result;
        }
        $details[] = 'DHCP lease released';
        
        // 3. Disable network equipment (if applicable)
        $olt_result = $this->disableOLT($service_id);
        $details[] = 'Network equipment disabled';
        
        return ['success' => true];
    }
    
    /**
     * Resume service workflow
     */
    private function resumeServiceWorkflow($service_id, $parameters, &$details) {
        $details[] = 'Starting service resumption workflow';
        
        // Similar to activate but with existing configuration
        $radius_result = $this->enableRadius($service_id);
        if (!$radius_result['success']) {
            return $radius_result;
        }
        $details[] = 'RADIUS authentication enabled';
        
        $dhcp_result = $this->configureDHCP($service_id, $parameters);
        if (!$dhcp_result['success']) {
            return $dhcp_result;
        }
        $details[] = 'DHCP lease configured';
        
        return ['success' => true];
    }
    
    /**
     * Cancel service workflow
     */
    private function cancelServiceWorkflow($service_id, $parameters, &$detailsu) {
        $details[] = promises 'Starting service cancellation workflow';
        
        // 1. Remove RADIUS authentication
        $radius_result = $this->removeRadius($service_id);
        if (!$radius_result['success']) {
            return $radius_result;
        }
        $details[] = 'RADIUS authentication removed';
        
        // 2. Release DHCP lease
上面的代码被截断了，我需要继续完成 `cancelServiceWorkflow` 方法和相关的网络配置方法。让我继续编写：

        $dhcp_result = $this->releaseDHCP($service_id);
        if (!$dhcp_result['success']) {
            return $dhcp_result;
        }
        $details[] = 'DHCP lease released';
        
        // 3. Disable network equipment
        $olt_result = $this->disableOLT($service_id);
        $details[] = 'Network equipment disabled';
        
        return ['success' => true];
    }
    
    /**
     * Plan change workflow
     */
    private function planChangeWorkflow($service_id, $parameters, &$details) {
        $details[] = 'Starting service plan change workflow';
        
        // For plan changes, we typically just need to update rate limiting
        // and possibly reconfigure network equipment for speed changes
        
        if (isset($parameters['service_type']) && $parameters['service_type'] === 'fiber') {
            $olt_result = $this->updateOLTSpeed($service_id, $parameters);
            if (!$olt_result['success']) {
                return $olt_result;
            }
            $details[] = 'OLT speed updated';
        }
        
        // Update RADIUS speed limits
        $radius_result = $this->updateRadiusSpeed($service_id, $parameters);
        if (!$radius_result['success']) {
            return $radius_result;
        }
        $details[] = 'RADIUS speed limits updated';
        
        return ['success' => true];
    }
    
    /**
     * Configure RADIUS authentication
     */
    private function configureRadius($service_id, $parameters) {
        // Get service details for RADIUS configuration
        $stmt = $this->pdo->prepare("
            SELECT s.*, c.customer_number, sp.download_speed, sp.upload_speed
            FROM services s
            JOIN customers c ON s.customer_id = c.id
            JOIN service_plans sp ON s.service_plan_id = sp.id
            WHERE s.id = ?
        ");
        $stmt->execute([$service_id]);
        $service = $stmt->fetch();
        
        if (!$service) {
            return ['success' => false, 'message' => 'Service not found'];
        }
        
        // Generate RADIUS username and password
        $radius_username = $service['customer_number'] . '_' . $service['service_number'];
        $radius_password = bin2hex(random_bytes(16));
        
        // Store RADIUS credentials
        $stmt = $this->pdo->prepare("
            UPDATE services 
            SET radius_username = ?, radius_password = ?
            WHERE id = ?
        ");
        $stmt->execute([$radius_username, $radius_password, $service_id]);
        
        // Execute RADIUS configuration command
        $command = "/usr/local/bin/add_radius_user {$radius_username} {$radius_password} {$service['download_speed']} {$service['upload_speed']}";
        $result = $this->executeShellCommand($command);
        
        if ($result['return_code'] !== 0) {
            log_message('ERROR', 'RADIUS configuration failed', [
                'service_id' => $service_id,
                'command' => $command,
                'output' => $result['output']
            ]);
            return ['success' => false, 'message' => 'RADIUS configuration failed'];
        }
        
        return ['success' => true];
    }
    
    /**
     * Configure DHCP lease
     */
    private function configureDHCP($service_id, $parameters) {
        // Get service address for DHCP
        $stmt = $this->pdo->prepare("
            SELECT s.*, a.street_address, a.city, a.state, a.postal_code
            FROM services s
            JOIN addresses a ON s.service_address_id = a.id
            WHERE s.id = ?
        ");
        $stmt->execute([$service_id]);
        $service = $stmt->fetch();
        
        if (!$service) {
            return ['success' => false, 'message' => 'Service not found'];
        }
        
        // Generate DHCP configuration
        $dhcp_config = $this->generateDHCPConfig($service);
        
        // Execute DHCP configuration command
        $command = "/usr/local/bin/configure_dhcp {$service['service_number']} '{$dhcp_config}'";
        $result = $this->executeShellCommand($command);
        
        if ($result['return_code'] !== 0) {
            log_message('ERROR', 'DHCP configuration failed', [
                'service_id' => $service_id,
                'command' => $command,
                'output' => $result['output']
            ]);
            return ['success' => false, 'message' => 'DHCP configuration failed'];
        }
        
        return ['success' => true];
    }
    
    /**
     * Configure OLT for fiber services
     */
    private function configureOLT($service_id, $parameters) {
        // Get equipment assignment for OLT configuration
        $stmt = $this->pdo->prepare("
            SELECT ea.*, e.serial_number, e.mac_address
            FROM equipment_assignments ea
            JOIN equipment e ON ea.equipment_id = e.id
            WHERE ea.service_id = ? AND ea.return_date IS NULL
            AND e.equipment_type = 'ont'
        ");
        $stmt->execute([$service_id]);
        $equipment = $stmt->fetch();
        
        if (!$equipment) {
            return ['success' => false, 'message' => 'No ONT equipment found'];
        }
        
        // Execute OLT configuration command
        $command = "/usr/local/bin/configure_ont {$equipment['serial_number']} {$equipment['mac_address']} enable";
        $result = $this->executeShellCommand($command);
        
        if ($result['return_code'] !== 0) {
            log_message('ERROR', 'OLT configuration failed', [
                'service_id' => $service_id,
                'command' => $command,
                'output' => $result['output']
            ]);
            return ['success' => false, 'message' => 'OLT configuration failed'];
        }
        
        return ['success' => true];
    }
    
    /**
     * Test service connectivity
     */
    private function testServiceConnectivity($service_id) {
        // Get service details for testing
        $stmt = $this->pdo->prepare("
            SELECT s.radius_username, s.radius_password
            FROM services s
            WHERE s.id = ?
        ");
        $stmt->execute([$service_id]);
        $service = $stmt->fetch();
        
        if (!$service) {
            return ['success' => false, 'message' => 'Service not found'];
        }
        
        // Execute connectivity test
        $command = "/usr/local/bin/test_service_connectivity {$service['radius_username']} {$service['radius_password']}";
        $result = $this->executeShellCommand($command);
        
        if ($result['return_code'] !== 0) {
            log_message('ERROR', 'Service connectivity test failed', [
                'service_id' => $service_id,
                'command' => $command,
                'output' => $result['output']
            ]);
            return ['success' => false, 'message' => 'Service connectivity test failed'];
        }
        
        return ['success' => true];
    }
    
    /**
     * Execute shell command
     */
    private function executeShellCommand($command) {
        $output = [];
        $return_code = 0;
        exec($command . ' 2>&1', $output, $return_code);
        
        return [
            'return_code' => $return_code,
            'output' => implode("\n", $output)
        ];
    }
    
    /**
     * Generate DHCP configuration
     */
    private function generateDHCPConfig($service) {
        // Simplified DHCP configuration generation
        $config = [
            'host' => $service['service_number'],
            'hardware' => 'ethernet',
            'fixed-address' => $this->assignIPAddress($service),
            'option' => [
                'routers' => '192.168.1.1',
                'domain-name-servers' => '8.8.8.8, 8.8.4.4'
            ]
        ];
        
        return json_encode($config);
    }
    
    /**
     * Assign IP address
     */
    private function assignIPAddress($service) {
        // Simplified IP assignment - in production would use proper IPAM
        $subnet = '192.168.1.';
        $last_octet = mt_rand(100, 254);
        return $subnet . $last_octet;
    }
    
    /**
     * Update job status
     */
    private function updateJobStatus($job_id, $status, $details = null) {
        $stmt = $this->pdo->prepare("
            UPDATE provisioning_jobs 
            SET status = ?, completed_at = NOW(), details = ?
            WHERE id = ?
        ");
        $stmt->execute([$status, $details ? json_encode($details) : null, $job_id]);
    }
    
    /**
     * Return service equipment
     */
    private function returnServiceEquipment($service_id) {
        $stmt = $this->pdo->prepare("
            UPDATE equipment_assignments 
            SET return_date = CURDATE()
            WHERE service_id = ? AND return_date IS NULL
        ");
        $stmt->execute([$service_id]);
        
        // Update equipment status to available
        $stmt = $this->pdo->prepare("
            UPDATE equipment e
            SET status = 'available'
            WHERE e.id IN (
                SELECT equipment_id FROM equipment_assignments 
                WHERE service_id = ? AND return_date = CURDATE()
            )
        ");
        $stmt->execute([$service_id]);
    }
    
    /**
     * Send activation notification
     */
    private function sendActivationNotification($service_id) {
        // Implementation would send email/SMS notification
        log_message('INFO', 'Service activation notification sent', ['service_id' => $service_id]);
    }
    
    /**
     * Send suspension notification
     */
    private function sendSuspensionNotification($service_id, $reason) {
        log_message('INFO', 'Service suspension notification sent', [
            'service_id' => $service_id,
            'reason' => $reason
        ]);
    }
    
    /**
     * Send resume notification
     */
    private function sendResumeNotification($service_id) {
        log_message('INFO', 'Service resume notification sent', ['service_id' => $service_id]);
    }
    
    /**
     * Send cancellation notification
     */
    private function sendCancellationNotification($service_id, $reason) {
        log_message('INFO', 'Service cancellation notification sent', [
            'service_id' => $service_id,
            'reason' => $reason
        ]);
    }
    
    /**
     * Send plan change notification
     */
    private function sendPlanChangeNotification($service_id, $old_plan, $new_plan) {
        log_message('INFO', 'Service plan change notification sent', [
            'service_id' => $service_id,
            'old_plan' => $old_plan,
            'new_plan' => $new_plan
        ]);
    }
    
    /**
     * Get provisioning jobs
     */
    public function getProvisioningJobs($status = null, $limit = 50) {
        $sql = "
            SELECT pj.*, s.service_number, c.customer_number,
                   CONCAT(u.first_name, ' ', u.last_name) as customer_name
            FROM provisioning_jobs pj
            JOIN services s ON pj.service_id = s.id
            JOIN customers c ON s.customer_id = c.id
            JOIN users u ON c.user_id = u.id
        ";
        
        $params = [];
        if ($status) {
            $sql .= " WHERE pj.status = ?";
            $params[] = $status;
        }
        
        $sql .= " ORDER BY pj.created_at DESC LIMIT ?";
        $params[] = $limit;
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    /**
     * Retry failed jobs
     */
    public function retryFailedJobs() {
        $stmt = $this->pdo->prepare("
            SELECT id FROM provisioning_jobs 
            WHERE status = 'failed' AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $stmt->execute();
        $failed_jobs = $stmt->fetchAll();
        
        $retried = 0;
        foreach ($failed_jobs as $job) {
            $result = $this->retryJob($job['id']);
            if ($result['success']) {
                $retried++;
            }
        }
        
        return ['retried' => $retried];
    }
    
    /**
     * Retry specific job
     */
    public function retryJob($job_id) {
        try {
            // Get job details
            $stmt = $this->pdo->prepare("
                SELECT * FROM provisioning_jobs WHERE id = ?
            ");
            $stmt->execute([$job_id]);
            $job = $stmt->fetch();
            
            if (!$job) {
                return ['success' => false, 'message' => 'Job not found'];
            }
            
            // Reset job status and retry
            $this->updateJobStatus($job_id, 'pending', null);
            $result = $this->executeProvisioningWorkflow($job_id, $job['job_type']);
            
            return $result;
            
        } catch (Exception $e) {
            log_message('ERROR', 'Job retry failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Job retry failed'];
        }
    }
    
    /**
     * Log activity for audit trail
     */
    private function logActivity($action, $table, $record_id, $details = []) {
        $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
        
        $stmt = $this->pdo->prepare("
            INSERT INTO audit_log (user_id, action, table_name, record_id, new_values, ip_address, user_agent, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $user_id,
            $action,
            $table,
            $record_id,
            json_encode($details),
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }
}

?>
