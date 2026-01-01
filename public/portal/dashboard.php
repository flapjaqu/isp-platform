<?php
/**
 * Customer Dashboard
 * Main dashboard for customer portal
 */

define('ISP_PLATFORM', true);
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole('customer');

$customer = new Customer();
$billing = new Billing();

// Get customer data
$customer_data = $customer->getById($_SESSION['user_id']);
$stats = $customer->getStatistics($_SESSION['user_id']);
$recent_activity = $customer->getActivityTimeline($_SESSION['user_id'], 10);

// Get billing information
$billing_stats = $billing->getBillingStats('month');
$recent_invoices = getRecentInvoices($_SESSION['user_id'], 3);

$page_title = 'Dashboard - ISP Platform';
include '../templates/portal_header.php';
?>

<div class="container-fluid py-4">
    <!-- Welcome Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="mb-1">Welcome, <?php echo htmlspecialchars($customer_data['first_name']); ?>!</h2>
                    <p class="text-muted mb-0">Account #<?php echo htmlspecialchars($customer_data['customer_number']); ?></p>
                </div>
                <div>
                    <span class="badge bg-success fs-6">Account Active</span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Quick Stats -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="mb-0"><?php echo $stats['services']['total_services'] ?? 0; ?></h4>
                            <p class="mb-0">Active Services</p>
                        </div>
                        <i class="fas fa-wifi fa-2x opacity-75"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 mb-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="mb-0"><?php echo format_currency($stats['services']['monthly_revenue'] ?? 0); ?></h4>
                            <p class="mb-0">Monthly Bill</p>
                        </div>
                        <i class="fas fa-dollar-sign fa-2x opacity-75"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 mb-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="mb-0"><?php echo $stats['support']['total_tickets'] ?? 0; ?></h4>
                            <p class="mb-0">Support Tickets</p>
                        </div>
                        <i class="fas fa-headset fa-2x opacity-75"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 mb-3">
            <div class="card bg-warning text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="mb-0"><?php echo format_currency($stats['billing']['outstanding_balance'] ?? 0); ?></h4>
                            <p class="mb-0">Balance Due</p>
                        </div>
                        <i class="fas fa-credit-card fa-2x opacity-75"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <!-- Services Section -->
        <div class="col-lg-8 mb-4">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">My Services</h5>
                    <a href="services.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (empty($customer_data['services'])): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-wifi fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No active services found.</p>
                        <a href="services.php?action=new" class="btn btn-primary">Add Service</a>
                    </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Service</th>
                                    <th>Plan</th>
                                    <th>Status</th>
                                    <th>Monthly Rate</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($customer_data['services'], 0, 3) as $service): ?>
                                <tr>
                                    <td>
                                        <code><?php echo htmlspecialchars($service['service_number']); ?></code>
                                    </td>
                                    <td><?php echo htmlspecialchars($service['plan_name']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $service['status'] === 'active' ? 'success' : 'warning'; ?>">
                                            <?php echo ucfirst($service['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo format_currency($service['monthly_rate']); ?></td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-primary" 
                                                    onclick="viewService(<?php echo $service['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if ($service['status'] === 'active'): ?>
                                            <button type="button" class="btn btn-outline-warning" 
                                                    onclick="manageService(<?php echo $service['id']; ?>)">
                                                <i class="fas fa-cog"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <?php if (count($customer_data['services']) > 3): ?>
                    <div class="text-center mt-3">
                        <a href="services.php" class="btn btn-outline-primary">View All Services</a>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Recent Activity -->
        <div class="col-lg-4 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Recent Activity</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($recent_activity)): ?>
                    <p class="text-muted text-center">No recent activity.</p>
                    <?php else: ?>
                    <div class="timeline">
                        <?php foreach (array_slice($recent_activity, 0, 5) as $activity): ?>
                        <div class="timeline-item mb-3">
                            <div class="d-flex">
                                <div class="flex-shrink-0">
                                    <div class="badge bg-<?php echo getActivityColor($activity['category']); ?>">
                                        <?php echo getActivityIcon($activity['category']); ?>
                                    </div>
                                </div>
                                <div class="flex-grow-1 ms-3">
                                    <small class="text-muted"><?php echo format_date($activity['timestamp'], 'M j, Y g:i A'); ?></small>
                                    <div class="fw-semibold"><?php echo htmlspecialchars($activity['category']); ?></div>
                                    <div class="small">
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($activity['reference']); ?></span>
                                        <span class="badge bg-<?php echo $activity['details'] === 'active' || $activity['details'] === 'completed' ? 'success' : 'secondary'; ?>">
                                            <?php echo ucfirst($activity['details']); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <?php if (count($recent_activity) > 5): ?>
                    <div class="text-center mt-3">
                        <a href="activity.php" class="btn btn-outline-primary btn-sm">View All Activity</a>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Billing Section -->
    <div class="row">
        <div class="col-lg-8 mb-4">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Recent Invoices</h5>
                    <a href="billing.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (empty($recent_invoices)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-file-invoice fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No invoices found.</p>
                    </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Date</th>
                                    <th>Due Date</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_invoices as $invoice): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($invoice['invoice_number']); ?></code></td>
                                    <td><?php echo format_date($invoice['invoice_date']); ?></td>
                                    <td><?php echo format_date($invoice['due_date']); ?></td>
                                    <td><?php echo format_currency($invoice['total_amount']); ?></td>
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
                                            <?php if ($invoice['status'] !== 'paid'): ?>
                                            <button type="button" class="btn btn-outline-success" 
                                                    onclick="payInvoice(<?php echo $invoice['id']; ?>)">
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
        
        <!-- Quick Actions -->
        <div class="col-lg-4 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="billing.php" class="btn btn-outline-primary">
                            <i class="fas fa-file-invoice me-2"></i>
                            View & Pay Bills
                        </a>
                        <a href="services.php" class="btn btn-outline-primary">
                            <i class="fas fa-wifi me-2"></i>
                            Manage Services
                        </a>
                        <a href="support.php" class="btn btn-outline-primary">
                            <i class="fas fa-headset me-2"></i>
                            Get Support
                        </a>
                        <a href="profile.php" class="btn btn-outline-primary">
                            <i class="fas fa-user me-2"></i>
                            Update Profile
                        </a>
                        <a href="usage.php" class="btn btn-outline-primary">
                            <i class="fas fa-chart-line me-2"></i>
                            View Usage
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Account Alerts -->
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0">Account Alerts</h5>
                </div>
                <div class="card-body">
                    <?php 
                    $alerts = getAccountAlerts($_SESSION['user_id']);
                    if (empty($alerts)): 
                    ?>
                    <p class="text-muted text-center">No alerts at this time.</p>
                    <?php else: ?>
                    <?php foreach ($alerts as $alert): ?>
                    <div class="alert alert-<?php echo $alert['type']; ?> alert-dismissible fade show mb-2">
                        <small><?php echo htmlspecialchars($alert['message']); ?></small>
                        <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="alert"></button>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Service Modal -->
<div class="modal fade" id="serviceModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Service Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="serviceDetails">
                    <!-- Service details will be loaded here -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Invoice Modal -->
<div class="modal fade" id="invoiceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Invoice Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="invoiceDetails">
                    <!-- Invoice details will be loaded here -->
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function viewService(serviceId) {
    // Load service details via AJAX
    fetch('portal/ajax/service_details.php?id=' + serviceId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('serviceDetails').innerHTML = data.html;
                new bootstrap.Modal(document.getElementById('serviceModal')).show();
            } else {
                alert('Error loading service details');
            }
        });
}

function manageService(serviceId) {
    window.location.href = 'services.php?action=manage&id=' + serviceId;
}

function viewInvoice(invoiceId) {
    // Load invoice details via AJAX
    fetch('portal/ajax/invoice_details.php?id=' + invoiceId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('invoiceDetails').innerHTML = data.html;
                new bootstrap.Modal(document.getElementById('invoiceModal')).show();
            } else {
                alert('Error loading invoice details');
            }
        });
}

function payInvoice(invoiceId) {
    window.location.href = 'billing.php?action=pay&id=' + invoiceId;
}
</script>

<?php 
// Helper functions
function getRecentInvoices($customer_id, $limit) {
    $pdo = get_db_connection();
    $stmt = $pdo->prepare("
        SELECT * FROM invoices 
        WHERE customer_id = ? 
        ORDER BY invoice_date DESC 
        LIMIT ?
    ");
    $stmt->execute([$customer_id, $limit]);
    return $stmt->fetchAll();
}

function getActivityColor($category) {
    $colors = [
        'Billing' => 'primary',
        'Payment' => 'success',
        'Service' => 'info',
        'Support' => 'warning'
    ];
    return $colors[$category] ?? 'secondary';
}

function getActivityIcon($category) {
    $icons = [
        'Billing' => '<i class="fas fa-file-invoice"></i>',
        'Payment' => '<i class="fas fa-credit-card"></i>',
        'Service' => '<i class="fas fa-wifi"></i>',
        'Support' => '<i class="fas fa-headset"></i>'
    ];
    return $icons[$category] ?? '<i class="fas fa-info"></i>';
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

function getAccountAlerts($customer_id) {
    $alerts = [];
    
    // Check for overdue invoices
    $pdo = get_db_connection();
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM invoices 
        WHERE customer_id = ? AND due_date < CURDATE() AND status != 'paid'
    ");
    $stmt->execute([$customer_id]);
    $overdue_count = $stmt->fetch()['count'];
    
    if ($overdue_count > 0) {
        $alerts[] = [
            'type' => 'danger',
            'message' => "You have {$overdue_count} overdue invoice(s). Please make a payment to avoid service interruption."
        ];
    }
    
    // Check for upcoming due dates
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM invoices 
        WHERE customer_id = ? AND due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND status != 'paid'
    ");
    $stmt->execute([$customer_id]);
    $upcoming_count = $stmt->fetch()['count'];
    
    if ($upcoming_count > 0) {
        $alerts[] = [
            'type' => 'warning',
            'message' => "You have {$upcoming_count} invoice(s) due in the next 7 days."
        ];
    }
    
    return $alerts;
}

include '../templates/portal_footer.php'; 
?>
