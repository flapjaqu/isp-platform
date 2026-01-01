<?php
/**
 * Device Management Class
 * Handles ONTs, CPEs, and other network devices
 */

require_once __DIR__ . '/AuditLog.php';

class Device {
    private $pdo;
    private $auditLog;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
    }
    
    /**
     * Add a new device
     */
    public function add($data) {
        try {
            $this->pdo->beginTransaction();
            
            // Check if serial number already exists
            if (!empty($data['serial_number'])) {
                $stmt = $this->pdo->prepare("SELECT id FROM devices WHERE serial_number = ?");
                $stmt->execute([$data['serial_number']]);
                if ($stmt->fetch()) {
                    throw new Exception("Device with this serial number already exists");
                }
            }
            
            // Check if MAC address already exists
            if (!empty($data['mac_address'])) {
                $stmt = $this->pdo->prepare("SELECT id FROM devices WHERE mac_address = ?");
                $stmt->execute([$data['mac_address']]);
                if ($stmt->fetch()) {
                    throw new Exception("Device with this MAC address already exists");
                }
            }
            
            $stmt = $this->pdo->prepare("
                INSERT INTO devices (
                    serial_number, mac_address, device_type, model, manufacturer,
                    firmware_version, status, location, notes, purchased_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $data['serial_number'] ?? null,
                $data['mac_address'] ?? null,
                $data['device_type'],
                $data['model'] ?? null,
                $data['manufacturer'] ?? null,
                $data['firmware_version'] ?? null,
                $data['status'] ?? 'unassigned',
                $data['location'] ?? null,
                $data['notes'] ?? null,
                $data['purchased_at'] ?? null
            ]);
            
            $deviceId = $this->pdo->lastInsertId();
            
            $this->auditLog->log('create', 'devices', $deviceId, null, $data);
            $this->pdo->commit();
            
            return $deviceId;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error adding device: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get device by ID
     */
    public function getById($id) {
        $stmt = $this->pdo->prepare("
            SELECT d.*,
                   c.first_name, c.last_name, c.email,
                   s.id as service_id, s.status as service_status,
                   o.name as olt_name, o.ip_address as olt_ip
            FROM devices d
            LEFT JOIN customers c ON d.customer_id = c.id
            LEFT JOIN services s ON d.service_id = s.id
            LEFT JOIN olt_devices o ON d.olt_id = o.id
            WHERE d.id = ?
        ");
        $stmt->execute([$id]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($device) {
            $device['customer_name'] = $device['first_name'] && $device['last_name'] 
                ? $device['first_name'] . ' ' . $device['last_name'] 
                : null;
        }
        
        return $device;
    }
    
    /**
     * Get device by serial number
     */
    public function getBySerial($serialNumber) {
        $stmt = $this->pdo->prepare("
            SELECT d.*,
                   c.first_name, c.last_name, c.email,
                   s.id as service_id, s.status as service_status
            FROM devices d
            LEFT JOIN customers c ON d.customer_id = c.id
            LEFT JOIN services s ON d.service_id = s.id
            WHERE d.serial_number = ?
        ");
        $stmt->execute([$serialNumber]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($device) {
            $device['customer_name'] = $device['first_name'] && $device['last_name'] 
                ? $device['first_name'] . ' ' . $device['last_name'] 
                : null;
        }
        
        return $device;
    }
    
    /**
     * Get device by MAC address
     */
    public function getByMac($macAddress) {
        $stmt = $this->pdo->prepare("
            SELECT d.*,
                   c.first_name, c.last_name, c.email,
                   s.id as service_id, s.status as service_status
            FROM devices d
            LEFT JOIN customers c ON d.customer_id = c.id
            LEFT JOIN services s ON d.service_id = s.id
            WHERE d.mac_address = ?
        ");
        $stmt->execute([$macAddress]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($device) {
            $device['customer_name'] = $device['first_name'] && $device['last_name'] 
                ? $device['first_name'] . ' ' . $device['last_name'] 
                : null;
        }
        
        return $device;
    }
    
    /**
     * Get all devices with optional filters
     */
    public function getAll($filters = []) {
        $sql = "
            SELECT d.*,
                   c.first_name, c.last_name,
                   s.id as service_id, s.status as service_status
            FROM devices d
            LEFT JOIN customers c ON d.customer_id = c.id
            LEFT JOIN services s ON d.service_id = s.id
            WHERE 1=1
        ";
        $params = [];
        
        if (!empty($filters['device_type'])) {
            $sql .= " AND d.device_type = ?";
            $params[] = $filters['device_type'];
        }
        
        if (!empty($filters['status'])) {
            $sql .= " AND d.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['customer_id'])) {
            $sql .= " AND d.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        
        if (!empty($filters['manufacturer'])) {
            $sql .= " AND d.manufacturer = ?";
            $params[] = $filters['manufacturer'];
        }
        
        $sql .= " ORDER BY d.created_at DESC";
        
        if (!empty($filters['limit'])) {
            $sql .= " LIMIT ?";
            $params[] = $filters['limit'];
        }
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($devices as &$device) {
            $device['customer_name'] = $device['first_name'] && $device['last_name'] 
                ? $device['first_name'] . ' ' . $device['last_name'] 
                : null;
        }
        
        return $devices;
    }
    
    /**
     * Update device
     */
    public function update($id, $data) {
        try {
            $oldDevice = $this->getById($id);
            if (!$oldDevice) {
                return false;
            }
            
            $this->pdo->beginTransaction();
            
            $fields = [];
            $values = [];
            
            $allowedFields = [
                'mac_address', 'device_type', 'model', 'manufacturer',
                'firmware_version', 'status', 'location', 'notes', 'purchased_at'
            ];
            
            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $fields[] = "$field = ?";
                    $values[] = $data[$field];
                }
            }
            
            if (!empty($fields)) {
                $sql = "UPDATE devices SET " . implode(', ', $fields) . ", updated_at = NOW() WHERE id = ?";
                $values[] = $id;
                
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($values);
                
                $this->auditLog->log('update', 'devices', $id, $oldDevice, $data);
            }
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error updating device: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Assign device to customer
     */
    public function assignToCustomer($deviceId, $customerId, $serviceId = null) {
        try {
            $device = $this->getById($deviceId);
            if (!$device) {
                throw new Exception("Device not found");
            }
            
            if ($device['status'] !== 'unassigned') {
                throw new Exception("Device is already assigned");
            }
            
            // Validate customer exists
            $stmt = $this->pdo->prepare("SELECT id FROM customers WHERE id = ?");
            $stmt->execute([$customerId]);
            if (!$stmt->fetch()) {
                throw new Exception("Customer not found");
            }
            
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("
                UPDATE devices 
                SET customer_id = ?, service_id = ?, status = 'assigned', assigned_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$customerId, $serviceId, $deviceId]);
            
            $this->auditLog->log('assign', 'devices', $deviceId, 
                ['customer_id' => null, 'status' => 'unassigned'],
                ['customer_id' => $customerId, 'service_id' => $serviceId, 'status' => 'assigned']
            );
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error assigning device: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Unassign device from customer
     */
    public function unassignFromCustomer($deviceId) {
        try {
            $device = $this->getById($deviceId);
            if (!$device) {
                throw new Exception("Device not found");
            }
            
            if ($device['status'] === 'active') {
                throw new Exception("Cannot unassign active device");
            }
            
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("
                UPDATE devices 
                SET customer_id = NULL, service_id = NULL, status = 'unassigned', 
                    assigned_at = NULL, activated_at = NULL
                WHERE id = ?
            ");
            $stmt->execute([$deviceId]);
            
            $this->auditLog->log('unassign', 'devices', $deviceId, 
                ['customer_id' => $device['customer_id'], 'status' => $device['status']],
                ['customer_id' => null, 'status' => 'unassigned']
            );
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error unassigning device: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Activate device
     */
    public function activate($deviceId, $oltId = null, $oltPort = null) {
        try {
            $device = $this->getById($deviceId);
            if (!$device) {
                throw new Exception("Device not found");
            }
            
            if ($device['status'] !== 'assigned') {
                throw new Exception("Device must be assigned before activation");
            }
            
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("
                UPDATE devices 
                SET status = 'active', olt_id = ?, olt_port = ?, activated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$oltId, $oltPort, $deviceId]);
            
            $this->auditLog->log('activate', 'devices', $deviceId, 
                ['status' => 'assigned'],
                ['status' => 'active', 'olt_id' => $oltId, 'olt_port' => $oltPort]
            );
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error activating device: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Deactivate device
     */
    public function deactivate($deviceId) {
        try {
            $device = $this->getById($deviceId);
            if (!$device) {
                throw new Exception("Device not found");
            }
            
            if ($device['status'] !== 'active') {
                throw new Exception("Device is not active");
            }
            
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("
                UPDATE devices 
                SET status = 'assigned', olt_id = NULL, olt_port = NULL
                WHERE id = ?
            ");
            $stmt->execute([$deviceId]);
            
            $this->auditLog->log('deactivate', 'devices', $deviceId, 
                ['status' => 'active'],
                ['status' => 'assigned']
            );
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error deactivating device: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Mark device as failed
     */
    public function markFailed($deviceId, $reason = null) {
        try {
            $device = $this->getById($deviceId);
            if (!$device) {
                throw new Exception("Device not found");
            }
            
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("
                UPDATE devices 
                SET status = 'failed', notes = CONCAT(IFNULL(notes, ''), '\nFailed: ', ?)
                WHERE id = ?
            ");
            $stmt->execute([$reason ?? 'Unknown failure', $deviceId]);
            
            $this->auditLog->log('mark_failed', 'devices', $deviceId, 
                ['status' => $device['status']],
                ['status' => 'failed', 'failure_reason' => $reason]
            );
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error marking device as failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Retire device
     */
    public function retire($deviceId) {
        try {
            $device = $this->getById($deviceId);
            if (!$device) {
                throw new Exception("Device not found");
            }
            
            if ($device['status'] === 'active') {
                throw new Exception("Cannot retire active device");
            }
            
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("
                UPDATE devices 
                SET status = 'retired', customer_id = NULL, service_id = NULL
                WHERE id = ?
            ");
            $stmt->execute([$deviceId]);
            
            $this->auditLog->log('retire', 'devices', $deviceId, 
                ['status' => $device['status']],
                ['status' => 'retired']
            );
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error retiring device: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Search devices
     */
    public function search($query, $filters = []) {
        $sql = "
            SELECT d.*,
                   c.first_name, c.last_name,
                   s.id as service_id, s.status as service_status
            FROM devices d
            LEFT JOIN customers c ON d.customer_id = c.id
            LEFT JOIN services s ON d.service_id = s.id
            WHERE (d.serial_number LIKE ? OR d.mac_address LIKE ? OR d.model LIKE ? OR 
                   d.manufacturer LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ?)
        ";
        $params = ["%$query%", "%$query%", "%$query%", "%$query%", "%$query%", "%$query%"];
        
        if (!empty($filters['device_type'])) {
            $sql .= " AND d.device_type = ?";
            $params[] = $filters['device_type'];
        }
        
        if (!empty($filters['status'])) {
            $sql .= " AND d.status = ?";
            $params[] = $filters['status'];
        }
        
        $sql .= " ORDER BY d.created_at DESC LIMIT 50";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($devices as &$device) {
            $device['customer_name'] = $device['first_name'] && $device['last_name'] 
                ? $device['first_name'] . ' ' . $device['last_name'] 
                : null;
        }
        
        return $devices;
    }
    
    /**
     * Get device statistics
     */
    public function getStatistics() {
        $stats = [];
        
        // Total devices
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM devices");
        $stats['total'] = $stmt->fetchColumn();
        
        // Devices by type
        $stmt = $this->pdo->query("
            SELECT device_type, COUNT(*) as count 
            FROM devices 
            GROUP BY device_type
        ");
        $stats['by_type'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // Devices by status
        $stmt = $this->pdo->query("
            SELECT status, COUNT(*) as count 
            FROM devices 
            GROUP BY status
        ");
        $stats['by_status'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // Devices by manufacturer
        $stmt = $this->pdo->query("
            SELECT manufacturer, COUNT(*) as count 
            FROM devices 
            WHERE manufacturer IS NOT NULL
            GROUP BY manufacturer
        ");
        $stats['by_manufacturer'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // Unassigned devices
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'unassigned'");
        $stats['unassigned'] = $stmt->fetchColumn();
        
        // Failed devices
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'failed'");
        $stats['failed'] = $stmt->fetchColumn();
        
        // Devices added this month
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM devices 
            WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')
        ");
        $stats['added_this_month'] = $stmt->fetchColumn();
        
        return $stats;
    }
    
    /**
     * Get devices needing attention
     */
    public function getDevicesNeedingAttention() {
        $devices = [];
        
        // Devices assigned but not activated for more than 7 days
        $stmt = $this->pdo->prepare("
            SELECT d.*, c.first_name, c.last_name,
                   DATEDIFF(NOW(), d.assigned_at) as days_assigned
            FROM devices d
            LEFT JOIN customers c ON d.customer_id = c.id
            WHERE d.status = 'assigned' AND d.assigned_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
            ORDER BY days_assigned DESC
        ");
        $devices['assigned_too_long'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Failed devices
        $stmt = $this->pdo->query("
            SELECT d.*, c.first_name, c.last_name
            FROM devices d
            LEFT JOIN customers c ON d.customer_id = c.id
            WHERE d.status = 'failed'
            ORDER BY d.updated_at DESC
        ");
        $devices['failed'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $devices;
    }
    
    /**
     * Validate device data
     */
    public function validate($data, $isUpdate = false) {
        $errors = [];
        
        if (!$isUpdate) {
            if (empty($data['device_type'])) {
                $errors['device_type'] = 'Device type is required';
            }
        }
        
        $validTypes = ['ont', 'cpe', 'router', 'switch', 'other'];
        if (isset($data['device_type']) && !in_array($data['device_type'], $validTypes)) {
            $errors['device_type'] = 'Invalid device type';
        }
        
        if (isset($data['serial_number']) && strlen($data['serial_number']) > 255) {
            $errors['serial_number'] = 'Serial number must be less than 255 characters';
        }
        
        if (isset($data['mac_address']) && !preg_match('/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/', $data['mac_address'])) {
            $errors['mac_address'] = 'Invalid MAC address format';
        }
        
        $validStatuses = ['unassigned', 'assigned', 'active', 'inactive', 'failed', 'retired'];
        if (isset($data['status']) && !in_array($data['status'], $validStatuses)) {
            $errors['status'] = 'Invalid status';
        }
        
        return $errors;
    }
}
?>
