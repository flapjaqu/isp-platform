#!/bin/bash

# Web Hosting Control Panel Installation Script
# For Debian 13 (Trixie)

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

print_status() {
    echo -e "${GREEN}[INFO]${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

print_step() {
    echo -e "${BLUE}[STEP]${NC} $1"
}

# Check if running as root
if [[ $EUID -ne 0 ]]; then
   print_error "This script must be run as root"
   exit 1
fi

# Get installation directory
INSTALL_DIR=${1:-/var/www/control_panel}
WEB_USER=${2:-www-data}
WEB_GROUP=${3:-www-data}

print_status "Installing Web Hosting Control Panel..."
print_status "Installation directory: $INSTALL_DIR"
print_status "Web user: $WEB_USER"
print_status "Web group: $WEB_GROUP"

# Update system packages
print_step "Updating system packages..."
apt update
apt upgrade -y

# Install required packages
print_step "Installing required packages..."
apt install -y \
    apache2 \
    php8.2 \
    php8.2-cli \
    php8.2-mysql \
    php8.2-curl \
    php8.2-gd \
    php8.2-mbstring \
    php8.2-xml \
    php8.2-zip \
    php8.2-intl \
    php8.2-bcmath \
    php8.2-json \
    php8.2-opcache \
    mariadb-server \
    mariadb-client \
    bind9 \
    bind9utils \
    postfix \
    dovecot-imapd \
    dovecot-pop3d \
    libsasl2-modules \
    qemu-kvm \
    libvirt-daemon-system \
    libvirt-clients \
    bridge-utils \
    virtinst \
    lxc \
    lxd \
    fail2ban \
    ufw \
    htop \
    wget \
    curl \
    unzip \
    git \
    certbot \
    python3-certbot-apache \
    logrotate \
    cron

# Configure MariaDB
print_step "Configuring MariaDB..."
systemctl enable mariadb
systemctl start mariadb

# Secure MariaDB installation
print_warning "Securing MariaDB installation..."
mysql_secure_installation <<EOF

y
y
y
y
y
EOF

# Create database and user
print_step "Creating control panel database..."
mysql -u root -p <<EOF
CREATE DATABASE control_panel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'cp_user'@'localhost' IDENTIFIED BY 'SecurePassword123!';
GRANT ALL PRIVILEGES ON control_panel.* TO 'cp_user'@'localhost';
FLUSH PRIVILEGES;
EOF

# Import database schema
print_step "Importing database schema..."
mysql -u cp_user -p'SecurePassword123!' control_panel < "$(dirname "$0")/../database/mariadb_schema.sql"

# Configure Apache
print_step "Configuring Apache..."
a2enmod rewrite
a2enmod php8.2
a2dissite 000-default

# Create Apache virtual host
cat > /etc/apache2/sites-available/control_panel.conf <<EOF
<VirtualHost *:80>
    ServerAdmin admin@localhost
    DocumentRoot $INSTALL_DIR/public
    
    <Directory $INSTALL_DIR/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    
    ErrorLog \${APACHE_LOG_DIR}/control_panel_error.log
    CustomLog \${APACHE_LOG_DIR}/control_panel_access.log combined
</VirtualHost>
EOF

a2ensite control_panel.conf
systemctl restart apache2

# Create installation directory
print_step "Creating installation directory..."
mkdir -p $INSTALL_DIR
mkdir -p $INSTALL_DIR/{public,config,includes,templates,scripts,logs,cache,uploads}

# Copy files
print_step "Copying application files..."
cp -r "$(dirname "$0")/.."/* $INSTALL_DIR/

# Set permissions
print_step "Setting file permissions..."
chown -R $WEB_USER:$WEB_GROUP $INSTALL_DIR
chmod -R 755 $INSTALL_DIR
chmod -R 775 $INSTALL_DIR/{cache,uploads,logs}
chmod 600 $INSTALL_DIR/config/config.php

# Create configuration file
print_step "Creating configuration file..."
cat > $INSTALL_DIR/config/local.php <<EOF
<?php
// Local configuration overrides
define('DB_HOST', 'localhost');
define('DB_NAME', 'control_panel');
define('DB_USER', 'cp_user');
define('DB_PASS', 'SecurePassword123!');
define('APP_URL', 'http://$(hostname -I | awk \'{print $1}\')');
define('DEBUG_MODE', false);
?>
EOF

# Configure BIND
print_step "Configuring BIND..."
cat >> /etc/bind/named.conf.local <<EOF

// Control Panel Zones
include "/etc/bind/zones/control_panel_zones.conf";
EOF

mkdir -p /etc/bind/zones
touch /etc/bind/zones/control_panel_zones.conf
chown -R bind:bind /etc/bind/zones
systemctl restart bind9

# Configure Postfix
print_step "Configuring Postfix..."
postconf -e "myhostname = $(hostname)"
postconf -e "mydomain = localdomain"
postconf -e "myorigin = \$mydomain"
postconf -e "mydestination = \$myhostname, localhost.\$mydomain, localhost, \$mydomain"
postconf -e "mynetworks = 127.0.0.0/8 [::ffff:127.0.0.0]/104 [::1]/128"
postconf -e "home_mailbox = Maildir/"
postconf -e "mailbox_command = /usr/lib/dovecot/deliver"
postconf -e "virtual_alias_maps = hash:/etc/postfix/virtual"

# Create virtual alias file
touch /etc/postfix/virtual
postmap /etc/postfix/virtual
systemctl restart postfix

# Configure Dovecot
print_step "Configuring Dovecot..."
cat > /etc/dovecot/conf.d/10-mail.conf <<EOF
mail_location = maildir:~/Maildir
EOF

cat > /etc/dovecot/conf.d/10-auth.conf <<EOF
disable_plaintext_auth = no
auth_mechanisms = plain login
EOF

systemctl restart dovecot

# Configure KVM
print_step "Configuring KVM..."
if ! grep -q kvm /etc/group; then
    addgroup kvm
fi
usermod -a -G kvm $WEB_USER
usermod -a -G libvirt $WEB_USER

# Start and enable libvirt
systemctl enable libvirtd
systemctl start libvirtd

# Configure LXC/LXD
print_step "Configuring LXC/LXD..."
systemctl enable lxc
systemctl start lxc

# Initialize LXD if not already initialized
if ! lxd info >/dev/null 2>&1; then
    lxd init --auto
fi

# Configure firewall
print_step "Configuring firewall..."
ufw --force reset
ufw default deny incoming
ufw default allow outgoing
ufw allow ssh
ufw allow 80/tcp
ufw allow 443/tcp
ufw allow 53/tcp
ufw allow 53/udp
ufw allow 25/tcp
ufw allow 587/tcp
ufw allow 993/tcp
ufw allow 995/tcp
ufw --force enable

# Configure fail2ban
print_step "Configuring fail2ban..."
cat > /etc/fail2ban/jail.local <<EOF
[DEFAULT]
bantime = 3600
findtime = 600
maxretry = 5

[sshd]
enabled = true
port = ssh
logpath = /var/log/auth.log

[apache-auth]
enabled = true
port = http,https
logpath = /var/log/apache2/error.log

[apache-badbots]
enabled = true
port = http,https
logpath = /var/log/apache2/access.log
EOF

systemctl restart fail2ban

# Create systemd service for monitoring
print_step "Creating monitoring service..."
cat > /etc/systemd/system/cp-monitor.service <<EOF
[Unit]
Description=Control Panel Monitoring Service
After=network.target

[Service]
Type=simple
User=root
ExecStart=/usr/bin/php $INSTALL_DIR/scripts/monitor.php
Restart=always
RestartSec=30

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable cp-monitor
systemctl start cp-monitor

# Create logrotate configuration
print_step "Configuring log rotation..."
cat > /etc/logrotate.d/control_panel <<EOF
$INSTALL_DIR/logs/*.log {
    daily
    missingok
    rotate 30
    compress
    delaycompress
    notifempty
    create 644 $WEB_USER $WEB_GROUP
    postrotate
        systemctl reload apache2
    endscript
}
EOF

# Create monitoring script
print_step "Creating monitoring script..."
cat > $INSTALL_DIR/scripts/monitor.php <<'EOF'
<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/SystemMonitor.php';

$monitor = new SystemMonitor();

// Record metrics every 5 minutes
while (true) {
    try {
        $monitor->recordMetrics();
        echo "Metrics recorded at " . date('Y-m-d H:i:s') . "\n";
    } catch (Exception $e) {
        echo "Error recording metrics: " . $e->getMessage() . "\n";
    }
    
    sleep(300); // 5 minutes
}
EOF

chmod +x $INSTALL_DIR/scripts/monitor.php

# Create backup directory
print_step "Setting up backup directory..."
mkdir -p /var/backups/control_panel
chown $WEB_USER:$WEB_GROUP /var/backups/control_panel

# Create cron jobs
print_step "Setting up cron jobs..."
cat > /etc/cron.d/control_panel <<EOF
# Control Panel Cron Jobs

# Backup databases daily at 2 AM
0 2 * * * root mysqldump -u cp_user -p'SecurePassword123!' control_panel > /var/backups/control_panel/db_backup_\$(date +\%Y\%m\%d).sql

# Clean old backups (keep 30 days)
0 3 * * * root find /var/backups/control_panel -name "*.sql" -mtime +30 -delete

# Monitor system every 5 minutes
*/5 * * * * root /usr/bin/php $INSTALL_DIR/scripts/monitor.php >> /var/log/cp-monitor.log 2>&1

# SSL certificate renewal
0 4 * * * root certbot renew --quiet
EOF

# Set up SSL with Let's Encrypt
print_step "Setting up SSL certificate..."
DOMAIN=$(hostname -f)
if [ -n "$DOMAIN" ] && [ "$DOMAIN" != "localhost" ]; then
    certbot --apache -d $DOMAIN --non-interactive --agree-tos --email admin@$DOMAIN --redirect
else
    print_warning "Skipping SSL setup - no valid domain found"
fi

# Final setup
print_step "Finalizing installation..."
systemctl reload apache2

# Create admin user database table for login attempts
mysql -u cp_user -p'SecurePassword123!' control_panel <<EOF
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_created_at (created_at)
);
EOF

print_status "Installation completed successfully!"
print_status ""
print_status "Control Panel URL: http://$(hostname -I | awk '{print $1}')"
print_status "Default login: admin / admin123"
print_status ""
print_warning "IMPORTANT: Change the default password immediately after first login!"
print_warning "IMPORTANT: Update the database password in config/local.php!"
print_status ""
print_status "Services status:"
systemctl is-active apache2 && echo "  ✓ Apache2 is running" || echo "  ✗ Apache2 is not running"
systemctl is-active mariadb && echo "  ✓ MariaDB is running" || echo "  ✗ MariaDB is not running"
systemctl is-active bind9 && echo "  ✓ BIND9 is running" || echo "  ✗ BIND9 is not running"
systemctl is-active postfix && echo "  ✓ Postfix is running" || echo "  ✗ Postfix is not running"
systemctl is-active dovecot && echo "  ✓ Dovecot is running" || echo "  ✗ Dovecot is not running"
systemctl is-active fail2ban && echo "  ✓ Fail2ban is running" || echo "  ✗ Fail2ban is not running"
systemctl is-active libvirtd && echo "  ✓ Libvirt is running" || echo "  ✗ Libvirt is not running"

print_status ""
print_status "Installation complete. You can now access the control panel."
EOF
