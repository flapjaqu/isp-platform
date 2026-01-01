<?php
/**
 * Dunning Management Class
 * Handles overdue invoices, payment reminders, and collections
 * Phase 2: Billing + Payments
 */

require_once __DIR__ . '/AuditLog.php';

class DunningManager {
    private $pdo;
    private $auditLog;
    private $config;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
        $this->config = $this->getDunningConfig();
    }
    
    /**
     * Process dunning for overdue invoices
     */
    public function processDunning(): array {
        $results = [
            'notices_sent' => 0,
            'services_suspended' => 0,
            'errors' => []
        ];
        
        try {
            // Get overdue invoices
            $overdueInvoices = $this->getOverdueInvoices();
            
            foreach ($overdueInvoices as $invoice) {
                $dunningLevel = $this->calculateDunningLevel($invoice);
                
                switch ($dunningLevel) {
                    case 1:
                        $this->sendFirstReminder($invoice);
                        $results['notices_sent']++;
                        break;
                        
                    case 2:
                        $this->sendSecondReminder($invoice);
                        $results['notices_sent']++;
                        break;
                        
                    case 3:
                        $this->sendFinalNotice($invoice);
                        $results['notices_sent']++;
                        break;
                        
                    case 4:
                        $this->suspendServices($invoice['customer_id']);
                        $results['services_suspended']++;
                        break;
                        
                    case 5:
                        $this->sendTerminationNotice($invoice);
                        $results['notices_sent']++;
                        break;
                }
            }
            
        } catch (Exception $e) {
            $results['errors'][] = $e->getMessage();
        }
        
        return $results;
    }
    
    /**
     * Send payment reminder
     */
    public function sendPaymentReminder(int $invoiceId, string $reminderType = 'first'): array {
        try {
            $invoice = $this->getInvoiceWithCustomer($invoiceId);
            if (!$invoice) {
                throw new Exception('Invoice not found');
            }
            
            $template = $this->getReminderTemplate($reminderType);
            $subject = $this->replaceTemplateVars($template['subject'], $invoice);
            $body = $this->replaceTemplateVars($template['body'], $invoice);
            
            // Send email
            $sent = $this->sendEmail($invoice['email'], $subject, $body);
            
            if ($sent) {
                // Log reminder
                $this->logDunningAction($invoiceId, $reminderType . '_reminder', 'sent');
                
                return ['success' => true, 'message' => 'Reminder sent successfully'];
            } else {
                throw new Exception('Failed to send email');
            }
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Suspend customer services for non-payment
     */
    public function suspendServices(int $customerId): array {
        try {
            $this->pdo->beginTransaction();
            
            // Get active services
            $sql = "SELECT id, service_number FROM services 
                    WHERE customer_id = ? AND status = 'active'";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$customerId]);
            $services = $stmt->fetchAll();
            
            foreach ($services as $service) {
                // Update service status
                $sql = "UPDATE services SET status = 'suspended', 
                        suspended_at = NOW() WHERE id = ?";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([$service['id']]);
                
                // Log suspension
                $this->auditLog->logCrud(
                    $_SESSION['user_id'] ?? 1,
                    'update',
                    'service',
                    $service['id'],
                    ['status' => 'active'],
                    ['status' => 'suspended', 'reason' => 'non_payment']
                );
            }
            
            $this->pdo->commit();
            
            // Send suspension notice
            $this->sendSuspensionNotice($customerId);
            
            return ['success' => true, 'suspended_services' => count($services)];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Resume suspended services
     */
    public function resumeServices(int $customerId): array {
        try {
            $this->pdo->beginTransaction();
            
            // Get suspended services
            $sql = "SELECT id, service_number FROM services 
                    WHERE customer_id = ? AND status = 'suspended'";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$customerId]);
            $services = $stmt->fetchAll();
            
            foreach ($services as $service) {
                // Update service status
                $sql = "UPDATE services SET status = 'active', 
                        suspended_at = NULL WHERE id = ?";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([$service['id']]);
                
                // Log resumption
                $this->auditLog->logCrud(
                    $_SESSION['user_id'] ?? 1,
                    'update',
                    'service',
                    $service['id'],
                    ['status' => 'suspended'],
                    ['status' => 'active']
                );
            }
            
            $this->pdo->commit();
            
            // Send resumption notice
            $this->sendResumptionNotice($customerId);
            
            return ['success' => true, 'resumed_services' => count($services)];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Generate dunning report
     */
    public function generateDunningReport(array $filters = []): array {
        $sql = "SELECT i.*, c.customer_number, c.company_name,
                       u.first_name, u.last_name, u.email,
                       DATEDIFF(NOW(), i.due_date) as days_overdue,
                       CASE 
                           WHEN DATEDIFF(NOW(), i.due_date) <= 16 THEN 'level_1'
                           WHEN DATEDIFF(NOW(), i.due_date) <= 30 THEN 'level_2'
                           WHEN DATEDIFF(NOW(), i.due_date) <= 45 THEN 'level_3'
                           WHEN DATEDIFF(NOW(), i.due_date) <= 90 THEN 'level_4'
                           ELSE 'level_5'
                       END as dunning_level
                FROM invoices i
                JOIN customers c ON i.customer_id = c.id
                JOIN users u ON c.user_id = u.id
                WHERE i.status IN ('pending', 'partial') 
                AND i.due_date < NOW()";
        
        $params = [];
        
        if (!empty($filters['customer_id'])) {
            $sql .= " AND i.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        
        if (!empty($filters['dunning_level'])) {
            $sql .= " AND CASE 
                        WHEN DATEDIFF(NOW(), i.due_date) <= 16 THEN 'level_1'
                        WHEN DATEDIFF(NOW(), i.due_date) <= 30 THEN 'level_2'
                        WHEN DATEDIFF(NOW(), i.due_date) <= 45 THEN 'level_3'
                        WHEN DATEDIFF(NOW(), i.due_date) <= 90 THEN 'level_4'
                        ELSE 'level_5'
                     END = ?";
            $params[] = $filters['dunning_level'];
        }
        
        $sql .= " ORDER BY i.due_date ASC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    /**
     * Private helper methods
     */
    private function getDunningConfig(): array {
        $sql = "SELECT `key`, value FROM settings WHERE `key` LIKE 'dunning_%'";
        $results = $this->pdo->fetchAll($sql);
        
        $config = [];
        foreach ($results as $result) {
            $config[substr($result['key'], 8)] = $result['value']; // Remove 'dunning_' prefix
        }
        
        return $config;
    }
    
    private function getOverdueInvoices(): array {
        $sql = "SELECT i.*, c.customer_id FROM invoices i
                JOIN customers c ON i.customer_id = c.id
                WHERE i.status IN ('pending', 'partial') 
                AND i.due_date < NOW()
                ORDER BY i.due_date ASC";
        
        return $this->pdo->fetchAll($sql);
    }
    
    private function calculateDunningLevel(array $invoice): int {
        $daysOverdue = (strtotime('now') - strtotime($invoice['due_date'])) / (60 * 60 * 24);
        
        if ($daysOverdue <= 16) return 1;
        if ($daysOverdue <= 30) return 2;
        if ($daysOverdue <= 45) return 3;
        if ($daysOverdue <= 90) return 4;
        return 5;
    }
    
    private function getInvoiceWithCustomer(int $invoiceId): array {
        $sql = "SELECT i.*, c.customer_number, u.email, u.first_name, u.last_name
                FROM invoices i
                JOIN customers c ON i.customer_id = c.id
                JOIN users u ON c.user_id = u.id
                WHERE i.id = ?";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$invoiceId]);
        return $stmt->fetch() ?: [];
    }
    
    private function getReminderTemplate(string $type): array {
        $templates = [
            'first' => [
                'subject' => 'Payment Reminder - Invoice {invoice_number}',
                'body' => 'Dear {first_name}, this is a friendly reminder that invoice {invoice_number} for {total_amount} is due on {due_date}.'
            ],
            'second' => [
                'subject' => 'Second Payment Reminder - Invoice {invoice_number}',
                'body' => 'Dear {first_name}, your invoice {invoice_number} is now overdue. Please make payment as soon as possible to avoid service interruption.'
            ],
            'final' => [
                'subject' => 'FINAL NOTICE - Invoice {invoice_number}',
                'body' => 'URGENT: Your invoice {invoice_number} is seriously overdue. Your services will be suspended if payment is not received within 7 days.'
            ]
        ];
        
        return $templates[$type] ?? $templates['first'];
    }
    
    private function replaceTemplateVars(string $template, array $invoice): string {
        $vars = [
            '{invoice_number}' => $invoice['invoice_number'],
            '{total_amount}' => '$' . number_format($invoice['total_amount'], 2),
            '{due_date}' => date('M j, Y', strtotime($invoice['due_date'])),
            '{first_name}' => $invoice['first_name'],
            '{last_name}' => $invoice['last_name']
        ];
        
        return str_replace(array_keys($vars), array_values($vars), $template);
    }
    
    private function sendEmail(string $to, string $subject, string $body): bool {
        // Mock email sending - replace with actual email implementation
        error_log("Sending email to: $to, Subject: $subject");
        return true;
    }
    
    private function logDunningAction(int $invoiceId, string $action, string $result): void {
        $sql = "INSERT INTO dunning_log (invoice_id, action, result, created_at)
                VALUES (?, ?, ?, NOW())";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$invoiceId, $action, $result]);
    }
    
    private function sendSuspensionNotice(int $customerId): void {
        // Implementation for sending suspension notice
    }
    
    private function sendResumptionNotice(int $customerId): void {
        // Implementation for sending resumption notice
    }
    
    private function sendTerminationNotice(array $invoice): void {
        // Implementation for sending termination notice
    }
}
