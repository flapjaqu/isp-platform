<?php
/**
 * Role-Based Access Control (RBAC) Class
 * Handles permissions and role management
 * Phase 1 MVP Foundation Deliverable
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

class RBAC {
    private $db;
    private static $permissions = null;
    private static $rolePermissions = null;
    
    public function __construct() {
        $this->db = Database::getInstance();
        $this->loadPermissions();
    }
    
    /**
     * Load all permissions and role permissions into memory
     */
    private function loadPermissions(): void {
        if (self::$permissions === null) {
            $sql = "SELECT * FROM permissions ORDER BY resource, permission";
            self::$permissions = $this->db->fetchAll($sql);
        }
        
        if (self::$rolePermissions === null) {
            $sql = "SELECT rp.*, p.resource, p.permission 
                    FROM role_permissions rp 
                    JOIN permissions p ON rp.permission_id = p.id";
            $results = $this->db->fetchAll($sql);
            
            self::$rolePermissions = [];
            foreach ($results as $result) {
                self::$rolePermissions[$result['role']][$result['resource']][] = $result['permission'];
            }
        }
    }
    
    /**
     * Check if a user has permission for a specific action on a resource
     */
    public function hasPermission(int $userId, string $resource, string $permission): bool {
        // Get user's role
        $sql = "SELECT role FROM users WHERE id = ?";
        $user = $this->db->fetch($sql, [$userId]);
        
        if (!$user) {
            return false;
        }
        
        $role = $user['role'];
        
        // Admin has all permissions
        if ($role === 'admin') {
            return true;
        }
        
        // Check role permissions
        return isset(self::$rolePermissions[$role][$resource]) && 
               in_array($permission, self::$rolePermissions[$role][$resource]);
    }
    
    /**
     * Check if current session user has permission
     */
    public function currentUserHasPermission(string $resource, string $permission): bool {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        return $this->hasPermission($_SESSION['user_id'], $resource, $permission);
    }
    
    /**
     * Get all permissions for a role
     */
    public function getRolePermissions(string $role): array {
        return self::$rolePermissions[$role] ?? [];
    }
    
    /**
     * Get all permissions for a user
     */
    public function getUserPermissions(int $userId): array {
        $sql = "SELECT role FROM users WHERE id = ?";
        $user = $this->db->fetch($sql, [$userId]);
        
        if (!$user) {
            return [];
        }
        
        return $this->getRolePermissions($user['role']);
    }
    
    /**
     * Grant permission to a role
     */
    public function grantPermission(string $role, string $resource, string $permission): bool {
        // Get permission ID
        $sql = "SELECT id FROM permissions WHERE resource = ? AND permission = ?";
        $perm = $this->db->fetch($sql, [$resource, $permission]);
        
        if (!$perm) {
            // Create permission if it doesn't exist
            $sql = "INSERT INTO permissions (resource, permission, description) VALUES (?, ?, ?)";
            $this->db->execute($sql, [$resource, $permission, "Access to $permission on $resource"]);
            $perm = $this->db->fetch($sql, [$resource, $permission]);
        }
        
        // Grant to role
        $sql = "INSERT IGNORE INTO role_permissions (role, permission_id) VALUES (?, ?)";
        $this->db->execute($sql, [$role, $perm['id']]);
        
        // Refresh cache
        self::$rolePermissions = null;
        $this->loadPermissions();
        
        return true;
    }
    
    /**
     * Revoke permission from a role
     */
    public function revokePermission(string $role, string $resource, string $permission): bool {
        $sql = "DELETE rp FROM role_permissions rp 
                JOIN permissions p ON rp.permission_id = p.id 
                WHERE rp.role = ? AND p.resource = ? AND p.permission = ?";
        
        $result = $this->db->execute($sql, [$role, $resource, $permission]);
        
        // Refresh cache
        self::$rolePermissions = null;
        $this->loadPermissions();
        
        return $result->rowCount() > 0;
    }
    
    /**
     * Get all available resources
     */
    public function getResources(): array {
        $sql = "SELECT DISTINCT resource FROM permissions ORDER BY resource";
        $results = $this->db->fetchAll($sql);
        
        return array_column($results, 'resource');
    }
    
    /**
     * Get all permissions for a resource
     */
    public function getResourcePermissions(string $resource): array {
        $sql = "SELECT permission, description FROM permissions WHERE resource = ? ORDER BY permission";
        return $this->db->fetchAll($sql, [$resource]);
    }
    
    /**
     * Initialize default permissions and roles
     */
    public function initializeDefaults(): void {
        // Define default permissions
        $defaultPermissions = [
            'customers' => ['read', 'create', 'update', 'delete'],
            'services' => ['read', 'create', 'update', 'delete'],
            'billing' => ['read', 'create', 'update'],
            'payments' => ['read', 'create', 'update'],
            'support' => ['read', 'create', 'update', 'delete'],
            'reports' => ['read'],
            'settings' => ['read', 'update'],
            'admin' => ['read', 'create', 'update', 'delete']
        ];
        
        // Insert permissions
        foreach ($defaultPermissions as $resource => $permissions) {
            foreach ($permissions as $permission) {
                $sql = "INSERT IGNORE INTO permissions (resource, permission, description) 
                        VALUES (?, ?, ?)";
                $this->db->execute($sql, [
                    $resource, 
                    $permission, 
                    ucfirst($permission) . " " . ucfirst($resource)
                ]);
            }
        }
        
        // Define role permissions
        $rolePermissions = [
            'admin' => $defaultPermissions, // Admin has all permissions
            'support' => [
                'customers' => ['read', 'update'],
                'services' => ['read', 'update'],
                'billing' => ['read'],
                'payments' => ['read'],
                'support' => ['read', 'create', 'update'],
                'reports' => ['read']
            ],
            'installer' => [
                'customers' => ['read'],
                'services' => ['read', 'update'],
                'support' => ['read', 'create']
            ],
            'readonly' => [
                'customers' => ['read'],
                'services' => ['read'],
                'billing' => ['read'],
                'payments' => ['read'],
                'support' => ['read'],
                'reports' => ['read']
            ]
        ];
        
        // Grant permissions to roles
        foreach ($rolePermissions as $role => $resources) {
            foreach ($resources as $resource => $permissions) {
                foreach ($permissions as $permission) {
                    $this->grantPermission($role, $resource, $permission);
                }
            }
        }
    }
    
    /**
     * Check if role exists
     */
    public function roleExists(string $role): bool {
        $sql = "SELECT 1 FROM users WHERE role = ? LIMIT 1";
        $result = $this->db->fetch($sql, [$role]);
        return !empty($result);
    }
    
    /**
     * Get permission matrix for admin interface
     */
    public function getPermissionMatrix(): array {
        $matrix = [];
        $roles = ['admin', 'support', 'installer', 'readonly'];
        $resources = $this->getResources();
        
        foreach ($roles as $role) {
            $matrix[$role] = [];
            foreach ($resources as $resource) {
                $permissions = $this->getResourcePermissions($resource);
                $matrix[$role][$resource] = [];
                
                foreach ($permissions as $perm) {
                    $matrix[$role][$resource][$perm['permission']] = 
                        in_array($perm['permission'], $this->getRolePermissions($role)[$resource] ?? []);
                }
            }
        }
        
        return $matrix;
    }
}
