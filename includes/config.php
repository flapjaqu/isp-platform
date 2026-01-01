<?php
/**
 * ISP Platform Configuration
 * Main configuration file for the ISP Platform
 */

// Prevent direct access
if (!defined('ISP_PLATFORM')) {
    exit('Direct access denied');
}

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'isp_platform');
define('DB_USER', 'isp_user');
define('DB_PASS', 'SecurePassword123!');
define('DB_CHARSET', 'utf8mb4');

// Application Configuration
define('APP_NAME', 'ISP Platform');
define('APP_URL', 'http://localhost');
define('APP_VERSION', '1.0.0');
define('DEBUG_MODE', true);
define('TIMEZONE', 'America/Chicago');

// Session Configuration
define('SESSION_NAME', 'isp_session');
define('SESSION_LIFETIME', 7200); // 2 hours
define('SESSION_PATH', '/');
define('SESSION_DOMAIN', '');
define('SESSION_SECURE', false);
define('SESSION_HTTPONLY', true);

// Security Configuration
define('HASH_ALGO', PASSWORD_DEFAULT);
define('HASH_COST', 12);
define('TOKEN_LENGTH', 32);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 minutes

// Email Configuration (Amazon SES)
define('SMTP_HOST', 'email-smtp.us-east-1.amazonaws.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', '');
define('SMTP_PASSWORD', '');
define('SMTP_ENCRYPTION', 'tls');
define('EMAIL_FROM', 'noreply@ispplatform.com');
define('EMAIL_FROM_NAME', 'ISP Platform');

// Payment Configuration (Stripe)
define('STRIPE_PUBLISHABLE_KEY', '');
define('STRIPE_SECRET_KEY', '');
define('STRIPE_WEBHOOK_SECRET', '');

// File Upload Configuration
define('UPLOAD_MAX_SIZE', 5242880); // 5MB
define('UPLOAD_ALLOWED_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx']);
define('UPLOAD_PATH', '/var/www/isp-platform/uploads/');
define('PDF_PATH', '/var/www/isp-platform/pdfs/');

// Logging Configuration
define('LOG_PATH', '/var/www/isp-platform/logs/');
define('LOG_LEVEL', 'INFO'); // DEBUG, INFO, WARNING, ERROR, CRITICAL
define('LOG_MAX_SIZE', 10485760); // 10MB
define('LOG_MAX_FILES', 30);

// Pagination Configuration
define('DEFAULT_PAGE_SIZE', 25);
define('MAX_PAGE_SIZE', 100);

// Date/Time Configuration
date_default_timezone_set(TIMEZONE);

// Error Reporting
if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(E_ERROR);
    ini_set('display_errors', 0);
}

// Database Connection
function get_db_connection() {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => true
            ];
            
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            if (DEBUG_MODE) {
                die('Database connection failed: ' . $e->getMessage());
            } else {
                die('Database connection failed. Please try again later.');
            }
        }
    }
    
    return $pdo;
}

// Autoloader
spl_autoload_register(function ($class) {
    $paths = [
        __DIR__ . '/classes/',
        __DIR__ . '/models/',
        __DIR__ . '/helpers/',
        __DIR__ . '/controllers/'
    ];
    
    foreach ($paths as $path) {
        $file = $path . $class . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});

// Utility Functions
function config($key, $default = null) {
    static $config = null;
    
    if ($config === null) {
        $pdo = get_db_connection();
        $stmt = $pdo->prepare("SELECT config_key, config_value FROM system_config");
        $stmt->execute();
        $config = [];
        
        while ($row = $stmt->fetch()) {
            $config[$row['config_key']] = $row['config_value'];
        }
    }
    
    return isset($config[$key]) ? $config[$key] : $default;
}

function log_message($level, $message, $context = []) {
    $log_file = LOG_PATH . 'app_' . date('Y-m-d') . '.log';
    $timestamp = date('Y-m-d H:i:s');
    $context_str = !empty($context) ? ' | ' . json_encode($context) : '';
    $log_entry = "[$timestamp] [$level] $message$context_str" . PHP_EOL;
    
    file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
    
    // Rotate log if too large
    if (file_exists($log_file) && filesize($log_file) > LOG_MAX_SIZE) {
        $backup_file = str_replace('.log', '_old.log', $log_file);
        rename($log_file, $backup_file);
    }
}

function redirect($url, $status_code = 302) {
    header("Location: $url", true, $status_code);
    exit;
}

function csrf_token() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(TOKEN_LENGTH));
    }
    return $_SESSION['csrf_token'];
}

function csrf_verify($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function sanitize_input($input) {
    if (is_array($input)) {
        return array_map('sanitize_input', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function validate_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validate_phone($phone) {
    return preg_match('/^\d{10}$/', preg_replace('/[^0-9]/', '', $phone));
}

function format_currency($amount) {
    return '$' . number_format($amount, 2);
}

function format_date($date, $format = 'Y-m-d') {
    return date($format, strtotime($date));
}

function generate_customer_number() {
    $prefix = 'CUST';
    $year = date('Y');
    $sequence = str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
    return $prefix . $year . $sequence;
}

function generate_service_number() {
    $prefix = 'SVC';
    $year = date('Y');
    $sequence = str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
    return $prefix . $year . $sequence;
}

function generate_invoice_number() {
    $prefix = 'INV';
    $year = date('Y');
    $month = str_pad(date('m'), 2, '0', STR_PAD_LEFT);
    $sequence = str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
    return $prefix . $year . $month . $sequence;
}

function generate_ticket_number() {
    $prefix = 'TKT';
    $year = date('Y');
    $sequence = str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
    return $prefix . $year . $sequence;
}

// Initialize session
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_name', SESSION_NAME);
    ini_set('session.cookie_lifetime', SESSION_LIFETIME);
    ini_set('session.cookie_path', SESSION_PATH);
    ini_set('session.cookie_domain', SESSION_DOMAIN);
    ini_set('session.cookie_secure', SESSION_SECURE);
    ini_set('session.cookie_httponly', SESSION_HTTPONLY);
    ini_set('session.use_strict_mode', true);
    ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
    
    session_start();
}

// Check for session timeout
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_LIFETIME)) {
    session_unset();
    session_destroy();
    redirect('/login.php?timeout=1');
}

$_SESSION['last_activity'] = time();

// Global error handler
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return;
    }
    
    $error_types = [
        E_ERROR => 'ERROR',
        E_WARNING => 'WARNING',
        E_NOTICE => 'NOTICE',
        E_USER_ERROR => 'USER_ERROR',
        E_USER_WARNING => 'USER_WARNING',
        E_USER_NOTICE => 'USER_NOTICE'
    ];
    
    $level = $error_types[$severity] ?? 'UNKNOWN';
    log_message($level, $message, ['file' => $file, 'line' => $line]);
    
    if ($severity === E_ERROR || $severity === E_USER_ERROR) {
        if (DEBUG_MODE) {
            echo "<div style='color: red; font-family: monospace;'>";
            echo "<strong>Error:</strong> $message<br>";
            echo "<strong>File:</strong> $file<br>";
            echo "<strong>Line:</strong> $line<br>";
            echo "</div>";
        } else {
            echo "An error occurred. Please try again later.";
        }
        exit;
    }
});

// Global exception handler
set_exception_handler(function ($exception) {
    log_message('CRITICAL', $exception->getMessage(), [
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'trace' => $exception->getTraceAsString()
    ]);
    
    if (DEBUG_MODE) {
        echo "<div style='color: red; font-family: monospace;'>";
        echo "<strong>Exception:</strong> " . get_class($exception) . "<br>";
        echo "<strong>Message:</strong> " . $exception->getMessage() . "<br>";
        echo "<strong>File:</strong> " . $exception->getFile() . "<br>";
        echo "<strong>Line:</strong> " . $exception->getLine() . "<br>";
        echo "<pre>" . $exception->getTraceAsString() . "</pre>";
        echo "</div>";
    } else {
        echo "An unexpected error occurred. Please try again later.";
    }
    exit;
});

?>
