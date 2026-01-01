<?php
/**
 * Database Migration for Provisioning System
 * Creates tables for provisioning requests and services
 */

class Migration_20231227_ProvisioningTables {
    
    public function up() {
        $pdo = get_db_connection();
        
        // Create services table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS services (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                customer_id BIGINT UNSIGNED NOT NULL,
                plan_id BIGINT UNSIGNED NOT NULL,
                status ENUM('pending', 'active', 'suspended', 'cancelled', 'terminating', 'suspending', 'resuming', 'plan_changing') NOT NULL DEFAULT 'pending',
                service_data JSON NULL,
                activated_at DATETIME NULL,
                suspended_at DATETIME NULL,
                resumed_at DATETIME NULL,
                cancelled_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
                FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE RESTRICT,
                INDEX idx_service_customer (customer_id),
                INDEX idx_service_plan (plan_id),
                INDEX idx_service_status (status),
                INDEX idx_service_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create provisioning_requests table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS provisioning_requests (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                request_id VARCHAR(50) NOT NULL UNIQUE,
                service_id BIGINT UNSIGNED NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                plan_id BIGINT UNSIGNED NOT NULL,
                request_type ENUM('install', 'suspend', 'resume', 'cancel', 'plan_change') NOT NULL,
                status ENUM('pending', 'processing', 'completed', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
                request_data JSON NULL,
                error_message TEXT NULL,
                job_id BIGINT UNSIGNED NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                completed_at DATETIME NULL,
                FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL,
                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
                FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE RESTRICT,
                FOREIGN KEY (job_id) REFERENCES job_queue(id) ON DELETE SET NULL,
                INDEX idx_request_id (request_id),
                INDEX idx_request_service (service_id),
                INDEX idx_request_customer (customer_id),
                INDEX idx_request_type (request_type),
                INDEX idx_request_status (status),
                INDEX idx_request_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create service_configurations table for storing service-specific configurations
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS service_configurations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                service_id BIGINT UNSIGNED NOT NULL,
                config_type VARCHAR(50) NOT NULL,
                config_key VARCHAR(100) NOT NULL,
                config_value TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
                UNIQUE KEY unq_service_config (service_id, config_type, config_key),
                INDEX idx_service_config_type (service_id, config_type),
                INDEX idx_service_config_key (config_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create service_endpoints table for tracking network endpoints
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS service_endpoints (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                service_id BIGINT UNSIGNED NOT NULL,
                endpoint_type ENUM('pppoe', 'dhcp', 'static', 'vlan') NOT NULL,
                identifier VARCHAR(255) NOT NULL,
                ip_address VARCHAR(45) NULL,
                mac_address VARCHAR(17) NULL,
                vlan_id INT NULL,
                status ENUM('active', 'inactive', 'reserved') NOT NULL DEFAULT 'inactive',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
                UNIQUE KEY unq_service_endpoint (service_id, endpoint_type, identifier),
                INDEX idx_endpoint_identifier (identifier),
                INDEX idx_endpoint_ip (ip_address),
                INDEX idx_endpoint_mac (mac_address),
                INDEX idx_endpoint_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Add triggers for service status changes
        $this->addTriggers();
        
        return true;
    }
    
    public function down() {
        $pdo = get_db_connection();
        
        // Drop triggers first
        $this->removeTriggers();
        
        // Drop tables in reverse order of creation
        $pdo->exec("DROP TABLE IF EXISTS service_endpoints");
        $pdo->exec("DROP TABLE IF EXISTS service_configurations");
        $pdo->exec("DROP TABLE IF EXISTS provisioning_requests");
        $pdo->exec("DROP TABLE IF EXISTS services");
        
        return true;
    }
    
    private function addTriggers() {
        $pdo = get_db_connection();
        
        // Drop existing triggers if they exist
        $this->removeTriggers();
        
        // Trigger for service status changes
        $pdo->exec("
            CREATE TRIGGER after_service_status_change
            AFTER UPDATE ON services
            FOR EACH ROW
            BEGIN
                -- Update timestamps based on status
                IF NEW.status = 'active' AND OLD.status != 'active' THEN
                    SET NEW.activated_at = NOW();
                ELSEIF NEW.status = 'suspended' AND OLD.status != 'suspended' THEN
                    SET NEW.suspended_at = NOW();
                ELSEIF NEW.status = 'active' AND OLD.status = 'suspended' THEN
                    SET NEW.resumed_at = NOW();
                ELSEIF NEW.status = 'cancelled' AND OLD.status != 'cancelled' THEN
                    SET NEW.cancelled_at = NOW();
                END IF;
                
                -- Log status change to audit log
                IF OLD.status != NEW.status THEN
                    INSERT INTO audit_log (
                        entity_type,
                        entity_id,
                        action,
                        old_values,
                        new_values,
                        user_id,
                        created_at
                    ) VALUES (
                        'service',
                        NEW.id,
                        'STATUS_CHANGE',
                        JSON_OBJECT('status', OLD.status),
                        JSON_OBJECT('status', NEW.status),
                        0,
                        NOW()
                    );
                END IF;
            END;
        ");
        
        // Trigger for provisioning request status changes
        $pdo->exec("
            CREATE TRIGGER after_provisioning_request_status_change
            AFTER UPDATE ON provisioning_requests
            FOR EACH ROW
            BEGIN
                -- Update completed timestamp
                IF NEW.status IN ('completed', 'failed', 'cancelled') 
                AND OLD.status NOT IN ('completed', 'failed', 'cancelled') THEN
                    SET NEW.completed_at = NOW();
                END IF;
                
                -- Log status change
                IF OLD.status != NEW.status THEN
                    INSERT INTO audit_log (
                        entity_type,
                        entity_id,
                        action,
                        old_values,
                        new_values,
                        user_id,
                        created_at
                    ) VALUES (
                        'provisioning_request',
                        NEW.id,
                        'STATUS_CHANGE',
                        JSON_OBJECT('status', OLD.status),
                        JSON_OBJECT('status', NEW.status),
                        0,
                        NOW()
                    );
                END IF;
            END;
        ");
        
        // Trigger before service insert
        $pdo->exec("
            CREATE TRIGGER before_service_insert
            BEFORE INSERT ON services
            FOR EACH ROW
            BEGIN
                SET NEW.created_at = NOW();
                SET NEW.updated_at = NOW();
                
                -- Set default status if not specified
                IF NEW.status IS NULL THEN
                    SET NEW.status = 'pending';
                END IF;
            END;
        ");
        
        // Trigger before provisioning request insert
        $pdo->exec("
            CREATE TRIGGER before_provisioning_request_insert
            BEFORE INSERT ON provisioning_requests
            FOR EACH ROW
            BEGIN
                SET NEW.created_at = NOW();
                SET NEW.updated_at = NOW();
                
                -- Generate request ID if not provided
                IF NEW.request_id IS NULL OR NEW.request_id = '' THEN
                    SET NEW.request_id = CONCAT('REQ-', DATE_FORMAT(NOW(), '%Y%m%d'), '-', UPPER(SUBSTRING(UUID(), 1, 8)));
                END IF;
                
                -- Set default status if not specified
                IF NEW.status IS NULL THEN
                    SET NEW.status = 'pending';
                END IF;
            END;
        ");
    }
    
    private function removeTriggers() {
        $pdo = get_db_connection();
        $pdo->exec("DROP TRIGGER IF EXISTS after_service_status_change");
        $pdo->exec("DROP TRIGGER IF EXISTS after_provisioning_request_status_change");
        $pdo->exec("DROP TRIGGER IF EXISTS before_service_insert");
        $pdo->exec("DROP TRIGGER IF EXISTS before_provisioning_request_insert");
    }
}

// Run migration if executed directly
if (php_sapi_name() === 'cli' && basename($_SERVER['PHP_SELF']) === basename(__FILE__)) {
    $migration = new Migration_20231227_ProvisioningTables();
    
    $action = $argv[1] ?? 'up';
    
    if ($action === 'up') {
        echo "Running provisioning tables migration up...\n";
        $result = $migration->up();
    } elseif ($action === 'down') {
        echo "Running provisioning tables migration down...\n";
        $result = $migration->down();
    } else {
        die("Usage: php " . basename(__FILE__) . " [up|down]\n");
    }
    
    echo $result ? "Migration completed successfully\n" : "Migration failed\n";
    exit($result ? 0 : 1);
}
