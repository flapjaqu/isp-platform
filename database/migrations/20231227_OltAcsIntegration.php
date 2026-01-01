<?php
/**
 * OLT/ACS Integration Database Migration
 * Creates tables for OLT devices, ports, ONT inventory, and ACS configuration
 */
class OltAcsIntegration {
    /**
     * Run the migrations
     * 
     * @param PDO $pdo Database connection
     * @return bool True on success, false on failure
     */
    public function up($pdo) {
        try {
            $pdo->beginTransaction();
            
            // OLT Devices Table
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS olt_devices (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(100) NOT NULL,
                    ip_address VARCHAR(45) NOT NULL,
                    model VARCHAR(100) NOT NULL,
                    vendor VARCHAR(100) NOT NULL,
                    management_interface VARCHAR(50) DEFAULT 'eth0',
                    snmp_community VARCHAR(100) DEFAULT 'public',
                    snmp_port INT DEFAULT 161,
                    api_username VARCHAR(100) NOT NULL,
                    api_password VARCHAR(255) NOT NULL,
                    api_port INT DEFAULT 80,
                    firmware_version VARCHAR(50) DEFAULT '',
                    location VARCHAR(255) DEFAULT '',
                    notes TEXT,
                    status ENUM('active', 'maintenance', 'offline') DEFAULT 'active',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `idx_olt_ip` (`ip_address`),
                    KEY `idx_olt_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            
                CREATE TABLE IF NOT EXISTS olt_ports (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    olt_id INT NOT NULL,
                    port_number INT NOT NULL,
                    port_type ENUM('PON', 'UPLINK', 'MANAGEMENT', 'OTHER') NOT NULL,
                    port_speed VARCHAR(20) DEFAULT '1G',
                    port_status ENUM('up', 'down', 'testing', 'unknown') DEFAULT 'down',
                    admin_status ENUM('enabled', 'disabled') DEFAULT 'enabled',
                    max_onts INT DEFAULT 64,
                    port_description VARCHAR(255) DEFAULT '',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `idx_olt_port` (`olt_id`, `port_number`),
                    KEY `idx_olt_id` (`olt_id`),
                    KEY `idx_port_type` (`port_type`),
                    CONSTRAINT `fk_olt_ports_olt` FOREIGN KEY (`olt_id`) 
                        REFERENCES `olt_devices` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            
                CREATE TABLE IF NOT EXISTS ont_inventory (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    olt_id INT NOT NULL,
                    port_id INT,
                    serial_number VARCHAR(50) NOT NULL,
                    model VARCHAR(100) DEFAULT 'GPON-ONU',
                    hardware_version VARCHAR(50) DEFAULT '',
                    software_version VARCHAR(50) DEFAULT '',
                    mac_address VARCHAR(17) DEFAULT '',
                    description TEXT,
                    status ENUM('active', 'inactive', 'deactivated', 'faulty') DEFAULT 'active',
                    provisioning_status ENUM('pending', 'provisioned', 'error') DEFAULT 'pending',
                    registration_date TIMESTAMP NULL DEFAULT NULL,
                    last_online TIMESTAMP NULL DEFAULT NULL,
                    last_sync TIMESTAMP NULL DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `idx_ont_serial` (`serial_number`),
                    KEY `idx_olt_id` (`olt_id`),
                    KEY `idx_port_id` (`port_id`),
                    KEY `idx_status` (`status`),
                    CONSTRAINT `fk_ont_olt` FOREIGN KEY (`olt_id`) 
                        REFERENCES `olt_devices` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_ont_port` FOREIGN KEY (`port_id`) 
                        REFERENCES `olt_ports` (`id`) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            
                CREATE TABLE IF NOT EXISTS acs_config (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    olt_id INT NOT NULL,
                    acs_url VARCHAR(255) NOT NULL,
                    acs_username VARCHAR(100) NOT NULL,
                    acs_password VARCHAR(255) NOT NULL,
                    connection_request_url VARCHAR(255) DEFAULT '',
                    connection_request_username VARCHAR(100) DEFAULT '',
                    connection_request_password VARCHAR(255) DEFAULT '',
                    periodic_inform_interval INT DEFAULT 3600,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `idx_olt_acs` (`olt_id`),
                    CONSTRAINT `fk_acs_olt` FOREIGN KEY (`olt_id`) 
                        REFERENCES `olt_devices` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            
                CREATE TABLE IF NOT EXISTS acs_events (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    olt_id INT NOT NULL,
                    ont_id INT,
                    event_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    event_type VARCHAR(100) NOT NULL,
                    severity ENUM('critical', 'major', 'minor', 'warning', 'info') DEFAULT 'info',
                    description TEXT,
                    details LONGTEXT,
                    processed BOOLEAN DEFAULT FALSE,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    KEY `idx_olt_event` (`olt_id`, `event_time`),
                    KEY `idx_ont_id` (`ont_id`),
                    KEY `idx_event_type` (`event_type`),
                    KEY `idx_severity` (`severity`),
                    KEY `idx_processed` (`processed`),
                    CONSTRAINT `fk_events_olt` FOREIGN KEY (`olt_id`) 
                        REFERENCES `olt_devices` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_events_ont` FOREIGN KEY (`ont_id`) 
                        REFERENCES `ont_inventory` (`id`) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                
                -- Add indexes for better query performance
                CREATE INDEX idx_olt_ports_olt_id ON olt_ports(olt_id);
                CREATE INDEX idx_ont_inventory_olt_id ON ont_inventory(olt_id);
                CREATE INDEX idx_ont_inventory_port_id ON ont_inventory(port_id);
                CREATE INDEX idx_acs_events_olt_time ON acs_events(olt_id, event_time);
            ");
            
            $pdo->commit();
            return true;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("OLT/ACS Migration Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Reverse the migrations
     * 
     * @param PDO $pdo Database connection
     * @return bool True on success, false on failure
     */
    public function down($pdo) {
        try {
            $pdo->beginTransaction();
            
            // Drop tables in reverse order to handle foreign key constraints
            $tables = [
                'acs_events',
                'acs_config',
                'ont_inventory',
                'olt_ports',
                'olt_devices'
            ];
            
            foreach ($tables as $table) {
                $pdo->exec("DROP TABLE IF EXISTS `$table`");
            }
            
            $pdo->commit();
            return true;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("OLT/ACS Rollback Error: " . $e->getMessage());
            return false;
        }
    }
}
