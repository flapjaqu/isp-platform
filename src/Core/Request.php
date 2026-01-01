<?php
/**
 * ISP-Core Request Handler
 * Simple, secure request handling
 * K.I.S.S. Principle - Keep It Simple, Stupid
 */

namespace ISP\Core;

class Request {
    private array $get = [];
    private array $post = [];
    private array $files = [];
    private array $server = [];
    private array $headers = [];
    private string $method = '';
    private string $uri = '';
    private string $body = '';
    
    public function __construct() {
        $this->get = $_GET;
        $this->post = $_POST;
        $this->files = $_FILES;
        $this->server = $_SERVER;
        $this->method = $this->getMethod();
        $this->uri = $this->getUri();
        $this->headers = $this->getHeaders();
        $this->body = $this->getBody();
    }
    
    /**
     * Get request method
     */
    public function getMethod(): string {
        $method = $this->server['REQUEST_METHOD'] ?? 'GET';
        
        // Handle method override for POST requests
        if ($method === 'POST') {
            $overrideMethod = $this->post['_method'] ?? $this->headers['X-HTTP-Method-Override'] ?? '';
            if (in_array(strtoupper($overrideMethod), ['PUT', 'DELETE', 'PATCH'])) {
                $method = strtoupper($overrideMethod);
            }
        }
        
        return $method;
    }
    
    /**
     * Get request URI
     */
    public function getUri(): string {
        $uri = $this->server['REQUEST_URI'] ?? '/';
        $uri = parse_url($uri, PHP_URL_PATH) ?: '/';
        return $uri;
    }
    
    /**
     * Get full URL
     */
    public function getFullUrl(): string {
        $scheme = $this->isHttps() ? 'https' : 'http';
        $host = $this->server['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . $this->uri;
    }
    
    /**
     * Get request headers
     */
    private function getHeaders(): array {
        $headers = [];
        
        foreach ($this->server as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $header = str_replace('_', ' ', substr($key, 5));
                $header = ucwords(strtolower($header));
                $header = str_replace(' ', '-', $header);
                $headers[$header] = $value;
            }
        }
        
        return $headers;
    }
    
    /**
     * Get request body
     */
    private function getBody(): string {
        $body = file_get_contents('php://input');
        return $body ?: '';
    }
    
    /**
     * Get GET parameter
     */
    public function get(string $key, mixed $default = null): mixed {
        return $this->get[$key] ?? $default;
    }
    
    /**
     * Get POST parameter
     */
    public function post(string $key, mixed $default = null): mixed {
        return $this->post[$key] ?? $default;
    }
    
    /**
     * Get input from GET or POST
     */
    public function input(string $key, mixed $default = null): mixed {
        return $this->post($key) ?? $this->get($key) ?? $default;
    }
    
    /**
     * Get all input data
     */
    public function all(): array {
        return array_merge($this->get, $this->post);
    }
    
    /**
     * Get JSON body as array
     */
    public function json(): array {
        $json = json_decode($this->body, true);
        return is_array($json) ? $json : [];
    }
    
    /**
     * Get raw body
     */
    public function getBodyRaw(): string {
        return $this->body;
    }
    
    /**
     * Get uploaded file
     */
    public function file(string $key): ?array {
        return $this->files[$key] ?? null;
    }
    
    /**
     * Get all uploaded files
     */
    public function files(): array {
        return $this->files;
    }
    
    /**
     * Get header
     */
    public function header(string $key, mixed $default = null): mixed {
        return $this->headers[$key] ?? $default;
    }
    
    /**
     * Get all headers
     */
    public function headers(): array {
        return $this->headers;
    }
    
    /**
     * Get server variable
     */
    public function server(string $key, mixed $default = null): mixed {
        return $this->server[$key] ?? $default;
    }
    
    /**
     * Check if request is AJAX
     */
    public function isAjax(): bool {
        return isset($this->headers['X-Requested-With']) && 
               strtolower($this->headers['X-Requested-With']) === 'xmlhttprequest';
    }
    
    /**
     * Check if request expects JSON
     */
    public function expectsJson(): bool {
        return isset($this->headers['Accept']) && 
               strpos($this->headers['Accept'], 'application/json') !== false;
    }
    
    /**
     * Check if request is HTTPS
     */
    public function isHttps(): bool {
        return isset($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off' ||
               isset($this->server['HTTP_X_FORWARDED_PROTO']) && 
               $this->server['HTTP_X_FORWARDED_PROTO'] === 'https';
    }
    
    /**
     * Get client IP address
     */
    public function getClientIp(): string {
        $ip = $this->server['REMOTE_ADDR'] ?? '127.0.0.1';
        
        // Check for forwarded IPs
        $forwardedIps = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED'
        ];
        
        foreach ($forwardedIps as $key) {
            if (isset($this->server[$key])) {
                $ips = explode(',', $this->server[$key]);
                $ip = trim($ips[0]);
                break;
            }
        }
        
        return filter_var($ip, FILTER_VALIDATE_IP) ?: '127.0.0.1';
    }
    
    /**
     * Get user agent
     */
    public function getUserAgent(): string {
        return $this->server['HTTP_USER_AGENT'] ?? '';
    }
    
    /**
     * Get referer
     */
    public function getReferer(): string {
        return $this->server['HTTP_REFERER'] ?? '';
    }
    
    /**
     * Check if request method matches
     */
    public function isMethod(string $method): bool {
        return strtoupper($this->method) === strtoupper($method);
    }
    
    /**
     * Check if request is GET
     */
    public function isGet(): bool {
        return $this->isMethod('GET');
    }
    
    /**
     * Check if request is POST
     */
    public function isPost(): bool {
        return $this->isMethod('POST');
    }
    
    /**
     * Check if request is PUT
     */
    public function isPut(): bool {
        return $this->isMethod('PUT');
    }
    
    /**
     * Check if request is DELETE
     */
    public function isDelete(): bool {
        return $this->isMethod('DELETE');
    }
    
    /**
     * Check if request is PATCH
     */
    public function isPatch(): bool {
        return $this->isMethod('PATCH');
    }
    
    /**
     * Validate required fields
     */
    public function validate(array $rules): array {
        $errors = [];
        $data = $this->all();
        
        foreach ($rules as $field => $rule) {
            $value = $data[$field] ?? null;
            
            // Required validation
            if (strpos($rule, 'required') !== false && ($value === null || $value === '')) {
                $errors[$field] = "Field {$field} is required";
                continue;
            }
            
            // Skip other validations if field is empty and not required
            if ($value === null || $value === '') {
                continue;
            }
            
            // Email validation
            if (strpos($rule, 'email') !== false && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$field] = "Field {$field} must be a valid email";
            }
            
            // Numeric validation
            if (strpos($rule, 'numeric') !== false && !is_numeric($value)) {
                $errors[$field] = "Field {$field} must be numeric";
            }
            
            // Integer validation
            if (strpos($rule, 'integer') !== false && !filter_var($value, FILTER_VALIDATE_INT)) {
                $errors[$field] = "Field {$field} must be an integer";
            }
            
            // Min length validation
            if (preg_match('/min:(\d+)/', $rule, $matches) && strlen($value) < $matches[1]) {
                $errors[$field] = "Field {$field} must be at least {$matches[1]} characters";
            }
            
            // Max length validation
            if (preg_match('/max:(\d+)/', $rule, $matches) && strlen($value) > $matches[1]) {
                $errors[$field] = "Field {$field} must not exceed {$matches[1]} characters";
            }
        }
        
        return $errors;
    }
    
    /**
     * Sanitize input data
     */
    public function sanitize(array $data = null): array {
        if ($data === null) {
            $data = $this->all();
        }
        
        $sanitized = [];
        
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                // Remove HTML tags and encode special characters
                $sanitized[$key] = htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
            } else {
                $sanitized[$key] = $value;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Get CSRF token from header
     */
    public function getCsrfToken(): ?string {
        return $this->header('X-CSRF-Token') ?? $this->post('_token');
    }
    
    /**
     * Check if CSRF token is valid
     */
    public function validateCsrf(): bool {
        $token = $this->getCsrfToken();
        $sessionToken = Session::get('_csrf_token');
        
        return $token && $sessionToken && hash_equals($sessionToken, $token);
    }
}
