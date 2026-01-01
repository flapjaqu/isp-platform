#!/usr/bin/env php
<?php
/**
 * OLT/ACS Migration Runner
 * 
 * This script runs the OLT/ACS database migration.
 * 
 * Usage:
 *   ./scripts/run_olt_acs_migration.php [--rollback] [--force]
 * 
 * Options:
 *   --rollback  Roll back the migration (drop tables)
 *   --force     Skip confirmation prompts
 */

// Check if running from command line
if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.\n");
}

// Set error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Helper function to display messages
function showMessage($message, $type = 'info') {
    $colors = [
        'success' => "\033[0;32m", // Green
        'error'   => "\033[0;31m", // Red
        'warning' => "\033[1;33m", // Yellow
        'info'    => "\033[0;36m", // Cyan
        'reset'   => "\033[0m"     // Reset
    ];
    
    $color = $colors[$type] ?? $colors['info'];
    echo "{$color}{$message}{$colors['reset']}\n";
}

// Check for required PHP extensions
$requiredExtensions = ['pdo', 'pdo_mysql'];
$missingExtensions = [];

foreach ($requiredExtensions as $ext) {
    if (!extension_loaded($ext)) {
        $missingExtensions[] = $ext;
    }
}

if (!empty($missingExtensions)) {
    showMessage("❌ The following PHP extensions are required but not loaded: " . implode(', ', $missingExtensions), 'error');
    exit(1);
}

// Parse command line arguments
$options = getopt('', ['rollback', 'force']);
$rollback = isset($options['rollback']);
$force = isset($options['force']);

// Display banner
showMessage("\n=== OLT/ACS Database Migration Tool ===\n", 'info');

// Load configuration
try {
    $configPath = __DIR__ . '/../config/database.php';
    if (!file_exists($configPath)) {
        throw new Exception("Database configuration file not found at: $configPath");
    }
    
    require_once $configPath;
    
    // Get database connection from singleton
    $db = Database::getInstance()->getConnection();
    
    // Include the migration class
    $migrationPath = __DIR__ . '/../database/migrations/20231227_OltAcsIntegration.php';
    if (!file_exists($migrationPath)) {
        throw new Exception("Migration file not found at: $migrationPath");
    }
    
    require_once $migrationPath;
    
    $migration = new OltAcsIntegration();
    
    // Check for rollback
    if ($rollback) {
        showMessage("⚠️  WARNING: This will drop all OLT/ACS related tables!", 'warning');
        
        if (!$force) {
            showMessage("Type 'yes' to confirm rollback: ", 'warning');
            $handle = fopen('php://stdin', 'r');
            $input = trim(fgets($handle));
            
            if (strtolower($input) !== 'yes') {
                showMessage("Rollback cancelled.", 'info');
                exit(0);
            }
        }
        
        showMessage("Rolling back OLT/ACS tables...", 'info');
        $startTime = microtime(true);
        $result = $migration->down($db);
        $timeElapsed = round(microtime(true) - $startTime, 2);
        
        if ($result) {
            showMessage("✅ Successfully rolled back OLT/ACS tables in {$timeElapsed}s", 'success');
        } else {
            showMessage("❌ Failed to roll back OLT/ACS tables", 'error');
            exit(1);
        }
    } else {
        showMessage("Running OLT/ACS migration...", 'info');
        $startTime = microtime(true);
        $result = $migration->up($db);
        $timeElapsed = round(microtime(true) - $startTime, 2);
        
        if ($result) {
            showMessage("✅ Successfully migrated OLT/ACS tables in {$timeElapsed}s", 'success');
            
            // Display summary of created tables
            $tables = ['olt_devices', 'olt_ports', 'ont_inventory', 'acs_config', 'acs_events'];
            showMessage("\nCreated/Updated Tables:", 'info');
            foreach ($tables as $table) {
                showMessage("  • {$table}", 'info');
            }
            
            showMessage("\nNext steps:", 'info');
            showMessage("  1. Configure your OLT devices using the OltIntegration class");
            showMessage("  2. Set up the ACS configuration for each OLT");
            showMessage("  3. Start registering ONTs with the registerOnt() method\n");
            
        } else {
            showMessage("❌ Migration failed after {$timeElapsed}s", 'error');
            exit(1);
        }
    }
    
    exit(0);
    
} catch (PDOException $e) {
    showMessage("❌ Database Error: " . $e->getMessage(), 'error');
    exit(1);
} catch (Exception $e) {
    showMessage("❌ Error: " . $e->getMessage(), 'error');
    exit(1);
}

