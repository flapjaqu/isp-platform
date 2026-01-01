<?php
/**
 * Database Manager Class
 * Handles MySQL/MariaDB/PostgreSQL server and database management
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

class DatabaseManager {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Get all database servers
     */
    public function getDatabaseServers() {
        $sql = "SELECT ds.*, cp.first_name, cp.last_name, cp.company_name 
                FROM database_servers ds 
                LEFT JOIN customer_profiles cp ON ds.customer_id = cp.id 
                ORDER BY ds.server_name";
        return $this->db->fetchAll($sql);
    }
    
    /**
     * Get database server by ID
     */
    public function getDatabaseServer($id) {
        $sql = "SELECT ds.*, cp.first_name, cp.last_name, cp.company_name 
                FROM database_servers ds 
                LEFT JOIN customer_profiles cp ON ds.customer_id = cp.id 
                WHERE ds.id = ?";
        return $this->db->fetch($sql, [$id]);
    }
    
    /**
     * Get databases for a server
     */
    public function getDatabases($serverId = null) {
        $sql = "SELECT d.*, ds.server_name, ds.type as server_type 
                FROM databases d 
                JOIN database_servers ds ON d.server_id = ds.id";
        $params = [];
        
        if ($serverId) {
            $sql .= " WHERE d.server_id = ?";
            $params[] = $serverId;
        }
        
        $sql .= " ORDER BY d.database_name";
        return $this->db->fetchAll($sql, $params);
    }
    
    /**
     * Get database users for a database
     */
    public function getDatabaseUsers($databaseId = null) {
        $sql = "SELECT du.*, d.database_name, ds.server_name 
                FROM database_users du 
                JOIN databases d ON du.database_id = d.id 
                JOIN database_servers ds ON d.server_id = ds.id";
        $params = [];
        
        if ($databaseId) {
            $sql .= " WHERE du.database_id = ?";
            $params[] = $databaseId;
        }
        
        $sql .= " ORDER BY du.username";
        return $this->db->fetchAll($sql, $params);
    }
    
    /**
     * Create new database server
     */
    public function createDatabaseServer($data) {
        $serverData = [
            'server_name' => $data['server_name'],
            'type' => $data['type'],
            'host' => $data['host'],
            'port' => $data['port'] ?? 3306,
            'customer_id' => $data['customer_id'],
            'max_databases' => $data['max_databases'] ?? 100,
            'max_users' => $data['max_users'] ?? 500,
            'status' => 'active'
        ];
        
        return $this->db->insert('database_servers', $serverData);
    }
    
    /**
     * Update database server
     */
    public function updateDatabaseServer($id, $data) {
        $updateData = [];
        
        if (isset($data['server_name'])) {
            $updateData['server_name'] = $data['server_name'];
        }
        
        if (isset($data['host'])) {
            $updateData['host'] = $data['host'];
        }
        
        if (isset($data['port'])) {
            $updateData['port'] = $data['port'];
        }
        
        if (isset($data['max_databases'])) {
            $updateData['max_databases'] = $data['max_databases'];
        }
        
        if (isset($data['max_users'])) {
            $updateData['max_users'] = $data['max_users'];
        }
        
        if (isset($data['status'])) {
            $updateData['status'] = $data['status'];
        }
        
        if (empty($updateData)) {
            return true;
        }
        
        return $this->db->update('database_servers', $updateData, 'id = ?', [$id]);
    }
    
    /**
     * Delete database server
     */
    public function deleteDatabaseServer($id) {
        return $this->db->delete('database_servers', 'id = ?', [$id]);
    }
    
    /**
     * Create new database
     */
    public function createDatabase($data) {
        $databaseData = [
            'server_id' => $data['server_id'],
            'database_name' => $data['database_name'],
            'character_set' => $data['character_set'] ?? 'utf8mb4',
            'collation' => $data['collation'] ?? 'utf8mb4_unicode_ci',
            'quota_mb' => $data['quota_mb'] ?? 1024,
            'customer_id' => $data['customer_id'],
            'status' => 'active'
        ];
        
        $this->db->beginTransaction();
        try {
            $databaseId = $this->db->insert('databases', $databaseData);
            
            // Create actual database on server
            $this->createDatabaseOnServer($data);
            
            $this->db->commit();
            
            return $databaseId;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Update database
     */
    public function updateDatabase($id, $data) {
        $updateData = [];
        
        if (isset($data['database_name'])) {
            $updateData['database_name'] = $data['database_name'];
        }
        
        if (isset($data['character_set'])) {
            $updateData['character_set'] = $data['character_set'];
        }
        
        if (isset($data['collation'])) {
            $updateData['collation'] = $data['collation'];
        }
        
        if (isset($data['quota_mb'])) {
            $updateData['quota_mb'] = $data['quota_mb'];
        }
        
        if (isset($data['status'])) {
            $updateData['status'] = $data['status'];
        }
        
        if (empty($updateData)) {
            return true;
        }
        
        return $this->db->update('databases', $updateData, 'id = ?', [$id]);
    }
    
    /**
     * Delete database
     */
    public function deleteDatabase($id) {
        $database = $this->db->fetch('SELECT * FROM databases WHERE id = ?', [$id]);
        if (!$database) {
            throw new Exception('Database not found');
        }
        
        $this->db->beginTransaction();
        try {
            // Drop actual database on server
            $this->dropDatabaseOnServer($database);
            
            // Delete from database (cascades to users)
            $this->db->delete('databases', 'id = ?', [$id]);
            
            $this->db->commit();
            
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Create database user
     */
    public function createDatabaseUser($data) {
        $userData = [
            'database_id' => $data['database_id'],
            'username' => $data['username'],
            'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
            'host' => $data['host'] ?? '%',
            'privileges' => $data['privileges'] ?? 'SELECT,INSERT,UPDATE,DELETE,CREATE,DROP',
            'status' => 'active'
        ];
        
        $this->db->beginTransaction();
        try {
            $userId = $this->db->insert('database_users', $userData);
            
            // Create user on database server
            $this->createUserOnServer($data);
            
            $this->db->commit();
            
            return $userId;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Update database user
     */
    public function updateDatabaseUser($id, $data) {
        $updateData = [];
        
        if (isset($data['username'])) {
            $updateData['username'] = $data['username'];
        }
        
        if (isset($data['host'])) {
            $updateData['host'] = $data['host'];
        }
        
        if (isset($data['privileges'])) {
            $updateData['privileges'] = $data['privileges'];
        }
        
        if (isset($data['status'])) {
            $updateData['status'] = $data['status'];
        }
        
        if (isset($data['password'])) {
            $updateData['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        
        if (empty($updateData)) {
            return true;
        }
        
        return $this->db->update('database_users', $updateData, 'id = ?', [$id]);
    }
    
    /**
     * Delete database user
     */
    public function deleteDatabaseUser($id) {
        $user = $this->db->fetch('SELECT * FROM database_users WHERE id = ?', [$id]);
        if (!$user) {
            throw new Exception('Database user not found');
        }
        
        $this->db->beginTransaction();
        try {
            // Drop user from database server
            $this->dropUserFromServer($user);
            
            // Delete from database
            $this->db->delete('database_users', 'id = ?', [$id]);
            
            $this->db->commit();
            
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Get database server status
     */
    public function getDatabaseServerStatus($serverId) {
        $server = $this->getDatabaseServer($serverId);
        if (!$server) {
            throw new Exception('Database server not found');
        }
        
        try {
            $connection = new PDO(
                "{$server['type']}:host={$server['host']};port={$server['port']}",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5
                ]
            );
            
            $status = $connection->getAttribute(PDO::ATTR_CONNECTION_STATUS);
            
            return [
                'status' => 'connected',
                'active' => true,
                'version' => $connection->getAttribute(PDO::ATTR_SERVER_VERSION),
                'uptime' => $this->getDatabaseUptime($connection)
            ];
        } catch (PDOException $e) {
            return [
                'status' => 'disconnected',
                'active' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get database statistics
     */
    public function getDatabaseStatistics($databaseId) {
        $database = $this->db->fetch(
            'SELECT d.*, ds.type as server_type, ds.host, ds.port 
             FROM databases d 
             JOIN database_servers ds ON d.server_id = ds.id 
             WHERE d.id = ?', 
            [$databaseId]
        );
        
        if (!$database) {
            throw new Exception('Database not found');
        }
        
        try {
            $connection = new PDO(
                "{$database['server_type']}:host={$database['host']};port={$database['port']};dbname={$database['database_name']}",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]
            );
            
            $stats = [];
            
            if ($database['server_type'] === 'mysql') {
                $stats = $this->getMySQLStatistics($connection, $database['database_name']);
            } elseif ($database['server_type'] === 'pgsql') {
                $stats = $this->getPostgreSQLStatistics($connection, $database['database_name']);
            }
            
            return $stats;
        } catch (PDOException $e) {
            throw new Exception('Unable to connect to database: ' . $e->getMessage());
        }
    }
    
    /**
     * Private helper methods
     */
    private function createDatabaseOnServer($data) {
        $server = $this->getDatabaseServer($data['server_id']);
        
        try {
            $connection = new PDO(
                "{$server['type']}:host={$server['host']};port={$server['port']}",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]
            );
            
            $charset = $data['character_set'] ?? 'utf8mb4';
            $collation = $data['collation'] ?? 'utf8mb4_unicode_ci';
            
            $sql = "CREATE DATABASE `{$data['database_name']}` CHARACTER SET {$charset} COLLATE {$collation}";
            $connection->exec($sql);
            
        } catch (PDOException $e) {
            throw new Exception('Failed to create database: ' . $e->getMessage());
        }
    }
    
    private function dropDatabaseOnServer($database) {
        $server = $this->getDatabaseServer($database['server_id']);
        
        try {
            $connection = new PDO(
                "{$server['type']}:host={$server['host']};port={$server['port']}",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]
            );
            
            $sql = "DROP DATABASE IF EXISTS `{$database['database_name']}`";
            $connection->exec($sql);
            
        } catch (PDOException $e) {
            throw new Exception('Failed to drop database: ' . $e->getMessage());
        }
    }
    
    private function createUserOnServer($data) {
        $database = $this->getDatabase($data['database_id']);
        $server = $this->getDatabaseServer($database['server_id']);
        
        try {
            $connection = new PDO(
                "{$server['type']}:host={$server['host']};port={$server['port']}",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]
            );
            
            $password = $data['password'];
            $host = $data['host'] ?? '%';
            
            $sql = "CREATE USER '{$data['username']}'@'{$host}' IDENTIFIED BY '{$password}'";
            $connection->exec($sql);
            
            // Grant privileges
            $sql = "GRANT {$data['privileges']} ON `{$database['database_name']}`.* TO '{$data['username']}'@'{$host}'";
            $connection->exec($sql);
            
            $connection->exec('FLUSH PRIVILEGES');
            
        } catch (PDOException $e) {
            throw new Exception('Failed to create user: ' . $e->getMessage());
        }
    }
    
    private function dropUserFromServer($user) {
        $database = $this->getDatabase($user['database_id']);
        $server = $this->getDatabaseServer($database['server_id']);
        
        try {
            $connection = new PDO(
                "{$server['type']}:host={$server['host']};port={$server['port']}",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]
            );
            
            $sql = "DROP USER IF EXISTS '{$user['username']}'@'{$user['host']}'";
            $connection->exec($sql);
            
            $connection->exec('FLUSH PRIVILEGES');
            
        } catch (PDOException $e) {
            throw new Exception('Failed to drop user: ' . $e->getMessage());
        }
    }
    
    private function getMySQLStatistics($connection, $databaseName) {
        $stats = [];
        
        // Table count
        $stmt = $connection->query("SELECT COUNT(*) as table_count FROM information_schema.tables WHERE table_schema = '{$databaseName}'");
        $stats['table_count'] = $stmt->fetch()['table_count'];
        
        // Total size
        $stmt = $connection->query("SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb FROM information_schema.tables WHERE table_schema = '{$databaseName}'");
        $result = $stmt->fetch();
        $stats['size_mb'] = $result['size_mb'] ?: 0;
        
        // Row count estimate
        $stmt = $connection->query("SELECT SUM(table_rows) as row_count FROM information_schema.tables WHERE table_schema = '{$databaseName}'");
        $result = $stmt->fetch();
        $stats['row_count'] = $result['row_count'] ?: 0;
        
        return $stats;
    }
    
    private function getPostgreSQLStatistics($connection, $databaseName) {
        $stats = [];
        
        // Table count
        $stmt = $connection->query("SELECT COUNT(*) as table_count FROM information_schema.tables WHERE table_schema = 'public'");
        $stats['table_count'] = $stmt->fetch()['table_count'];
        
        // Database size
        $stmt = $connection->query("SELECT pg_size_pretty(pg_database_size('{$databaseName}')) as size");
        $result = $stmt->fetch();
        $stats['size_mb'] = $result['size'] ?: 'Unknown';
        
        return $stats;
    }
    
    private function getDatabaseUptime($connection) {
        try {
            $stmt = $connection->query('SELECT @@GLOBAL.UPTIME as uptime');
            $result = $stmt->fetch();
            
            if ($result && $result['uptime']) {
                $seconds = $result['uptime'];
                $days = floor($seconds / 86400);
                $hours = floor(($seconds % 86400) / 3600);
                $minutes = floor(($seconds % 3600) / 60);
                
                return sprintf('%dd %dh %dm', $days, $hours, $minutes);
            }
        } catch (PDOException $e) {
            // Uptime query failed
        }
        
        return 'Unknown';
    }
}
?>
