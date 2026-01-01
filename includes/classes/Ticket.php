<?php
/**
 * Ticket Management Class
 * Handles customer support tickets and messages
 */

require_once __DIR__ . '/AuditLog.php';

class Ticket {
    private $pdo;
    private $auditLog;
    
    public function __construct() {
        $this->pdo = get_db_connection();
        $this->auditLog = new AuditLog();
    }
    
    /**
     * Create a new ticket
     */
    public function create($data) {
        try {
            $this->pdo->beginTransaction();
            
            // Validate customer exists
            $stmt = $this->pdo->prepare("SELECT id FROM customers WHERE id = ?");
            $stmt->execute([$data['customer_id']]);
            if (!$stmt->fetch()) {
                throw new Exception("Customer not found");
            }
            
            // Generate ticket number
            $ticketNumber = $this->generateTicketNumber();
            
            // Create ticket
            $stmt = $this->pdo->prepare("
                INSERT INTO tickets (
                    ticket_number, customer_id, subject, description,
                    category, priority, status, assigned_to, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, 'open', ?, ?)
            ");
            
            $stmt->execute([
                $ticketNumber,
                $data['customer_id'],
                $data['subject'],
                $data['description'],
                $data['category'] ?? 'general',
                $data['priority'] ?? 'normal',
                $data['assigned_to'] ?? null,
                $data['created_by'] ?? null
            ]);
            
            $ticketId = $this->pdo->lastInsertId();
            
            // Add initial message if provided
            if (!empty($data['initial_message'])) {
                $this->addMessage($ticketId, [
                    'message' => $data['initial_message'],
                    'message_type' => 'customer',
                    'author_id' => $data['customer_id']
                ]);
            }
            
            $this->auditLog->log('create', 'tickets', $ticketId, null, $data);
            $this->pdo->commit();
            
            return $ticketId;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error creating ticket: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get ticket by ID
     */
    public function getById($id) {
        $stmt = $this->pdo->prepare("
            SELECT t.*, 
                   c.first_name, c.last_name, c.email,
                   u.first_name as assigned_first, u.last_name as assigned_last,
                   creator.first_name as creator_first, creator.last_name as creator_last
            FROM tickets t
            JOIN customers c ON t.customer_id = c.id
            LEFT JOIN users u ON t.assigned_to = u.id
            LEFT JOIN users creator ON t.created_by = creator.id
            WHERE t.id = ?
        ");
        $stmt->execute([$id]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($ticket) {
            $ticket['customer_name'] = $ticket['first_name'] . ' ' . $ticket['last_name'];
            $ticket['assigned_name'] = $ticket['assigned_first'] && $ticket['assigned_last'] 
                ? $ticket['assigned_first'] . ' ' . $ticket['assigned_last'] 
                : null;
        }
        
        return $ticket;
    }
    
    /**
     * Get ticket by ticket number
     */
    public function getByNumber($ticketNumber) {
        $stmt = $this->pdo->prepare("
            SELECT t.*, 
                   c.first_name, c.last_name, c.email,
                   u.first_name as assigned_first, u.last_name as assigned_last
            FROM tickets t
            JOIN customers c ON t.customer_id = c.id
            LEFT JOIN users u ON t.assigned_to = u.id
            WHERE t.ticket_number = ?
        ");
        $stmt->execute([$ticketNumber]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($ticket) {
            $ticket['customer_name'] = $ticket['first_name'] . ' ' . $ticket['last_name'];
            $ticket['assigned_name'] = $ticket['assigned_first'] && $ticket['assigned_last'] 
                ? $ticket['assigned_first'] . ' ' . $ticket['assigned_last'] 
                : null;
        }
        
        return $ticket;
    }
    
    /**
     * Get tickets for a customer
     */
    public function getByCustomerId($customerId, $status = null) {
        $sql = "
            SELECT t.*, 
                   u.first_name as assigned_first, u.last_name as assigned_last
            FROM tickets t
            LEFT JOIN users u ON t.assigned_to = u.id
            WHERE t.customer_id = ?
        ";
        $params = [$customerId];
        
        if ($status) {
            $sql .= " AND t.status = ?";
            $params[] = $status;
        }
        
        $sql .= " ORDER BY t.created_at DESC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($tickets as &$ticket) {
            $ticket['assigned_name'] = $ticket['assigned_first'] && $ticket['assigned_last'] 
                ? $ticket['assigned_first'] . ' ' . $ticket['assigned_last'] 
                : null;
        }
        
        return $tickets;
    }
    
    /**
     * Get tickets assigned to a user
     */
    public function getByAssignedUser($userId, $status = null) {
        $sql = "
            SELECT t.*, 
                   c.first_name, c.last_name, c.email
            FROM tickets t
            JOIN customers c ON t.customer_id = c.id
            WHERE t.assigned_to = ?
        ";
        $params = [$userId];
        
        if ($status) {
            $sql .= " AND t.status = ?";
            $params[] = $status;
        }
        
        $sql .= " ORDER BY t.created_at DESC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($tickets as &$ticket) {
            $ticket['customer_name'] = $ticket['first_name'] . ' ' . $ticket['last_name'];
        }
        
        return $tickets;
    }
    
    /**
     * Update ticket
     */
    public function update($id, $data) {
        try {
            $oldTicket = $this->getById($id);
            if (!$oldTicket) {
                return false;
            }
            
            $this->pdo->beginTransaction();
            
            $fields = [];
            $values = [];
            
            $allowedFields = [
                'subject', 'category', 'priority', 'status', 'assigned_to'
            ];
            
            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $fields[] = "$field = ?";
                    $values[] = $data[$field];
                }
            }
            
            if (!empty($fields)) {
                $sql = "UPDATE tickets SET " . implode(', ', $fields) . ", updated_at = NOW() WHERE id = ?";
                $values[] = $id;
                
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($values);
                
                // Set timestamps for status changes
                if (isset($data['status'])) {
                    switch ($data['status']) {
                        case 'resolved':
                            $stmt = $this->pdo->prepare("UPDATE tickets SET resolved_at = NOW() WHERE id = ?");
                            $stmt->execute([$id]);
                            break;
                        case 'closed':
                            $stmt = $this->pdo->prepare("UPDATE tickets SET closed_at = NOW() WHERE id = ?");
                            $stmt->execute([$id]);
                            break;
                    }
                }
                
                $this->auditLog->log('update', 'tickets', $id, $oldTicket, $data);
            }
            
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollback();
            error_log("Error updating ticket: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Add message to ticket
     */
    public function addMessage($ticketId, $data) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO ticket_messages (
                    ticket_id, message_type, message, author_id, internal_note
                ) VALUES (?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $ticketId,
                $data['message_type'],
                $data['message'],
                $data['author_id'] ?? null,
                $data['internal_note'] ?? false
            ]);
            
            $messageId = $this->pdo->lastInsertId();
            
            // Update ticket timestamp
            $stmt = $this->pdo->prepare("UPDATE tickets SET updated_at = NOW() WHERE id = ?");
            $stmt->execute([$ticketId]);
            
            return $messageId;
        } catch (Exception $e) {
            error_log("Error adding ticket message: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get messages for a ticket
     */
    public function getMessages($ticketId) {
        $stmt = $this->pdo->prepare("
            SELECT tm.*,
                   c.first_name, c.last_name,
                   u.first_name as staff_first, u.last_name as staff_last
            FROM ticket_messages tm
            LEFT JOIN customers c ON tm.author_id = c.id AND tm.message_type = 'customer'
            LEFT JOIN users u ON tm.author_id = u.id AND tm.message_type = 'staff'
            WHERE tm.ticket_id = ?
            ORDER BY tm.created_at ASC
        ");
        $stmt->execute([$ticketId]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($messages as &$message) {
            if ($message['message_type'] === 'customer') {
                $message['author_name'] = $message['first_name'] . ' ' . $message['last_name'];
            } else {
                $message['author_name'] = $message['staff_first'] . ' ' . $message['staff_last'];
            }
        }
        
        return $messages;
    }
    
    /**
     * Search tickets
     */
    public function search($query, $filters = []) {
        $sql = "
            SELECT t.*, 
                   c.first_name, c.last_name, c.email,
                   u.first_name as assigned_first, u.last_name as assigned_last
            FROM tickets t
            JOIN customers c ON t.customer_id = c.id
            LEFT JOIN users u ON t.assigned_to = u.id
            WHERE (t.ticket_number LIKE ? OR t.subject LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ? OR c.email LIKE ?)
        ";
        $params = ["%$query%", "%$query%", "%$query%", "%$query%", "%$query%"];
        
        if (!empty($filters['status'])) {
            $sql .= " AND t.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['category'])) {
            $sql .= " AND t.category = ?";
            $params[] = $filters['category'];
        }
        
        if (!empty($filters['priority'])) {
            $sql .= " AND t.priority = ?";
            $params[] = $filters['priority'];
        }
        
        if (!empty($filters['assigned_to'])) {
            $sql .= " AND t.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        
        $sql .= " ORDER BY t.created_at DESC LIMIT 50";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($tickets as &$ticket) {
            $ticket['customer_name'] = $ticket['first_name'] . ' ' . $ticket['last_name'];
            $ticket['assigned_name'] = $ticket['assigned_first'] && $ticket['assigned_last'] 
                ? $ticket['assigned_first'] . ' ' . $ticket['assigned_last'] 
                : null;
        }
        
        return $tickets;
    }
    
    /**
     * Get ticket statistics
     */
    public function getStatistics($userId = null) {
        $stats = [];
        
        $whereClause = $userId ? "WHERE assigned_to = $userId" : "";
        
        // Total tickets
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM tickets $whereClause");
        $stats['total'] = $stmt->fetchColumn();
        
        // Tickets by status
        $stmt = $this->pdo->query("
            SELECT status, COUNT(*) as count 
            FROM tickets 
            $whereClause
            GROUP BY status
        ");
        $stats['by_status'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // Tickets by category
        $stmt = $this->pdo->query("
            SELECT category, COUNT(*) as count 
            FROM tickets 
            $whereClause
            GROUP BY category
        ");
        $stats['by_category'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // Tickets by priority
        $stmt = $this->pdo->query("
            SELECT priority, COUNT(*) as count 
            FROM tickets 
            $whereClause
            GROUP BY priority
        ");
        $stats['by_priority'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // New tickets this week
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM tickets 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            " . ($userId ? "AND assigned_to = ?" : "")
        );
        $params = $userId ? [$userId] : [];
        $stmt->execute($params);
        $stats['new_this_week'] = $stmt->fetchColumn();
        
        // Resolved tickets this week
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM tickets 
            WHERE resolved_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            " . ($userId ? "AND assigned_to = ?" : "")
        );
        $stmt->execute($params);
        $stats['resolved_this_week'] = $stmt->fetchColumn();
        
        // Average resolution time (in days)
        $stmt = $this->pdo->query("
            SELECT AVG(DATEDIFF(resolved_at, created_at)) as avg_days
            FROM tickets 
            WHERE status IN ('resolved', 'closed') AND resolved_at IS NOT NULL
            " . ($userId ? "AND assigned_to = $userId" : "")
        );
        $stats['avg_resolution_days'] = round($stmt->fetchColumn(), 1);
        
        return $stats;
    }
    
    /**
     * Get tickets needing attention
     */
    public function getTicketsNeedingAttention() {
        $tickets = [];
        
        // High priority tickets not assigned
        $stmt = $this->pdo->query("
            SELECT t.*, c.first_name, c.last_name
            FROM tickets t
            JOIN customers c ON t.customer_id = c.id
            WHERE t.priority = 'urgent' AND t.assigned_to IS NULL AND t.status IN ('open', 'in_progress')
            ORDER BY t.created_at ASC
        ");
        $tickets['unassigned_urgent'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Tickets open for more than 7 days
        $stmt = $this->pdo->query("
            SELECT t.*, c.first_name, c.last_name,
                   DATEDIFF(NOW(), t.created_at) as days_open
            FROM tickets t
            JOIN customers c ON t.customer_id = c.id
            WHERE t.status = 'open' AND t.created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
            ORDER BY days_open DESC
        ");
        $tickets['open_too_long'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Tickets waiting for customer for more than 5 days
        $stmt = $this->pdo->query("
            SELECT t.*, c.first_name, c.last_name,
                   DATEDIFF(NOW(), t.updated_at) as days_waiting
            FROM tickets t
            JOIN customers c ON t.customer_id = c.id
            WHERE t.status = 'waiting_customer' AND t.updated_at < DATE_SUB(NOW(), INTERVAL 5 DAY)
            ORDER BY days_waiting DESC
        ");
        $tickets['waiting_too_long'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $tickets;
    }
    
    /**
     * Generate unique ticket number
     */
    private function generateTicketNumber() {
        do {
            $number = 'TKT-' . date('Y') . '-' . str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
            $stmt = $this->pdo->prepare("SELECT id FROM tickets WHERE ticket_number = ?");
            $stmt->execute([$number]);
        } while ($stmt->fetch());
        
        return $number;
    }
    
    /**
     * Validate ticket data
     */
    public function validate($data, $isUpdate = false) {
        $errors = [];
        
        if (!$isUpdate) {
            if (empty($data['customer_id'])) {
                $errors['customer_id'] = 'Customer ID is required';
            }
            
            if (empty($data['subject'])) {
                $errors['subject'] = 'Subject is required';
            }
            
            if (empty($data['description'])) {
                $errors['description'] = 'Description is required';
            }
        }
        
        if (isset($data['subject']) && strlen($data['subject']) > 255) {
            $errors['subject'] = 'Subject must be less than 255 characters';
        }
        
        $validCategories = ['technical', 'billing', 'general', 'outage', 'installation', 'other'];
        if (isset($data['category']) && !in_array($data['category'], $validCategories)) {
            $errors['category'] = 'Invalid category';
        }
        
        $validPriorities = ['low', 'normal', 'high', 'urgent'];
        if (isset($data['priority']) && !in_array($data['priority'], $validPriorities)) {
            $errors['priority'] = 'Invalid priority';
        }
        
        $validStatuses = ['open', 'in_progress', 'waiting_customer', 'resolved', 'closed'];
        if (isset($data['status']) && !in_array($data['status'], $validStatuses)) {
            $errors['status'] = 'Invalid status';
        }
        
        return $errors;
    }
}
?>
