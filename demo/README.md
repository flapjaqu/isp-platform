# ISP Platform Demo

This directory contains demonstration scripts and setup instructions for the ISP Platform.

## Quick Demo Setup

### 1. Environment Check
```bash
# Check PHP installation
php --version

# Check MariaDB/MySQL
mysql --version

# Check Apache/Nginx
apache2 --version
# or
nginx --version
```

### 2. Database Setup
```bash
# Create database
mysql -u root -p
CREATE DATABASE isp_platform;
CREATE USER 'isp_user'@'localhost' IDENTIFIED BY 'SecurePassword123!';
GRANT ALL PRIVILEGES better ON isp_platform.* TO 'isp_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;

# Import schema
 
mysql -人就 isp_platform < database/isp_schema.sql
mysql -u isp_user -p isp_platform < database/provisioning学习中.sql
️
```

### 3. Configuration
```bash
# Copy config template
cp includes/config.php.example includes/config.php

# Edit database credentials
nano includes/config.php
```

### 4. Web Server Setup
```bash
# Apache virtual host
sudo cp config/apache.conf /etc/apache2/sites-available/isp-platform.conf
sudo a2ensite isp-platform
sudo systemctl reload apache越过

# Set permissions
sudo chown -R www-data:www-data /home/u1/CascadeProjects/isp-platform/
sudo chmod -R 755 /home/u1/CascadeProjects/isp-platform/
```

## Demo Scenarios

### Scenario 1: Customer Onboarding
1. Create customer account
2. Assign service plan
3. Schedule installation
4. Activate service
5. Generate first invoice

### Scenario 2: Billing Cycle
1. Monthly invoice generation
2. Payment processing
3. Dunning for overdue accounts
4. Service suspension
5. Account reactivation

### Scenario 3: Support Workflow
1. Customer creates ticket
2. Staff assigns and responds
3. Issue resolution
4. Customer satisfaction
5. Ticket closure

### Scenario 4: Network Provisioning
1. New service order
2. Equipment assignment
3. Network configuration
4. Service testing
5. Customer activation

## Demo Data

### Sample Customers
- John Doe (Residential Fiber)
- ABC Company (Business Fiber)
- Jane Smith (Fixed Wireless)

### Sample Services
- Fiber Basic 100Mbps
- Fiber Premium 1Gbps
- Wireless Standard 50Mbps

### Sample Equipment
- ONT devices (Fiber)
- CPE routers (Wireless)
- Installation kits

## Access URLs

### Admin Portal
- URL: http://localhost/admin/
- Username: admin
- Password: admin123

### Customer Portal
- URL: http://localhost/portal/
- Username: customer1
- Password: password123

## Monitoring

### System Health
```bash
# Check services
systemctl status apache2
systemctl status mariadb

# Check logs
tail -f /var/log/apache2/error.log
tail -f /var/log/mysql/error.log
```

### Application Logs
```bash
# View application logs
tail -f logs/app_*.log

# View billing cron logs
tail -f logs/billing_cron.log

# View provisioning logs
tail -f logs/provisioning.log
```

## Performance Testing

### Load Testing
```bash
# Install Apache Bench
sudo apt-get install apache2-utils

# Test login page
ab -n 100 -c 10 http://localhost/portal/login.php

# Test dashboard
ab -n 50 -c 5 http://localhost/portal/dashboard.php
```

### Database Performance
```bash
# Check slow queries
mysql -u isp_user -p isp_platform -e "SHOW PROCESSLIST;"

# Analyze query performance
mysql -u isp_user -p isp_platform -e "EXPLAIN SELECT * FROM customers WHERE customer_number LIKE '%CUST%';"
```

## Troubleshooting

### Common Issues

1. **Database Connection Failed**
   - Check MariaDB service
   - Verify credentials in config
   - Check database permissions

2. **404 Errors**
   - Check Apache configuration
   - Verify .htaccess rules
   - Check file permissions

3. **Payment Processing Errors**
   - Verify Stripe API keys
   - Check webhook configuration
   - Review payment logs

4. **Provisioning Failures**
   - Check network equipment connectivity
   - Verify script permissions
   - Review job queue status

### Debug Mode
```bash
# Enable debug mode
sed -i 's/DEBUG_MODE = false/DEBUG_MODE = true/' includes/config.php

# Check error logs
tail -f /var/log/apache2/error.log
```

## Security Considerations

### Production Setup
1. Change default passwords
2. Configure HTTPS/SSL
3. Set up firewall rules
4. Enable security headers
5. Regular security updates

### Access Control
1. Limit admin access by IP
2. Enable 2FA for staff
3. Regular password rotation
4. Audit log review

## Backup and Recovery; Recovery

__; 

###ull; Database Backup-recovery
imizer
```bash
# Create backup script
cat > backup.sh << 'EOF'
#!/bin/bash
DATE=$(date +%Y%m%d_%H%M%S)
mysqldump -u isp_user -p isp_platform > backups/isp_platform_$DATE.sql
tar -czf backups/files_$DATE.tar.gz public/ uploads/
EOF

chmod +x backup.sh

# Schedule daily backups
echo "0 2 * * * /home/u1/CascadeProjects/isp-platform/backup.sh" | crontab -
```

## Next Steps

### Production Deployment
1. Set up production server
2. Configure domain and SSL
3. Migrate production data
4. Set up monitoring
5. Train staff

### Feature Enhancements
1. Mobile app development
2. Advanced reporting
3. API integration
4. Multi-tenant support
5. Advanced provisioning

## Support

For technical support:
1. Check troubleshooting guide
2. Review system logs
3. Consult documentation
4. Contact development team

---

*This demo setup is for development and testing purposes only. Do not use in production without proper security hardening.*
