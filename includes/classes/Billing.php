<?php
/**
 * Billing and Invoicing Class
 * Handles invoice generation, payment processing, and billing operations
 * Phase 2: Billing + Payments
 */

require_once __DIR__ . '/AuditLog.php';

class Billing {
    private $pdo;
    private $auditLog;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
    }
    
    /**
     * Generate monthly invoices for all active services
     */
    public function generateMonthlyInvoices($billing_date = null) {
        $billing_date = $billing_date ?? date('Y-m-d');
        $generated_count = 0;
        $errors = [];
        
        try {
            // Get all active services that need billing
            $stmt = $this->pdo->prepare("
                SELECT s.*, c.customer_id, c.customer_number, u.email, u.first_name, u.last_name,
                       sp.name as plan_name, sp.service_type
                FROM services s
                JOIN customers c ON s.customer_id = c.id
                JOIN users u ON c.user_id = u.id
                JOIN service_plans sp ON s.service_plan_id = sp.id
                WHERE s.status = 'active' 
                AND (s.end_date IS NULL OR s.end_date >= ?)
                AND DAY(s.start_date) <= DAY(?)
                AND NOT EXISTS (
                    SELECT 1 FROM invoices i 
                    WHERE i.customer_id = c.id 
                    AND i.invoice_date = DATE_FORMAT(?, '%Y-%m-01')
                    AND i.status != 'cancelled'
                )
                ORDER BY c.id
            ");
            $stmt->execute([$billing_date, $billing_date, $billing_date]);
            $services = $stmt->fetchAll();
            
            // Group services by customer
            $customers_services = [];
            foreach ($services as $service) {
                $customers_services[$service['customer_id']][] = $service;
            }
            
            // Generate invoice for each customer
            foreach ($customers_services as $customer_id => $customer_services) {
                $result = $this->generateCustomerInvoice($customer_id, $customer_services, $billing_date);
                
                if ($result['success']) {
                    $generated_count++;
                } else {
                    $errors[] = "Customer {$customer_id}: " . $result['message'];
                }
            }
            
            log_message('INFO', "Monthly invoice generation completed", [
                'date' => $billing_date,
                'generated' => $generated_count,
                'errors' => count($errors)
            ]);
            
            return [
                'success' => true,
                'generated' => $generated_count,
                'errors' => $errors
            ];
            
        } catch (Exception $e) {
            log_message('ERROR', 'Monthly invoice generation failed: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Invoice generation failed',
                'errors' => [$e->getMessage()]
            ];
        }
    }
    
    /**
     * Generate invoice for a specific customer
     */
    public function generateCustomerInvoice($customer_id, $services = null, $billing_date = null) {
        try {
            $this->pdo->beginTransaction();
            
            $billing_date = $billing_date ?? date('Y-m-d');
            $invoice_date = date('Y-m-01', strtotime($billing_date));
            $due_date = date('Y-m-d', strtotime($invoice_date . ' +14 days'));
            
            // Get services if not provided
            if ($services === null) {
                $stmt = $this->pdo->prepare("
                    SELECT s.*, sp.name as plan_name, sp.service_type
                    FROM services s
                    JOIN service_plans sp ON s.service_plan_id = sp.id
                    WHERE s.customer_id = ? AND s.status = 'active'
                    AND (s.end_date IS NULL OR s.end_date >= ?)
                ");
                $stmt->execute([$customer_id, $billing_date]);
                $services = $stmt->fetchAll();
            }
            
            if (empty($services)) {
                return ['success' => false, 'message' => 'No active services found'];
            }
            
            // Get customer info
            $stmt = $this->pdo->prepare("
                SELECT c.*, u.email, u.first_name, u.last_name
                FROM customers c
                JOIN users u ON c.user_id = u.id
                WHERE c.id = ?
            ");
            $stmt->execute([$customer_id]);
            $customer = $stmt->fetch();
            
            // Create invoice
            $invoice_number = generate_invoice_number();
            $stmt = $this->pdo->prepare("
                INSERT INTO invoices (customer_id, invoice_number, invoice_date, due_date, status, subtotal, tax_amount, total_amount)
                VALUES (?, ?, ?, ?, 'draft', 0, 0, 0)
            ");
            $stmt->execute([$customer_id, $invoice_number, $invoice_date, $due_date]);
            $invoice_id = $this->pdo->lastInsertId();
            
            // Calculate invoice totals
            $subtotal = 0;
            foreach ($services as $service) {
                $subtotal += $service['monthly_rate'];
                
                // Add service line item
                $stmt = $this->pdo->prepare("
                    INSERT INTO invoice_items (invoice_id, item_type, description, quantity, unit_price, line_total, service_id)
                    VALUES (?, 'service', ?, 1, ?, ?, ?)
                ");
                $stmt->execute([
                    $invoice_id,
                    $service['plan_name'] . ' - ' . $service['service_number'],
                    $service['monthly_rate'],
                    $service['monthly_rate'],
                    $service['id']
                ]);
                
                // Add equipment fee if applicable
                $stmt = $this->pdo->prepare("
                    SELECT COUNT(*) as equipment_count
                    FROM equipment_assignments ea
                    JOIN equipment e ON ea.equipment_id = e.id
                    WHERE ea.service_id = ? AND ea.return_date IS NULL
                ");
                $stmt->execute([$service['id']]);
                $equipment_count = $stmt->fetch()['equipment_count'];
                
                if ($equipment_count > 0) {
                    $equipment_fee = $service['equipment_fee'] * $equipment_count;
                    $subtotal += $equipment_fee;
                    
                    $stmt = $this->pdo->prepare("
                        INSERT INTO invoice_items (invoice_id, item_type, description, quantity, unit_price, line_total, service_id)
                        VALUES (?, 'equipment', ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $invoice_id,
                        'Equipment rental - ' . $equipment_count . ' device(s)',
                        $equipment_count,
                        $service['equipment_fee'],
                        $equipment_fee,
                        $service['id']
                    ]);
                }
            }
            
            // Calculate taxes and fees
            $tax_rate_state = floatval(config('tax_rate_state', 0));
            $tax_rate_county = floatval(config('tax_rate_county', 0));
            $tax_rate_city = floatval(config('tax_rate_city', 0));
            $regulatory_fee = floatval(config('regulatory_fee', 0));
            $admin_fee = floatval(config('admin_fee', 0));
            
            $total_tax_rate = $tax_rate_state + $tax_rate_county + $tax_rate_city;
            $tax_amount = $subtotal * $total_tax_rate;
            $total_amount = $subtotal + $tax_amount + $regulatory_fee + $admin_fee;
            
            // Add tax line item
            if ($tax_amount > 0) {
                $stmt = $this->pdo->prepare("
                    INSERT INTO invoice_items (invoice_id, item_type, description, quantity, unit_price, line_total)
                    VALUES (?, 'tax', ?, 1, ?, ?)
                ");
                $stmt->execute([
                    $invoice_id,
                    'Tax (' . ($total_tax_rate * 100) . '%)',
                    $tax_amount,
                    $tax_amount
                ]);
            }
            
            // Add fees
            if ($regulatory_fee > 0) {
                $stmt = $this->pdo->prepare("
                    INSERT INTO invoice_items (invoice_id, item_type, description, quantity, unit_price, line_total)
                    VALUES (?, 'fee', ?, 1, ?, ?)
                ");
                $stmt->execute([
                    $invoice_id,
                    'Regulatory Fee',
                    $regulatory_fee,
                    $regulatory_fee
                ]);
            }
            
            if ($admin_fee > 0) {
                $stmt = $this->pdo->prepare("
                    INSERT INTO invoice_items (invoice_id, item_type, description, quantity, unit_price, line_total)
                    VALUES (?, 'fee', ?, 1, ?, ?)
                ");
                $stmt->execute([
                    $invoice_id,
                    'Administrative Fee',
                    $admin_fee,
                    $admin_fee
                ]);
            }
            
            // Update invoice totals
            $stmt = $this->pdo->prepare("
                UPDATE invoices 
                SET subtotal = ?, tax_amount = ?, total_amount = ?, status = 'sent'
                WHERE id = ?
            ");
            $stmt->execute([$subtotal, $tax_amount, $total_amount, $invoice_id]);
            
            $this->pdo->commit();
            
            // Log invoice generation
            $this->logActivity('create', 'invoices', $invoice_id, [
                'invoice_number' => $invoice_number,
                'customer_id' => $customer_id,
                'total_amount' => $total_amount
            ]);
            
            return [
                'success' => true,
                'invoice_id' => $invoice_id,
                'invoice_number' => $invoice_number,
                'total_amount' => $total_amount
            ];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Customer invoice generation failed: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Process payment
     */
    public function processPayment($invoice_id, $payment_method, $amount = null) {
        try {
            $this->pdo->beginTransaction();
            
            // Get invoice details
            $stmt = $this->pdo->prepare("
                SELECT i.*, c.customer_id
                FROM invoices i
                JOIN customers c ON i.customer_id = c.id
                WHERE i.id = ? AND i.status IN ('sent', 'overdue')
            ");
            $stmt->execute([$invoice_id]);
            $invoice = $stmt->fetch();
            
            if (!$invoice) {
                return ['success' => false, 'message' => 'Invoice not found or already paid'];
            }
            
            $payment_amount = $amount ?? ($invoice['total_amount'] - $invoice['paid_amount']);
            
            if ($payment_amount <= 0) {
                return ['success' => false, 'message' => 'Invalid payment amount'];
            }
            
            // Create payment record
            $stmt = $this->pdo->prepare("
                INSERT INTO payments (customer_id, invoice_id, payment_method, payment_type, amount, status)
                VALUES (?, ?, ?, 'invoice', ?, 'pending')
            ");
            $stmt->execute([$invoice['customer_id'], $invoice_id, $payment_method, $payment_amount]);
            $payment_id = $this->pdo->lastInsertId();
            
            // Process with Stripe (simplified - would integrate with actual Stripe API)
            $stripe_result = $this->processStripePayment($payment_id, $payment_amount, $payment_method);
            
            if (!$stripe_result['success']) {
                $stmt = $this->pdo->prepare("
                    UPDATE payments 
                    SET status = 'failed', failure_reason = ?, processed_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$stripe_result['message'], $payment_id]);
                
                $this->pdo->rollBack();
                return ['success' => false, 'message' => $stripe_result['message']];
            }
            
            // Update payment record
            $stmt = $this->pdo->prepare("
                UPDATE payments 
                SET status = 'completed', transaction_id = ?, processed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$stripe_result['transaction_id'], $payment_id]);
            
            // Update invoice
            $new_paid_amount = $invoice['paid_amount'] + $payment_amount;
            $new_status = $new_paid_amount >= $invoice['total_amount'] ? 'paid' : 'sent';
            
            $stmt = $this->pdo->prepare("
                UPDATE invoices 
                SET paid_amount = ?, status = ?
                WHERE id = ?
            ");
            $stmt->execute([$new_paid_amount, $new_status, $invoice_id]);
            
            $this->pdo->commit();
            
            // Send receipt
            $this->sendPaymentReceipt($payment_id);
            
            // Log payment
            $this->logActivity('payment', 'payments', $payment_id, [
                'invoice_id' => $invoice_id,
                'amount' => $payment_amount,
                'payment_method' => $payment_method
            ]);
            
            return [
                'success' => true,
                'payment_id' => $payment_id,
                'amount' => $payment_amount,
                'remaining_balance' => $invoice['total_amount'] - $new_paid_amount
            ];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            log_message('ERROR', 'Payment processing failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Payment processing failed'];
        }
    }
    
    /**
     * Process Stripe payment (placeholder - would integrate with actual Stripe API)
     */
    private function processStripePayment($payment_id, $amount, $payment_method) {
        // This is a simplified implementation
        // In production, this would use the Stripe PHP SDK
        
        if (empty(STRIPE_SECRET_KEY)) {
            return ['success' => false, 'message' => 'Stripe not configured'];
        }
        
        // Simulate payment processing
        $transaction_id = 'ch_' . bin2hex(random_bytes(16));
        
        // Simulate occasional failures for testing
        if (mt_rand(1, 100) <= 5) { // 5% failure rate
            return ['success' => false, 'message' => 'Payment declined by bank'];
        }
        
        return [
            'success' => true,
            'transaction_id' => $transaction_id
        ];
    }
    
    /**
     * Send payment receipt
     */
    private function sendPaymentReceipt($payment_id) {
        // Get payment details
        $stmt = $this->pdo->prepare("
            SELECT p.*, i.invoice_number, c.customer_number, u.email, u.first_name, u.last_name
            FROM payments p
            JOIN invoices i ON p.invoice_id = i.id
            JOIN customers c ON p.customer_id = c.id
            JOIN users u ON c.user_id = u.id
            WHERE p.id = ?
        ");
        $stmt->execute([$payment_id]);
        $payment = $stmt->fetch();
        
        if (!$payment) {
            return false;
        }
        
        // Send email (simplified - would use actual email service)
        $subject = 'Payment Receipt - Invoice #' . $payment['invoice_number'];
        $message = "Dear {$payment['first_name']} {$payment['last_name']},\n\n";
        $message .= "Thank you for your payment of $" . number_format($payment['amount'], 2) . "\n";
        $message .= "Invoice: {$payment['invoice_number']}\n";
        $message .= "Transaction ID: {$payment['transaction_id']}\n";
        $message .= "Date: " . date('Y-m-d H:i:s') . "\n\n";
        $message .= "Thank you for your business!";
        
        log_message('INFO', 'Payment receipt sent', [
            'payment_id' => $payment_id,
            'email' => $payment['email']
        ]);
        
        return true;
    }
    
    /**
     * Get overdue invoices
     */
    public function getOverdueInvoices() {
        $stmt = $this->pdo->prepare("
            SELECT i.*, c.customer_number, u.email, u.first_name, u.last_name
            FROM invoices i
            JOIN customers c ON i.customer_id = c.id
            JOIN users u ON c.user_id = u.id
            WHERE i.due_date < CURDATE() 
            AND i.status IN ('sent', 'overdue')
            AND i.paid_amount < i.total_amount
            ORDER BY i.due_date ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }
    
    /**
     * Process dunning (late payment notices)
     */
    public function processDunning() {
        $overdue_invoices = $this->getOverdueInvoices();
        $processed = 0;
        
        foreach ($overdue_invoices as $invoice) {
            $days_overdue = (strtotime(date('Y-m-d')) - strtotime($invoice['due_date'])) / (60 * 60 * 24);
            
            // Check if we should send a notice based on retry schedule
            $retry_days = explode(',', config('payment_retry_days', '16,23,30'));
            $should_send = false;
            
            foreach ($retry_days as $day) {
                if ($days_overdue >= intval($day) && $days_overdue < intval($day) + 7) {
                    $should_send = true;
                    break;
                }
            }
            
            if ($should_send) {
                $this->sendDunningNotice($invoice, $days_overdue);
                $processed++;
                
                // Update invoice status to overdue if applicable
                if ($days_overdue >= 30) {
                    $stmt = $this->pdo->prepare("UPDATE invoices SET status = 'overdue' WHERE id = ?");
                    $stmt->execute([$invoice['id']]);
                }
            }
            
            // Check for suspension
            $suspension_days = intval(config('suspension_days', 45));
            if ($days_overdue >= $suspension_days) {
                $this->suspendCustomerServices($invoice['customer_id']);
            }
        }
        
        return ['processed' => $processed];
    }
    
    /**
     * Send dunning notice
     */
    private function sendDunningNotice($invoice, $days_overdue) {
        $subject = 'Payment Reminder - Invoice #' . $invoice['invoice_number'];
        $message = "Dear {$invoice['first_name']} {$invoice['last_name']},\n\n";
        $message .= "This is a reminder that invoice #{$invoice['invoice_number']} is {$days_overdue} days overdue.\n";
        $message .= "Amount due: $" . number_format($invoice['total_amount'] - $invoice['paid_amount'], 2) . "\n";
        $message .= "Due date: " . date('M j, Y', strtotime($invoice['due_date'])) . "\n\n";
        $message .= "Please make a payment as soon as possible to avoid service interruption.\n\n";
        $message .= "Thank you";
        
        log_message('INFO', 'Dunning notice sent', [
            'invoice_id' => $invoice['id'],
            'days_overdue' => $days_overdue
        ]);
    }
    
    /**
     * Suspend customer services
     */
    private function suspendCustomerServices($customer_id) {
        $stmt = $this->pdo->prepare("
            UPDATE services 
            SET status = 'suspended' 
            WHERE customer_id = ? AND status = 'active'
        ");
        $stmt->execute([$customer_id]);
        
        log_message('WARNING', 'Customer services suspended', ['customer_id' => $customer_id]);
    }
    
    /**
     * Get billing statistics
     */
    public function getBillingStats($period = 'month') {
        $date_condition = '';
        
        switch ($period) {
            case 'day':
                $date_condition = 'DATE(i.invoice_date) = CURDATE()';
                break;
            case 'week':
                $date_condition = 'YEARWEEK(i.invoice_date) = YEARWEEK(CURDATE())';
                break;
            case 'month':
                $date_condition = 'YEAR(i.invoice_date) = YEAR(CURDATE()) AND MONTH(i.invoice_date) = MONTH(CURDATE())';
                break;
            case 'year':
                $date_condition = 'YEAR(i.invoice_date) = YEAR(CURDATE())';
                break;
        }
        
        $stmt = $this->pdo->prepare("
            SELECT 
                COUNT(*) as total_invoices,
                SUM(total_amount) as total_billed,
                SUM(paid_amount) as total_paid,
                SUM(total_amount - paid_amount) as outstanding,
                SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_invoices,
                SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) as overdue_invoices
            FROM invoices i
            WHERE {$date_condition}
        ");
        $stmt->execute();
        return $stmt->fetch();
    }
    
    /**
     * Export billing data to CSV
     */
    public function exportToCSV($start_date, $end_date, $type = 'invoices') {
        $filename = "billing_export_{$type}_" . date('Y-m-d') . ".csv";
        $filepath = UPLOAD_PATH . $filename;
        
        $handle = fopen($filepath, 'w');
        
        if ($type === 'invoices') {
            // Header
            fputcsv($handle, ['Invoice Number', 'Customer Number', 'Customer Name', 'Email', 
                             'Invoice Date', 'Due Date', 'Status', 'Subtotal', 'Tax', 'Total', 'Paid', 'Balance']);
            
            // Data
            $stmt = $this->pdo->prepare("
                SELECT i.invoice_number, c.customer_number, CONCAT(u.first_name, ' ', u.last_name) as customer_name,
                       u.email, i.invoice_date, i.due_date, i.status, i.subtotal, i.tax_amount, 
                       i.total_amount, i.paid_amount, (i.total_amount - i.paid_amount) as balance
                FROM invoices i
                JOIN customers c ON i.customer_id = c.id
                JOIN users u ON c.user_id = u.id
                WHERE i.invoice_date BETWEEN ? AND ?
                ORDER BY i.invoice_date DESC
            ");
            $stmt->execute([$start_date, $end_date]);
            
            while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
                fputcsv($handle, $row);
            }
        }
        
        fclose($handle);
        return $filename;
    }
    
    /**
     * Log activity for audit trail
     */
    private function logActivity($action, $table, $record_id, $details = []) {
        $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
        
        $stmt = $this->pdo->prepare("
            INSERT INTO audit_log (user_id, action, table_name, record_id, new_values, ip_address, user_agent, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $user_id,
            $action,
            $table,
            $record_id,
            json_encode($details),
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }
}

?>
