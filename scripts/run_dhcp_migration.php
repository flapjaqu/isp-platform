<?php
/**
 * DHCP Migration Runner
 * 
 * This script runs the DHCP database migration.
 * Usage: php run_dhcp_migration.php [--rollback]
 */

// Load the database class
require_once __DIR__ . '/../config/database.php';

try {
    // Get database connection from singleton
    $db = Database::getInstance()->getConnection();
    
    // Include the migration class
    require_once __DIR__ . '/../database/migrations/20231227_DhcpTables.php';
    
    $migration = new DhcpTablesMigration();
    
    // Check for rollback flag
    $rollback = in_array('--rollback', $argv, true);
    
    if ($rollback) {
        echo "Rolling back DHCP tables...\n";
        $result = $migration->down($db);
        $message = $result ? "✅ Successfully rolled back DHCP tables\n" : "❌ Failed to roll back DHCP tables\n";
    } else {
        echo "Running DHCP migration...\n";
        $result = $migration->up($db);
        $message = $result ? "✅ Successfully migrated DHCP tables\n" : "❌ Migration failed\n";
    }
    
    echo $message;
    exit($result ? 0 : 1);
    
} catch (PDOException $e) {
    die("❌ Database Error: " . $e->getMessage() . "\n");
} catch (Exception $e) {
    die("❌ Error: " . $e->getMessage() . "\n");
}
