-- Provisioning System Tables
-- Add to existing ISP platform database

-- Provisioning jobs table
CREATE TABLE provisioning_jobs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_id INT NOT NULL,
    job_type ENUM('activate', 'suspend', 'resume', 'cancel', 'plan_change') NOT NULL,
    parameters JSON,
    status ENUM('pending', 'running', 'completed', 'failed', 'cancelled') DEFAULT 'pending',
    details JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    started_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    retry_count INT DEFAULT 0,
    max_retries INT DEFAULT 3,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    INDEX idx_service_id (service_id),
    INDEX idx_status (status),
    INDEX idx_job_type (job_type),
    INDEX idx_created_at (created_at)
);

-- Add provisioning fields to services table
ALTER TABLE services 
ADD COLUMN radius_username VARCHAR(100) NULL,
ADD COLUMN radius_password VARCHAR(100) NULL,
ADD COLUMN ip_address VARCHAR(45) NULL,
ADD COLUMN vlan_id INT NULL,
ADD COLUMN port_number INT NULL,
ADD COLUMN last_provisioned_at TIMESTAMP NULL;

-- Network equipment inventory
CREATE TABLE network_equipment (
    id INT AUTO_INCREMENT PRIMARY KEY,
    equipment_name VARCHAR(100) NOT NULL,
    equipment_type ENUM('olt', 'switch', 'router', 'firewall', 'radius_server') NOT NULL,
    manufacturer VARCHAR(100) NOT NULL,
    model VARCHAR(100) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    management_port INT DEFAULT 22,
    username VARCHAR(100) NOT NULL,
    password_encrypted TEXT NOT NULL,
    status ENUM('online', 'offline', 'maintenance', 'error') DEFAULT 'offline',
    last_seen TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    configuration JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_equipment_type (equipment_type),
    INDEX idx_status (status),
    INDEX idx_ip_address (ip_address)
);

-- OLT ports management
CREATE TABLE olt_ports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    olt_id INT NOT NULL,
    port_number INT NOT NULL,
    port_type ENUM('pon', 'ethernet', 'sfp') NOT NULL,
    status ENUM('available', 'assigned', 'disabled', 'error') DEFAULT 'available',
    service_id INT NULL,
    customer_id INT NULL,
    power_level DECIMAL(5,2),
    distance_meters INT,
    configuration JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (olt_id) REFERENCES network_equipment(id),
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    UNIQUE KEY unique_olt_port (olt_id, port_number),
    INDEX idx_status (status),
    INDEX idx_service_id (service_id)
);

-- IP address management
CREATE TABLE ip_addresses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL UNIQUE,
    network_cidr VARCHAR(45) NOT NULL,
    gateway VARCHAR(45),
    subnet_mask VARCHAR(45),
    dns_servers JSON,
    vlan_id INT,
    status ENUM('available', 'assigned', 'reserved', 'blocked') DEFAULT 'available',
    service_id INT NULL,
    customer_id INT NULL,
    assignment_date DATE NULL,
    release_date DATE NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    INDEX idx_status (status),
    INDEX idx_network (network_cidr),
    INDEX idx_service_id (service_id)
);

-- Network monitoring data
CREATE TABLE network_metrics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    equipment_id INT NOT NULL,
    metric_type ENUM('cpu', 'memory', 'temperature', 'power', 'traffic', 'optical_power') NOT NULL,
    metric_value DECIMAL(10,2) NOT NULL,
    unit VARCHAR(20),
    port_number INT NULL,
    interface_name VARCHAR(100),
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (equipment_id) REFERENCES network_equipment(id) ON DELETE CASCADE,
    INDEX idx_equipment_metric_time (equipment_id, metric_type, timestamp),
    INDEX idx_timestamp (timestamp)
);

-- Provisioning templates
CREATE TABLE provisioning_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    template_name VARCHAR(100) NOT NULL UNIQUE,
    service_type ENUM('fiber', 'fixed_wireless', 'reseller', 'voice') NOT NULL,
    workflow_type ENUM('activate', 'suspend', 'resume', 'cancel', 'plan_change') NOT NULL,
    template_content JSON NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_service_workflow (service_type, workflow_type),
    INDEX idx_is_active (is_active)
);

-- Provisioning scripts
CREATE TABLE provisioning_scripts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    script_name VARCHAR(100) NOT NULL UNIQUE,
    script_type ENUM('shell', 'python', 'php', 'api') NOT NULL,
    script_path VARCHAR(500) NOT NULL,
    script_content TEXT,
    parameters JSON,
    timeout_seconds INT DEFAULT 300,
    retry_attempts INT DEFAULT 3,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_script_type (script_type),
    INDEX idx_is_active (is_active)
);
