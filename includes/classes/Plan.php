<?php
/**
 * Plan Management Class
 * Handles service plans CRUD operations and pricing
 */

require_once __DIR__ . '/AuditLog.php';

class Plan {
    private $pdo;
    private $auditLog;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
    }
    
    /**
     * Create a new service plan
     */
    public function create($data) {
        try {
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("
                INSERT INTO plans (
                    name, slug, description, plan_type, billing_cycle,
                    base_price, setup_fee, tax_inclusive, data_cap_gb,
                    speed_download_mbps, speed_upload_mbps, features,
                    is_active, sort_order
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $data['name'],
                $data['slug'] ?? $this->generateSlug($data['name']),
                $data['description'] ?? null,
                $data['plan_type'],
                $data['billing_cycle'] ?? 'monthly',
                $data['base_price'],
                $data['setup_fee'] ?? 0.00,
                $data['tax_inclusive'] ?? false,
                $data['data_cap_gb'] ?? null,
                $data['speed_download_mbps'] ?? null,
                $data['speed_upload_mbps'] ?? null,
                json_encode($data['features'] ?? []),
                $data['is_active'] ?? true,
                $data['sort_order'] ?? 0
            ]);
            
            $planId = $this->pdo->lastInsertId();
            
            $this->auditLog->log('create', 'plans', $planId, null, $data);
            $this->pdo->commit();
            
            return $planId;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error creating plan: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get plan by ID
     */
    public function getById($id) {
        $stmt = $this->pdo->prepare("
            SELECT *, 
                   JSON_EXTRACT(features, '$') as features_json
            FROM plans 
            WHERE id = ?
        ");
        $stmt->execute([$id]);
        $plan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($plan) {
            $plan['features'] = json_decode($plan['features_json'], true) ?? [];
        }
        
        return $plan;
    }
    
    /**
     * Get plan by slug
     */
    public function getBySlug($slug) {
        $stmt = $this->pdo->prepare("
            SELECT *, 
                   JSON_EXTRACT(features, '$') as features_json
            FROM plans 
            WHERE slug = ?
        ");
        $stmt->execute([$slug]);
        $plan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($plan) {
            $plan['features'] = json_decode($plan['features_json'], true) ?? [];
        }
        
        return $plan;
    }
    
    /**
     * Get all active plans
     */
    public function getAllActive($type = null) {
        $sql = "
            SELECT *, 
                   JSON_EXTRACT(features, '$') as features_json
            FROM plans 
            WHERE is_active = 1
        ";
        $params = [];
        
        if ($type) {
            $sql .= " AND plan_type = ?";
            $params[] = $type;
        }
        
        $sql .= " ORDER BY sort_order ASC, name ASC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($plans as &$plan) {
            $plan['features'] = json_decode($plan['features_json'], true) ?? [];
        }
        
        return $plans;
    }
    
    /**
     * Update plan
     */
    public function update($id, $data) {
        try {
            $oldPlan = $this->getById($id);
            if (!$oldPlan) {
                return false;
            }
            
            $this->pdo->beginTransaction();
            
            $fields = [];
            $values = [];
            
            $allowedFields = [
                'name', 'slug', 'description', 'plan_type', 'billing_cycle',
                'base_price', 'setup_fee', 'tax_inclusive', 'data_cap_gb',
                'speed_download_mbps', 'speed_upload_mbps', 'features',
                'is_active', 'sort_order'
            ];
            
            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    if ($field === 'features') {
                        $fields[] = "$field = ?";
                        $values[] = json_encode($data[$field]);
                    } else {
                        $fields[] = "$field = ?";
                        $values[] = $data[$field];
                    }
                }
            }
            
            if (!empty($fields)) {
                $sql = "UPDATE plans SET " . implode(', ', $fields) . " WHERE id = ?";
                $values[] = $id;
                
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($values);
                
                $this->auditLog->log('update', 'plans', $id, $oldPlan, $data);
            }
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error updating plan: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Delete plan (soft delete by deactivating)
     */
    public function delete($id) {
        try {
            $oldPlan = $this->getById($id);
            if (!$oldPlan) {
                return false;
            }
            
            // Check if plan is in use
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM services WHERE plan_id = ? AND status != 'cancelled'");
            $stmt->execute([$id]);
            $inUse = $stmt->fetchColumn();
            
            if ($inUse > 0) {
                throw new Exception("Cannot delete plan - it is currently in use by $inUse services");
            }
            
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("UPDATE plans SET is_active = 0 WHERE id = ?");
            $stmt->execute([$id]);
            
            $this->auditLog->log('delete', 'plans', $id, $oldPlan, ['is_active' => false]);
            $this->pdo->commit();
            
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error deleting plan: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Search plans
     */
    public function search($query, $filters = []) {
        $sql = "
            SELECT *, 
                   JSON_EXTRACT(features, '$') as features_json
            FROM plans 
            WHERE (name LIKE ? OR description LIKE ?)
        ";
        $params = ["%$query%", "%$query%"];
        
        if (!empty($filters['plan_type'])) {
            $sql .= " AND plan_type = ?";
            $params[] = $filters['plan_type'];
        }
        
        if (isset($filters['is_active'])) {
            $sql .= " AND is_active = ?";
            $params[] = $filters['is_active'];
        }
        
        $sql .= " ORDER BY sort_order ASC, name ASC LIMIT 50";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($plans as &$plan) {
            $plan['features'] = json_decode($plan['features_json'], true) ?? [];
        }
        
        return $plans;
    }
    
    /**
     * Get plan statistics
     */
    public function getStatistics() {
        $stats = [];
        
        // Total plans
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM plans");
        $stats['total'] = $stmt->fetchColumn();
        
        // Active plans
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM plans WHERE is_active = 1");
        $stats['active'] = $stmt->fetchColumn();
        
        // Plans by type
        $stmt = $this->pdo->query("
            SELECT plan_type, COUNT(*) as count 
            FROM plans 
            WHERE is_active = 1 
            GROUP BY plan_type
        ");
        $stats['by_type'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // Most popular plans (by active services)
        $stmt = $this->pdo->query("
            SELECT p.name, COUNT(s.id) as service_count
            FROM plans p
            LEFT JOIN services s ON p.id = s.plan_id AND s.status = 'active'
            WHERE p.is_active = 1
            GROUP BY p.id, p.name
            ORDER BY service_count DESC
            LIMIT 10
        ");
        $stats['popular'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $stats;
    }
    
    /**
     * Generate URL-friendly slug
     */
    private function generateSlug($name) {
        $slug = strtolower($name);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        
        // Ensure uniqueness
        $originalSlug = $slug;
        $counter = 1;
        
        while ($this->getBySlug($slug)) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }
        
        return $slug;
    }
    
    /**
     * Validate plan data
     */
    public function validate($data, $isUpdate = false) {
        $errors = [];
        
        if (!$isUpdate) {
            if (empty($data['name'])) {
                $errors['name'] = 'Plan name is required';
            }
        }
        
        if (isset($data['name']) && strlen($data['name']) > 255) {
            $errors['name'] = 'Plan name must be less than 255 characters';
        }
        
        if (isset($data['slug']) && !preg_match('/^[a-z0-9-]+$/', $data['slug'])) {
            $errors['slug'] = 'Slug can only contain lowercase letters, numbers, and hyphens';
        }
        
        if (isset($data['base_price']) && (!is_numeric($data['base_price']) || $data['base_price'] < 0)) {
            $errors['base_price'] = 'Base price must be a positive number';
        }
        
        if (isset($data['setup_fee']) && (!is_numeric($data['setup_fee']) || $data['setup_fee'] < 0)) {
            $errors['setup_fee'] = 'Setup fee must be a positive number';
        }
        
        if (isset($data['data_cap_gb']) && (!is_numeric($data['data_cap_gb']) || $data['data_cap_gb'] < 0)) {
            $errors['data_cap_gb'] = 'Data cap must be a positive number';
        }
        
        if (isset($data['speed_download_mbps']) && (!is_numeric($data['speed_download_mbps']) || $data['speed_download_mbps'] < 0)) {
            $errors['speed_download_mbps'] = 'Download speed must be a positive number';
        }
        
        if (isset($data['speed_upload_mbps']) && (!is_numeric($data['speed_upload_mbps']) || $data['speed_upload_mbps'] < 0)) {
            $errors['speed_upload_mbps'] = 'Upload speed must be a positive number';
        }
        
        $validTypes = ['fiber', 'fixed_wireless', 'reseller', 'voice', 'hosting', 'other'];
        if (isset($data['plan_type']) && !in_array($data['plan_type'], $validTypes)) {
            $errors['plan_type'] = 'Invalid plan type';
        }
        
        $validCycles = ['monthly', 'quarterly', 'annually', 'prepaid'];
        if (isset($data['billing_cycle']) && !in_array($data['billing_cycle'], $validCycles)) {
            $errors['billing_cycle'] = 'Invalid billing cycle';
        }
        
        return $errors;
    }
}
?>
