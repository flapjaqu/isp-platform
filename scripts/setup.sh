#!/bin/bash

# ISP Platform Setup Script for Debian 13
# This script sets up the complete ISP platform environment

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

# Function to print colored output
print_status() {
    echo -e "${GREEN}[INFO]${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

# Check if running as root
if [[ $EUID -eq 0 ]]; then
   print_error "This script should not be run as root for security reasons"
   exit 1
fi

# Update system packages
print_status "Updating system packages..."
sudo apt update && sudo apt upgrade -y

# Install required system packages
print_status "Installing system dependencies..."
sudo apt install -y \
    curl \
    wget \
    git \
    build-essential \
    postgresql \
    postgresql-contrib \
    redis-server \
    nginx \
    certbot \
    python3-certbot-nginx \
    ufw \
    htop \
    vim \
    unzip \
    software-properties-common \
    apt-transport-https \
    ca-certificates \
    gnupg \
    lsb-release

# Install Docker
print_status "Installing Docker..."
if ! command -v docker &> /dev/null; then
    curl -fsSL https://download.docker.com/linux/debian/gpg | sudo gpg --dearmor -o /usr/share/keyrings/docker-archive-keyring.gpg
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/usr/share/keyrings/docker-archive-keyring.gpg] https://download.docker.com/linux/debian $(lsb_release -cs) stable" | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
    sudo apt update
    sudo apt install -y docker-ce docker-ce-cli containerd.io
    sudo usermod -aG docker $USER
    print_status "Docker installed successfully"
else
    print_warning "Docker is already installed"
fi

# Install Docker Compose
print_status "Installing Docker Compose..."
if ! command -v docker-compose &> /dev/null; then
    sudo curl -L "https://github.com/docker/compose/releases/latest/download/docker-compose-$(uname -s)-$(uname -m)" -o /usr/local/bin/docker-compose
    sudo chmod +x /usr/local/bin/docker-compose
    print_status "Docker Compose installed successfully"
else
    print_warning "Docker Compose is already installed"
fi

# Install Node.js (via NodeSource)
print_status "Installing Node.js..."
if ! command -v node &> /dev/null; then
    curl -fsSL https://deb.nodesource.com/setup_18.x | sudo -E bash -
    sudo apt install -y nodejs
    print_status "Node.js installed successfully"
else
    print_warning "Node.js is already installed"
fi

# Configure PostgreSQL
print_status "Configuring PostgreSQL..."
sudo systemctl start postgresql
sudo systemctl enable postgresql

# Create database and user
sudo -u postgres psql -c "CREATE DATABASE isp_platform;" || print_warning "Database may already exist"
sudo -u postgres psql -c "CREATE USER isp_user WITH PASSWORD 'securepassword';" || print_warning "User may already exist"
sudo -u postgres psql -c "GRANT ALL PRIVILEGES ON DATABASE isp_platform TO isp_user;" || print_warning "Permissions may already be set"

# Configure Redis
print_status "Configuring Redis..."
sudo systemctl start redis-server
sudo systemctl enable redis-server

# Configure UFW firewall
print_status "Configuring firewall..."
sudo ufw allow ssh
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw --force enable

# Create project directories
print_status "Creating project directories..."
mkdir -p /var/www/isp-platform/{uploads,logs,backups}
sudo chown -R $USER:$USER /var/www/isp-platform

# Setup environment file
print_status "Creating environment configuration..."
if [ ! -f .env ]; then
    cat > .env << EOF
# Database Configuration
DB_HOST=localhost
DB_PORT=5432
DB_NAME=isp_platform
DB_USER=isp_user
DB_PASSWORD=securepassword

# Redis Configuration
REDIS_HOST=localhost
REDIS_PORT=6379

# JWT Configuration
JWT_SECRET=$(openssl rand -base64 32)

# Application Configuration
NODE_ENV=production
PORT=3000
FRONTEND_URL=https://yourdomain.com

# Stripe Configuration (optional)
STRIPE_SECRET_KEY=your_stripe_secret_key
STRIPE_PUBLISHABLE_KEY=your_stripe_publishable_key

# Email Configuration
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your_email@gmail.com
SMTP_PASS=your_app_password

# SSL Configuration
SSL_EMAIL=admin@yourdomain.com
DOMAIN=yourdomain.com
EOF
    print_status "Environment file created. Please update it with your actual configuration."
else
    print_warning "Environment file already exists"
fi

# Setup SSL certificates (Let's Encrypt)
read -p "Do you want to setup SSL certificates now? (y/n): " -n 1 -r
echo
if [[ $REPLY =~ ^[Yy]$ ]]; then
    read -p "Enter your domain name: " domain
    read -p "Enter your email for SSL certificate: " email
    
    if [ ! -z "$domain" ] && [ ! -z "$email" ]; then
        print_status "Setting up SSL certificate for $domain..."
        sudo certbot --nginx -d $domain --email $email --agree-tos --non-interactive
        print_status "SSL certificate setup completed"
    else
        print_warning "Domain and email are required for SSL setup"
    fi
fi

# Create systemd service for the platform
print_status "Creating systemd service..."
sudo tee /etc/systemd/system/isp-platform.service > /dev/null << EOF
[Unit]
Description=ISP Platform
Requires=docker.service
After=docker.service

[Service]
Type=oneshot
RemainAfterExit=yes
WorkingDirectory=$(pwd)
ExecStart=/usr/local/bin/docker-compose up -d
ExecStop=/usr/local/bin/docker-compose down
TimeoutStartSec=0

[Install]
WantedBy=multi-user.target
EOF

# Enable and start the service
sudo systemctl daemon-reload
sudo systemctl enable isp-platform

# Setup log rotation
print_status "Setting up log rotation..."
sudo tee /etc/logrotate.d/isp-platform > /dev/null << EOF
/var/www/isp-platform/logs/*.log {
    daily
    missingok
    rotate 52
    compress
    delaycompress
    notifempty
    create 644 $USER $USER
    postrotate
        docker-compose restart backend
    endscript
}
EOF

# Setup backup script
print_status "Creating backup script..."
cat > scripts/backup.sh << 'EOF'
#!/bin/bash

# Backup script for ISP Platform
BACKUP_DIR="/var/www/isp-platform/backups"
DATE=$(date +%Y%m%d_%H%M%S)

# Create backup directory if it doesn't exist
mkdir -p $BACKUP_DIR

# Backup database
docker exec isp-platform-db pg_dump -U postgres isp_platform > $BACKUP_DIR/db_backup_$DATE.sql

# Backup application files
tar -czf $BACKUP_DIR/files_backup_$DATE.tar.gz \
    .env \
    backend/uploads \
    infrastructure/nginx.conf

# Remove backups older than 30 days
find $BACKUP_DIR -name "*.sql" -mtime +30 -delete
find $BACKUP_DIR -name "*.tar.gz" -mtime +30 -delete

echo "Backup completed: $DATE"
EOF

chmod +x scripts/backup.sh

# Add to crontab for daily backups
(crontab -l 2>/dev/null; echo "0 2 * * * $(pwd)/scripts/backup.sh") | crontab -

print_status "Setup completed successfully!"
print_status "Next steps:"
echo "1. Update the .env file with your actual configuration"
echo "2. Run 'docker-compose up -d' to start the platform"
echo "3. Visit your domain to access the platform"
echo "4. Create an admin account through the registration page"
echo ""
print_warning "Remember to:"
echo "- Change the default passwords"
echo "- Configure your domain name"
echo "- Setup SSL certificates"
echo "- Configure email settings"
echo "- Setup backup monitoring"
