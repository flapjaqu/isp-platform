#!/usr/bin/php
<?php
/**
 * Billing Cron Job
 * Automated billing processes for the ISP Platform
 */

define('ISP_PLATFORM', true);
require_once __DIR__ . '/../includes/config.php';

// Set execution time limit
set_time_limit(3600); // 1 hour

echo "ISP Platform Billing Cron - " . date('Y-m-d H:i:s') . "\n";
echo "==========================================\n";

$billing = new Billing();
$processed = 0;
$errors = 0;

// 1. Generate monthly invoices (run on 1st of month)
if (date('d') == '01') {
    echo "\n[1] Generating monthly invoices...\n";
    $result = $billing->generateMonthlyInvoices();
    
    if ($result['success']) {
        echo "Generated {$result['generated']} invoices\n";
        $processed += $result['generated'];
        
        if (!empty($result['errors'])) {
            echo "Errors encountered:\n";
            foreach ($result['errors'] as $error) {
                echo "  - $error\n";
                $errors++;
            }
        }
    } else {
        echo "Invoice generation failed: {$result['message']}\n";
        $errors++;
    }
} else {
    echo "\n[1] Skipping invoice generation (not 1st of month)\n";
}

// 2. Process dunning notices
echo "\n[2] Processing dunning notices...\n";
$dunning_result = $billing->processDunning();
echo "Processed {$dunning_result['processed']} dunning notices\n";
$processed += $dunning_result['processed'];

// 3. Generate daily billing reports
echo "\n[3] Generating daily reports...\n";
$stats = $billing->getBillingStats('day');
echo "Daily billing stats:\n";
echo "  - Total invoices: {$stats['total_invoices']}\n";
echo "  - Total billed: $" . number_format($stats['total_billed'], 2) . "\n";
echo "  - Total paid: $" . number_format($stats['total_paid'], 2) . "\n";
echo "  - Outstanding: $" . number_format($stats['outstanding'], 2) . "\n";
echo "  - Paid invoices: {$stats['paid_invoices']}\n";
echo "  - Overdue invoices: {$stats['overdue_invoices']}\n";

// 4. Check for system issues
echo "\n[4] System health check...\n";

// Check database connection
try {
    $pdo = get_db_connection();
    $stmt = $pdo->query("SELECT 1");
    echo "  - Database connection: OK\n";
} catch (Exception $e) {
    echo "  - Database connection: FAILED - {$e->getMessage()}\n";
    $errors++;
}

// Check disk space
$upload_path = UPLOAD_PATH;
if (is_dir($upload_path)) {
    $free_space = disk_free_space($upload_path);
    $total_space = disk_total_space($upload_path);
    $percent_used = (($total_space - $free_space) / $total_space) * 100;
    
    echo "  - Disk space: " . number_format($percent_used, 1) . "% used\n";
    
    if ($percent_used > 90) {
        echo "    WARNING: Disk space critically low!\n";
        $errors++;
    }
} else {
    echo "  - Upload directory: NOT FOUND\n";
    $errors++;
}

// Check log directory
$log_path = LOG_PATH;
if (!is_dir($log_path)) {
    if (!mkdir($log_path, 0755, true)) {
        echo "  - Log directory: CANNOT CREATE\n";
        $errors++;
    } else {
        echo "  - Log directory: CREATED\n";
    }
} else {
    echo "  - Log directory: OK\n";
}

// 5. Cleanup old logs
echo "\n[5] Cleaning up old logs...\n";
$old_logs = 0;
if (is_dir($log_path)) {
    $files = glob($log_path . '*.log');
    foreach ($files as $file) {
        if (filemtime($file) < strtotime('-30 days')) {
            if (unlink($file)) {
                $old_logs++;
            }
        }
    }
    echo "  - Removed $old_logs old log files\n";
}

// Summary
echo "\n==========================================\n";
echo "Cron execution completed\n";
echo "Processed: $processed operations\n";
echo "Errors: $errors\n";
echo "Duration: " . round(microtime(true) - $_SERVER['REQUEST_TIME_FLOAT'], 2) . " seconds\n";

// Log cron execution
log_message('INFO', 'Billing cron completed', [
    'processed' => $processed,
    'errors' => $errors,
    'duration' => round(microtime(true) - $_SERVER['REQUEST_TIME_FLOAT'], 2)
]);

// Exit with error code if there were errors
if ($errors > 0) {
    exit(1);
} else {
    exit(0);
}

?>
