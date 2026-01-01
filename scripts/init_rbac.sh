#!/bin/bash
# RBAC Initialization Script
# Sets up default permissions and roles for the ISP Platform

echo "Initializing RBAC system for ISP Platform..."

# Check if we're in the right directory
if [ ! -f "config/config.php" ]; then
    echo "Error: Please run this script from the ISP platform root directory"
    exit 1
fi

# Create a temporary PHP script to initialize RBAC
cat > /tmp/init_rbac.php << 'EOF'
<?php
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/classes/RBAC.php';

try {
    $rbac = new RBAC();
    
    echo "Initializing default permissions and roles...\n";
    $rbac->initializeDefaults();
    
    echo "RBAC initialization completed successfully!\n";
    echo "Default permissions have been created for:\n";
    echo "- Admin: Full access to all resources\n";
    echo "- Support: Customer, service, billing, and support management\n";
    echo "- Installer: Customer read, service management, basic support\n";
    echo "- Readonly: Read-only access to all resources\n";
    
} catch (Exception $e) {
    echo "Error initializing RBAC: " . $e->getMessage() . "\n";
    exit(1);
}
EOF

# Run the PHP script
php /tmp/init_rbac.php

# Clean up
rm -f /tmp/init_rbac.php

echo "RBAC initialization complete!"
