-- Web Hosting Control Panel Database Schema
-- MariaDB 10.11+ compatible

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    role ENUM('admin', 'reseller', 'customer') DEFAULT 'customer',
    status ENUM('active', 'suspended', 'pending') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_role (role)
);

-- Customer profiles
CREATE TABLE customer_profiles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    company_name VARCHAR(255),
    address TEXT,
    city VARCHAR(100),
    state VARCHAR(100),
    country VARCHAR(100),
    postal_code VARCHAR(20),
    tax_id VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id)
);

-- Physical servers/nodes
CREATE TABLE servers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    hostname VARCHAR(255) NOT NULL UNIQUE,
    ip_address VARCHAR(45) NOT NULL,
    ipv6_address VARCHAR(45),
    server_type ENUM('physical', 'virtual', 'container') DEFAULT 'physical',
    os_type VARCHAR(50) NOT NULL DEFAULT 'debian',
    os_version VARCHAR(20) NOT NULL,
    cpu_cores INT NOT NULL,
    memory_gb INT NOT NULL,
    disk_gb INT NOT NULL,
    status ENUM('online', 'offline', 'maintenance', 'error') DEFAULT 'online',
    hypervisor ENUM('kvm', 'lxc', 'docker', 'vmware') NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_seen TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hostname (hostname),
    INDEX idx_status (status)
);

-- Virtual machines
CREATE TABLE virtual_machines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    server_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    hostname VARCHAR(255) NOT NULL,
    vm_id VARCHAR(100) NOT NULL,
    os_template VARCHAR(255),
    cpu_cores INT NOT NULL DEFAULT 1,
    memory_mb INT NOT NULL DEFAULT 1024,
    disk_gb INT NOT NULL DEFAULT 20,
    status ENUM('running', 'stopped', 'paused', 'error', 'installing') DEFAULT 'stopped',
    vnc_port INT,
    vnc_password VARCHAR(255),
    ip_address VARCHAR(45),
    owner_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE CASCADE,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_server_id (server_id),
    INDEX idx_owner_id (owner_id),
    INDEX idx_status (status)
);

-- Web domains and websites
CREATE TABLE web_domains (
    id INT AUTO_INCREMENT PRIMARY KEY,
    domain VARCHAR(255) NOT NULL UNIQUE,
    customer_id INT NOT NULL,
    server_id INT,
    document_root VARCHAR(500),
    web_server ENUM('nginx', 'apache', 'both') DEFAULT 'nginx',
    php_version VARCHAR(10) DEFAULT '8.1',
    ssl_enabled BOOLEAN DEFAULT FALSE,
    ssl_certificate TEXT,
    ssl_private_key TEXT,
    ssl_issuer VARCHAR(255),
    ssl_expires_at TIMESTAMP NULL,
    status ENUM('active', 'suspended', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE SET NULL,
    INDEX idx_domain (domain),
    INDEX idx_customer_id (customer_id)
);

-- DNS zones and records
CREATE TABLE dns_zones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    domain VARCHAR(255) NOT NULL UNIQUE,
    customer_id INT NOT NULL,
    server_id INT,
    nameserver1 VARCHAR(255),
    nameserver2 VARCHAR(255),
    email_admin VARCHAR(255),
    refresh INT DEFAULT 3600,
    retry INT DEFAULT 1800,
    expire INT DEFAULT 604800,
    ttl INT DEFAULT 86400,
    status ENUM('active', 'suspended', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE SET NULL,
    INDEX idx_domain (domain)
);

CREATE TABLE dns_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    zone_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    type ENUM('A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV', 'PTR') NOT NULL,
    content VARCHAR(500) NOT NULL,
    ttl INT DEFAULT 3600,
    priority INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (zone_id) REFERENCES dns_zones(id) ON DELETE CASCADE,
    INDEX idx_zone_id (zone_id),
    INDEX idx_type (type)
);

-- Email domains and accounts
CREATE TABLE email_domains (
    id INT AUTO_INCREMENT PRIMARY KEY,
    domain VARCHAR(255) NOT NULL UNIQUE,
    customer_id INT NOT NULL,
    server_id INT,
    quota_gb INT DEFAULT 5,
    max_accounts INT DEFAULT 50,
    status ENUM('active', 'suspended', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE SET NULL,
    INDEX idx_domain (domain)
);

CREATE TABLE email_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    domain_id INT NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    quota_mb INT DEFAULT 1024,
    used_mb INT DEFAULT 0,
    is_forward BOOLEAN DEFAULT FALSE,
    forward_to VARCHAR(255),
    auto_reply TEXT,
    status ENUM('active', 'suspended', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (domain_id) REFERENCES email_domains(id) ON DELETE CASCADE,
    INDEX idx_email (email)
);

-- Database servers and databases
CREATE TABLE database_servers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    server_id INT NOT NULL,
    db_type ENUM('mysql', 'mariadb', 'postgresql') NOT NULL,
    version VARCHAR(20) NOT NULL,
    port INT NOT NULL DEFAULT 3306,
    max_connections INT DEFAULT 100,
    status ENUM('active', 'suspended', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE CASCADE,
    INDEX idx_db_type (db_type)
);

CREATE TABLE databases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    server_id INT NOT NULL,
    customer_id INT NOT NULL,
    name VARCHAR(64) NOT NULL,
    charset VARCHAR(20) DEFAULT 'utf8mb4',
    collation VARCHAR(50) DEFAULT 'utf8mb4_unicode_ci',
    size_mb INT DEFAULT 0,
    max_size_mb INT,
    status ENUM('active', 'suspended', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (server_id) REFERENCES database_servers(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
    INDEX idx_customer_id (customer_id)
);

CREATE TABLE database_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    database_id INT NOT NULL,
    username VARCHAR(64) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    privileges TEXT,
    host VARCHAR(255) DEFAULT '%',
    status ENUM('active', 'suspended', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (database_id) REFERENCES databases(id) ON DELETE CASCADE,
    INDEX idx_username (username)
);

-- System monitoring data
CREATE TABLE system_metrics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    server_id INT NOT NULL,
    metric_type VARCHAR(50) NOT NULL,
    metric_value DECIMAL(10,2) NOT NULL,
    unit VARCHAR(20),
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE CASCADE,
    INDEX idx_server_metric_time (server_id, metric_type, timestamp)
);

CREATE TABLE service_status (
    id INT AUTO_INCREMENT PRIMARY KEY,
    server_id INT NOT NULL,
    service_name VARCHAR(100) NOT NULL,
    status ENUM('running', 'stopped', 'error', 'unknown') NOT NULL,
    cpu_usage DECIMAL(5,2),
    memory_usage DECIMAL(5,2),
    disk_usage DECIMAL(5,2),
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE CASCADE,
    INDEX idx_server_service (server_id, service_name)
);

-- Backup configurations and jobs
CREATE TABLE backup_configs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    backup_type ENUM('full', 'incremental', 'differential') NOT NULL,
    target_type ENUM('local', 's3', 'ftp', 'ssh') NOT NULL,
    target_path VARCHAR(500),
    retention_days INT DEFAULT 30,
    compression BOOLEAN DEFAULT TRUE,
    encryption BOOLEAN DEFAULT FALSE,
    encryption_key VARCHAR(255),
    schedule VARCHAR(100) NOT NULL,
    enabled BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE
);

CREATE TABLE backup_jobs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    config_id INT NOT NULL,
    job_type VARCHAR(50) NOT NULL,
    status ENUM('pending', 'running', 'completed', 'failed', 'cancelled') DEFAULT 'pending',
    start_time TIMESTAMP NULL,
    end_time TIMESTAMP NULL,
    size_mb INT,
    file_path VARCHAR(500),
    error_message TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (config_id) REFERENCES backup_configs(id) ON DELETE CASCADE,
    INDEX idx_config_id (config_id),
    INDEX idx_status (status)
);

-- Firewall rules
CREATE TABLE firewall_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    server_id INT NOT NULL,
    rule_name VARCHAR(255) NOT NULL,
    action ENUM('ACCEPT', 'DROP', 'REJECT') NOT NULL,
    protocol ENUM('TCP', 'UDP', 'ICMP', 'ALL') NULL,
    source_ip VARCHAR(45),
    source_port INT,
    destination_ip VARCHAR(45),
    destination_port INT,
    interface VARCHAR(50),
    priority INT DEFAULT 100,
    enabled BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE CASCADE,
    INDEX idx_server_id (server_id)
);

-- SSL certificates management
CREATE TABLE ssl_certificates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    domain_id INT,
    certificate TEXT NOT NULL,
    private_key TEXT NOT NULL,
    ca_bundle TEXT,
    issuer VARCHAR(255),
    serial_number VARCHAR(100),
    issued_at TIMESTAMP NULL,
    expires_at TIMESTAMP NOT NULL,
    auto_renew BOOLEAN DEFAULT TRUE,
    status ENUM('active', 'expired', 'revoked', 'pending') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (domain_id) REFERENCES web_domains(id) ON DELETE CASCADE,
    INDEX idx_expires_at (expires_at)
);

-- System logs
CREATE TABLE system_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    server_id INT,
    log_level ENUM('DEBUG', 'INFO', 'WARNING', 'ERROR', 'CRITICAL') NOT NULL,
    component VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    details JSON,
    user_id INT,
    ip_address VARCHAR(45),
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_timestamp (timestamp),
    INDEX idx_log_level (log_level)
);

-- Insert default admin user (password: admin123)
INSERT INTO users (username, email, password_hash, first_name, last_name, role) VALUES 
('admin', 'admin@localhost', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System', 'Administrator', 'admin');
