<?php
/**
 * Configuration File
 * Global settings for the control panel
 */

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'control_panel');
define('DB_USER', 'root');
define('DB_PASS', '');

// Application Configuration
define('APP_NAME', 'Web Hosting Control Panel');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://localhost');
define('DEBUG_MODE', true);

// Security Configuration
define('SESSION_NAME', 'CP_SESSION');
define('SESSION_LIFETIME', 7200); // 2 hours
define('PASSWORD_MIN_LENGTH', 8);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 minutes

// File Upload Configuration
define('UPLOAD_MAX_SIZE', 10485760); // 10MB
define('UPLOAD_PATH', '/var/www/control_panel/uploads/');
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'txt', 'zip']);

// Email Configuration
define('SMTP_HOST', 'localhost');
define('SMTP_PORT', 587);
define('SMTP_USER', '');
define('SMTP_PASS', '');
define('SMTP_FROM', 'noreply@localhost');
define('SMTP_FROM_NAME', APP_NAME);

// System Paths
define('ROOT_PATH', dirname(__DIR__));
define('INCLUDES_PATH', ROOT_PATH . '/includes');
define('TEMPLATES_PATH', ROOT_PATH . '/templates');
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('SCRIPTS_PATH', ROOT_PATH . '/scripts');

// Virtualization Configuration
define('VM_STORAGE_PATH', '/var/lib/libvirt/images');
define('LXC_STORAGE_PATH', '/var/lib/lxc');
define('BACKUP_PATH', '/var/backups/control_panel');

// Service Configuration
define('WEB_ROOT', '/var/www');
define('DNS_ZONE_PATH', '/etc/bind/zones');
define('EMAIL_VHOST_PATH', '/etc/postfix/virtual');
define('DB_CONFIG_PATH', '/etc/mysql/conf.d');

// Monitoring Configuration
define('METRICS_RETENTION_DAYS', 30);
define('LOG_RETENTION_DAYS', 90);
define('ALERT_EMAIL', 'admin@localhost');

// SSL Configuration
define('SSL_CERT_PATH', '/etc/ssl/certs');
define('SSL_KEY_PATH', '/etc/ssl/private');
define('LETS_ENCRYPT_PATH', '/etc/letsencrypt');

// API Configuration
define('API_VERSION', 'v1');
define('API_RATE_LIMIT', 100); // requests per hour
define('API_KEY_LENGTH', 32);

// Cache Configuration
define('CACHE_ENABLED', true);
define('CACHE_TYPE', 'file'); // file, redis, memcached
define('CACHE_PATH', ROOT_PATH . '/cache');
define('CACHE_LIFETIME', 3600); // 1 hour

// Error Reporting
if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(E_ERROR | E_WARNING | E_PARSE);
    ini_set('display_errors', 0);
}

// Timezone
date_default_timezone_set('UTC');

// Character Encoding
mb_internal_encoding('UTF-8');

// Secure Session Settings
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0); // Set to 1 for HTTPS
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_samesite', 'Strict');

// File Permissions
umask(0022);

// Load environment-specific overrides
if (file_exists(ROOT_PATH . '/config/local.php')) {
    require_once ROOT_PATH . '/config/local.php';
}
?>
