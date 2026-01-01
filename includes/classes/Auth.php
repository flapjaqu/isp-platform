<?php
/**
 * Authentication and Authorization Class
 * Handles user authentication, sessions, and role-based access control
 */

class Auth {
    private $pdo;
    private $user = null;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->checkSession();
    }
    
    /**
     * Check if user is logged in
     */
    private function checkSession() {
        if (isset($_SESSION['user_id'])) {
            $this->user = $this->getUserById($_SESSION['user_id']);
            if (!$this->user || $this->user['status'] !== 'active') {
                $this->logout();
            }
        }
    }
    
    /**
     * Login user with username/email and password
     */
    public function login($username, $password, $remember = false) {
        // Check for login attempts
        if ($this->isLockedOut()) {
            return ['success' => false, 'message' => 'Account temporarily locked due to too many failed attempts.'];
        }
        
        // Find user by username or email
        $stmt = $this->pdo->prepare("
            SELECT id, username, email, password_hash, first_name, last_name, 
                   role, status, last_login 
            FROM users 
            WHERE (username = ? OR email = ?) AND status = 'active'
        ");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->recordFailedAttempt();
            return ['success' => false, 'message' => 'Invalid username or password.'];
        }
        
        // Successful login
        $this->user = $user;
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['login_time'] = time();
        
        // Update last login
        $stmt = $this->pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $stmt->execute([$user['id']]);
        
        // Clear failed attempts
        $this->clearFailedAttempts();
        
        // Log successful login
        $this->logActivity('login', 'User logged in', $user['id']);
        
        return ['success' => true, 'user' => $this->getUserData()];
    }
    
    /**
     * Logout user
     */
    public function logout() {
        if ($this->isLoggedIn()) {
            $this->logActivity('logout', 'User logged out', $this->user['id']);
        }
        
        $_SESSION = [];
        session_destroy();
        $this->user = null;
        
        // Clear session cookie
        if (isset($_COOKIE[SESSION_NAME])) {
            setcookie(SESSION_NAME, '', time() - 3600, '/');
        }
    }
    
    /**
     * Check if user is logged in
     */
    public function isLoggedIn() {
        return $this->user !== null;
    }
    
    /**
     * Get current user data
     */
    public function getUser() {
        return $this->user;
    }
    
    /**
     * Get user data for display (without sensitive info)
     */
    public function getUserData() {
        if (!$this->user) {
            return null;
        }
        
        return [
            'id' => $this->user['id'],
            'username' => $this->user['username'],
            'email' => $this->user['email'],
            'first_name' => $this->user['first_name'],
            'last_name' => $this->user['last_name'],
            'role' => $this->user['role'],
            'last_login' => $this->user['last_login']
        ];
    }
    
    /**
     * Get user by ID
     */
    private function getUserById($id) {
        $stmt = $this->pdo->prepare("
            SELECT id, username, email, password_hash, first_name, last_name, 
                   role, status, last_login 
            FROM users 
            WHERE id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
    
    /**
     * Check if user has specific role
     */
    public function hasRole($role) {
        if (!$this->user) {
            return false;
        }
        
        $role_hierarchy = [
            'admin' => 4,
            'support' => 3,
            'installer' => 2,
            'customer' => 1,
            'readonly' => 0
        ];
        
        return $role_hierarchy[$this->user['role']] >= $role_hierarchy[$role];
    }
    
    /**
     * Check if user can access specific resource
     */
    public function canAccess($resource, $action = 'read') {
        if (!$this->user) {
            return false;
        }
        
        $permissions = [
            'admin' => [
                'customers' => ['create', 'read', 'update', 'delete'],
                'services' => ['create', 'read', 'update', 'delete'],
                'billing' => ['create', 'read', 'update', 'delete'],
                'support' => ['create', 'read', 'update', 'delete'],
                'reports' => ['read'],
                'system' => ['read', 'update']
            ],
            'support' => [
                'customers' => ['read', 'update'],
                'services' => ['read', 'update'],
                'billing' => ['read'],
                'support' => ['create', 'read', 'update'],
                'reports' => ['read']
            ],
            'installer' => [
                'customers' => ['read'],
                'services' => ['read', 'update'],
                'support' => ['create', 'read', 'update']
            ],
            'customer' => [
                'customers' => ['read'],
                'services' => ['read'],
                'billing' => ['read'],
                'support' => ['create', 'read']
            ],
            'readonly' => [
                'customers' => ['read'],
                'services' => ['read'],
                'billing' => ['read'],
                'support' => ['read'],
                'reports' => ['read']
            ]
        ];
        
        return isset($permissions[$this->user['role']][$resource]) && 
               in_array($action, $permissions[$this->user['role']][$resource]);
    }
    
    /**
     * Require authentication
     */
    public function requireAuth() {
        if (!$this->isLoggedIn()) {
            redirect('/login.php');
        }
    }
    
    /**
     * Require specific role
     */
    public function requireRole($role) {
        $this->requireAuth();
        
        if (!$this->hasRole($role)) {
            http_response_code(403);
            echo "Access denied. Insufficient permissions.";
            exit;
        }
    }
    
    /**
     * Require permission to access resource
     */
    public function requirePermission($resource, $action = 'read') {
        $this->requireAuth();
        
        if (!$this->canAccess($resource, $action)) {
            http_response_code(403);
            echo "Access denied. Insufficient permissions.";
            exit;
        }
    }
    
    /**
     * Check if account is locked out due to failed attempts
     */
    private function isLockedOut() {
        $ip = $_SERVER['REMOTE_ADDR'];
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as attempts 
            FROM login_attempts 
            WHERE ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)
        ");
        $stmt->execute([$ip, LOGIN_LOCKOUT_TIME]);
        $result = $stmt->fetch();
        
        return $result['attempts'] >= MAX_LOGIN_ATTEMPTS;
    }
    
    /**
     * Record failed login attempt
     */
    private function recordFailedAttempt() {
        $ip = $_SERVER['REMOTE_ADDR'];
        $stmt = $this->pdo->prepare("
            INSERT INTO login_attempts (ip_address, created_at) 
            VALUES (?, NOW())
        ");
        $stmt->execute([$ip]);
        
        // Clean old attempts
        $stmt = $this->pdo->prepare("
            DELETE FROM login_attempts 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL ? SECOND)
        ");
        $stmt->execute([LOGIN_LOCKOUT_TIME]);
    }
    
    /**
     * Clear failed login attempts
     */
    private function clearFailedAttempts() {
        $ip = $_SERVER['REMOTE_ADDR'];
        $stmt = $this->pdo->prepare("
            DELETE FROM login_attempts 
            WHERE ip_address = ?
        ");
        $stmt->execute([$ip]);
    }
    
    /**
     * Log user activity
     */
    private function logActivity($action, $description, $user_id = null) {
        $stmt = $this->pdo->prepare("
            INSERT INTO audit_log (user_id, action, table_name, record_id, ip_address, user_agent, created_at)
            VALUES (?, ?, 'users', ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $user_id,
            $action,
            $user_id,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }
    
    /**
     * Create password reset token
     */
    public function createPasswordReset($email) {
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE email = ? AND status = 'active'");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'Email not found.'];
        }
        
        // Delete existing tokens
        $stmt = $this->pdo->prepare("DELETE FROM password_resets WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        
        // Create new token
        $token = bin2hex(random_bytes(TOKEN_LENGTH));
        $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour
        
        $stmt = $this->pdo->prepare("
            INSERT INTO password_resets (user_id, token, expires_at, created_at) 
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->execute([$user['id'], $token, $expires]);
        
        return ['success' => true, 'token' => $token];
    }
    
    /**
     * Verify password reset token
     */
    public function verifyPasswordReset($token) {
        $stmt = $this->pdo->prepare("
            SELECT pr.user_id, u.email 
            FROM password_resets pr
            JOIN users u ON pr.user_id = u.id
            WHERE pr.token = ? AND pr.expires_at > NOW() AND pr.used = 0
        ");
        $stmt->execute([$token]);
        $result = $stmt->fetch();
        
        return $result ? $result : false;
    }
    
    /**
     * Reset password
     */
    public function resetPassword($token, $password) {
        $reset = $this->verifyPasswordReset($token);
        
        if (!$reset) {
            return ['success' => false, 'message' => 'Invalid or expired token.'];
        }
        
        // Hash new password
        $password_hash = password_hash($password, HASH_ALGO, ['cost' => HASH_COST]);
        
        // Update password
        $stmt = $this->pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->execute([$password_hash, $reset['user_id']]);
        
        // Mark token as used
        $stmt = $this->pdo->prepare("UPDATE password_resets SET used = 1 WHERE token = ?");
        $stmt->execute([$token]);
        
        // Log password reset
        $this->logActivity('password_reset', 'Password reset via email', $reset['user_id']);
        
        return ['success' => true, 'message' => 'Password reset successfully.'];
    }
    
    /**
     * Change password
     */
    public function changePassword($current_password, $new_password) {
        if (!$this->isLoggedIn()) {
            return ['success' => false, 'message' => 'Not logged in.'];
        }
        
        // Verify current password
        if (!password_verify($current_password, $this->user['password_hash'])) {
            return ['success' => false, 'message' => 'Current password is incorrect.'];
        }
        
        // Hash new password
        $password_hash = password_hash($new_password, HASH_ALGO, ['cost' => HASH_COST]);
        
        // Update password
        $stmt = $this->pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->execute([$password_hash, $this->user['id']]);
        
        // Log password change
        $this->logActivity('password_change', 'Password changed by user', $this->user['id']);
        
        return ['success' => true, 'message' => 'Password changed successfully.'];
    }
    
    /**
     * Get login attempts for monitoring
     */
    public function getLoginAttempts($hours = 24) {
        $stmt = $this->pdo->prepare("
            SELECT ip_address, COUNT(*) as attempts, MAX(created_at) as last_attempt
            FROM login_attempts 
            WHERE created_at > DATE_SUB(NOW(), INTERVAL ? HOUR)
            GROUP BY ip_address
            ORDER BY attempts DESC
        ");
        $stmt->execute([$hours]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get active sessions
     */
    public function getActiveSessions() {
        $stmt = $this->pdo->prepare("
            SELECT us.*, u.username, u.first_name, u.last_name, u.role
            FROM user_sessions us
            JOIN users u ON us.user_id = u.id
            WHERE us.expires_at > NOW()
            ORDER BY us.last_activity DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }
    
    /**
     * Terminate user session
     */
    public function terminateSession($session_id) {
        $stmt = $this->pdo->prepare("DELETE FROM user_sessions WHERE id = ?");
        $stmt->execute([$session_id]);
        return $stmt->rowCount() > 0;
    }
}

?>
