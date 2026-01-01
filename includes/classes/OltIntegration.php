<?php
/**
 * OLT/ACS Integration Class
 * Handles communication with Optical Line Terminals (OLT) and Auto-Configuration Servers (ACS)
 */
class OltIntegration {
    private $db;
    private $config;
    private $oltApiUrl;
    private $oltUsername;
    private $oltPassword;
    private $debug = false;
    
    /**
     * Constructor
     * 
     * @param PDO $db Database connection
     * @param array $config Configuration array
     */
    public function __construct(PDO $db, array $config = []) {
        $this->db = $db;
        $this->config = array_merge([
            'olt_api_url' => getenv('OLT_API_URL') ?: 'http://localhost:8080/api',
            'olt_username' => getenv('OLT_USERNAME') ?: 'admin',
            'olt_password' => getenv('OLT_PASSWORD') ?: 'admin',
            'timeout' => 30,
            'verify_ssl' => false,
            'default_olt_model' => 'ZTE-C300',
        ], $config);
        
        $this->oltApiUrl = rtrim($this->config['olt_api_url'], '/');
        $this->oltUsername = $this->config['olt_username'];
        $this->oltPassword = $this->config['olt_password'];
    }
    
    /**
     * Enable debug mode
     * 
     * @param bool $enabled Whether debug mode should be enabled
     */
    public function setDebug(bool $enabled = true) {
        $this->debug = $enabled;
    }
    
    /**
     * Get OLT device information
     * 
     * @param int $oltId OLT device ID
     * @return array|false OLT information or false on failure
     */
    public function getOltInfo($oltId) {
        try {
            $stmt = $this->db->prepare("
                SELECT o.*, 
                       COUNT(DISTINCT p.id) as port_count,
                       COUNT(DISTINCT oi.id) as ont_count,
                       o.status as status
                FROM olt_devices o
                LEFT JOIN olt_ports p ON o.id = p.olt_id
                LEFT JOIN ont_inventory oi ON o.id = oi.olt_id
                WHERE o.id = ?
                GROUP BY o.id
            ");
            $stmt->execute([$oltId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $this->logError("Get OLT Info Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get all OLT devices
     * 
     * @param array $filters Optional filters (status, model, etc.)
     * @return array List of OLT devices
     */
    public function listOlts(array $filters = []) {
        try {
            $where = [];
            $params = [];
            
            if (!empty($filters['status'])) {
                $where[] = "o.status = ?";
                $params[] = $filters['status'];
            }
            
            $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
            
            $sql = "
                SELECT o.*, 
                       COUNT(DISTINCT p.id) as port_count,
                       COUNT(DISTINCT oi.id) as ont_count
                FROM olt_devices o
                LEFT JOIN olt_ports p ON o.id = p.olt_id
                LEFT JOIN ont_inventory oi ON o.id = oi.olt_id
                $whereClause
                GROUP BY o.id
                ORDER BY o.name
            ";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $this->logError("List OLTs Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Add a new OLT device
     * 
     * @param array $data OLT device data
     * @return int|false New OLT ID or false on failure
     */
    public function addOlt(array $data) {
        $this->db->beginTransaction();
        
        try {
            // Insert OLT
            $stmt = $this->db->prepare("
                INSERT INTO olt_devices (
                    name, ip_address, model, vendor, 
                    management_interface, snmp_community, snmp_port, 
                    api_username, api_password, api_port,
                    firmware_version, location, notes, status
                ) VALUES (
                    ?, ?, ?, ?, 
                    ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, 'active'
                )
            ");
            
            $stmt->execute([
                $data['name'] ?? '',
                $data['ip_address'],
                $data['model'] ?? $this->config['default_olt_model'],
                $data['vendor'] ?? '',
                $data['management_interface'] ?? 'eth0',
                $data['snmp_community'] ?? 'public',
                $data['snmp_port'] ?? 161,
                $data['api_username'] ?? $this->oltUsername,
                $data['api_password'] ?? $this->oltPassword,
                $data['api_port'] ?? 80,
                $data['firmware_version'] ?? '',
                $data['location'] ?? '',
                $data['notes'] ?? ''
            ]);
            
            $oltId = $this->db->lastInsertId();
            
            // Add PON ports
            $this->addDefaultPorts($oltId, $data['model'] ?? null);
            
            $this->db->commit();
            return $oltId;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            $this->logError("Add OLT Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Update OLT device information
     * 
     * @param int $oltId OLT device ID
     * @param array $data Updated OLT data
     * @return bool True on success, false on failure
     */
    public function updateOlt($oltId, array $data) {
        try {
            $allowedFields = [
                'name', 'ip_address', 'model', 'vendor',
                'management_interface', 'snmp_community', 'snmp_port',
                'api_username', 'api_password', 'api_port',
                'firmware_version', 'location', 'notes', 'status'
            ];
            
            $updates = [];
            $params = [];
            
            foreach ($data as $field => $value) {
                if (in_array($field, $allowedFields)) {
                    $updates[] = "$field = ?";
                    $params[] = $value;
                }
            }
            
            if (empty($updates)) {
                return true; // No valid fields to update
            }
            
            $params[] = $oltId; // For WHERE clause
            
            $sql = "UPDATE olt_devices SET " . implode(', ', $updates) . " WHERE id = ?";
            $stmt = $this->db->prepare($sql);
            
            return $stmt->execute($params);
            
        } catch (Exception $e) {
            $this->logError("Update OLT Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Delete an OLT device
     * 
     * @param int $oltId OLT device ID
     * @param bool $force Force deletion even if ports/ONTs exist
     * @return bool True on success, false on failure
     */
    public function deleteOlt($oltId, $force = false) {
        $this->db->beginTransaction();
        
        try {
            if (!$force) {
                // Check for existing ports
                $stmt = $this->db->prepare("SELECT COUNT(*) FROM olt_ports WHERE olt_id = ?");
                $stmt->execute([$oltId]);
                $portCount = $stmt->fetchColumn();
                
                if ($portCount > 0) {
                    throw new Exception("Cannot delete OLT with active ports. Use force=true to override.");
                }
                
                // Check for existing ONTs
                $stmt = $this->db->prepare("SELECT COUNT(*) FROM ont_inventory WHERE olt_id = ?");
                $stmt->execute([$oltId]);
                $ontCount = $stmt->fetchColumn();
                
                if ($ontCount > 0) {
                    throw new Exception("Cannot delete OLT with registered ONTs. Use force=true to override.");
                }
            }
            
            // Delete ports
            $stmt = $this->db->prepare("DELETE FROM olt_ports WHERE olt_id = ?");
            $stmt->execute([$oltId]);
            
            // Delete OLT
            $stmt = $this->db->prepare("DELETE FROM olt_devices WHERE id = ?");
            $result = $stmt->execute([$oltId]);
            
            $this->db->commit();
            return $result;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            $this->logError("Delete OLT Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get OLT port information
     * 
     * @param int $oltId OLT device ID
     * @param int $portNumber Port number
     * @return array|false Port information or false on failure
     */
    public function getPortInfo($oltId, $portNumber) {
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM olt_ports 
                WHERE olt_id = ? AND port_number = ?
            ");
            
            $stmt->execute([$oltId, $portNumber]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $this->logError("Get Port Info Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get all ports for an OLT
     * 
     * @param int $oltId OLT device ID
     * @param string|null $portType Filter by port type (PON, UPLINK, etc.)
     * @return array List of ports
     */
    public function getPorts($oltId, $portType = null) {
        try {
            $sql = "SELECT * FROM olt_ports WHERE olt_id = ?";
            $params = [$oltId];
            
            if ($portType !== null) {
                $sql .= " AND port_type = ?";
                $params[] = $portType;
            }
            
            $sql .= " ORDER BY port_number";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $this->logError("Get Ports Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Update OLT port information
     * 
     * @param int $oltId OLT device ID
     * @param int $portNumber Port number
     * @param array $data Updated port data
     * @return bool True on success, false on failure
     */
    public function updatePort($oltId, $portNumber, array $data) {
        try {
            $allowedFields = [
                'port_type', 'port_speed', 'port_status',
                'admin_status', 'port_description', 'max_onts'
            ];
            
            $updates = [];
            $params = [];
            
            foreach ($data as $field => $value) {
                if (in_array($field, $allowedFields)) {
                    $updates[] = "$field = ?";
                    $params[] = $value;
                }
            }
            
            if (empty($updates)) {
                return true; // No valid fields to update
            }
            
            // Add WHERE clause parameters
            $params[] = $oltId;
            $params[] = $portNumber;
            
            $sql = "UPDATE olt_ports SET " . implode(', ', $updates) . " 
                    WHERE olt_id = ? AND port_number = ?";
            
            $stmt = $this->db->prepare($sql);
            return $stmt->execute($params);
            
        } catch (Exception $e) {
            $this->logError("Update Port Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Add default PON ports to a new OLT
     * 
     * @param int $oltId OLT ID
     * @param string|null $model OLT model
     * @return bool True on success, false on failure
     */
    private function addDefaultPorts($oltId, $model = null) {
        $ports = [];
        $portCount = 16; // Default number of PON ports
        $portsPerOlt = 4; // Default number of uplink ports
        
        // Model-specific configurations
        switch (strtoupper($model)) {
            case 'ZTE-C300':
                $portCount = 16;
                $portsPerOlt = 4;
                break;
            case 'HUAWEI-MA5608T':
                $portCount = 8;
                $portsPerOlt = 8;
                break;
        }
        
        // Create PON ports
        for ($i = 1; $i <= $portCount; $i++) {
            $ports[] = [
                'olt_id' => $oltId,
                'port_number' => $i,
                'port_type' => 'PON',
                'port_speed' => '10G',
                'port_status' => 'down',
                'admin_status' => 'enabled',
                'port_description' => "PON $i"
            ];
        }
        
        // Create uplink ports
        for ($i = 1; $i <= $portsPerOlt; $i++) {
            $ports[] = [
                'olt_id' => $oltId,
                'port_number' => $portCount + $i,
                'port_type' => 'UPLINK',
                'port_speed' => '10G',
                'port_status' => 'down',
                'admin_status' => 'enabled',
                'port_description' => "Uplink $i"
            ];
        }
        
        // Insert ports
        $stmt = $this->db->prepare("
            INSERT INTO olt_ports (
                olt_id, port_number, port_type, port_speed,
                port_status, admin_status, port_description
            ) VALUES (
                ?, ?, ?, ?,
                ?, ?, ?
            )
        ");
        
        foreach ($ports as $port) {
            $stmt->execute([
                $port['olt_id'],
                $port['port_number'],
                $port['port_type'],
                $port['port_speed'],
                $port['port_status'],
                $port['admin_status'],
                $port['port_description']
            ]);
        }
        
        return true;
    }
    
    /**
     * Log an error message
     * 
     * @param string $message Error message
     */
    /**
     * Register a new ONT on the OLT
     * 
     * @param int $oltId OLT device ID
     * @param array $data ONT data (serial, model, description, etc.)
     * @return int|false New ONT ID or false on failure
     */
    public function registerOnt($oltId, array $data) {
        $this->db->beginTransaction();
        
        try {
            // Insert ONT into inventory
            $stmt = $this->db->prepare("
                INSERT INTO ont_inventory (
                    olt_id, port_id, serial_number, model, 
                    hardware_version, software_version, mac_address,
                    description, status, registration_date,
                    last_online, provisioning_status
                ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, 'active', NOW(),
                    NULL, 'pending'
                )
            ");
            
            $stmt->execute([
                $oltId,
                $data['port_id'] ?? null,
                $data['serial_number'],
                $data['model'] ?? 'GPON-ONU',
                $data['hardware_version'] ?? '1.0',
                $data['software_version'] ?? '1.0.0',
                $data['mac_address'] ?? '',
                $data['description'] ?? ''
            ]);
            
            $ontId = $this->db->lastInsertId();
            
            // If port_id is provided, update port status
            if (!empty($data['port_id'])) {
                $this->updatePort($oltId, $data['port_id'], [
                    'port_status' => 'active',
                    'admin_status' => 'enabled'
                ]);
            }
            
            $this->db->commit();
            return $ontId;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            $this->logError("Register ONT Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Update ONT configuration
     * 
     * @param int $ontId ONT ID
     * @param array $data Updated ONT data
     * @return bool True on success, false on failure
     */
    public function updateOnt($ontId, array $data) {
        try {
            $allowedFields = [
                'port_id', 'model', 'hardware_version', 'software_version',
                'mac_address', 'description', 'status', 'provisioning_status'
            ];
            
            $updates = [];
            $params = [];
            
            foreach ($data as $field => $value) {
                if (in_array($field, $allowedFields)) {
                    $updates[] = "$field = ?";
                    $params[] = $value;
                }
            }
            
            if (empty($updates)) {
                return true; // No valid fields to update
            }
            
            // Add WHERE clause parameter
            $params[] = $ontId;
            
            $sql = "UPDATE ont_inventory SET " . implode(', ', $updates) . " WHERE id = ?";
            $stmt = $this->db->prepare($sql);
            
            return $stmt->execute($params);
            
        } catch (Exception $e) {
            $this->logError("Update ONT Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get ONT information
     * 
     * @param int $ontId ONT ID
     * @return array|false ONT information or false on failure
     */
    public function getOntInfo($ontId) {
        try {
            $stmt = $this->db->prepare("
                SELECT oi.*, od.name as olt_name, od.ip_address as olt_ip,
                       op.port_number, op.port_type, op.port_speed
                FROM ont_inventory oi
                LEFT JOIN olt_devices od ON oi.olt_id = od.id
                LEFT JOIN olt_ports op ON oi.port_id = op.id
                WHERE oi.id = ?
            ");
            
            $stmt->execute([$ontId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $this->logError("Get ONT Info Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * List ONTs with optional filters
     * 
     * @param array $filters Optional filters (olt_id, status, port_id, etc.)
     * @return array List of ONTs
     */
    public function listOnts(array $filters = []) {
        try {
            $where = [];
            $params = [];
            
            if (!empty($filters['olt_id'])) {
                $where[] = "oi.olt_id = ?";
                $params[] = $filters['olt_id'];
            }
            
            if (!empty($filters['status'])) {
                $where[] = "oi.status = ?";
                $params[] = $filters['status'];
            }
            
            if (!empty($filters['port_id'])) {
                $where[] = "oi.port_id = ?";
                $params[] = $filters['port_id'];
            }
            
            if (!empty($filters['serial_number'])) {
                $where[] = "oi.serial_number LIKE ?";
                $params[] = '%' . $filters['serial_number'] . '%';
            }
            
            $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
            
            $sql = "
                SELECT oi.*, od.name as olt_name, od.ip_address as olt_ip,
                       op.port_number, op.port_type, op.port_speed
                FROM ont_inventory oi
                LEFT JOIN olt_devices od ON oi.olt_id = od.id
                LEFT JOIN olt_ports op ON oi.port_id = op.id
                $whereClause
                ORDER BY oi.registration_date DESC
            ";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $this->logError("List ONTs Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Delete or deactivate an ONT
     * 
     * @param int $ontId ONT ID
     * @param bool $forceDelete If true, delete the record. Otherwise, just deactivate.
     * @return bool True on success, false on failure
     */
    public function deleteOnt($ontId, $forceDelete = false) {
        $this->db->beginTransaction();
        
        try {
            if ($forceDelete) {
                $stmt = $this->db->prepare("DELETE FROM ont_inventory WHERE id = ?");
            } else {
                $stmt = $this->db->prepare("UPDATE ont_inventory SET status = 'deactivated' WHERE id = ?");
            }
            
            $result = $stmt->execute([$ontId]);
            $this->db->commit();
            return $result;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            $this->logError("Delete ONT Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get ACS configuration for an OLT
     * 
     * @param int $oltId OLT ID
     * @return array|false ACS configuration or false on failure
     */
    public function getAcsConfig($oltId) {
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM acs_config 
                WHERE olt_id = ?
            ");
            
            $stmt->execute([$oltId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $this->logError("Get ACS Config Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Update ACS configuration for an OLT
     * 
     * @param int $oltId OLT ID
     * @param array $config ACS configuration data
     * @return bool True on success, false on failure
     */
    public function updateAcsConfig($oltId, array $config) {
        $this->db->beginTransaction();
        
        try {
            // Check if config exists
            $stmt = $this->db->prepare("SELECT id FROM acs_config WHERE olt_id = ?");
            $stmt->execute([$oltId]);
            $exists = $stmt->fetch();
            
            if ($exists) {
                // Update existing config
                $stmt = $this->db->prepare("
                    UPDATE acs_config SET
                        acs_url = ?,
                        acs_username = ?,
                        acs_password = ?,
                        connection_request_url = ?,
                        connection_request_username = ?,
                        connection_request_password = ?,
                        periodic_inform_interval = ?,
                        updated_at = NOW()
                    WHERE olt_id = ?
                ");
                
                $stmt->execute([
                    $config['acs_url'],
                    $config['acs_username'],
                    $config['acs_password'],
                    $config['connection_request_url'] ?? '',
                    $config['connection_request_username'] ?? '',
                    $config['connection_request_password'] ?? '',
                    $config['periodic_inform_interval'] ?? 3600,
                    $oltId
                ]);
            } else {
                // Insert new config
                $stmt = $this->db->prepare("
                    INSERT INTO acs_config (
                        olt_id, acs_url, acs_username, acs_password,
                        connection_request_url, connection_request_username,
                        connection_request_password, periodic_inform_interval,
                        created_at, updated_at
                    ) VALUES (
                        ?, ?, ?, ?,
                        ?, ?,
                        ?, ?,
                        NOW(), NOW()
                    )
                ");
                
                $stmt->execute([
                    $oltId,
                    $config['acs_url'],
                    $config['acs_username'],
                    $config['acs_password'],
                    $config['connection_request_url'] ?? '',
                    $config['connection_request_username'] ?? '',
                    $config['connection_request_password'] ?? '',
                    $config['periodic_inform_interval'] ?? 3600
                ]);
            }
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            $this->logError("Update ACS Config Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Sync ONT configuration with ACS
     * 
     * @param int $oltId OLT ID
     * @param int|null $ontId Optional ONT ID to sync (if null, sync all ONTs for the OLT)
     * @return bool True on success, false on failure
     */
    public function syncOntWithAcs($oltId, $ontId = null) {
        try {
            // In a real implementation, this would communicate with the OLT's ACS
            // to push the latest configuration to the ONT(s)
            
            // For now, we'll just log the sync attempt
            $this->logError("Sync ONT with ACS requested for OLT $oltId" . ($ontId ? " and ONT $ontId" : ""));
            
            // Update the last_sync timestamp for the ONT(s)
            $sql = "UPDATE ont_inventory SET last_sync = NOW() WHERE olt_id = ?";
            $params = [$oltId];
            
            if ($ontId !== null) {
                $sql .= " AND id = ?";
                $params[] = $ontId;
            }
            
            $stmt = $this->db->prepare($sql);
            return $stmt->execute($params);
            
        } catch (Exception $e) {
            $this->logError("Sync ONT with ACS Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get ACS events/alarms for an OLT
     * 
     * @param int $oltId OLT ID
     * @param array $filters Optional filters (start_date, end_date, severity, etc.)
     * @return array List of events/alarms
     */
    public function getAcsEvents($oltId, array $filters = []) {
        try {
            $where = ["olt_id = ?"];
            $params = [$oltId];
            
            if (!empty($filters['start_date'])) {
                $where[] = "event_time >= ?";
                $params[] = $filters['start_date'];
            }
            
            if (!empty($filters['end_date'])) {
                $where[] = "event_time <= ?";
                $params[] = $filters['end_date'];
            }
            
            if (!empty($filters['severity'])) {
                $where[] = "severity = ?";
                $params[] = $filters['severity'];
            }
            
            if (!empty($filters['event_type'])) {
                $where[] = "event_type = ?";
                $params[] = $filters['event_type'];
            }
            
            $whereClause = implode(' AND ', $where);
            
            $sql = "
                SELECT * FROM acs_events
                WHERE $whereClause
                ORDER BY event_time DESC
                LIMIT 1000
            ";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $this->logError("Get ACS Events Error: " . $e->getMessage());
            return [];
        }
    }
    
    private function logError($message) {
        error_log("[OLT Integration] " . $message);
        
        if ($this->debug) {
            echo "[DEBUG] $message\n";
        }
    }
}
