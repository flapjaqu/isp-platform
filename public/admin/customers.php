<?php
/**
 * Customer Management Interface
 * Admin interface for managing customers
 */

define('ISP_PLATFORM', true);
require_once '../../includes/config.php';

$auth = new Auth();
$auth->requirePermission('customers', 'read');

$customer = new Customer();
$action = $_GET['action'] ?? 'list';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $response = ['success' => false, 'message' => ''];
    
    switch ($_POST['action']) {
        case 'create':
            $auth->requirePermission('customers', 'create');
            $response = $customer->create($_POST);
            break;
            
        case 'update':
            $auth->requirePermission('customers', 'update');
            $response = $customer->update($_POST['id'], $_POST);
            break;
            
        case 'delete':
            $auth->requirePermission('customers', 'delete');
            $response = $customer->delete($_POST['id']);
            break;
    }
    
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }
    
    if ($response['success']) {
        $_SESSION['success'] = $response['message'] ?? 'Operation completed successfully';
        redirect('customers.php');
    } else {
        $_SESSION['error'] = $response['message'] ?? 'Operation failed';
    }
}

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 25;
$search = $_GET['search'] ?? '';
$filters = [
    'customer_type' => $_GET['customer_type'] ?? '',
    'status' => $_GET['status'] ?? ''
];

// Get data based on action
switch ($action) {
    case 'view':
        $auth->requirePermission('customers', 'read');
        $customer_data = $customer->getById($_GET['id']);
        $timeline = $customer->getActivityTimeline($_GET['id']);
        $stats = $customer->getStatistics($_GET['id']);
        break;
        
    case 'edit':
        $auth->requirePermission('customers', 'update');
        $customer_data = $customer->getById($_GET['id']);
        break;
        
    case 'list':
    default:
        if (!empty($search)) {
            $customers = $customer->search($search, $page, $limit);
            $total_customers = count($customers); // Simplified for search
        } else {
            $customers = $customer->getAll($page, $limit, $filters);
            $total_customers = $customer->getCount($filters);
        }
        $total_pages = ceil($total_customers / $limit);
        break;
}

$page_title = 'Customer Management';
include '../templates/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1>Customer Management</h1>
                <?php if ($auth->canAccess('customers', 'create')): ?>
                <a href="customers.php?action=create" class="btn btn-primary">
                    <i class="fas fa-plus"></i> New Customer
                </a>
                <?php endif; ?>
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
    
    <?php if ($action === 'list'): ?>
    <!-- Search and Filters -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <input type="text" name="search" class="form-control" 
                                   placeholder="Search customers..." value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="col-md-2">
                            <select name="customer_type" class="form-select">
                                <option value="">All Types</option>
                                <option value="residential" <?php echo $filters['customer_type'] === 'residential' ? 'selected' : ''; ?>>Residential</option>
                                <option value="business" <?php echo $filters['customer_type'] === 'business' ? 'selected' : ''; ?>>Business</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select name="status" class="form-select">
                                <option value="">All Status</option>
                                <option value="active" <?php echo $filters['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="suspended" <?php echo $filters['status'] === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                                <option value="pending" <?php echo $filters['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-outline-primary w-100">Search</button>
                        </div>
                        <div class="col-md-2">
                            <a href="customers.php" class="btn btn-outline-secondary w-100">Clear</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Customer List -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Customer #</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($customers as $cust): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($cust['customer_number']); ?></code></td>
                                    <td>
                                        <?php echo htmlspecialchars($cust['first_name'] . ' ' . $cust['last_name']); ?>
                                        <?php if ($cust['company_name']): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($cust['company_name']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($cust['email']); ?></td>
                                    <td><?php echo htmlspecialchars($cust['phone'] ?? ''); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $cust['customer_type'] === 'business' ? 'info' : 'secondary'; ?>">
                                            <?php echo ucfirst($cust['customer_type']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $cust['user_status'] === 'active' ? 'success' : 'warning'; ?>">
                                            <?php echo ucfirst($cust['user_status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo format_date($cust['created_at'], 'M j, Y'); ?></td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <a href="customers.php?action=view&id=<?php echo $cust['id']; ?>" 
                                               class="btn btn-outline-primary" title="View">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($auth->canAccess('customers', 'update')): ?>
                                            <a href="customers.php?action=edit&id=<?php echo $cust['id']; ?>" 
                                               class="btn btn-outline-secondary" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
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
                    <nav aria-label="Customer pagination">
                        <ul class="pagination justify-content-center">
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>">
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
    
    <?php elseif ($action === 'view'): ?>
    <!-- Customer Details -->
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Customer Details</h5>
                    <div>
                        <?php if ($auth->canAccess('customers', 'update')): ?>
                        <a href="customers.php?action=edit&id=<?php echo $customer_data['id']; ?>" 
                           class="btn btn-sm btn-outline-primary me-2">Edit</a>
                        <?php endif; ?>
                        <a href="customers.php" class="btn btn-sm btn-outline-secondary">Back to List</a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Basic Information</h6>
                            <table class="table table-sm">
                                <tr><td>Customer #:</td><td><code><?php echo htmlspecialchars($customer_data['customer_number']); ?></code></td></tr>
                                <tr><td>Name:</td><td><?php echo htmlspecialchars($customer_data['first_name'] . ' ' . $customer_data['last_name']); ?></td></tr>
                                <tr><td>Email:</td><td><?php echo htmlspecialchars($customer_data['email']); ?></td></tr>
                                <tr><td>Phone:</td><td><?php echo htmlspecialchars($customer_data['phone'] ?? ''); ?></td></tr>
                                <tr><td>Type:</td><td><?php echo ucfirst($customer_data['customer_type']); ?></td></tr>
                                <tr><td>Status:</td><td><?php echo ucfirst($customer_data['user_status']); ?></td></tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h6>Addresses</h6>
                            <?php foreach ($customer_data['addresses'] as $addr): ?>
                            <div class="mb-3">
                                <strong><?php echo ucfirst($addr['address_type']); ?> Address</strong>
                                <?php if ($addr['is_primary']): ?><span class="badge bg-primary ms-2">Primary</span><?php endif; ?>
                                <br>
                                <?php echo htmlspecialchars($addr['street_address']); ?><br>
                                <?php echo htmlspecialchars($addr['city'] . ', ' . $addr['state'] . ' ' . $addr['postal_code']); ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Services -->
            <div class="card mt-3">
                <div class="card-header">
                    <h6 class="mb-0">Services (<?php echo count($customer_data['services']); ?>)</h6>
                </div>
                <div class="card-body">
                    <?php if (empty($customer_data['services'])): ?>
                    <p class="text-muted">No services found.</p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Service #</th>
                                    <th>Plan</th>
                                    <th>Status</th>
                                    <th>Monthly Rate</th>
                                    <th>Start Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($customer_data['services'] as $service): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($service['service_number']); ?></code></td>
                                    <td><?php echo htmlspecialchars($service['plan_name']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $service['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                            <?php echo ucfirst($service['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo format_currency($service['monthly_rate']); ?></td>
                                    <td><?php echo format_date($service['start_date']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <!-- Statistics -->
            <div class="card">
                <div class="card-header">
                    <h6 class="mb-0">Statistics</h6>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6">
                            <div class="h4 text-primary"><?php echo $stats['services']['total_services'] ?? 0; ?></div>
                            <small class="text-muted">Services</small>
                        </div>
                        <div class="col-6">
                            <div class="h4 text-success"><?php echo $stats['services']['active_services'] ?? 0; ?></div>
                            <small class="text-muted">Active</small>
                        </div>
                    </div>
                    <hr>
                    <div class="row text-center">
                        <div class="col-6">
                            <div class="h4 text-info"><?php echo $stats['support']['total_tickets'] ?? 0; ?></div>
                            <small class="text-muted">Tickets</small>
                        </div>
                        <div class="col-6">
                            <div class="h4 text-warning"><?php echo $stats['support']['open_tickets'] ?? 0; ?></div>
                            <small class="text-muted">Open</small>
                        </div>
                    </div>
                    <hr>
                    <div class="text-center">
                        <div class="h4 text-success"><?php echo format_currency($stats['services']['monthly_revenue'] ?? 0); ?></div>
                        <small class="text-muted">Monthly Revenue</small>
                    </div>
                </div>
            </div>
            
            <!-- Activity Timeline -->
            <div class="card mt-3">
                <div class="card-header">
                    <h6 class="mb-0">Recent Activity</h6>
                </div>
                <div class="card-body">
                    <?php if (empty($timeline)): ?>
                    <p class="text-muted">No recent activity.</p>
                    <?php else: ?>
                    <div class="timeline">
                        <?php foreach (array_slice($timeline, 0, 10) as $activity): ?>
                        <div class="timeline-item">
                            <small class="text-muted"><?php echo format_date($activity['timestamp'], 'M j, Y g:i A'); ?></small>
                            <br>
                            <strong><?php echo htmlspecialchars($activity['category']); ?></strong>
                            <br>
                            <span class="badge bg-secondary"><?php echo htmlspecialchars($activity['reference']); ?></span>
                            <span class="badge bg-<?php echo $activity['details'] === 'active' || $activity['details'] === 'completed' ? 'success' : 'secondary'; ?>">
                                <?php echo ucfirst($activity['details']); ?>
                            </span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <?php endif; ?>
</div>

<?php include '../templates/footer.php'; ?>
