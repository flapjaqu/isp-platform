<?php
/**
 * Billing Export Class
 * Handles CSV and QuickBooks exports for billing data
 * Phase 2: Billing + Payments
 */

require_once __DIR__ . '/AuditLog.php';

class BillingExport {
    private $pdo;
    private $auditLog;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
    }
    
    /**
     * Export invoices to CSV
     */
    public function exportInvoicesCSV(array $filters = []): string {
        $filename = 'invoices_export_' . date('Y-m-d_H-i-s') . '.csv';
        $filepath = sys_get_temp_dir() . '/' . $filename;
        
        try {
            $invoices = $this->getInvoicesForExport($filters);
            
            $file = fopen($filepath, 'w');
            
            // CSV headers
            fputcsv($file, [
                'Invoice Number',
                'Customer Number',
                'Customer Name',
                'Email',
                'Billing Period',
                'Due Date',
                'Total Amount',
                'Paid Amount',
                'Balance',
                'Status',
                'Created Date'
            ]);
            
            // CSV data
            foreach ($invoices as $invoice) {
                fputcsv($file, [
                    $invoice['invoice_number'],
                    $invoice['customer_number'],
                    $invoice['customer_name'],
                    $invoice['email'],
                    $invoice['billing_period'],
                    $invoice['due_date'],
                    $invoice['total_amount'],
                    $invoice['paid_amount'],
                    $invoice['balance'],
                    $invoice['status'],
                    $invoice['created_at']
                ]);
            }
            
            fclose($file);
            
            // Log export
            $this->auditLog->logCrud(
                $_SESSION['user_id'] ?? 1,
                'create',
                'export',
                0,
                null,
                [
                    'type' => 'invoices_csv',
                    'filename' => $filename,
                    'record_count' => count($invoices)
                ]
            );
            
            return $filepath;
            
        } catch (Exception $e) {
            if (file_exists($filepath)) {
                unlink($filepath);
            }
            throw $e;
        }
    }
    
    /**
     * Export payments to CSV
     */
    public function exportPaymentsCSV(array $filters = []): string {
        $filename = 'payments_export_' . date('Y-m-d_H-i-s') . '.csv';
        $filepath = sys_get_temp_dir() . '/' . $filename;
        
        try {
            $payments = $this->getPaymentsForExport($filters);
            
            $file = fopen($filepath, 'w');
            
            // CSV headers
            fputcsv($file, [
                'Transaction ID',
                'Invoice Number',
                'Customer Number',
                'Customer Name',
                'Payment Method',
                'Amount',
                'Status',
                'Processed Date',
                'Created Date'
            ]);
            
            // CSV data
            foreach ($payments as $payment) {
                fputcsv($file, [
                    $payment['transaction_id'],
                    $payment['invoice_number'],
                    $payment['customer_number'],
                    $payment['customer_name'],
                    $payment['payment_method'],
                    $payment['amount'],
                    $payment['status'],
                    $payment['processed_at'],
                    $payment['created_at']
                ]);
            }
            
            fclose($file);
            
            // Log export
            $this->auditLog->logCrud(
                $_SESSION['user_id'] ?? 1,
                'create',
                'export',
                0,
                null,
                [
                    'type' => 'payments_csv',
                    'filename' => $filename,
                    'record_count' => count($payments)
                ]
            );
            
            return $filepath;
            
        } catch (Exception $e) {
            if (file_exists($filepath)) {
                unlink($filepath);
            }
            throw $e;
        }
    }
    
    /**
     * Export to QuickBooks IIF format
     */
    public function exportQuickBooksIIF(array $filters = []): string {
        $filename = 'quickbooks_export_' . date('Y-m-d_H-i-s') . '.iif';
        $filepath = sys_get_temp_dir() . '/' . $filename;
        
        try {
            $invoices = $this->getInvoicesForExport($filters);
            $payments = $this->getPaymentsForExport($filters);
            
            $file = fopen($filepath, 'w');
            
            // IIF header
            fwrite($file, "!TRNS\tTRNSTYPE\tDATE\tACCNT\tNAME\tCLASS\tAMOUNT\tDOCNUM\tMEMO\n");
            fwrite($file, "!SPL\tSPLTYPE\tDATE\tACCNT\tNAME\tCLASS\tAMOUNT\tDOCNUM\tMEMO\n");
            fwrite($file, "!ENDTRNS\n\n");
            
            // Export invoices as transactions
            foreach ($invoices as $invoice) {
                $date = date('m/d/Y', strtotime($invoice['created_at']));
                $amount = number_format($invoice['total_amount'], 2, '.', '');
                
                // Transaction header
                fwrite($file, "TRNS\tINVOICE\t$date\tAccounts Receivable\t{$invoice['customer_name']}\t\t$amount\t{$invoice['invoice_number']}\tInvoice {$invoice['invoice_number']}\n");
                
                // Line items (simplified - one line for service revenue)
                fwrite($file, "SPL\tINVOICE\t$date\tService Revenue\t\t\t" . number_format(-$amount, 2, '.', '') . "\t{$invoice['invoice_number']}\tService Revenue\n");
                
                fwrite($file, "ENDTRNS\n");
            }
            
            // Export payments
            foreach ($payments as $payment) {
                $date = date('m/d/Y', strtotime($payment['processed_at']));
                $amount = number_format($payment['amount'], 2, '.', '');
                
                // Payment transaction
                fwrite($file, "TRNS\tPAYMENT\t$date\tUndeposited Funds\t{$payment['customer_name']}\t\t$amount\t{$payment['transaction_id']}\tPayment for Invoice {$payment['invoice_number']}\n");
                
                // Apply to accounts receivable
                fwrite($file, "SPL\tPAYMENT\t$date\tAccounts Receivable\t{$payment['customer_name']}\t\t" . number_format(-$amount, 2, '.', '') . "\t{$payment['transaction_id']}\tPayment Applied\n");
                
                fwrite($file, "ENDTRNS\n");
            }
            
            fclose($file);
            
            // Log export
            $this->auditLog->logCrud(
                $_SESSION['user_id'] ?? 1,
                'create',
                'export',
                0,
                null,
                [
                    'type' => 'quickbooks_iif',
                    'filename' => $filename,
                    'invoices_count' => count($invoices),
                    'payments_count' => count($payments)
                ]
            );
            
            return $filepath;
            
        } catch (Exception $e) {
            if (file_exists($filepath)) {
                unlink($filepath);
            }
            throw $e;
        }
    }
    
    /**
     * Generate revenue report
     */
    public function generateRevenueReport(string $startDate, string $endDate): array {
        $sql = "SELECT 
                    DATE(i.created_at) as date,
                    COUNT(*) as invoice_count,
                    SUM(i.total_amount) as total_billed,
                    SUM(i.paid_amount) as total_paid,
                    SUM(i.total_amount - i.paid_amount) as outstanding
                FROM invoices i
                WHERE i.created_at BETWEEN ? AND ?
                GROUP BY DATE(i.created_at)
                ORDER BY date ASC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$startDate, $endDate]);
        $dailyData = $stmt->fetchAll();
        
        // Calculate totals
        $totals = [
            'total_invoices' => array_sum(array_column($dailyData, 'invoice_count')),
            'total_billed' => array_sum(array_column($dailyData, 'total_billed')),
            'total_paid' => array_sum(array_column($dailyData, 'total_paid')),
            'total_outstanding' => array_sum(array_column($dailyData, 'outstanding'))
        ];
        
        return [
            'daily_data' => $dailyData,
            'totals' => $totals,
            'period' => ['start' => $startDate, 'end' => $endDate]
        ];
    }
    
    /**
     * Generate aging report
     */
    public function generateAgingReport(): array {
        $sql = "SELECT 
                    c.customer_number,
                    CONCAT(u.first_name, ' ', u.last_name) as customer_name,
                    i.invoice_number,
                    i.total_amount,
                    i.paid_amount,
                    i.total_amount - i.paid_amount as balance,
                    i.due_date,
                    DATEDIFF(NOW(), i.due_date) as days_overdue,
                    CASE 
                        WHEN DATEDIFF(NOW(), i.due_date) <= 0 THEN 'current'
                        WHEN DATEDIFF(NOW(), i.due_date) <= 30 THEN '1_30'
                        WHEN DATEDIFF(NOW(), i.due_date) <= 60 THEN '31_60'
                        WHEN DATEDIFF(NOW(), i.due_date) <= 90 THEN '61_90'
                        ELSE '90_plus'
                    END as aging_bucket
                FROM invoices i
                JOIN customers c ON i.customer_id = c.id
                JOIN users u ON c.user_id = u.id
                WHERE i.status IN ('pending', 'partial')
                AND i.total_amount > i.paid_amount
                ORDER BY i.due_date ASC";
        
        $results = $this->pdo->fetchAll($sql);
        
        // Group by aging buckets
        $agingBuckets = [
            'current' => ['count' => 0, 'amount' => 0],
            '1_30' => ['count' => 0, 'amount' => 0],
            '31_60' => ['count' => 0, 'amount' => 0],
            '61_90' => ['count' => 0, 'amount' => 0],
            '90_plus' => ['count' => 0, 'amount' => 0]
        ];
        
        foreach ($results as $row) {
            $bucket = $row['aging_bucket'];
            $agingBuckets[$bucket]['count']++;
            $agingBuckets[$bucket]['amount'] += $row['balance'];
        }
        
        return [
            'details' => $results,
            'summary' => $agingBuckets,
            'total_outstanding' => array_sum(array_column($agingBuckets, 'amount'))
        ];
    }
    
    /**
     * Download exported file
     */
    public function downloadFile(string $filepath): void {
        if (!file_exists($filepath)) {
            throw new Exception('Export file not found');
        }
        
        $filename = basename($filepath);
        $filesize = filesize($filepath);
        
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . $filesize);
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        
        readfile($filepath);
        
        // Clean up temp file
        unlink($filepath);
    }
    
    /**
     * Private helper methods
     */
    private function getInvoicesForExport(array $filters): array {
        $sql = "SELECT i.*, c.customer_number,
                       CONCAT(u.first_name, ' ', u.last_name) as customer_name,
                       u.email,
                       i.total_amount - i.paid_amount as balance
                FROM invoices i
                JOIN customers c ON i.customer_id = c.id
                JOIN users u ON c.user_id = u.id
                WHERE 1=1";
        
        $params = [];
        
        if (!empty($filters['date_from'])) {
            $sql .= " AND i.created_at >= ?";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $sql .= " AND i.created_at <= ?";
            $params[] = $filters['date_to'];
        }
        
        if (!empty($filters['status'])) {
            $sql .= " AND i.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['customer_id'])) {
            $sql .= " AND i.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        
        $sql .= " ORDER BY i.created_at DESC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    private function getPaymentsForExport(array $filters): array {
        $sql = "SELECT p.*, i.invoice_number, c.customer_number,
                       CONCAT(u.first_name, ' ', u.last_name) as customer_name
                FROM payments p
                JOIN invoices i ON p.invoice_id = i.id
                JOIN customers c ON i.customer_id = c.id
                JOIN users u ON c.user_id = u.id
                WHERE 1=1";
        
        $params = [];
        
        if (!empty($filters['date_from'])) {
            $sql .= " AND p.created_at >= ?";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $sql .= " AND p.created_at <= ?";
            $params[] = $filters['date_to'];
        }
        
        if (!empty($filters['payment_method'])) {
            $sql .= " AND p.payment_method = ?";
            $params[] = $filters['payment_method'];
        }
        
        $sql .= " ORDER BY p.created_at DESC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
