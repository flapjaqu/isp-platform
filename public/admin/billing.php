<?php
/**
 * Billing Management Interface
 * Admin interface for managing invoices, payments, and billing operations
 */

define('ISP_PLATFORM', true);
require_once '../../includes/config.php';

$auth = new Auth();
$auth->requirePermission('billing', 'read');

$billing = new Billing();
$action = $_GET['action'] ?? 'dashboard';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $response = ['success' => false, 'message' => ''];
    
    switch ($_POST['action']) {
        case 'generate_invoice':
            $auth->requirePermission('billing', 'create');
            $response = $billing->generateCustomerInvoice($_POST['customer_id']);
            break;
            
        case 'process_payment':
            $auth->requirePermission('billing', 'update');
            $response = $billing->processPayment($_POST['invoice_id'], $_POST['payment_method'], $_POST['amount'] ?? null);
            break;
            
        case 'bulk_generate':
            $auth->requirePermission('billing', 'create');
            $response = $billing->generateMonthlyInvoices();
            break;
            
        case 'process_dunning':
            $auth->requirePermission('billing', 'update');
            $response = $billing->processDunning();
            break;
            
        case 'export_csv':
            $auth->requirePermission('billing', 'read');
            $filename = $billing->exportToCSV($_POST['start_date'], $_POST['end_date'], $_POST['type']);
            $response = ['success' => true, 'filename' => $filename];
            break;
    }
    
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }
    
    if ($response['success']) {
        $_SESSION['success'] = $response['message'] ?? 'Operation completed successfully';
        redirect('billing.php?action=' . $action);
    } else {
        $_SESSION['error'] = $response['message'] ?? 'Operation failed';
    }
}

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 25;

// Get data based on action
switch ($action) {
    case 'invoices':
        $invoices = getInvoices($page, $limit, $_GET);
        $total_invoices = getInvoiceCount($_GET);
        $total_pages = ceil($total_invoices / $limit);
        break;
        
    case 'payments':
        $payments = getPayments($page, $limit, $_GET);
        $total_payments = getPaymentCount($_GET);
        $total_pages = ceil($total_payments / $limit);
        break;
        
    case 'overdue':
        $overdue_invoices = $billing->getOverdueInvoices();
        break;
        
    case 'dashboard':
    default:
        $stats = $billing->getBillingStats('month');
        $recent_invoices = getRecentInvoices(10);
        $recent_payments = getRecentPayments(10);
        break;
}

$page_title = 'Billing Management';
include '../templates/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1>Billing Management</h1>
                <div class="btn-group">
                    <?php if ($auth->canAccess('billing', 'create')): ?>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#generateModal">
                        <i class="fas fa-file-invoice"></i> Generate Invoices
                    </button>
                    <?php endif; ?>
                    <?php if ($auth->canAccess('billing', 'update')): ?>
                    <button type="button" class="btn btn-warning" onclick="processDunning()">
                        <i class="fas fa-bell"></i> Process Dunning
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-info" data-bs-toggle="modal" data-bs-target="#exportModal">
                        <i class="fas fa-download"></i> Export
                    </button>
                </div>
            </div>
            
            <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Navigation Tabs -->
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link <?php echo $action === 'dashboard' ? 'active' : ''; ?>" 
               href="billing.php?action=dashboard">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $action === 'invoices' ? 'active' : ''; ?>" 
               href="billing.php?action=invoices">
                <i class="fas fa-file-invoice"></i> Invoices
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $action === 'payments' ? 'active' : ''; ?>" 
               href="billing.php?action=payments">
                <i class="fas fa-credit-card"></i> Payments
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $action === 'overdue' ? 'active' : ''; ?>" 
               href="billing.php?action=overdue">
                <i class="fas fa-exclamation-triangle"></i> Overdue
                <?php 
                $overdue_count = count($billing->getOverdueInvoices());
                if ($overdue_count > 0): 
                ?>
                <span class="badge bg-danger ms-1"><?php echo $overdue_count; ?></span>
                <?php endif; ?>
            </a>
        </li>
    </ul>
    
    <?php if ($action === 'dashboard'): ?>
    <!-- Dashboard -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <h4 class="card-title"><?php echo $stats['total_invoices'] ?? 0; ?></h4>
                    <p class="card-text">Total Invoices</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <h4 class="card-title"><?php echo format_currency($stats['total_billed'] ?? 0); ?></h4>
                    <p class="card-text">Total Billed</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <h4 class="card-title"><?php echo format_currency($stats['total_paid'] ?? 0); ?></h4>
                    <p class="card-text">Total Paid</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-warning text-white">
                <div class="card-body">
                    <h4 class="card-title"><?php echo format_currency($stats['outstanding'] ?? 0); ?></h4>
                    <p class="card-text">Outstanding</p>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h6 class="mb-0">Recent Invoices</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_invoices as $invoice): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($invoice['invoice_number']); ?></code></td>
                                    <td><?php echo htmlspecialchars($invoice['customer_name']); ?></td>
                                    <td><?php echo format_currency($invoice['total_amount']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo getInvoiceStatusColor($invoice['status']); ?>">
                                            <?php echo ucfirst($invoice['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h6 class="mb-0">Recent Payments</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Method</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_payments as $payment): ?>
                                <tr>
                                    <td><?php echo format_date($payment['created_at'], 'M j'); ?></td>
                                    <td><?php echo htmlspecialchars($payment['customer_name']); ?></td>
                                    <td><?php echo format_currency($payment['amount']); ?></td>
                                    <td><?php echo ucfirst($payment['payment_method']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php elseif ($action === 'invoices'): ?>
    <!-- Invoices List -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <input type="hidden" name="action" value="invoices">
                        <div class="col-md-3">
                            <input type="text" name="search" class="form-control" 
                                   placeholder="Search invoices..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                        </div>
                        <div class="col-md-2">
                            <select name="status" class="form-select">
                                <option value="">All Status</option>
                                <option value="draft" <?php echo ($_GET['status'] ?? '') === 'draft' ? 'selected' : ''; ?>>Draft</option>
                                <option value="sent" <?php echo ($_GET['status'] ?? '') === 'sent' ? 'selected' : ''; ?>>Sent</option>
                                <option value="paid" <?php echo ($_GET['status'] ?? '') === 'paid' ? 'selected' : ''; ?>>Paid</option>
                                <option value="overdue" <?php echo ($_GET['status'] ?? '') === 'overdue' ? 'selected' : ''; ?>>Overdue</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <input type="date" name="date_from" class="form-control" 
                                   value="<?php echo htmlspecialchars($_GET['date_from'] ?? ''); ?>">
                        </div>
                        <div class="col-md-2">
                            <input type="date" name="date_to" class="form-control" 
                                   value="<?php echo htmlspecialchars($_GET['date_to'] ?? ''); ?>">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-outline-primary w-100">Filter</button>
                        </div>
                        <div class="col-md-1">
                            <a href="billing.php?action=invoices" class="btn btn-outline-secondary w-100">Clear</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Customer</th>
                                    <th>Date</th>
                                    <th>Due Date</th>
                                    <th>Total</th>
                                    <th>Paid</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($invoices as $invoice): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($invoice['invoice_number']); ?></code></td>
                                    <td><?php echo htmlspecialchars($invoice['customer_name']); ?></td>
                                    <td><?php echo format_date($invoice['invoice_date']); ?></td>
                                    <td><?php echo format_date($invoice['due_date']); ?></td>
                                    <td><?php echo format_currency($invoice['total_amount']); ?></td>
                                    <td><?php echo format_currency($invoice['paid_amount']); ?></td>
                                    <td><?php echo format_currency($invoice['total_amount'] - $invoice['paid_amount']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo getInvoiceStatusColor($invoice['status']); ?>">
                                            <?php echo ucfirst($invoice['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-primary" 
                                                    onclick="viewInvoice(<?php echo $invoice['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if ($auth->canAccess('billing', 'update') && $invoice['status'] !== 'paid'): ?>
                                            <button type="button" class="btn btn-outline-success" 
                                                    onclick="processPayment(<?php echo $invoice['id']; ?>)">
                                                <i class="fas fa-credit-card"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <nav aria-label="Invoice pagination">
                        <ul class="pagination justify-content-center">
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?action=invoices&page=<?php echo $i; ?>&<?php echo http_build_query($_GET); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                            <?php endfor; ?>
                        </ul>
                    </nav>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <?php elseif ($action === 'overdue'): ?>
    <!-- Overdue Invoices -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h6 class="mb-0">Overdue Invoices (<?php echo count($overdue_invoices); ?>)</h6>
                </div>
                <div class="card-body">
                    <?php if (empty($overdue_invoices)): ?>
                    <p class="text-muted">No overdue invoices found.</p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Customer</th>
                                    <th>Email</th>
                                    <th>Due Date</th>
                                    <th>Days Overdue</th>
                                    <th>Amount</th>
                                    <th>Balance</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($overdue_invoices as $invoice): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($invoice['invoice_number']); ?></code></td>
                                    <td><?php echo htmlspecialchars($invoice['first_name'] . ' ' . $invoice['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($invoice['email']); ?></td>
                                    <td><?php echo format_date($invoice['due_date']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo getDaysOverdueColor($invoice['due_date']); ?>">
                                            <?php echo getDaysOverdue($invoice['due_date']); ?> days
                                        </span>
                                    </td>
                                    <td><?php echo format_currency($invoice['total_amount']); ?></td>
                                    <td><?php echo format_currency($invoice['total_amount'] - $invoice['paid_amount']); ?></td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-primary" 
                                                    onclick="viewInvoice(<?php echo $invoice['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if ($auth->canAccess('billing', 'update')): ?>
                                            <button type="button" class="btn btn-outline-success" 
                                                    onclick="processPayment(<?php echo $invoice['id']; ?>)">
                                                <i class="fas fa-credit-card"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Generate Invoices Modal -->
<div class="modal fade" id="generateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Generate Invoices</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Choose how to generate invoices:</p>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-primary" onclick="generateBulkInvoices()">
                        <i class="fas fa-users"></i> Generate All Monthly Invoices
                    </button>
                    <button type="button" class="btn btn-outline-primary" onclick="showCustomerSelect()">
                        <i class="fas fa-user"></i> Generate for Specific Customer
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Export Modal -->
<div class="modal fade" id="exportModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Export Billing Data</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="export_csv">
                    <div class="mb-3">
                        <label class="form-label">Export Type</label>
                        <select name="type" class="form-select" required>
                            <option value="invoices">Invoices</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" name="start_date" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">End Date</label>
                        <input type="date" name="end_date" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Export</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Payment Modal -->
<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Process Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="paymentForm">
                <input type="hidden" name="action" value="process_payment">
                <input type="hidden" name="invoice_id" id="payment_invoice_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Payment Method</label>
                        <select name="payment_method" class="form-select" required>
                            <option value="card">Credit Card</option>
                            <option value="check">Check</option>
                            <option value="cash">Cash</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount</label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0.01" required>
                        <small class="text-muted">Leave blank for full amount</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Process Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function processDunning() {
    if (confirm('Process dunning notices for all overdue invoices?')) {
        fetch('billing.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=process_dunning'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Processed ' + data.processed + ' dunning notices');
                location.reload();
            } else {
                alert('Error: ' + data.message);
            }
        });
    }
}

function generateBulkInvoices() {
    if (confirm('Generate monthly invoices for all customers?')) {
        fetch('billing.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=bulk_generate'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Generated ' + data.generated + ' invoices');
                location.reload();
            } else {
                alert('Error: ' + data.message);
            }
        });
    }
}

function processPayment(invoiceId) {
    document.getElementById('payment_invoice_id').value = invoiceId;
    new bootstrap.Modal(document.getElementById('paymentModal')).show();
}

function viewInvoice(invoiceId) {
    // Implementation for viewing invoice details
    alert('Invoice view feature coming soon');
}
</script>

<?php 
// Helper functions
function getInvoices($page, $limit, $filters) {
    $pdo = get_db_connection();
    $offset = ($page - 1) * $limit;
    $where = ['1=1'];
    $params = [];
    
    if (!empty($filters['search'])) {
        $where[] = "(i.invoice_number LIKE ? OR c.customer_number LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
        $search = '%' . $filters['search'] . '%';
        $params = array_merge($params, [$search, $search, $search, $search]);
    }
    
    if (!empty($filters['status'])) {
        $where[] = "i.status = ?";
        $params[] = $filters['status'];
    }
    
    if (!empty($filters['date_from'])) {
        $where[] = "i.invoice_date >= ?";
        $params[] = $filters['date_from'];
    }
    
    if (!empty($filters['date_to'])) {
        $where[] = "i.invoice_date <= ?";
        $params[] = $filters['date_to'];
    }
    
    $sql = "
        SELECT i.*, c.customer_number, CONCAT(u.first_name, ' ', u.last_name) as customer_name
        FROM invoices i
        JOIN customers c ON i.customer_id = c.id
        JOIN users u ON c.user_id = u.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY i.invoice_date DESC
        LIMIT ? OFFSET ?
    ";
    
    $params[] = $limit;
    $params[] = $offset;
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getInvoiceCount($filters) {
    $pdo = get_db_connection();
    $where = ['1=1'];
    $params = [];
    
    if (!empty($filters['search'])) {
        $where[] = "(i.invoice_number LIKE ? OR c.customer_number LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
        $search = '%' . $filters['search'] . '%';
        $params = array_merge($params, [$search, $search, $search, $search]);
    }
    
    if (!empty($filters['status'])) {
        $where[] = "i.status = ?";
        $params[] = $filters['status'];
    }
    
    if (!empty($filters['date_from'])) {
        $where[] = "i.invoice_date >= ?";
        $params[] = $filters['date_from'];
    }
    
    if (!empty($filters['date_to'])) {
        $where[] = "i.invoice_date <= ?";
        $params[] = $filters['date_to'];
    }
    
    $sql = "
        SELECT COUNT(*) as count
        FROM invoices i
        JOIN customers c ON i.customer_id = c.id
        JOIN users u ON c.user_id = u.id
        WHERE " . implode(' AND ', $where)
    ;
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch()['count'];
}

function getPayments($page, $limit, $filters) {
    $pdo = get_db_connection();
    $offset = ($page - 1) * $limit;
    
    $stmt = $pdo->prepare("
        SELECT p.*, c.customer_number, CONCAT(u.first_name, ' ', u.last_name) as customer_name
        FROM payments p
        JOIN customers c ON p.customer_id = c.id
        JOIN users u ON c.user_id = u.id
        ORDER BY p.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$limit, $offset]);
    return $stmt->fetchAll();
}

function getPaymentCount($filters) {
    $pdo = get_db_connection();
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM payments");
    $stmt->execute();
    return $stmt->fetch()['count'];
}

function getRecentInvoices($limit) {
    $pdo = get_db_connection();
    $stmt = $pdo->prepare("
        SELECT i.*, c.customer_number, CONCAT(u.first_name, ' ', u.last_name) as customer_name
        FROM invoices i
        JOIN customers c ON i.customer_id = c.id
        JOIN users u ON c.user_id = u.id
        ORDER BY i.created_at DESC
        LIMIT ?
    ");
    $stmt->execute([$limit]);
    return $stmt->fetchAll();
}

function getRecentPayments($limit) {
    $pdo = get_db_connection();
    $stmt = $pdo->prepare("
        SELECT p.*, c.customer_number, CONCAT(u.first_name, ' ', u.last_name) as customer_name
        FROM payments p
        JOIN customers c ON p.customer_id = c.id
        JOIN users u ON c.user_id = u.id
        ORDER BY p.created_at DESC
        LIMIT ?
    ");
    $stmt->execute([$limit]);
    return $stmt->fetchAll();
}

function getInvoiceStatusColor($status) {
    $colors = [
        'draft' => 'secondary',
        'sent' => 'primary',
        'paid' => 'success',
        'overdue' => 'danger',
        'cancelled' => 'dark'
    ];
    return $colors[$status] ?? 'secondary';
}

function getDaysOverdue($due_date) {
    return floor((strtotime(date('Y-m-d')) - strtotime($due_date)) / (60 * 60 * 24));
}

function getDaysOverdueColor($due_date) {
    $days = getDaysOverdue($due_date);
    if ($days <= 7) return 'warning';
    if ($days <= 30) return 'danger';
    return 'dark';
}

include '../templates/footer.php'; 
?>
