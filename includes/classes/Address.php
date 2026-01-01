<?php
/**
 * Address Management Class
 * Handles customer service and billing addresses
 */

require_once __DIR__ . '/AuditLog.php';

class Address {
    private $pdo;
    private $auditLog;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
    }
    
    /**
     * Add a new address
     */
    public function add($data) {
        try {
            $this->pdo->beginTransaction();
            
            // Validate customer exists
            $stmt = $this->pdo->prepare("SELECT id FROM customers WHERE id = ?");
            $stmt->execute([$data['customer_id']]);
            if (!$stmt->fetch()) {
                throw new Exception("Customer not found");
            }
            
            // If this is set as primary, unset other primary addresses of same type
            if (!empty($data['is_primary']) && $data['is_primary']) {
                $stmt = $this->pdo->prepare("
                    UPDATE addresses 
                    SET is_primary = FALSE 
                    WHERE customer_id = ? AND address_type = ?
                ");
                $stmt->execute([$data['customer_id'], $data['address_type']]);
            }
            
            $stmt = $this->pdo->prepare("
                INSERT INTO addresses (
                    customer_id, address_type, street_address, city, state,
                    postal_code, country, latitude, longitude, is_primary
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $data['customer_id'],
                $data['address_type'],
                $data['street_address'],
                $data['city'],
                $data['state'],
                $data['postal_code'],
                $data['country'] ?? 'US',
                $data['latitude'] ?? null,
                $data['longitude'] ?? null,
                $data['is_primary'] ?? false
            ]);
            
            $addressId = $this->pdo->lastInsertId();
            
            $this->auditLog->log('create', 'addresses', $addressId, null, $data);
            $this->pdo->commit();
            
            return $addressId;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error adding address: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get address by ID
     */
    public function getById($id) {
        $stmt = $this->pdo->prepare("
            SELECT a.*, 
                   c.first_name, c.last_name, c.email
            FROM addresses a
            JOIN customers c ON a.customer_id = c.id
            WHERE a.id = ?
        ");
        $stmt->execute([$id]);
        $address = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($address) {
            $address['customer_name'] = $address['first_name'] . ' ' . $address['last_name'];
            $address['full_address'] = $this->formatFullAddress($address);
        }
        
        return $address;
    }
    
    /**
     * Get all addresses for a customer
     */
    public function getByCustomerId($customerId, $type = null) {
        $sql = "
            SELECT a.*,
                   c.first_name, c.last_name
            FROM addresses a
            JOIN customers c ON a.customer_id = c.id
            WHERE a.customer_id = ?
        ";
        $params = [$customerId];
        
        if ($type) {
            $sql .= " AND a.address_type = ?";
            $params[] = $type;
        }
        
        $sql .= " ORDER BY a.is_primary DESC, a.created_at DESC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($addresses as &$address) {
            $address['customer_name'] = $address['first_name'] . ' ' . $address['last_name'];
            $address['full_address'] = $this->formatFullAddress($address);
        }
        
        return $addresses;
    }
    
    /**
     * Get primary address for a customer
     */
    public function getPrimaryAddress($customerId, $type = null) {
        $sql = "
            SELECT a.*,
                   c.first_name, c.last_name
            FROM addresses a
            JOIN customers c ON a.customer_id = c.id
            WHERE a.customer_id = ? AND a.is_primary = TRUE
        ";
        $params = [$customerId];
        
        if ($type) {
            $sql .= " AND a.address_type = ?";
            $params[] = $type;
        }
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $address = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($address) {
            $address['customer_name'] = $address['first_name'] . ' ' . $address['last_name'];
            $address['full_address'] = $this->formatFullAddress($address);
        }
        
        return $address;
    }
    
    /**
     * Update address
     */
    public function update($id, $data) {
        try {
            $oldAddress = $this->getById($id);
            if (!$oldAddress) {
                return false;
            }
            
            $this->pdo->beginTransaction();
            
            // If setting as primary, unset other primary addresses of same type
            if (!empty($data['is_primary']) && $data['is_primary'] && !$oldAddress['is_primary']) {
                $stmt = $this->pdo->prepare("
                    UPDATE addresses 
                    SET is_primary = FALSE 
                    WHERE customer_id = ? AND address_type = ? AND id != ?
                ");
                $stmt->execute([$oldAddress['customer_id'], $oldAddress['address_type'], $id]);
            }
            
            $fields = [];
            $values = [];
            
            $allowedFields = [
                'address_type', 'street_address', 'city', 'state', 'postal_code',
                'country', 'latitude', 'longitude', 'is_primary'
            ];
            
            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $fields[] = "$field = ?";
                    $values[] = $data[$field];
                }
            }
            
            if (!empty($fields)) {
                $sql = "UPDATE addresses SET " . implode(', ', $fields) . ", updated_at = NOW() WHERE id = ?";
                $values[] = $id;
                
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($values);
                
                $this->auditLog->log('update', 'addresses', $id, $oldAddress, $data);
            }
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error updating address: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Delete address
     */
    public function delete($id) {
        try {
            $address = $this->getById($id);
            if (!$address) {
                return false;
            }
            
            // Check if address is being used by active services
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM services s
                JOIN customers c ON s.customer_id = c.id
                WHERE c.id = ? AND s.status = 'active'
                AND JSON_EXTRACT(s.service_data, '$.installation_address') = ?
            ");
            $stmt->execute([$address['customer_id'], $id]);
            $inUse = $stmt->fetchColumn();
            
            if ($inUse > 0) {
                throw new Exception("Cannot delete address - it is being used by active services");
            }
            
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("DELETE FROM addresses WHERE id = ?");
            $stmt->execute([$id]);
            
            $this->auditLog->log('delete', 'addresses', $id, $address, null);
            $this->pdo->commit();
            
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error deleting address: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Set address as primary
     */
    public function setAsPrimary($id) {
        try {
            $address = $this->getById($id);
            if (!$address) {
                return false;
            }
            
            $this->pdo->beginTransaction();
            
            // Unset other primary addresses of same type
            $stmt = $this->pdo->prepare("
                UPDATE addresses 
                SET is_primary = FALSE 
                WHERE customer_id = ? AND address_type = ? AND id != ?
            ");
            $stmt->execute([$address['customer_id'], $address['address_type'], $id]);
            
            // Set this address as primary
            $stmt = $this->pdo->prepare("
                UPDATE addresses 
                SET is_primary = TRUE 
                WHERE id = ?
            ");
            $stmt->execute([$id]);
            
            $this->auditLog->log('set_primary', 'addresses', $id, 
                ['is_primary' => false],
                ['is_primary' => true]
            );
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error setting address as primary: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Search addresses
     */
    public function search($query, $filters = []) {
        $sql = "
            SELECT a.*,
                   c.first_name, c.last_name, c.email
            FROM addresses a
            JOIN customers c ON a.customer_id = c.id
            WHERE (a.street_address LIKE ? OR a.city LIKE ? OR a.state LIKE ? OR 
                   a.postal_code LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ?)
        ";
        $params = ["%$query%", "%$query%", "%$query%", "%$query%", "%$query%", "%$query%"];
        
        if (!empty($filters['address_type'])) {
            $sql .= " AND a.address_type = ?";
            $params[] = $filters['address_type'];
        }
        
        if (!empty($filters['customer_id'])) {
            $sql .= " AND a.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        
        if (!empty($filters['state'])) {
            $sql .= " AND a.state = ?";
            $params[] = $filters['state'];
        }
        
        $sql .= " ORDER BY a.is_primary DESC, a.created_at DESC LIMIT 50";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($addresses as &$address) {
            $address['customer_name'] = $address['first_name'] . ' ' . $address['last_name'];
            $address['full_address'] = $this->formatFullAddress($address);
        }
        
        return $addresses;
    }
    
    /**
     * Get addresses by geographic area
     */
    public function getByArea($city, $state = null, $postalCode = null) {
        $sql = "
            SELECT a.*,
                   c.first_name, c.last_name,
                   COUNT(DISTINCT s.id) as active_services
            FROM addresses a
            JOIN customers c ON a.customer_id = c.id
            LEFT JOIN services s ON c.id = s.customer_id AND s.status = 'active'
            WHERE a.city = ?
        ";
        $params = [$city];
        
        if ($state) {
            $sql .= " AND a.state = ?";
            $params[] = $state;
        }
        
        if ($postalCode) {
            $sql .= " AND a.postal_code = ?";
            $params[] = $postalCode;
        }
        
        $sql .= " GROUP BY a.id ORDER BY a.street_address";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($addresses as &$address) {
            $address['customer_name'] = $address['first_name'] . ' ' . $address['last_name'];
            $address['full_address'] = $this->formatFullAddress($address);
        }
        
        return $addresses;
    }
    
    /**
     * Get address statistics
     */
    public function getStatistics() {
        $stats = [];
        
        // Total addresses
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM addresses");
        $stats['total'] = $stmt->fetchColumn();
        
        // Addresses by type
        $stmt = $this->pdo->query("
            SELECT address_type, COUNT(*) as count 
            FROM addresses 
            GROUP BY address_type
        ");
        $stats['by_type'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // Primary addresses
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM addresses WHERE is_primary = TRUE");
        $stats['primary'] = $stmt->fetchColumn();
        
        // Unique cities
        $stmt = $this->pdo->query("SELECT COUNT(DISTINCT city) FROM addresses");
        $stats['unique_cities'] = $stmt->fetchColumn();
        
        // Unique states
        $stmt = $this->pdo->query("SELECT COUNT(DISTINCT state) FROM addresses");
        $stats['unique_states'] = $stmt->fetchColumn();
        
        // Top cities by customer count
        $stmt = $this->pdo->query("
            SELECT city, state, COUNT(DISTINCT customer_id) as customer_count
            FROM addresses
            GROUP BY city, state
            HAVING customer_count > 1
            ORDER BY customer_count DESC
            LIMIT 10
        ");
        $stats['top_cities'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $stats;
    }
    
    /**
     * Format full address string
     */
    private function formatFullAddress($address) {
        $parts = [
            $address['street_address'],
            $address['city'] . ', ' . $address['state'] . ' ' . $address['postal_code'],
            $address['country']
        ];
        
        return implode("\n", array_filter($parts));
    }
    
    /**
     * Validate address data
     */
    public function validate($data, $isUpdate = false) {
        $errors = [];
        
        if (!$isUpdate) {
            if (empty($data['customer_id'])) {
                $errors['customer_id'] = 'Customer ID is required';
            }
            
            if (empty($data['address_type'])) {
                $errors['address_type'] = 'Address type is required';
            }
        }
        
        $requiredFields = ['street_address', 'city', 'state', 'postal_code'];
        foreach ($requiredFields as $field) {
            if (isset($data[$field]) && empty($data[$field])) {
                $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
            }
        }
        
        $validTypes = ['service', 'billing', 'both'];
        if (isset($data['address_type']) && !in_array($data['address_type'], $validTypes)) {
            $errors['address_type'] = 'Invalid address type';
        }
        
        if (isset($data['postal_code']) && !preg_match('/^\d{5}(-\d{4})?$/', $data['postal_code'])) {
            $errors['postal_code'] = 'Invalid US postal code format';
        }
        
        if (isset($data['latitude']) && (!is_numeric($data['latitude']) || $data['latitude'] < -90 || $data['latitude'] > 90)) {
            $errors['latitude'] = 'Latitude must be between -90 and 90';
        }
        
        if (isset($data['longitude']) && (!is_numeric($data['longitude']) || $data['longitude'] < -180 || $data['longitude'] > 180)) {
            $errors['longitude'] = 'Longitude must be between -180 and 180';
        }
        
        return $errors;
    }
}
?>
