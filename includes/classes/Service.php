<?php
/**
 * Service Management Class
 * Handles customer services and subscriptions
 */

require_once __DIR__ . '/AuditLog.php';

class Service {
    private $pdo;
    private $auditLog;
    
    // Service status transitions
    private $statusTransitions = [
        'pending' => ['active', 'cancelled'],
        'active' => ['suspended', 'cancelled', 'plan_changing'],
        'suspended' => ['active', 'cancelled', 'resuming'],
        'suspending' => ['suspended', 'active'],
        'resuming' => ['active', 'suspended'],
        'cancelled' => [],
        'terminating' => ['cancelled'],
        'plan_changing' => ['active', 'cancelled']
    ];
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
    }
    
    /**
     * Create a new service
     */
    public function create($data) {
        try {
            $this->pdo->beginTransaction();
            
            // Validate customer exists and is active
            $stmt = $this->pdo->prepare("SELECT id, status FROM customers WHERE id = ?");
            $stmt->execute([$data['customer_id']]);
            $customer = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$customer) {
                throw new Exception("Customer not found");
            }
            
            if ($customer['status'] !== 'active') {
                throw new Exception("Cannot create service for inactive customer");
            }
            
            // Validate plan exists and is active
            $stmt = $this->pdo->prepare("SELECT id, name FROM plans WHERE id = ? AND is_active = 1");
            $stmt->execute([$data['plan_id']]);
            $plan = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$plan) {
                throw new Exception("Plan not found or inactive");
            }
            
            // Check for duplicate active service
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM services 
                WHERE customer_id = ? AND plan_id = ? AND status IN ('active', 'pending')
            ");
            $stmt->execute([$data['customer_id'], $data['plan_id']]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Customer already has an active or pending service for this plan");
            }
            
            // Create service
            $stmt = $this->pdo->prepare("
                INSERT INTO services (
                    customer_id, plan_id, status, service_data,
                    created_at
                ) VALUES (?, ?, ?, ?, NOW())
            ");
            
            $serviceData = [
                'installation_address' => $data['installation_address'] ?? null,
                'special_requirements' => $data['special_requirements'] ?? null,
                'requested_activation_date' => $data['requested_activation_date'] ?? null
            ];
            
            $stmt->execute([
                $data['customer_id'],
                $data['plan_id'],
                'pending',
                json_encode($serviceData)
            ]);
            
            $serviceId = $this->pdo->lastInsertId();
            
            // Create provisioning request
            $stmt = $this->pdo->prepare("
                INSERT INTO provisioning_requests (
                    request_id, service_id, customer_id, plan_id,
                    request_type, status, request_data, created_at
                ) VALUES (?, ?, ?, ?, 'install', 'pending', ?, NOW())
            ");
            
            $requestId = 'SRV-' . date('Y') . '-' . str_pad($serviceId, 6, '0', STR_PAD_LEFT);
            $provisioningData = [
                'installation_address' => $data['installation_address'] ?? null,
                'special_requirements' => $data['special_requirements'] ?? null,
                'priority' => $data['priority'] ?? 'normal'
            ];
            
            $stmt->execute([
                $requestId,
                $serviceId,
                $data['customer_id'],
                $data['plan_id'],
                json_encode($provisioningData)
            ]);
            
            $this->auditLog->log('create', 'services', $serviceId, null, $data);
            $this->pdo->commit();
            
            return $serviceId;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error creating service: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get service by ID
     */
    public function getById($id) {
        $stmt = $this->pdo->prepare("
            SELECT s.*, 
                   c.first_name, c.last_name, c.email,
                   p.name as plan_name, p.plan_type, p.base_price,
                   JSON_EXTRACT(s.service_data, '$') as service_data_json
            FROM services s
            JOIN customers c ON s.customer_id = c.id
            JOIN plans p ON s.plan_id = p.id
            WHERE s.id = ?
        ");
        $stmt->execute([$id]);
        $service = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($service) {
            $service['service_data'] = json_decode($service['service_data_json'], true) ?? [];
            $service['customer_name'] = $service['first_name'] . ' ' . $service['last_name'];
        }
        
        return $service;
    }
    
    /**
     * Get all services for a customer
     */
    public function getByCustomerId($customerId, $status = null) {
        $sql = "
            SELECT s.*, 
                   p.name as plan_name, p.plan_type, p.base_price,
                   JSON_EXTRACT(s.service_data, '$') as service_data_json
            FROM services s
            JOIN plans p ON s.plan_id = p.id
            WHERE s.customer_id = ?
        ";
        $params = [$customerId];
        
        if ($status) {
            $sql .= " AND s.status = ?";
            $params[] = $status;
        }
        
        $sql .= " ORDER BY s.created_at DESC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($services as &$service) {
            $service['service_data'] = json_decode($service['service_data_json'], true) ?? [];
        }
        
        return $services;
    }
    
    /**
     * Update service status
     */
    public function updateStatus($id, $newStatus, $reason = null) {
        try {
            $service = $this->getById($id);
            if (!$service) {
                return false;
            }
            
            // Validate status transition
            if (!isset($this->statusTransitions[$service['status']]) || 
                !in_array($newStatus, $this->statusTransitions[$service['status']])) {
                throw new Exception("Invalid status transition from {$service['status']} to $newStatus");
            }
            
            $this->pdo->beginTransaction();
            
            $oldStatus = $service['status'];
            
            // Update service status
            $updateFields = [
                'status' => $newStatus,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            // Set timestamp based on status
            switch ($newStatus) {
                case 'active':
                    $updateFields['activated_at'] = date('Y-m-d H:i:s');
                    break;
                case 'suspended':
                    $updateFields['suspended_at'] = date('Y-m-d H:i:s');
                    break;
                case 'resuming':
                    $updateFields['resumed_at'] = date('Y-m-d H:i:s');
                    break;
                case 'cancelled':
                    $updateFields['cancelled_at'] = date('Y-m-d H:i:s');
                    break;
            }
            
            $setClause = implode(' = ?, ', array_keys($updateFields)) . ' = ?';
            $stmt = $this->pdo->prepare("UPDATE services SET $setClause WHERE id = ?");
            $stmt->execute(array_merge(array_values($updateFields), [$id]));
            
            // Log the status change
            $this->auditLog->log('status_change', 'services', $id, 
                ['status' => $oldStatus], 
                ['status' => $newStatus, 'reason' => $reason]
            );
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error updating service status: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Suspend service
     */
    public function suspend($id, $reason = null) {
        return $this->updateStatus($id, 'suspending', $reason);
    }
    
    /**
     * Resume service
     */
    public function resume($id, $reason = null) {
        return $this->updateStatus($id, 'resuming', $reason);
    }
    
    /**
     * Cancel service
     */
    public function cancel($id, $reason = null) {
        return $this->updateStatus($id, 'terminating', $reason);
    }
    
    /**
     * Change service plan
     */
    public function changePlan($id, $newPlanId, $effectiveDate = null) {
        try {
            $service = $this->getById($id);
            if (!$service) {
                return false;
            }
            
            if ($service['status'] !== 'active') {
                throw new Exception("Cannot change plan for inactive service");
            }
            
            // Validate new plan
            $stmt = $this->pdo->prepare("SELECT id, name FROM plans WHERE id = ? AND is_active = 1");
            $stmt->execute([$newPlanId]);
            $newPlan = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$newPlan) {
                throw new Exception("New plan not found or inactive");
            }
            
            $this->pdo->beginTransaction();
            
            // Update service to plan_changing status
            $this->updateStatus($id, 'plan_changing', "Changing to plan: {$newPlan['name']}");
            
            // Create provisioning request for plan change
            $stmt = $this->pdo->prepare("
                INSERT INTO provisioning_requests (
                    request_id, service_id, customer_id, plan_id,
                    request_type, status, request_data, created_at
                ) VALUES (?, ?, ?, ?, 'plan_change', 'pending', ?, NOW())
            ");
            
            $requestId = 'SRV-' . date('Y') . '-' . str_pad($id, 6, '0', STR_PAD_LEFT);
            $provisioningData = [
                'old_plan_id' => $service['plan_id'],
                'new_plan_id' => $newPlanId,
                'effective_date' => $effectiveDate ?? date('Y-m-d')
            ];
            
            $stmt->execute([
                $requestId,
                $id,
                $service['customer_id'],
                $newPlanId,
                json_encode($provisioningData)
            ]);
            
            $this->auditLog->log('plan_change', 'services', $id, 
                ['plan_id' => $service['plan_id']], 
                ['plan_id' => $newPlanId, 'effective_date' => $effectiveDate]
            );
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error changing service plan: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Search services
     */
    public function search($query, $filters = []) {
        $sql = "
            SELECT s.*, 
                   c.first_name, c.last_name, c.email,
                   p.name as plan_name, p.plan_type,
                   JSON_EXTRACT(s.service_data, '$') as service_data_json
            FROM services s
            JOIN customers c ON s.customer_id = c.id
            JOIN plans p ON s.plan_id = p.id
            WHERE (c.first_name LIKE ? OR c.last_name LIKE ? OR c.email LIKE ? OR p.name LIKE ?)
        ";
        $params = ["%$query%", "%$query%", "%$query%", "%$query%"];
        
        if (!empty($filters['status'])) {
            $sql .= " AND s.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['plan_type'])) {
            $sql .= " AND p.plan_type = ?";
            $params[] = $filters['plan_type'];
        }
        
        if (!empty($filters['customer_id'])) {
            $sql .= " AND s.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        
        $sql .= " ORDER BY s.created_at DESC LIMIT 50";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($services as &$service) {
            $service['service_data'] = json_decode($service['service_data_json'], true) ?? [];
            $service['customer_name'] = $service['first_name'] . ' ' . $service['last_name'];
        }
        
        return $services;
    }
    
    /**
     * Get service statistics
     */
    public function getStatistics() {
        $stats = [];
        
        // Total services
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM services");
        $stats['total'] = $stmt->fetchColumn();
        
        // Services by status
        $stmt = $this->pdo->query("
            SELECT status, COUNT(*) as count 
            FROM services 
            GROUP BY status
        ");
        $stats['by_status'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // Services by plan type
        $stmt = $this->pdo->query("
            SELECT p.plan_type, COUNT(s.id) as count
            FROM services s
            JOIN plans p ON s.plan_id = p.id
            GROUP BY p.plan_type
        ");
        $stats['by_plan_type'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // New services this month
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM services 
            WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')
        ");
        $stats['new_this_month'] = $stmt->fetchColumn();
        
        // Services activated this month
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM services 
            WHERE activated_at >= DATE_FORMAT(NOW(), '%Y-%m-01')
        ");
        $stats['activated_this_month'] = $stmt->fetchColumn();
        
        return $stats;
    }
    
    /**
     * Get services needing attention
     */
    public function getServicesNeedingAttention() {
        $services = [];
        
        // Services pending activation for more than 7 days
        $stmt = $this->pdo->prepare("
            SELECT s.*, c.first_name, c.last_name, p.name as plan_name,
                   DATEDIFF(NOW(), s.created_at) as days_pending
            FROM services s
            JOIN customers c ON s.customer_id = c.id
            JOIN plans p ON s.plan_id = p.id
            WHERE s.status = 'pending' AND s.created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
            ORDER BY days_pending DESC
        ");
        $services['pending_too_long'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Services suspended for more than 30 days
        $stmt = $this->pdo->prepare("
            SELECT s.*, c.first_name, c.last_name, p.name as plan_name,
                   DATEDIFF(NOW(), s.suspended_at) as days_suspended
            FROM services s
            JOIN customers c ON s.customer_id = c.id
            JOIN plans p ON s.plan_id = p.id
            WHERE s.status = 'suspended' AND s.suspended_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
            ORDER BY days_suspended DESC
        ");
        $services['suspended_too_long'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Services in plan_changing status for more than 3 days
        $stmt = $this->pdo->prepare("
            SELECT s.*, c.first_name, c.last_name, p.name as plan_name,
                   DATEDIFF(NOW(), s.updated_at) as days_changing
            FROM services s
            JOIN customers c ON s.customer_id = c.id
            JOIN plans p ON s.plan_id = p.id
            WHERE s.status = 'plan_changing' AND s.updated_at < DATE_SUB(NOW(), INTERVAL 3 DAY)
            ORDER BY days_changing DESC
        ");
        $services['plan_change_stuck'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $services;
    }
    
    /**
     * Validate service data
     */
    public function validate($data, $isUpdate = false) {
        $errors = [];
        
        if (!$isUpdate) {
            if (empty($data['customer_id'])) {
                $errors['customer_id'] = 'Customer ID is required';
            }
            
            if (empty($data['plan_id'])) {
                $errors['plan_id'] = 'Plan ID is required';
            }
        }
        
        if (isset($data['customer_id']) && !is_numeric($data['customer_id'])) {
            $errors['customer_id'] = 'Customer ID must be numeric';
        }
        
        if (isset($data['plan_id']) && !is_numeric($data['plan_id'])) {
            $errors['plan_id'] = 'Plan ID must be numeric';
        }
        
        return $errors;
    }
}
?>
