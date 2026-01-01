<?php
/**
 * Database Migration for Core Platform Tables
 * Creates the fundamental tables for the ISP platform
 */

class Migration_20231227_CoreTables {
    
    public function up() {
        $pdo = get_db_connection();
        
        // Create customers table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS customers (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                uuid VARCHAR(36) NOT NULL UNIQUE,
                first_name VARCHAR(100) NOT NULL,
                last_name VARCHAR(100) NOT NULL,
                email VARCHAR(255) NOT NULL UNIQUE,
                phone VARCHAR(50) NULL,
                company_name VARCHAR(255) NULL,
                customer_type ENUM('individual', 'business') NOT NULL DEFAULT 'individual',
                status ENUM('active', 'inactive', 'suspended', 'closed') NOT NULL DEFAULT 'active',
                notes TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_customer_email (email),
                INDEX idx_customer_status (status),
                INDEX idx_customer_type (customer_type),
                INDEX idx_customer_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create addresses table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS addresses (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                customer_id BIGINT UNSIGNED NOT NULL,
                address_type ENUM('service', 'billing', 'both') NOT NULL DEFAULT 'service',
                street_address VARCHAR(255) NOT NULL,
                city VARCHAR(100) NOT NULL,
                state VARCHAR(50) NOT NULL,
                postal_code VARCHAR(20) NOT NULL,
                country VARCHAR(50) NOT NULL DEFAULT 'US',
                latitude DECIMAL(10, 8) NULL,
                longitude DECIMAL(11, 8) NULL,
                is_primary BOOLEAN NOT NULL DEFAULT FALSE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
                INDEX idx_address_customer (customer_id),
                INDEX idx_address_type (address_type),
                INDEX idx_address_primary (is_primary)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create plans table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS plans (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                slug VARCHAR(255) NOT NULL UNIQUE,
                description TEXT NULL,
                plan_type ENUM('fiber', 'fixed_wireless', 'reseller', 'voice', 'hosting', 'other') NOT NULL,
                billing_cycle ENUM('monthly', 'quarterly', 'annually', 'prepaid') NOT NULL DEFAULT 'monthly',
                base_price DECIMAL(10, 2) NOT NULL,
                setup_fee DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
                tax_inclusive BOOLEAN NOT NULL DEFAULT FALSE,
                data_cap_gb INT UNSIGNED NULL,
                speed_download_mbps INT UNSIGNED NULL,
                speed_upload_mbps INT UNSIGNED NULL,
                features JSON NULL,
                is_active BOOLEAN NOT NULL DEFAULT TRUE,
                sort_order INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_plan_slug (slug),
                INDEX idx_plan_type (plan_type),
                INDEX idx_plan_active (is_active),
                INDEX idx_plan_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create devices table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS devices (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                serial_number VARCHAR(255) NOT NULL UNIQUE,
                mac_address VARCHAR(17) NULL UNIQUE,
                device_type ENUM('ont', 'cpe', 'router', 'switch', 'other') NOT NULL,
                model VARCHAR(255) NULL,
                manufacturer VARCHAR(255) NULL,
                firmware_version VARCHAR(100) NULL,
                status ENUM('unassigned', 'assigned', 'active', 'inactive', 'failed', 'retired') NOT NULL DEFAULT 'unassigned',
                customer_id BIGINT UNSIGNED NULL,
                service_id BIGINT UNSIGNED NULL,
                olt_id BIGINT UNSIGNED NULL,
                olt_port INT UNSIGNED NULL,
                location VARCHAR(255) NULL,
                notes TEXT NULL,
                purchased_at DATE NULL,
                assigned_at DATETIME NULL,
                activated_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
                INDEX idx_device_serial (serial_number),
                INDEX idx_device_mac (mac_address),
                INDEX idx_device_type (device_type),
                INDEX idx_device_status (status),
                INDEX idx_device_customer (customer_id),
                INDEX idx_device_service (service_id),
                INDEX idx_device_olt (olt_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create tickets table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS tickets (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                ticket_number VARCHAR(50) NOT NULL UNIQUE,
                customer_id BIGINT UNSIGNED NOT NULL,
                subject VARCHAR(255) NOT NULL,
                description TEXT NOT NULL,
                category ENUM('technical', 'billing', 'general', 'outage', 'installation', 'other') NOT NULL DEFAULT 'general',
                priority ENUM('low', 'normal', 'high', 'urgent') NOT NULL DEFAULT 'normal',
                status ENUM('open', 'in_progress', 'waiting_customer', 'resolved', 'closed') NOT NULL DEFAULT 'open',
                assigned_to BIGINT UNSIGNED NULL,
                created_by BIGINT UNSIGNED NULL,
                resolved_at DATETIME NULL,
                closed_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
                INDEX idx_ticket_number (ticket_number),
                INDEX idx_ticket_customer (customer_id),
                INDEX idx_ticket_status (status),
                INDEX idx_ticket_category (category),
                INDEX idx_ticket_priority (priority),
                INDEX idx_ticket_assigned (assigned_to),
                INDEX idx_ticket_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create ticket_messages table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS ticket_messages (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                ticket_id BIGINT UNSIGNED NOT NULL,
                message_type ENUM('customer', 'staff', 'system') NOT NULL,
                message TEXT NOT NULL,
                author_id BIGINT UNSIGNED NULL,
                internal_note BOOLEAN NOT NULL DEFAULT FALSE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
                INDEX idx_message_ticket (ticket_id),
                INDEX idx_message_type (message_type),
                INDEX idx_message_author (author_id),
                INDEX idx_message_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create audit_log table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS audit_log (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED NULL,
                action VARCHAR(100) NOT NULL,
                table_name VARCHAR(100) NOT NULL,
                record_id BIGINT UNSIGNED NOT NULL,
                old_data JSON NULL,
                new_data JSON NULL,
                ip_address VARCHAR(45) NULL,
                user_agent TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_audit_user (user_id),
                INDEX idx_audit_action (action),
                INDEX idx_audit_table (table_name),
                INDEX idx_audit_record (record_id),
                INDEX idx_audit_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create users table for staff/admin
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(100) NOT NULL UNIQUE,
                email VARCHAR(255) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                first_name VARCHAR(100) NOT NULL,
                last_name VARCHAR(100) NOT NULL,
                role ENUM('admin', 'support', 'installer', 'readonly') NOT NULL DEFAULT 'support',
                is_active BOOLEAN NOT NULL DEFAULT TRUE,
                last_login DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_user_username (username),
                INDEX idx_user_email (email),
                INDEX idx_user_role (role),
                INDEX idx_user_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Insert default admin user
        $defaultPasswordHash = password_hash('admin123', PASSWORD_DEFAULT);
        $pdo->exec("
            INSERT INTO users (username, email, password_hash, first_name, last_name, role)
            VALUES ('admin', 'admin@isp.local', '$defaultPasswordHash', 'System', 'Administrator', 'admin')
            ON DUPLICATE KEY UPDATE password_hash = password_hash;
        ");
        
        // Insert sample plans
        $pdo->exec("
            INSERT INTO plans (name, slug, description, plan_type, base_price, setup_fee, speed_download_mbps, speed_upload_mbps, data_cap_gb, sort_order) VALUES
            ('Basic Fiber', 'basic-fiber', 'Basic fiber internet plan', 'fiber', 49.99, 99.99, 100, 50, 1024, 1),
            ('Standard Fiber', 'standard-fiber', 'Standard fiber internet plan', 'fiber', 79.99, 99.99, 500, 250, NULL, 2),
            ('Premium Fiber', 'premium-fiber', 'Premium fiber internet plan', 'fiber', 119.99, 99.99, 1000, 1000, NULL, 3),
            ('Business Fiber', 'business-fiber', 'Business fiber internet with SLA', 'fiber', 199.99, 199.99, 1000, 1000, NULL, 4)
            ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP;
        ");
        
        return true;
    }
    
    public function down() {
        $pdo = get_db_connection();
        
        // Drop tables in reverse order of creation (to handle foreign keys)
        $tables = [
            'ticket_messages',
            'tickets',
            'devices',
            'plans',
            'addresses',
            'customers',
            'audit_log',
            'users'
        ];
        
        foreach ($tables as $table) {
            $pdo->exec("DROP TABLE IF EXISTS $table");
        }
        
        return true;
    }
}
?>
