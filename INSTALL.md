# Web Hosting Control Panel Installation Guide

A comprehensive web hosting control panel similar to cPanel, ISPConfig, and Virtualizor/Proxmox, built with traditional PHP/MariaDB stack for Debian 13.

## System Requirements

- **Operating System**: Debian 13 (Trixie) AMD64
- **RAM**: Minimum 4GB, Recommended 8GB+
- **Storage**: Minimum 50GB, Recommended 100GB+
- **CPU**: Minimum 2 cores, Recommended 4+ cores
- **Network**: Static IP address recommended

## Quick Installation

### 1. Download the Control Panel

```bash
# Clone the repository
git clone https://github.com/your-repo/isp-platform.git
cd isp-platform

# Or download and extract
wget https://github.com/your-repo/isp-platform/archive/main.zip
unzip main.zip
cd isp-platform-main
```

### 2. Run the Installation Script

```bash
# Make the script executable
chmod +x scripts/install.sh

# Run as root
sudo ./scripts/install.sh

# Or specify custom parameters
sudo ./scripts/install.sh /var/www/mypanel www-data www-data
```

### 3. Access the Control Panel

- **URL**: http://your-server-ip
- **Default Login**: admin / admin123
- **IMPORTANT**: Change the default password immediately!

## Manual Installation

### 1. Install Required Packages

```bash
# Update system
apt update && apt upgrade -y

# Install web server and PHP
apt install -y apache2 php8.2 php8.2-cli php8.2-mysql \
    php8.2-curl php8.2-gd php8.2-mbstring php8.2-xml \
    php8.2-zip php8.2-intl php8.2-bcmath php8.2-json \
    php8.2-opcache

# Install database
apt install -y mariadb-server mariadb-client

# Install DNS server
apt install -y bind9 bind9utils

# Install mail server
apt install -y postfix dovecot-imapd dovecot-pop3d \
    libsasl2-modules

# Install virtualization
apt install -y qemu-kvm libvirt-daemon-system libvirt-clients \
    bridge-utils virtinst lxc lxd

# Install security tools
apt install -y fail2ban ufw

# Install SSL certificates
apt install -y certbot python3-certbot-apache
```

### 2. Configure Database

```bash
# Start and enable MariaDB
systemctl enable mariadb
systemctl start mariadb

# Secure installation
mysql_secure_installation

# Create database and user
mysql -u root -p <<EOF
CREATE DATABASE control_panel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'cp_user'@'localhost' IDENTIFIED BY 'SecurePassword123!';
GRANT ALL PRIVILEGES ON control_panel.* TO 'cp_user'@'localhost';
FLUSH PRIVILEGES;
EOF

# Import schema
mysql -u cp_user -p'SecurePassword123!' control_panel < database/mariadb_schema.sql
```

### 3. Configure Web Server

```bash
# Enable PHP and rewrite modules
a2enmod rewrite
a2enmod php8.2

# Create virtual host
cat > /etc/apache2/sites-available/control_panel.conf <<EOF
<VirtualHost *:80>
    ServerAdmin admin@localhost
    DocumentRoot /var/www/control_panel/public
    
    <Directory /var/www/control_panel/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    
    ErrorLog \${APACHE_LOG_DIR}/control_panel_error.log
    CustomLog \${APACHE_LOG_DIR}/control_panel_access.log combined
</VirtualHost>
EOF

# Enable site and restart Apache
a2ensite control_panel.conf
a2dissite 000-default
systemctl restart apache2
```

### 4. Deploy Application Files

```bash
# Create directories
mkdir -p /var/www/control_panel/{public,config,includes,templates,scripts,logs,cache,uploads}

# Copy files
cp -r public/* /var/www/control_panel/public/
cp -r includes/* /var/www/control_panel/includes/
cp -r templates/* /var/www/control_panel/templates/
cp -r scripts/* /var/www/control_panel/scripts/

# Set permissions
chown -R www-data:www-data /var/www/control_panel
chmod -R 755 /var/www/control_panel
chmod -R 775 /var/www/control_panel/{cache,uploads,logs}
```

### 5. Configure Services

```bash
# Configure BIND
echo 'include "/etc/bind/zones/control_panel_zones.conf";' >> /etc/bind/named.conf.local
mkdir -p /etc/bind/zones
chown -R bind:bind /etc/bind/zones

# Configure Postfix
postconf -e "myhostname = $(hostname)"
postconf -e "mydomain = localdomain"
postconf -e "virtual_alias_maps = hash:/etc/postfix/virtual"

# Configure Dovecot
# (Configuration files are automatically created by the control panel)

# Configure KVM
addgroup kvm
usermod -a -G kvm www-data
usermod -a -G libvirt www-data

# Start services
systemctl enable bind9 postfix dovecot libvirtd
systemctl start bind9 postfix dovecot libvirtd
```

### 6. Setup Firewall

```bash
# Configure UFW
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
EOF

systemctl restart fail2ban
```

### 7. Setup SSL Certificate

```bash
# Obtain Let's Encrypt certificate
certbot --apache -d yourdomain.com --non-interactive --agree-tos \
    --email admin@yourdomain.com --redirect
```

### 8. Configure Monitoring

```bash
# Create monitoring service
cat > /etc/systemd/system/cp-monitor.service <<EOF
[Unit]
Description=Control Panel Monitoring Service
After=network.target

[Service]
Type=simple
User=root
ExecStart=/usr/bin/php /var/www/control_panel/scripts/monitor.php
Restart=always
RestartSec=30

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable cp-monitor
systemctl start cp-monitor
```

## Configuration

### Database Configuration

Edit `/var/www/control_panel/config/local.php`:

```php
<?php
define('DB_HOST', 'localhost');
define('DB_NAME', 'control_panel');
define('DB_USER', 'cp_user');
define('DB_PASS', 'YourSecurePassword');
define('APP_URL', 'https://yourdomain.com');
define('DEBUG_MODE', false);
?>
```

### Application Settings

Main configuration is in `/var/www/control_panel/config/config.php`. Override settings in `config/local.php`.

## Post-Installation

### 1. Change Default Password

1. Login to the control panel
2. Go to Settings → Account
3. Change the admin password

### 2. Configure DNS Zones

1. Go to DNS → Zones
2. Create your first DNS zone
3. Add necessary records

### 3. Setup Email Domains

1. Go to Email → Domains
2. Add your email domains
3. Create email accounts

### 4. Create Virtual Machines

1. Go to Virtual Machines
2. Click "Create VM"
3. Configure resources and OS template

## Services Management

### Web Server (Apache)
- **Config**: `/etc/apache2/sites-available/control_panel.conf`
- **Logs**: `/var/log/apache2/control_panel_*.log`
- **Restart**: `systemctl restart apache2`

### Database (MariaDB)
- **Config**: `/etc/mysql/mariadb.conf.d/`
- **Logs**: `/var/log/mysql/`
- **Restart**: `systemctl restart mariadb`

### DNS (BIND)
- **Config**: `/etc/bind/named.conf.local`
- **Zones**: `/etc/bind/zones/`
- **Restart**: `systemctl restart bind9`

### Email (Postfix/Dovecot)
- **Postfix Config**: `/etc/postfix/main.cf`
- **Dovecot Config**: `/etc/dovecot/conf.d/`
- **Restart**: `systemctl restart postfix dovecot`

### Virtualization (KVM/LXC)
- **Storage**: `/var/lib/libvirt/images/`
- **Network**: `virsh net-*`
- **Restart**: `systemctl restart libvirtd`

## Security Recommendations

1. **Change all default passwords**
2. **Enable firewall** (UFW is configured by installer)
3. **Use SSL certificates** (Let's Encrypt is configured)
4. **Regular updates**: `apt update && apt upgrade`
5. **Monitor logs**: Check `/var/log/` regularly
6. **Backup regularly**: Use the built-in backup system
7. **Restrict SSH access**: Use key-based authentication

## Troubleshooting

### Common Issues

**Service won't start**:
```bash
# Check status
systemctl status servicename

# Check logs
journalctl -u servicename -f
```

**Database connection failed**:
```bash
# Test connection
mysql -u cp_user -p -h localhost control_panel

# Check MariaDB status
systemctl status mariadb
```

**Virtualization issues**:
```bash
# Check KVM support
kvm-ok

# Check libvirt status
systemctl status libvirtd

# List VMs
virsh list --all
```

**Permission issues**:
```bash
# Fix ownership
chown -R www-data:www-data /var/www/control_panel

# Fix permissions
chmod -R 755 /var/www/control_panel
chmod -R 775 /var/www/control_panel/{cache,uploads,logs}
```

### Log Locations

- **Apache**: `/var/log/apache2/control_panel_*.log`
- **MariaDB**: `/var/log/mysql/`
- **BIND**: `/var/log/named/`
- **Postfix**: `/var/log/mail.log`
- **Dovecot**: `/var/log/dovecot.log`
- **Control Panel**: `/var/www/control_panel/logs/`
- **System**: `/var/log/syslog`

### Getting Help

1. Check the application logs
2. Verify service status
3. Test database connectivity
4. Check firewall rules
5. Review system resources

## Maintenance

### Updates

```bash
# Update system packages
apt update && apt upgrade -y

# Update control panel files
cd /var/www/control_panel
git pull origin main

# Restart services
systemctl restart apache2
```

### Backups

The control panel includes automated backup functionality:
- **Database backups**: Daily at 2 AM
- **File backups**: Configurable via web interface
- **Retention**: 30 days by default

### Monitoring

Built-in monitoring tracks:
- CPU, memory, disk usage
- Service status
- Network connections
- Failed login attempts
- System metrics (stored in database)

## Uninstallation

To completely remove the control panel:

```bash
# Stop services
systemctl stop apache2 mariadb bind9 postfix dovecot libvirtd fail2ban

# Remove packages
apt remove --purge apache2 php8.2* mariadb-server bind9 postfix dovecot-* \
    qemu-kvm libvirt-clients lxc fail2ban

# Remove files
rm -rf /var/www/control_panel
rm -rf /etc/apache2/sites-available/control_panel.conf
rm -rf /etc/bind/zones/control_panel_zones.conf

# Clean up
apt autoremove
```

## Support

For support and documentation:
- **Documentation**: Check the built-in help system
- **Issues**: Report via GitHub issues
- **Community**: Join our Discord/Slack community

## License

This control panel is released under the MIT License. See LICENSE file for details.
