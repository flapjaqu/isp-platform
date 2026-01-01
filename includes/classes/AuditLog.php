<?php
/**
 * Audit Logging Class
 * Tracks all user actions for security and compliance
 * Phase 1 MVP Foundation Deliverable
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

class AuditLog {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Log an action with full context
     */
    public function log(array $data): void {
        $required = ['user_id', 'action', 'resource_type'];
        foreach ($required as $field) {
            if (!isset($data[$field])) {
                throw new InvalidArgumentException("Missing required field: $field");
            }
        }
        
        $sql = "INSERT INTO audit_log (
            user_id, action, resource_type, resource_id, 
            old_values, new_values, ip_address, user_agent,
            session_id, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        
        $params = [
            $data['user_id'],
            $data['action'],
            $data['resource_type'],
            $data['resource_id'] ?? null,
            $data['old_values'] ? json_encode($data['old_values']) : null,
            $data['new_values'] ? json_encode($data['new_values']) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null,
            session_id() ?: null
        ];
        
        $this->db->execute($sql, $params);
    }
    
    /**
     * Get audit trail for a specific resource
     */
    public function getResourceHistory(string $resourceType, int $resourceId, int $limit = 100): array {
        $sql = "SELECT al.*, u.username, u.first_name, u.last_name
                FROM audit_log al
                LEFT JOIN users u ON al.user_id = u.id
                WHERE al.resource_type = ? AND al.resource_id = ?
                ORDER BY al.created_at DESC
                LIMIT ?";
        
        return $this->db->fetchAll($sql, [$resourceType, $resourceId, $limit]);
    }
    
    /**
     * Get audit trail for a specific user
     */
    public function getUserHistory(int $userId, int $limit = 100): array {
        $sql = "SELECT al.*, u.username, u.first_name, u.last_name
                FROM audit_log al
                LEFT JOIN users u ON al.user_id = u.id
                WHERE al.user_id = ?
                ORDER BY al.created_at DESC
                LIMIT ?";
        
        return $this->db->fetchAll($sql, [$userId, $limit]);
    }
    
    /**
     * Get recent audit entries with filtering
     */
    public function getRecent(array $filters = [], int $limit = 50): array {
        $sql = "SELECT al.*, u.username, u.first_name, u.last_name
                FROM audit_log al
                LEFT JOIN users u ON al.user_id = u.id
                WHERE 1=1";
        
        $params = [];
        
        if (!empty($filters['action'])) {
            $sql .= " AND al.action = ?";
            $params[] = $filters['action'];
        }
        
        if (!empty($filters['resource_type'])) {
            $sql .= " AND al.resource_type = ?";
            $params[] = $filters['resource_type'];
        }
        
        if (!empty($filters['user_id'])) {
            $sql .= " AND al.user_id = ?";
            $params[] = $filters['user_id'];
        }
        
        if (!empty($filters['date_from'])) {
            $sql .= " AND al.created_at >= ?";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $sql .= " AND al.created_at <= ?";
            $params[] = $filters['date_to'];
        }
        
        $sql .= " ORDER BY al.created_at DESC LIMIT ?";
        $params[] = $limit;
        
        return $this->db->fetchAll($sql, $params);
    }
    
    /**
     * Get audit statistics
     */
    public function getStatistics(array $filters = []): array {
        $sql = "SELECT 
                    COUNT(*) as total_entries,
                    COUNT(DISTINCT user_id) as unique_users,
                    COUNT(DISTINCT resource_type) as resource_types,
                    DATE(created_at) as date
                FROM audit_log
                WHERE 1=1";
        
        $params = [];
        
        if (!empty($filters['date_from'])) {
            $sql .= " AND created_at >= ?";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $sql .= " AND created_at <= ?";
            $params[] = $filters['date_to'];
        }
        
        $sql .= " GROUP BY DATE(created_at) ORDER BY date DESC LIMIT 30";
        
        return $this->db->fetchAll($sql, $params);
    }
    
    /**
     * Helper method to log CRUD operations
     */
    public function logCrud(int $userId, string $action, string $resourceType, int $resourceId, array $oldData = null, array $newData = null): void {
        $this->log([
            'user_id' => $userId,
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'old_values' => $oldData,
            'new_values' => $newData
        ]);
    }
    
    /**
     * Helper method to log authentication events
     */
    public function logAuth(int $userId, string $action, bool $success = true, string $details = null): void {
        $this->log([
            'user_id' => $userId,
            'action' => $action,
            'resource_type' => 'auth',
            'new_values' => [
                'success' => $success,
                'details' => $details,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
            ]
        ]);
    }
    
    /**
     * Helper method to log permission checks
     */
    public function logPermissionCheck(int $userId, string $resource, string $permission, bool $granted): void {
        $this->log([
            'user_id' => $userId,
            'action' => $granted ? 'permission_granted' : 'permission_denied',
            'resource_type' => 'permission',
            'new_values' => [
                'resource' => $resource,
                'permission' => $permission,
                'granted' => $granted
            ]
        ]);
    }
    
    /**
     * Cleanup old audit logs (for maintenance)
     */
    public function cleanup(int $daysToKeep = 365): int {
        $sql = "DELETE FROM audit_log WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)";
        $result = $this->db->execute($sql, [$daysToKeep]);
        return $result->rowCount();
    }
}
