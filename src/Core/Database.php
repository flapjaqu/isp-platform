<?php
/**
 * ISP-Core Database
 * Simple, secure database abstraction layer
 * K.I.S.S. Principle - Keep It Simple, Stupid
 */

namespace ISP\Core;

use PDO;
use PDOException;
use Exception;

class Database {
    private static ?PDO $instance = null;
    private array $config = [];
    
    public function __construct(array $config) {
        $this->config = $config;
    }
    
    /**
     * Get database instance (Singleton)
     */
    public static function getInstance(array $config = null): PDO {
        if (self::$instance === null) {
            if ($config === null) {
                throw new Exception('Database configuration required for first time');
            }
            
            self::$instance = self::createConnection($config);
        }
        
        return self::$instance;
    }
    
    /**
     * Create database connection
     */
    private static function createConnection(array $config): PDO {
        $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']};charset=utf8mb4";
        
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => $config['persistent'] ?? false,
        ];
        
        try {
            $pdo = new PDO($dsn, $config['username'], $config['password'], $options);
            
            // Set strict mode and other security settings
            $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
            $pdo->exec("SET NAMES utf8mb4");
            
            return $pdo;
        } catch (PDOException $e) {
            throw new Exception('Database connection failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Execute query and return results
     */
    public static function query(string $sql, array $params = []): array {
        $stmt = self::execute($sql, $params);
        return $stmt->fetchAll();
    }
    
    /**
     * Execute query and return single result
     */
    public static function queryOne(string $sql, array $params = []): ?array {
        $stmt = self::execute($sql, $params);
        $result = $stmt->fetch();
        return $result !== false ? $result : null;
    }
    
    /**
     * Execute query and return single column
     */
    public static function queryColumn(string $sql, array $params = [], int $column = 0): mixed {
        $stmt = self::execute($sql, $params);
        return $stmt->fetchColumn($column);
    }
    
    /**
     * Execute INSERT query and return last insert ID
     */
    public static function insert(string $table, array $data): int {
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})";
        
        self::execute($sql, array_values($data));
        return (int) self::getInstance()->lastInsertId();
    }
    
    /**
     * Execute UPDATE query
     */
    public static function update(string $table, array $data, array $where, array $whereParams = []): int {
        $set = [];
        $params = [];
        
        foreach ($data as $column => $value) {
            $set[] = "{$column} = ?";
            $params[] = $value;
        }
        
        $sql = "UPDATE {$table} SET " . implode(', ', $set) . " WHERE {$where}";
        $params = array_merge($params, $whereParams);
        
        $stmt = self::execute($sql, $params);
        return $stmt->rowCount();
    }
    
    /**
     * Execute DELETE query
     */
    public static function delete(string $table, array $where, array $params = []): int {
        $sql = "DELETE FROM {$table} WHERE {$where}";
        $stmt = self::execute($sql, $params);
        return $stmt->rowCount();
    }
    
    /**
     * Execute prepared statement
     */
    private static function execute(string $sql, array $params = []): \PDOStatement {
        try {
            $stmt = self::getInstance()->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            throw new Exception('Query failed: ' . $e->getMessage() . ' SQL: ' . $sql);
        }
    }
    
    /**
     * Begin transaction
     */
    public static function beginTransaction(): bool {
        return self::getInstance()->beginTransaction();
    }
    
    /**
     * Commit transaction
     */
    public static function commit(): bool {
        return self::getInstance()->commit();
    }
    
    /**
     * Rollback transaction
     */
    public static function rollback(): bool {
        return self::getInstance()->rollBack();
    }
    
    /**
     * Get table structure
     */
    public static function describeTable(string $table): array {
        $sql = "DESCRIBE {$table}";
        return self::query($sql);
    }
    
    /**
     * Check if table exists
     */
    public static function tableExists(string $table): bool {
        $sql = "SHOW TABLES LIKE ?";
        $result = self::queryOne($sql, [$table]);
        return !empty($result);
    }
    
    /**
     * Get last error
     */
    public static function getError(): array {
        $pdo = self::getInstance();
        return [
            'code' => $pdo->errorCode(),
            'info' => $pdo->errorInfo()
        ];
    }
    
    /**
     * Escape identifier (table name, column name)
     */
    public static function escapeIdentifier(string $identifier): string {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }
    
    /**
     * Build WHERE clause from array
     */
    public static function buildWhere(array $conditions): array {
        $where = [];
        $params = [];
        
        foreach ($conditions as $column => $value) {
            if (is_array($value)) {
                // IN clause
                $placeholders = implode(',', array_fill(0, count($value), '?'));
                $where[] = self::escapeIdentifier($column) . " IN ({$placeholders})";
                $params = array_merge($params, $value);
            } elseif ($value === null) {
                // IS NULL
                $where[] = self::escapeIdentifier($column) . " IS NULL";
            } else {
                // Simple equality
                $where[] = self::escapeIdentifier($column) . " = ?";
                $params[] = $value;
            }
        }
        
        return [
            'where' => empty($where) ? '1' : implode(' AND ', $where),
            'params' => $params
        ];
    }
    
    /**
     * Close connection
     */
    public static function close(): void {
        self::$instance = null;
    }
}
