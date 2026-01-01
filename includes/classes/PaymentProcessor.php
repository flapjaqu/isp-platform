<?php
/**
 * Payment Processing Class
 * Handles payment gateway integrations and processing
 * Phase 2: Billing + Payments
 */

require_once __DIR__ . '/AuditLog.php';

class PaymentProcessor {
    private $pdo;
    private $auditLog;
    private $config;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
        $this->config = $this->getPaymentConfig();
    }
    
    /**
     * Process payment via Stripe
     */
    public function processStripePayment(int $invoiceId, string $token, float $amount): array {
        try {
            // Get invoice details
            $invoice = $this->getInvoice($invoiceId);
            if (!$invoice) {
                throw new Exception('Invoice not found');
            }
            
            // Initialize Stripe (simplified - in production use proper SDK)
            $stripeData = [
                'amount' => intval($amount * 100), // Convert to cents
                'currency' => 'usd',
                'source' => $token,
                'description' => "Invoice #{$invoice['invoice_number']}",
                'metadata' => [
                    'invoice_id' => $invoiceId,
                    'customer_id' => $invoice['customer_id']
                ]
            ];
            
            // Process payment (mock implementation)
            $paymentResult = $this->mockStripeCharge($stripeData);
            
            if ($paymentResult['success']) {
                // Record payment
                $paymentId = $this->recordPayment(
                    $invoiceId,
                    'stripe',
                    $amount,
                    $paymentResult['transaction_id'],
                    'completed'
                );
                
                // Update invoice status
                $this->updateInvoiceStatus($invoiceId, $amount);
                
                return [
                    'success' => true,
                    'payment_id' => $paymentId,
                    'transaction_id' => $paymentResult['transaction_id'],
                    'amount' => $amount
                ];
            } else {
                throw new Exception($paymentResult['message']);
            }
            
        } catch (Exception $e) {
            $this->auditLog->logCrud(
                $_SESSION['user_id'] ?? 1,
                'create',
                'payment',
                0,
                null,
                [
                    'invoice_id' => $invoiceId,
                    'amount' => $amount,
                    'status' => 'failed',
                    'error' => $e->getMessage()
                ]
            );
            
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Process ACH payment
     */
    public function processACHPayment(int $invoiceId, array $bankDetails, float $amount): array {
        try {
            $invoice = $this->getInvoice($invoiceId);
            if (!$invoice) {
                throw new Exception('Invoice not found');
            }
            
            // Validate bank details
            $this->validateBankDetails($bankDetails);
            
            // Process ACH (mock implementation)
            $achResult = $this->mockACHTransfer([
                'account_number' => $bankDetails['account_number'],
                'routing_number' => $bankDetails['routing_number'],
                'account_type' => $bankDetails['account_type'],
                'amount' => $amount,
                'description' => "Invoice #{$invoice['invoice_number']}"
            ]);
            
            if ($achResult['success']) {
                $paymentId = $this->recordPayment(
                    $invoiceId,
                    'ach',
                    $amount,
                    $achResult['transaction_id'],
                    'pending' // ACH payments are initially pending
                );
                
                return [
                    'success' => true,
                    'payment_id' => $paymentId,
                    'transaction_id' => $achResult['transaction_id'],
                    'amount' => $amount,
                    'status' => 'pending'
                ];
            } else {
                throw new Exception($achResult['message']);
            }
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Handle webhook from payment gateway
     */
    public function handleWebhook(string $gateway, array $payload): bool {
        try {
            switch ($gateway) {
                case 'stripe':
                    return $this->handleStripeWebhook($payload);
                case 'paypal':
                    return $this->handlePayPalWebhook($payload);
                default:
                    throw new Exception("Unsupported gateway: $gateway");
            }
        } catch (Exception $e) {
            error_log("Webhook error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Refund payment
     */
    public function refundPayment(int $paymentId, float $amount = null, string $reason = ''): array {
        try {
            // Get payment details
            $payment = $this->getPayment($paymentId);
            if (!$payment) {
                throw new Exception('Payment not found');
            }
            
            $refundAmount = $amount ?: $payment['amount'];
            
            // Process refund based on gateway
            $refundResult = $this->processGatewayRefund($payment, $refundAmount);
            
            if ($refundResult['success']) {
                // Record refund
                $refundId = $this->recordRefund(
                    $paymentId,
                    $refundAmount,
                    $reason,
                    $refundResult['refund_id']
                );
                
                // Update invoice if fully refunded
                $this->adjustInvoiceForRefund($payment['invoice_id'], $refundAmount);
                
                return [
                    'success' => true,
                    'refund_id' => $refundId,
                    'amount' => $refundAmount
                ];
            } else {
                throw new Exception($refundResult['message']);
            }
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Get payment methods for customer
     */
    public function getCustomerPaymentMethods(int $customerId): array {
        $sql = "SELECT * FROM customer_payment_methods 
                WHERE customer_id = ? AND is_active = 1
                ORDER BY is_default DESC, created_at DESC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$customerId]);
        return $stmt->fetchAll();
    }
    
    /**
     * Save payment method for customer
     */
    public function savePaymentMethod(int $customerId, array $methodData): array {
        try {
            // Validate method data
            $this->validatePaymentMethod($methodData);
            
            $sql = "INSERT INTO customer_payment_methods (
                customer_id, method_type, gateway, token, last_four,
                expiry_month, expiry_year, is_default, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                $customerId,
                $methodData['type'],
                $methodData['gateway'],
                $methodData['token'],
                $methodData['last_four'],
                $methodData['expiry_month'] ?? null,
                $methodData['expiry_year'] ?? null,
                $methodData['is_default'] ?? false
            ]);
            
            $methodId = $this->pdo->lastInsertId();
            
            return ['success' => true, 'method_id' => $methodId];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Private helper methods
     */
    private function getPaymentConfig(): array {
        $sql = "SELECT `key`, value FROM settings WHERE `key` LIKE 'payment_%'";
        $results = $this->pdo->fetchAll($sql);
        
        $config = [];
        foreach ($results as $result) {
            $config[substr($result['key'], 8)] = $result['value']; // Remove 'payment_' prefix
        }
        
        return $config;
    }
    
    private function getInvoice(int $invoiceId): array {
        $sql = "SELECT * FROM invoices WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$invoiceId]);
        return $stmt->fetch() ?: [];
    }
    
    private function recordPayment(int $invoiceId, string $method, float $amount, string $transactionId, string $status): int {
        $sql = "INSERT INTO payments (
            invoice_id, payment_method, amount, transaction_id,
            status, processed_at, created_at
        ) VALUES (?, ?, ?, ?, ?, NOW(), NOW())";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$invoiceId, $method, $amount, $transactionId, $status]);
        
        return $this->pdo->lastInsertId();
    }
    
    private function updateInvoiceStatus(int $invoiceId, float $paymentAmount): void {
        $sql = "UPDATE invoices SET 
                paid_amount = paid_amount + ?,
                status = CASE 
                    WHEN paid_amount + ? >= total_amount THEN 'paid'
                    WHEN paid_amount + ? > 0 THEN 'partial'
                    ELSE 'pending'
                END,
                payment_date = CASE 
                    WHEN paid_amount + ? >= total_amount THEN NOW()
                    ELSE payment_date
                END
                WHERE id = ?";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$paymentAmount, $paymentAmount, $paymentAmount, $paymentAmount, $invoiceId]);
    }
    
    private function mockStripeCharge(array $data): array {
        // Mock implementation - replace with actual Stripe API
        return [
            'success' => true,
            'transaction_id' => 'ch_' . uniqid(),
            'message' => 'Payment processed successfully'
        ];
    }
    
    private function mockACHTransfer(array $data): array {
        // Mock implementation - replace with actual ACH processor
        return [
            'success' => true,
            'transaction_id' => 'ach_' . uniqid(),
            'message' => 'ACH transfer initiated'
        ];
    }
    
    private function validateBankDetails(array $details): void {
        $required = ['account_number', 'routing_number', 'account_type'];
        foreach ($required as $field) {
            if (empty($details[$field])) {
                throw new Exception("Missing required field: $field");
            }
        }
        
        // Validate routing number (simplified)
        if (!preg_match('/^\d{9}$/', $details['routing_number'])) {
            throw new Exception('Invalid routing number');
        }
    }
    
    private function validatePaymentMethod(array $method): void {
        $required = ['type', 'gateway', 'token', 'last_four'];
        foreach ($required as $field) {
            if (empty($method[$field])) {
                throw new Exception("Missing required field: $field");
            }
        }
    }
}
