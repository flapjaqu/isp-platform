<?php
/**
 * DHCP Integration Database Migration
 * Creates tables for DHCP lease management and configuration
 */

class DhcpTablesMigration {
    /**
     * Run the migrations
     * 
     * @param PDO $db Database connection
     * @return bool True on success, false on failure
     */
    public function up(PDO $db) {
        try {
            $db->beginTransaction();
            
            // Create dhcp_leases table
            $this->createDhcpLeasesTable($db);
            
            // Create dhcp_pools table
            $this->createDhcpPoolsTable($db);
            
            // Create dhcp_options table
            $this->createDhcpOptionsTable($db);
            
            // Create indexes
            $this->createIndexes($db);
            
            // Insert default DHCP options
            $this->insertDefaultOptions($db);
            
            $db->commit();
            return true;
        } catch (Exception $e) {
            $db->rollBack();
            error_log("DHCP Migration Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Create dhcp_leases table
     */
    private function createDhcpLeasesTable(PDO $db) {
        $sql = "CREATE TABLE IF NOT EXISTS `dhcp_leases` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `service_id` int(11) DEFAULT NULL,
            `mac_address` varchar(17) DEFAULT NULL COMMENT 'MAC address in format 00:11:22:33:44:55',
            `ip_address` varchar(45) DEFAULT NULL COMMENT 'IP address (supports IPv6)',
            `hostname` varchar(255) DEFAULT NULL,
            `client_identifier` varchar(255) DEFAULT NULL COMMENT 'DHCP Client Identifier',
            `is_active` tinyint(1) NOT NULL DEFAULT '1',
            `is_suspended` tinyint(1) NOT NULL DEFAULT '0',
            `binding_state` enum('active','free','abandoned','backup') DEFAULT NULL,
            `lease_starts` datetime DEFAULT NULL,
            `lease_ends` datetime DEFAULT NULL,
            `renewal_time` datetime DEFAULT NULL,
            `rebinding_time` datetime DEFAULT NULL,
            `last_seen` datetime DEFAULT NULL,
            `hardware_type` varchar(10) DEFAULT 'ethernet',
            `vendor_class` varchar(100) DEFAULT NULL,
            `user_class` varchar(100) DEFAULT NULL,
            `fingerprint` text COMMENT 'DHCP fingerprint for device identification',
            `notes` text,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `deleted_at` datetime DEFAULT NULL,
            `released_at` datetime DEFAULT NULL,
            `suspended_at` datetime DEFAULT NULL,
            `resumed_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `idx_unique_lease` (`mac_address`,`ip_address`),
            KEY `idx_service_id` (`service_id`),
            KEY `idx_mac_address` (`mac_address`),
            KEY `idx_ip_address` (`ip_address`),
            KEY `idx_lease_status` (`is_active`,`is_suspended`),
            KEY `idx_lease_dates` (`lease_starts`,`lease_ends`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='DHCP Leases Information';";
        
        $db->exec($sql);
    }
    
    /**
     * Create dhcp_pools table
     */
    private function createDhcpPoolsTable(PDO $db) {
        $sql = "CREATE TABLE IF NOT EXISTS `dhcp_pools` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `name` varchar(100) NOT NULL,
            `description` text,
            `network` varchar(45) NOT NULL COMMENT 'Network address (e.g., 192.168.1.0)',
            `netmask` varchar(45) NOT NULL COMMENT 'Network mask (e.g., 255.255.255.0)',
            `gateway` varchar(45) DEFAULT NULL,
            `range_start` varchar(45) NOT NULL COMMENT 'Start of IP range',
            `range_end` varchar(45) NOT NULL COMMENT 'End of IP range',
            `dns_servers` text COMMENT 'Comma-separated list of DNS servers',
            `ntp_servers` text COMMENT 'Comma-separated list of NTP servers',
            `domain_name` varchar(255) DEFAULT NULL,
            `lease_time` int(11) DEFAULT '7200' COMMENT 'Default lease time in seconds',
            `max_lease_time` int(11) DEFAULT '86400' COMMENT 'Maximum lease time in seconds',
            `is_active` tinyint(1) NOT NULL DEFAULT '1',
            `is_default` tinyint(1) NOT NULL DEFAULT '0',
            `vlan_id` int(11) DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `deleted_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `idx_pool_name` (`name`),
            KEY `idx_network` (`network`,`netmask`),
            KEY `idx_vlan` (`vlan_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='DHCP Pools Configuration';";
        
        $db->exec($sql);
    }
    
    /**
     * Create dhcp_options table
     */
    private function createDhcpOptionsTable(PDO $db) {
        $sql = "CREATE TABLE IF NOT EXISTS `dhcp_options` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `pool_id` int(11) DEFAULT NULL COMMENT 'NULL for global options',
            `option_name` varchar(100) NOT NULL,
            `option_code` int(11) NOT NULL,
            `option_value` text NOT NULL,
            `is_global` tinyint(1) NOT NULL DEFAULT '0',
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `idx_option_scope` (`pool_id`,`option_name`,`option_code`),
            KEY `idx_pool_id` (`pool_id`),
            KEY `idx_option_name` (`option_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='DHCP Options Configuration';";
        
        $db->exec($sql);
    }
    
    /**
     * Create indexes
     */
    private function createIndexes(PDO $db) {
        // Add foreign key for dhcp_leases.service_id
        $this->addForeignKeyIfNotExists(
            $db,
            'dhcp_leases',
            'service_id',
            'services',
            'id',
            'SET NULL',
            'CASCADE'
        );
        
        // Add foreign key for dhcp_options.pool_id
        $this->addForeignKeyIfNotExists(
            $db,
            'dhcp_options',
            'pool_id',
            'dhcp_pools',
            'id',
            'CASCADE',
            'CASCADE'
        );
    }
    
    /**
     * Add foreign key constraint if it doesn't exist
     */
    private function addForeignKeyIfNotExists(PDO $db, $table, $column, $refTable, $refColumn, $onDelete = 'RESTRICT', $onUpdate = 'RESTRICT') {
        $constraintName = "fk_{$table}_{$column}";
        
        // Check if the foreign key already exists
        $stmt = $db->prepare("
            SELECT COUNT(*) as count
            FROM information_schema.TABLE_CONSTRAINTS 
            WHERE CONSTRAINT_SCHEMA = DATABASE()
            AND TABLE_NAME = ?
            AND CONSTRAINT_NAME = ?
            AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ");
        
        $stmt->execute([$table, $constraintName]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result['count'] == 0) {
            $sql = "ALTER TABLE `{$table}` 
                   ADD CONSTRAINT `{$constraintName}` 
                   FOREIGN KEY (`{$column}`) 
                   REFERENCES `{$refTable}` (`{$refColumn}`)
                   ON DELETE {$onDelete} 
                   ON UPDATE {$onUpdate}";
            
            $db->exec($sql);
        }
    }
    
    /**
     * Insert default DHCP options
     */
    private function insertDefaultOptions(PDO $db) {
        // Common DHCP options (RFC 2132)
        $defaultOptions = [
            ['subnet-mask', 1, '255.255.255.0'],
            ['time-offset', 2, '0'],
            ['router', 3, ''], // Will be set per pool
            ['time-server', 4, ''], // Will be set per pool
            ['name-server', 5, ''], // Deprecated, use option 6
            ['domain-name-servers', 6, '8.8.8.8,8.8.4.4'],
            ['log-servers', 7, ''], // Deprecated, use option 6
            ['cookie-servers', 8, ''], // Deprecated, use option 6
            ['lpr-servers', 9, ''], // Deprecated, use option 6
            ['impress-servers', 10, ''], // Deprecated, use option 6
            ['resource-location-servers', 11, ''], // Deprecated, use option 6
            ['host-name', 12, ''], // Client's hostname
            ['boot-file-size', 13, '0'],
            ['merit-dump', 14, ''],
            ['domain-name', 15, 'localdomain'],
            ['swap-server', 16, ''],
            ['root-path', 17, ''],
            ['extensions-path', 18, ''],
            ['ip-forwarding', 19, '0'],
            ['non-local-source-routing', 20, '0'],
            ['policy-filter', 21, ''],
            ['max-dgram-reassembly', 22, '576'],
            ['default-ip-ttl', 23, '64'],
            ['path-mtu-aging-timeout', 24, '600'],
            ['path-mtu-plateau-table', 25, '0'],
            ['interface-mtu', 26, '1500'],
            ['all-subnets-local', 27, '0'],
            ['broadcast-address', 28, ''], // Will be set per pool
            ['perform-mask-discovery', 29, '0'],
            ['mask-supplier', 30, '0'],
            ['perform-router-discovery', 31, '1'],
            ['router-solicitation-address', 32, '0.0.0.0'],
            ['static-route', 33, ''],
            ['trailer-encapsulation', 34, '0'],
            ['arp-cache-timeout', 35, '1200'],
            ['ieee802-3-encapsulation', 36, '0'],
            ['default-tcp-ttl', 37, '64'],
            ['tcp-keepalive-interval', 38, '0'],
            ['tcp-keepalive-garbage', 39, '0'],
            ['nis-domain', 40, ''],
            ['nis-servers', 41, ''],
            ['ntp-servers', 42, 'pool.ntp.org'],
            ['vendor-encapsulated-options', 43, ''],
            ['netbios-name-servers', 44, ''],
            ['netbios-dd-server', 45, ''],
            ['netbios-node-type', 46, '1'],
            ['netbios-scope', 47, ''],
            ['font-servers', 48, ''],
            ['x-display-manager', 49, ''],
            ['dhcp-requested-address', 50, '0.0.0.0'],
            ['dhcp-lease-time', 51, '7200'],
            ['dhcp-option-overload', 52, '0'],
            ['dhcp-message-type', 53, ''],
            ['dhcp-server-identifier', 54, ''],
            ['dhcp-parameter-request-list', 55, ''],
            ['dhcp-message', 56, ''],
            ['dhcp-max-message-size', 57, '576'],
            ['dhcp-renewal-time', 58, '3600'],
            ['dhcp-rebinding-time', 59, '6300'],
            ['vendor-class-identifier', 60, ''],
            ['dhcp-client-identifier', 61, ''],
            ['nwip-domain-name', 62, ''],
            ['nwip-suboptions', 63, ''],
            ['nisplus-domain', 64, ''],
            ['nisplus-servers', 65, ''],
            ['tftp-server-name', 66, ''],
            ['bootfile-name', 67, ''],
            ['mobile-ip-home-agent', 68, ''],
            ['smtp-server', 69, ''],
            ['pop-server', 70, ''],
            ['nntp-server', 71, ''],
            ['www-server', 72, ''],
            ['finger-server', 73, ''],
            ['irc-server', 74, ''],
            ['streettalk-server', 75, ''],
            ['std-server', 76, ''],
            ['time-zone', 101, 'UTC'],
            ['tftp-server-address', 150, ''],
        ];
        
        // Check if we already have options
        $stmt = $db->query("SELECT COUNT(*) as count FROM dhcp_options");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result['count'] == 0) {
            $stmt = $db->prepare("
                INSERT INTO dhcp_options 
                (pool_id, option_name, option_code, option_value, is_global) 
                VALUES (NULL, ?, ?, ?, 1)
            ");
            
            foreach ($defaultOptions as $option) {
                list($name, $code, $value) = $option;
                $stmt->execute([$name, $code, $value]);
            }
        }
    }
    
    /**
     * Reverse the migrations
     * 
     * @param PDO $db Database connection
     * @return bool True on success, false on failure
     */
    public function down(PDO $db) {
        try {
            $db->beginTransaction();
            
            // Drop tables in reverse order to respect foreign key constraints
            $tables = [
                'dhcp_options',
                'dhcp_leases',
                'dhcp_pools'
            ];
            
            foreach ($tables as $table) {
                $db->exec("DROP TABLE IF EXISTS `{$table}`");
            }
            
            $db->commit();
            return true;
        } catch (Exception $e) {
            $db->rollBack();
            error_log("DHCP Migration Rollback Error: " . $e->getMessage());
            return false;
        }
    }
}