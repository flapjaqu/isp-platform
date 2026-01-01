<?php
/**
 * ISP-Core Session Management
 * Simple, secure session handling
 * K.I.S.S. Principle - Keep It Simple, Stupid
 */

namespace ISP\Core;

class Session {
    private static bool $started = false;
    private static array $config = [
        'name' => 'ISP_SESSION',
        'lifetime' => 7200, // 2 hours
        'path' => '/',
        'domain' => '',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict'
    ];
    
    /**
     * Start session with security measures
     */
    public static function start(array $config = []): void {
        if (self::$started) {
            return;
        }
        
        // Merge config with defaults
        self::$config = array_merge(self::$config, $config);
        
        // Set session cookie parameters
        session_set_cookie_params([
            'lifetime' => self::$config['lifetime'],
            'path' => self::$config['path'],
            'domain' => self::$config['domain'],
            'secure' => self::$config['secure'],
            'httponly' => self::$config['httponly'],
            'samesite' => self::$config['samesite']
        ]);
        
        // Set session name
        session_name(self::$config['name']);
        
        // Start session
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        self::$started = true;
        
        // Regenerate session ID to prevent session fixation
        self::regenerate();
        
        // Validate session
        self::validate();
    }
    
    /**
     * Set session value
     */
    public static function set(string $key, mixed $value): void {
        self::ensureStarted();
        $_SESSION[$key] = $value;
    }
    
    /**
     * Get session value
     */
    public static function get(string $key, mixed $default = null): mixed {
        self::ensureStarted();
        return $_SESSION[$key] ?? $default;
    }
    
    /**
     * Check if session key exists
     */
    public static function has(string $key): bool {
        self::ensureStarted();
        return isset($_SESSION[$key]);
    }
    
    /**
     * Remove session value
     */
    public static function remove(string $key): void {
        self::ensureStarted();
        unset($_SESSION[$key]);
    }
    
    /**
     * Clear all session data
     */
    public static function clear(): void {
        self::ensureStarted();
        $_SESSION = [];
    }
    
    /**
     * Destroy session completely
     */
    public static function destroy(): void {
        self::ensureStarted();
        
        // Clear session data
        $_SESSION = [];
        
        // Delete session cookie
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        
        // Destroy session
        session_destroy();
        self::$started = false;
    }
    
    /**
     * Regenerate session ID
     */
    public static function regenerate(bool $deleteOldSession = true): bool {
        self::ensureStarted();
        
        if (function_exists('session_regenerate_id')) {
            return session_regenerate_id($deleteOldSession);
        }
        
        return false;
    }
    
    /**
     * Flash message - set once, read once
     */
    public static function flash(string $key, mixed $value): void {
        self::set("_flash.{$key}", $value);
    }
    
    /**
     * Get flash message
     */
    public static function getFlash(string $key, mixed $default = null): mixed {
        $value = self::get("_flash.{$key}", $default);
        self::remove("_flash.{$key}");
        return $value;
    }
    
    /**
     * Check if flash message exists
     */
    public static function hasFlash(string $key): bool {
        return self::has("_flash.{$key}");
    }
    
    /**
     * Set user session data
     */
    public static function setUser(array $user): void {
        self::set('user', $user);
        self::set('user_id', $user['id'] ?? null);
        self::set('user_role', $user['role'] ?? 'guest');
        self::set('logged_in', true);
        self::set('last_activity', time());
    }
    
    /**
     * Get current user data
     */
    public static function getUser(): ?array {
        return self::get('user');
    }
    
    /**
     * Get current user ID
     */
    public static function getUserId(): ?int {
        return self::get('user_id');
    }
    
    /**
     * Get current user role
     */
    public static function getUserRole(): string {
        return self::get('user_role', 'guest');
    }
    
    /**
     * Check if user is logged in
     */
    public static function isLoggedIn(): bool {
        return self::get('logged_in', false);
    }
    
    /**
     * Check if user has role
     */
    public static function hasRole(string $role): bool {
        return self::getUserRole() === $role;
    }
    
    /**
     * Check if user has any of the specified roles
     */
    public static function hasAnyRole(array $roles): bool {
        return in_array(self::getUserRole(), $roles);
    }
    
    /**
     * Logout user
     */
    public static function logout(): void {
        self::clear();
        self::destroy();
    }
    
    /**
     * Validate session security
     */
    private static function validate(): void {
        $currentTime = time();
        $lastActivity = self::get('last_activity', 0);
        
        // Check session lifetime
        if ($currentTime - $lastActivity > self::$config['lifetime']) {
            self::destroy();
            return;
        }
        
        // Update last activity
        self::set('last_activity', $currentTime);
        
        // Validate IP address (optional)
        if (self::$config['validate_ip'] ?? false) {
            $currentIp = $_SERVER['REMOTE_ADDR'] ?? '';
            $sessionIp = self::get('ip_address');
            
            if ($sessionIp && $sessionIp !== $currentIp) {
                self::destroy();
                return;
            }
            
            self::set('ip_address', $currentIp);
        }
        
        // Validate User Agent (optional)
        if (self::$config['validate_ua'] ?? false) {
            $currentUA = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $sessionUA = self::get('user_agent');
            
            if ($sessionUA && $sessionUA !== $currentUA) {
                self::destroy();
                return;
            }
            
            self::set('user_agent', $currentUA);
        }
    }
    
    /**
     * Ensure session is started
     */
    private static function ensureStarted(): void {
        if (!self::$started) {
            self::start();
        }
    }
    
    /**
     * Get session ID
     */
    public static function getId(): string {
        self::ensureStarted();
        return session_id();
    }
    
    /**
     * Get all session data
     */
    public static function all(): array {
        self::ensureStarted();
        return $_SESSION;
    }
    
    /**
     * Check if session is started
     */
    public static function isStarted(): bool {
        return self::$started;
    }
    
    /**
     * Set session sapration lifetime
P
     */
    public static function setLifetime(int $seconds): void {
        self::$config['lifetime'] = $seconds;
    }
    
    /**
     * Get session lifetime
     */
    public static function getLifetime(): int {
        return self::$config['lifetime'];
    }
}
