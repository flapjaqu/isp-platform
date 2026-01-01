-- ISP Platform Database Schema
-- MariaDB 10.11+ compatible
-- Phase 1: MVP Foundation

-- Users table (staff and customer accounts)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    role ENUM('admin', 'support', 'installer', 'customer', 'readonly') NOT NULL DEFAULT 'customer',
    status ENUM('active', 'suspended', 'pending', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    email_verified BOOLEAN DEFAULT FALSE,
    phone_verified BOOLEAN DEFAULT FALSE,
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_status (status)
);

-- Customer profiles (extended customer information)
CREATE TABLE customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    customer_number VARCHAR(20) NOT NULL UNIQUE,
    company_name VARCHAR(255),
    customer_type ENUM('residential', 'business') DEFAULT 'residential',
    tax_id VARCHAR(50),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_customer_number (customer_number),
    INDEX idx_customer_type (customer_type)
);

-- Addresses (service and billing addresses)
CREATE TABLE addresses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    address_type ENUM('service', 'billing') NOT NULL,
    street_address VARCHAR(255) NOT NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) NOT NULL,
    postal_code VARCHAR(20) NOT NULL,
    country VARCHAR(100) DEFAULT 'United States',
    is_primary BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    INDEX idx_customer_id (customer_id),
    INDEX idx_address_type (address_type)
);

-- Service plans and pricing
CREATE TABLE service_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    service_type ENUM('fiber', 'fixed_wireless', 'reseller', 'voice') NOT NULL,
    download_speed INT NOT NULL COMMENT 'Mbps',
    upload_speed INT NOT NULL COMMENT 'Mbps',
    monthly_price DECIMAL(10,2) NOT NULL,
    installation_fee DECIMAL(10,2) DEFAULT 0.00,
    equipment_fee DECIMAL(10,2) DEFAULT 0.00,
    data_limit_gb INT NULL COMMENT 'NULL for unlimited',
    contract_term_months INT DEFAULT 0 COMMENT '0 for month-to-month',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_service_type (service_type),
    INDEX idx_is_active (is_active)
);

-- Customer services/subscriptions
CREATE TABLE services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    service_plan_id INT NOT NULL,
    service_number VARCHAR(50) NOT NULL UNIQUE,
    service_address_id INT NOT NULL,
    status ENUM('pending', 'active', 'suspended', 'cancelled', 'terminated') DEFAULT 'pending',
    start_date DATE NOT NULL,
    end_date DATE NULL,
    billing_day_of_month INT DEFAULT 1,
    monthly_rate DECIMAL(10,2) NOT NULL,
    installation_fee DECIMAL(10,2) DEFAULT 0.00,
    equipment_fee DECIMAL(10,2) DEFAULT 0.00,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (service_plan_id) REFERENCES service_plans(id),
    FOREIGN KEY (service_address_id) REFERENCES addresses(id),
    INDEX idx_customer_id (customer_id),
    INDEX idx_service_number (service_number),
    INDEX idx_status (status),
    INDEX idx_service_plan_id (service_plan_id)
);

-- Equipment inventory
CREATE TABLE equipment (
    id INT AUTO_INCREMENT PRIMARY KEY,
    equipment_type ENUM('ont', 'cpe', 'router', 'modem', 'other') NOT NULL,
    manufacturer VARCHAR(100) NOT NULL,
    model VARCHAR(100) NOT NULL,
    serial_number VARCHAR(100) NOT NULL UNIQUE,
    mac_address VARCHAR(17) NULL UNIQUE,
    purchase_date DATE,
    purchase_cost DECIMAL(10,2),
    status ENUM('available', 'assigned', 'repair', 'retired') DEFAULT 'available',
    location VARCHAR(255),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_serial_number (serial_number),
    INDEX idx_mac_address (mac_address),
    INDEX idx_status (status),
    INDEX idx_equipment_type (equipment_type)
);

-- Equipment assignments to services
CREATE TABLE equipment_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_id INT NOT NULL,
    equipment_id INT NOT NULL,
    assignment_date DATE NOT NULL,
    return_date DATE NULL,
    monthly_fee DECIMAL(10,2) DEFAULT 0.00,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    FOREIGN KEY (equipment_id) REFERENCES equipment(id),
    INDEX idx_service_id (service_id),
    INDEX idx_equipment_id (equipment_id),
    INDEX idx_assignment_date (assignment_date)
);

-- Invoices
CREATE TABLE invoices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    invoice_number VARCHAR(50) NOT NULL UNIQUE,
    invoice_date DATE NOT NULL,
    due_date DATE NOT NULL,
    status ENUM('draft', 'sent', 'paid', 'overdue', 'cancelled') DEFAULT 'draft',
    subtotal DECIMAL(10,2) NOT NULL,
    tax_amount DECIMAL(10,2) DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL,
    paid_amount DECIMAL(10,2) DEFAULT 0.00,
    pdf_path VARCHAR(500),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    INDEX idx_customer_id (customer_id),
    INDEX idx_invoice_number (invoice_number),
    INDEX idx_status (status),
    INDEX idx_due_date (due_date)
);

-- Invoice line items
CREATE TABLE invoice_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_id INT NOT NULL,
    item_type ENUM('service', 'equipment', 'fee', 'credit', 'tax') NOT NULL,
    description VARCHAR(255) NOT NULL,
    quantity DECIMAL(10,2) DEFAULT 1.00,
    unit_price DECIMAL(10,2) NOT NULL,
    line_total DECIMAL(10,2) NOT NULL,
    service_id INT NULL,
    equipment_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (equipment_id) REFERENCES equipment(id),
    INDEX idx_invoice_id (invoice_id),
    INDEX idx_item_type (item_type)
);

-- Payments
CREATE TABLE payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    invoice_id INT,
    payment_method ENUM('card', 'ach', 'check', 'cash', 'other') NOT NULL,
    payment_type ENUM('invoice', 'prepayment', 'credit', 'refund') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    transaction_id VARCHAR(100),
    gateway_response JSON,
    status ENUM('pending', 'completed', 'failed', 'refunded') DEFAULT 'pending',
    failure_reason TEXT,
    processed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (invoice_id) REFERENCES invoices(id),
    INDEX idx_customer_id (customer_id),
    INDEX idx_invoice_id (invoice_id),
    INDEX idx_status (status),
    INDEX idx_transaction_id (transaction_id)
);

-- Support tickets
CREATE TABLE support_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    assigned_to_user_id INT,
    ticket_number VARCHAR(50) NOT NULL UNIQUE,
    subject VARCHAR(255) NOT NULL,
    category ENUM('billing', 'technical', 'installation', 'account', 'other') NOT NULL,
    priority ENUM('low', 'medium', 'high', 'critical') DEFAULT 'medium',
    status ENUM('open', 'in_progress', 'waiting_customer', 'resolved', 'closed') DEFAULT 'open',
    description TEXT NOT NULL,
    service_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (assigned_to_user_id) REFERENCES users(id),
    FOREIGN KEY (service_id) REFERENCES services(id),
    INDEX idx_customer_id (customer_id),
    INDEX idx_ticket_number (ticket_number),
    INDEX idx_status (status),
    INDEX idx_priority (priority),
    INDEX idx_assigned_to (assigned_to_user_id)
);

-- Support ticket comments
CREATE TABLE ticket_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    user_id INT NULL COMMENT 'NULL for customer comments',
    is_customer_comment BOOLEAN DEFAULT FALSE,
    comment TEXT NOT NULL,
    internal_note BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_ticket_id (ticket_id),
    INDEX idx_created_at (created_at)
);

-- Audit log (track all changes)
CREATE TABLE audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(50) NOT NULL,
    table_name VARCHAR(50) NOT NULL,
    record_id INT NOT NULL,
    old_values JSON,
    new_values JSON,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_id (user_id),
    INDEX idx_table_record (table_name, record_id),
    INDEX idx_action (action),
    INDEX idx_created_at (created_at)
);

-- System configuration
CREATE TABLE system_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    config_key VARCHAR(100) NOT NULL UNIQUE,
    config_value TEXT,
    config_type ENUM('string', 'number', 'boolean', 'json') DEFAULT 'string',
    description TEXT,
    is_public BOOLEAN DEFAULT FALSE COMMENT 'Accessible to customer portal',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_config_key (config_key),
    INDEX idx_is_public (is_public)
);

-- User sessions (for authentication)
CREATE TABLE user_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_token VARCHAR(255) NOT NULL UNIQUE,
    ip_address VARCHAR(45),
    user_agent TEXT,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_session_token (session_token),
    INDEX idx_expires_at (expires_at)
);

-- Password reset tokens
CREATE TABLE password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(255) NOT NULL UNIQUE,
    expires_at TIMESTAMP NOT NULL,
    used BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_token (token),
    INDEX idx_expires_at (expires_at)
);

-- Insert default system configuration
INSERT INTO system_config (config_key, config_value, config_type, description, is_public) VALUES
('company_name', 'ISP Platform', 'string', 'Company name displayed on invoices and portal', true),
('company_address', '123 Main St, City, State 12345', 'string', 'Company address for billing', true),
('company_phone', '(555) 123-4567', 'string', 'Company phone number', true),
('company_email', 'support@ispplatform.com', 'string', 'Company email address', true),
('tax_rate_state', '0.06', 'number', 'State tax rate (decimal)', false),
('tax_rate_county', '0.015', 'number', 'County tax rate (decimal)', false),
('tax_rate_city', '0.02', 'number', 'City tax rate (decimal)', false),
('regulatory_fee', '3.50', 'number', 'Monthly regulatory fee amount', false),
('admin_fee', '2.00', 'number', 'Monthly administrative fee amount', false),
('payment_retry_days', '16,23,30', 'string', 'Days to retry payment (comma-separated)', false),
('late_fee_amount', '10.00', 'number', 'Flat late fee amount', false),
('late_fee_percent', '0.015', 'number', 'Percentage late fee (decimal)', false),
('suspension_days', '45', 'number', 'Days after due date to suspend service', false),
('termination_days', '90', 'number', 'Days after due date to terminate service', false);

-- RBAC: Permissions table
CREATE TABLE permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    resource VARCHAR(50) NOT NULL COMMENT 'Resource name (customers, services, etc.)',
    permission VARCHAR(50) NOT NULL COMMENT 'Permission name (read, create, update, delete)',
    description TEXT NULL COMMENT 'Human-readable description',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_resource_permission (resource, permission),
    INDEX idx_resource (resource),
    INDEX idx_permission (permission)
);

-- RBAC: Role permissions mapping
CREATE TABLE role_permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role ENUM('admin', 'support', 'installer', 'customer', 'readonly') NOT NULL,
    permission_id INT NOT NULL,
    granted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    granted_by INT NULL COMMENT 'User who granted this permission',
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE,
    FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY unique_role_permission (role, permission_id),
    INDEX idx_role (role)
);

-- Audit logging table
CREATE TABLE audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(50) NOT NULL COMMENT 'create, update, delete, login, logout, etc.',
    resource_type VARCHAR(50) NOT NULL COMMENT 'customer, service, billing, etc.',
    resource_id INT NULL COMMENT 'ID of the affected resource',
    old_values JSON NULL COMMENT 'Previous state before change',
    new_values JSON NULL COMMENT 'New state after change',
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    session_id VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_id (user_id),
    INDEX idx_resource (resource_type, resource_id),
    INDEX idx_action (action),
    INDEX idx_created_at (created_at)
);

-- Insert default admin user (password: admin123)
INSERT INTO users (username, email, password_hash, first_name, last_name, role, status) VALUES 
('admin', 'admin@ispplatform.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System', 'Administrator', 'admin', 'active');

-- Insert sample service plans
INSERT INTO service_plans (name, description, service_type, download_speed, upload_speed, monthly_price, installation_fee, equipment_fee, data_limit_gb, contract_term_months) VALUES
('Fiber Basic', 'Basic fiber internet service', 'fiber', 100, 20, 49.99, 199.00, 10.00, NULL, 0),
('Fiber Standard', 'Standard fiber internet service', 'fiber', 500, 100, 79.99, 199.00, 10.00, NULL, 0),
('Fiber Premium', 'Premium fiber internet service', 'fiber', 1000, 500, 129.99, 199.00, 10.00, NULL, 0),
('Wireless Basic', 'Basic fixed wireless service', 'fixed_wireless', 25, 5, 39.99, 149.00, 15.00, NULL, 0),
('Wireless Standard', 'Standard fixed wireless service', 'fixed_wireless', 50, 10, 59.99, 149.00, 15.00, NULL, 0),
('Wireless Premium', 'Premium fixed wireless service', 'fixed_wireless', 100, 20, 89.99, 149.00, 15.00, NULL, 0);
