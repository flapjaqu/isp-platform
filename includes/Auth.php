<?php
/**
 * Authentication Class
 * Handles user authentication, sessions, and security
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/classes/AuditLog.php';
require_once __DIR__ . '/classes/RBAC.php';

class Auth {
    private $db;
    private $maxAttempts;
    private $lockoutTime;
    private $auditLog;
    private $rbac;
    
    public function __construct() {
        $this->db = Database::getInstance();
        $this->maxAttempts = MAX_LOGIN_ATTEMPTS;
        $this->lockoutTime = LOGIN_LOCKOUT_TIME;
        $this->auditLog = new AuditLog();
        $this->rbac = new RBAC();
        
        // Start secure session
        if (session_status() === PHP_SESSION_NONE) {
            session_name(SESSION_NAME);
            session_start();
        }
    }
    
    /**
     * Login user with username/email and password
     */
    public function login($username, $password) {
        // Check if user is locked out
        if ($this->isLockedOut($username)) {
            return ['success' => false, 'message' => 'Account temporarily locked due to too many failed attempts'];
        }
        
        // Get user from database
        $sql = "SELECT id, username, email, password_hash, first_name, last_name, role, status FROM users 
                WHERE username = ? OR email = ? LIMIT 1";
        $user = $this->db->fetch($sql, [$username, $username]);
        
        if (!$user) {
            $this->recordFailedAttempt($username);
            // Log failed login for unknown user
            $this->auditLog->logAuth(0, 'login_failed', false, "Invalid username: $username");
            return ['success' => false, 'message' => 'Invalid username or password'];
        }
        
        // Check account status
        if ($user['status'] !== 'active') {
            // Log failed login for inactive account
            $this->auditLog->logAuth($user['id'], 'login_failed', false, "Account not active: {$user['status']}");
            return ['success' => false, 'message' => 'Account is not active'];
        }
        
        // Verify password
        if (!password_verify($password, $user['password_hash'])) {
            $this->recordFailedAttempt($username);
            // Log failed login for wrong password
            $this->auditLog->logAuth($user['id'], 'login_failed', false, 'Invalid password');
            return ['success' => false, 'message' => 'Invalid username or password'];
        }
        
        // Clear failed attempts
        $this->clearFailedAttempts($username);
        
        // Set session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['first_name'] = $user['first_name'];
        $_SESSION['last_name'] = $user['last_name'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['logged_in'] = true;
        $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
        $_SESSION['last_activity'] = time();
        
        // Update last login
        $this->updateLastLogin($user['id']);
        
        // Log successful login
        $this->auditLog->logAuth($user['id'], 'login', true, 'Successful login');
        
        return [
            'success' => true, 
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'email' => $user['email'],
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'role' => $user['role']
            ]
        ];
    }
    
    /**
     * Logout user
     */
    public function logout() {
        $userId = $_SESSION['user_id'] ?? null;
        
        // Destroy session
        $_SESSION = array();
        
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        session_destroy();
        
        // Log logout if we had a user
        if ($userId) {
            $this->auditLog->logAuth($userId, 'logout', true, 'User logged out');
        }
        
        return ['success' => true, 'message' => 'Logged out successfully'];
    }
    
    /**
     * Check if user is logged in
     */
    public function isLoggedIn() {
        if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
            return false;
        }
        
        // Check session timeout
        if (time() - $_SESSION['last_activity'] > SESSION_LIFETIME) {
            $this->logout();
            return false;
        }
        
        // Check IP and user agent
        if ($_SESSION['ip_address'] !== $_SERVER['REMOTE_ADDR'] || 
            $_SESSION['user_agent'] !== $_SERVER['HTTP_USER_AGENT']) {
            $this->logout();
            return false;
        }
        
        // Update last activity
        $_SESSION['last_activity'] = time();
        
        return true;
    }
    
    /**
     * Get current user data
     */
    public function getCurrentUser() {
        if (!$this->isLoggedIn()) {
            return null;
        }
        
        return [
            'id' => $_SESSION['user_id'],
            'username' => $_SESSION['username'],
            'email' => $_SESSION['email'],
            'first_name' => $_SESSION['first_name'],
            'last_name' => $_SESSION['last_name'],
            'role' => $_SESSION['role']
        ];
    }
    
    /**
     * Check if user has specific role
     */
    public function hasRole($role) {
        $user = $this->getCurrentUser();
        return $user && $user['role'] === $role;
    }
    
    /**
     * Check if user is admin
     */
    public function isAdmin() {
        return $this->hasRole('admin');
    }
    
    /**
     * Require authentication
     */
    public function requireAuth() {
        if (!$this->isLoggedIn()) {
            header('HTTP/1.0 401 Unauthorized');
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Authentication required']);
            exit;
        }
    }
    
    /**
     * Require specific permission
     */
    public function requirePermission($resource, $permission) {
        $this->requireAuth();
        
        if (!$this->rbac->currentUserHasPermission($resource, $permission)) {
            // Log permission denial
            $this->auditLog->logPermissionCheck(
                $_SESSION['user_id'],
                $resource,
                $permission,
                false
            );
            
            header('HTTP/1.0 403 Forbidden');
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Insufficient permissions']);
            } else {
                include '../templates/403.php';
            }
            exit;
        }
        
        // Log permission grant
        $this->auditLog->logPermissionCheck(
            $_SESSION['user_id'],
            $resource,
            $permission,
            true
        );
    }
    
    /**
     * Check if current user has permission (non-blocking)
     */
    public function canAccess($resource, $permission) {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        return $this->rbac->currentUserHasPermission($resource, $permission);
    }
    
    /**
     * Require specific role
     */
    public function requireRole($role) {
        $this->requireAuth();
        
        if (!$this->hasRole($role)) {
            header('HTTP/1.0 403 Forbidden');
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Insufficient permissions']);
            exit;
        }
    }
    
    /**
     * Hash password
     */
    public function hashPassword($password) {
        return password_hash($password, PASSWORD_ARGON2ID);
    }
    
    /**
     * Verify password
     */
    public function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    /**
     * Check if account is locked out
     */
    private function isLockedOut($username) {
        $sql = "SELECT COUNT(*) as attempts, MAX(created_at) as last_attempt 
                FROM login_attempts 
                WHERE username = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)";
        $result = $this->db->fetch($sql, [$username, $this->lockoutTime]);
        
        if ($result['attempts'] >= $this->maxAttempts) {
            $lastAttempt = strtotime($result['last_attempt']);
            $unlockTime = $lastAttempt + $this->lockoutTime;
            
            if (time() < $unlockTime) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Record failed login attempt
     */
    private function recordFailedAttempt($username) {
        $sql = "INSERT INTO login_attempts (username, ip_address, user_agent, created_at) 
                VALUES (?, ?, ?, NOW())";
        $this->db->query($sql, [
            $username,
            $_SERVER['REMOTE_ADDR'],
            $_SERVER['HTTP_USER_AGENT']
        ]);
    }
    
    /**
     * Clear failed login attempts
     */
    private function clearFailedAttempts($username) {
        $sql = "DELETE FROM login_attempts WHERE username = ?";
        $this->db->query($sql, [$username]);
    }
    
    /**
     * Update last login time
     */
    private function updateLastLogin($userId) {
        $sql = "UPDATE users SET last_login = NOW() WHERE id = ?";
        $this->db->query($sql, [$userId]);
    }
    
    /**
     * Generate CSRF token
     */
    public function generateCSRFToken() {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    /**
     * Verify CSRF token
     */
    public function verifyCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    /**
     * Sanitize input
     */
    public function sanitize($input) {
        if (is_array($input)) {
            return array_map([$this, 'sanitize'], $input);
        }
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }
}
?>
