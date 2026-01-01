<?php
/**
 * Customer Management Class
 * Handles customer CRUD operations and related functionality
 */

require_once __DIR__ . '/AuditLog.php';

class Customer {
    private $pdo;
    private $auditLog;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
    }
    
    /**
     * Create new customer
     */
    public function create($data) {
        try {
            $this->pdo->beginTransaction();
            
            // Create user account
            $stmt = $this->pdo->prepare("
                INSERT INTO users (username, email, password_hash, first_name, last_name, phone, role, status)
                VALUES (?, ?, ?, ?, ?, ?, 'customer', 'active')
            ");
            $password_hash = password_hash($data['password'] ?? bin2hex(random_bytes(8)), HASH_ALGO);
            $stmt->execute([
                $data['username'],
                $data['email'],
                $password_hash,
                $data['first_name'],
                $data['last_name'],
                $data['phone'] ?? null
            ]);
            $user_id = $this->pdo->lastInsertId();
            
            // Create customer profile
            $customer_number = generate_customer_number();
            $stmt = $this->pdo->prepare("
                INSERT INTO customers (user_id, customer_number, company_name, customer_type, tax_id, notes)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $user_id,
                $customer_number,
                $data['company_name'] ?? null,
                $data['customer_type'] ?? 'residential',
                $data['tax_id'] ?? null,
                $data['notes'] ?? null
            ]);
            $customer_id = $this->pdo->lastInsertId();
            
            // Create addresses
            if (isset($data['service_address'])) {
                $this->createAddress($customer_id, 'service', $data['service_address'], true);
            }
            if (isset($data['billing_address'])) {
                $this->createAddress($customer_id, 'billing', $data['billing_address'], false);
            }
            
            $this->pdo->commit();
            
            // Log creation with proper audit
            $this->auditLog->logCrud(
                $_SESSION['user_id'] ?? 1, // fallback to admin if no session
                'create',
                'customer',
                $customer_id,
                null,
                [
                    'customer_number' => $customer_number,
                    'name' => $data['first_name'] . ' ' . $data['last_name'],
                    'email' => $data['email'],
                    'customer_type' => $data['customer_type'] ?? 'residential'
                ]
            );
            
            return ['success' => true, 'customer_id' => $customer_id, 'customer_number' => $customer_number];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Customer creation failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to create customer.'];
        }
    }
    
    /**
     * Get customer by ID
     */
    public function getById($id) {
        $stmt = $this->pdo->prepare("
            SELECT c.*, u.username, u.email, u.first_name, u.last_name, u.phone, u.status as user_status
            FROM customers c
            JOIN users u ON c.user_id = u.id
            WHERE c.id = ?
        ");
        $stmt->execute([$id]);
        $customer = $stmt->fetch();
        
        if ($customer) {
            $customer['addresses'] = $this->getAddresses($id);
            $customer['services'] = $this->getServices($id);
        }
        
        return $customer;
    }
    
    /**
     * Get customer by customer number
     */
    public function getByNumber($customer_number) {
        $stmt = $this->pdo->prepare("
            SELECT c.*, u.username, u.email, u.first_name, u.last_name, u.phone, u.status as user_status
            FROM customers c
            JOIN users u ON c.user_id = u.id
            WHERE c.customer_number = ?
        ");
        $stmt->execute([$customer_number]);
        $customer = $stmt->fetch();
        
        if ($customer) {
            $customer['addresses'] = $this->getAddresses($customer['id']);
            $customer['services'] = $this->getServices($customer['id']);
        }
        
        return $customer;
    }
    
    /**
     * Update customer
     */
    public function update($id, $data) {
        try {
            $this->pdo->beginTransaction();
            
            // Get old data for audit
            $old_customer = $this->getById($id);
            
            // Update user info
            $stmt = $this->pdo->prepare("
                UPDATE users 
                SET email = ?, first_name = ?, last_name = ?, phone = ?
                WHERE id = (SELECT user_id FROM customers WHERE id = ?)
            ");
            $stmt->execute([
                $data['email'],
                $data['first_name'],
                $data['last_name'],
                $data['phone'] ?? null,
                $id
            ]);
            
            // Update customer profile
            $stmt = $this->pdo->prepare("
                UPDATE customers 
                SET company_name = ?, customer_type = ?, tax_id = ?, notes = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $data['company_name'] ?? null,
                $data['customer_type'] ?? 'residential',
                $data['tax_id'] ?? null,
                $data['notes'] ?? null,
                $id
            ]);
            
            // Update addresses if provided
            if (isset($data['service_address'])) {
                $this->updateAddress($id, 'service', $data['service_address']);
            }
            if (isset($data['billing_address'])) {
                $this->updateAddress($id, 'billing', $data['billing_address']);
            }
            
            $this->pdo->commit();
            
            // Get new data for audit
            $new_customer = $this->getById($id);
            
            // Log update with proper audit
            $this->auditLog->logCrud(
                $_SESSION['user_id'] ?? 1,
                'update',
                'customer',
                $id,
                $old_customer,
                $new_customer
            );
            
            return ['success' => true];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Customer update failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update customer.'];
        }
    }
    
    /**
     * Delete customer
     */
    public function delete($id) {
        try {
            $this->pdo->beginTransaction();
            
            // Get customer info for audit
            $customer = $this->getById($id);
            
            // Delete customer (cascade will handle related records)
            $stmt = $this->pdo->prepare("DELETE FROM customers WHERE id = ?");
            $stmt->execute([$id]);
            
            $this->pdo->commit();
            
            // Log deletion
            $this->logActivity('delete', 'customers', $id, [
                'customer_number' => $customer['customer_number'],
                'name' => $customer['first_name'] . ' ' . $customer['last_name']
            ]);
            
            return ['success' => true];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Customer deletion failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to delete customer.'];
        }
    }
    
    /**
     * Search customers
     */
    public function search($query, $page = 1, $limit = 25) {
        $offset = ($page - 1) * $limit;
        $search_term = '%' . $query . '%';
        
        $stmt = $this->pdo->prepare("
            SELECT c.*, u.email, u.first_name, u.last_name, u.phone
            FROM customers c
            JOIN users u ON c.user_id = u.id
            WHERE (c.customer_number LIKE ? OR 
                   u.first_name LIKE ? OR 
                   u.last_name LIKE ? OR 
                   u.email LIKE ? OR 
                   u.phone LIKE ? OR
                   c.company_name LIKE ?)
            ORDER BY c.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([
            $search_term, $search_term, $search_term, $search_term, 
            $search_term, $search_term, $limit, $offset
        ]);
        
        return $stmt->fetchAll();
    }
    
    /**
     * Get all customers with pagination
     */
    public function getAll($page = 1, $limit = 25, $filters = []) {
        $offset = ($page - 1) * $limit;
        $where = ['1=1'];
        $params = [];
        
        if (!empty($filters['customer_type'])) {
            $where[] = "c.customer_type = ?";
            $params[] = $filters['customer_type'];
        }
        
        if (!empty($filters['status'])) {
            $where[] = "u.status = ?";
            $params[] = $filters['status'];
        }
        
        $sql = "
            SELECT c.*, u.email, u.first_name, u.last_name, u.phone, u.status as user_status
            FROM customers c
            JOIN users u ON c.user_id = u.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY c.created_at DESC
            LIMIT ? OFFSET ?
        ";
        
        $params[] = $limit;
        $params[] = $offset;
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll();
    }
    
    /**
     * Get customer count
     */
    public function getCount($filters = []) {
        $where = ['1=1'];
        $params = [];
        
        if (!empty($filters['customer_type'])) {
            $where[] = "c.customer_type = ?";
            $params[] = $filters['customer_type'];
        }
        
        if (!empty($filters['status'])) {
            $where[] = "u.status = ?";
            $params[] = $filters['status'];
        }
        
        $sql = "
            SELECT COUNT(*) as count
            FROM customers c
            JOIN users u ON c.user_id = u.id
            WHERE " . implode(' AND ', $where)
        ;
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetch()['count'];
    }
    
    /**
     * Create address for customer
     */
    private function createAddress($customer_id, $type, $address_data, $is_primary = false) {
        $stmt = $this->pdo->prepare("
            INSERT INTO addresses (customer_id, address_type, street_address, city, state, postal_code, country, is_primary)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $customer_id,
            $type,
            $address_data['street_address'],
            $address_data['city'],
            $address_data['state'],
            $address_data['postal_code'],
            $address_data['country'] ?? 'United States',
            $is_primary
        ]);
    }
    
    /**
     * Update customer address
     */
    private function updateAddress($customer_id, $type, $address_data) {
        $stmt = $this->pdo->prepare("
            UPDATE addresses 
            SET street_address = ?, city = ?, state = ?, postal_code = ?, country = ?
            WHERE customer_id = ? AND address_type = ?
        ");
        $stmt->execute([
            $address_data['street_address'],
            $address_data['city'],
            $address_data['state'],
            $address_data['postal_code'],
            $address_data['country'] ?? 'United States',
            $customer_id,
            $type
        ]);
    }
    
    /**
     * Get customer addresses
     */
    private function getAddresses($customer_id) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM addresses 
            WHERE customer_id = ? 
            ORDER BY is_primary DESC, address_type
        ");
        $stmt->execute([$customer_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get customer services
     */
    private function getServices($customer_id) {
        $stmt = $this->pdo->prepare("
            SELECT s.*, sp.name as plan_name, sp.service_type
            FROM services s
            JOIN service_plans sp ON s.service_plan_id = sp.id
            WHERE s.customer_id = ?
            ORDER BY s.created_at DESC
        ");
        $stmt->execute([$customer_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get customer activity timeline
     */
    public function getActivityTimeline($customer_id, $limit = 50) {
        $stmt = $this->pdo->prepare("
            (SELECT 'service' as type, s.service_number as reference, s.status as details, 
                    s.created_at as timestamp, 'Service' as category
             FROM services s WHERE s.customer_id = ?)
            UNION ALL
            (SELECT 'invoice' as type, i.invoice_number as reference, i.status as details,
                    i.created_at as timestamp, 'Billing' as category
             FROM invoices i WHERE i.customer_id = ?)
            UNION ALL
            (SELECT 'payment' as type, p.transaction_id as reference, p.status as details,
                    p.created_at as timestamp, 'Payment' as category
             FROM payments p WHERE p.customer_id = ?)
            UNION ALL
            (SELECT 'ticket' as type, t.ticket_number as reference, t.status as details,
                    t.created_at as timestamp, 'Support' as category
             FROM support_tickets t WHERE t.customer_id = ?)
            ORDER BY timestamp DESC
            LIMIT ?
        ");
        $stmt->execute([$customer_id, $customer_id, $customer_id, $customer_id, $limit]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get customer statistics
     */
    public function getStatistics($customer_id) {
        $stats = [];
        
        // Service stats
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as total_services,
                   SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_services,
                   SUM(monthly_rate) as monthly_revenue
            FROM services 
            WHERE customer_id = ? AND status != 'cancelled'
        ");
        $stmt->execute([$customer_id]);
        $stats['services'] = $stmt->fetch();
        
        // Billing stats
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as total_invoices,
                   SUM(total_amount) as total_billed,
                   SUM(paid_amount) as total_paid,
                   SUM(total_amount - paid_amount) as outstanding_balance
            FROM invoices 
            WHERE customer_id = ? AND status != 'cancelled'
        ");
        $stmt->execute([$customer_id]);
        $stats['billing'] = $stmt->fetch();
        
        // Support stats
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as total_tickets,
                   SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_tickets
            FROM support_tickets 
            WHERE customer_id = ?
        ");
        $stmt->execute([$customer_id]);
        $stats['support'] = $stmt->fetch();
        
        return $stats;
    }
    
    /**
     * Search customers by name, email, customer number, or phone
     */
    public function search($query, $page = 1, $limit = 25) {
        $offset = ($page - 1) * $limit;
        
        $stmt = $this->pdo->prepare("
            SELECT c.*, u.username, u.email, u.first_name, u.last_name, u.phone, u.status as user_status
            FROM customers c
            JOIN users u ON c.user_id = u.id
            WHERE c.customer_number LIKE ? 
               OR u.first_name LIKE ? 
               OR u.last_name LIKE ? 
               OR u.email LIKE ? 
               OR u.phone LIKE ?
               OR c.company_name LIKE ?
            ORDER BY c.created_at DESC
            LIMIT ? OFFSET ?
        ");
        
        $searchTerm = "%$query%";
        $stmt->execute([$searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $limit, $offset]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get all customers with pagination and filters
     */
    public function getAll($page = 1, $limit = 25, $filters = []) {
        $offset = ($page - 1) * $limit;
        
        $sql = "
            SELECT c.*, u.username, u.email, u.first_name, u.last_name, u.phone, u.status as user_status
            FROM customers c
            JOIN users u ON c.user_id = u.id
            WHERE 1=1
        ";
        $params = [];
        
        if (!empty($filters['customer_type'])) {
            $sql .= " AND c.customer_type = ?";
            $params[] = $filters['customer_type'];
        }
        
        if (!empty($filters['status'])) {
            $sql .= " AND u.status = ?";
            $params[] = $filters['status'];
        }
        
        $sql .= " ORDER BY c.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    /**
     * Get customer count with filters
     */
    public function getCount($filters = []) {
        $sql = "SELECT COUNT(*) as count FROM customers c JOIN users u ON c.user_id = u.id WHERE 1=1";
        $params = [];
        
        if (!empty($filters['customer_type'])) {
            $sql .= " AND c.customer_type = ?";
            $params[] = $filters['customer_type'];
        }
        
        if (!empty($filters['status'])) {
            $sql .= " AND u.status = ?";
            $params[] = $filters['status'];
        }
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch();
        return $result['count'];
    }
    
    /**
     * Get activity timeline for a customer using audit log
     */
    public function getActivityTimeline($customer_id, $limit = 50) {
        return $this->auditLog->getResourceHistory('customer', $customer_id, $limit);
    }
    
    /**
     * Delete customer (soft delete by setting status to disabled)
     */
    public function delete($id) {
        try {
            $this->pdo->beginTransaction();
            
            // Get old data for audit
            $old_customer = $this->getById($id);
            
            // Soft delete by disabling user account
            $stmt = $this->pdo->prepare("
                UPDATE users 
                SET status = 'disabled' 
                WHERE id = (SELECT user_id FROM customers WHERE id = ?)
            ");
            $stmt->execute([$id]);
            
            $this->pdo->commit();
            
            // Log deletion
            $this->auditLog->logCrud(
                $_SESSION['user_id'] ?? 1,
                'delete',
                'customer',
                $id,
                $old_customer,
                ['status' => 'disabled']
            );
            
            return ['success' => true, 'message' => 'Customer disabled successfully'];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Customer deletion failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to disable customer.'];
        }
    }
    
    /**
     * Log activity for audit trail
     */
    private function logActivity($action, $table, $record_id, $details = []) {
        $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
        
        $stmt = $this->pdo->prepare("
            INSERT INTO audit_log (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $user_id,
            $action,
            $table,
            $record_id,
            isset($details['old_data']) ? json_encode($details['old_data']) : null,
            isset($details['new_data']) ? json_encode($details['new_data']) : json_encode($details),
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }
}

?>
