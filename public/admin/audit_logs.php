<?php
/**
 * Audit Log Viewer
 * Admin interface for viewing audit logs
 */

define('ISP_PLATFORM', true);
require_once '../../includes/config.php';

$auth = new Auth();
$auth->requirePermission('admin', 'read');

$auditLog = new AuditLog();

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 50;
$filters = [
    'action' => $_GET['action'] ?? '',
    'resource_type' => $_GET['resource_type'] ?? '',
    'user_id' => $_GET['user_id'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? ''
];

// Get audit logs
$logs = $auditLog->getRecent($filters, $limit);
$stats = $auditLog->getStatistics($filters);

$page_title = 'Audit Logs';
include '../templates/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <h1>Audit Logs</h1>
            
            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Action</label>
                            <select name="action" class="form-select">
                                <option value="">All Actions</option>
                                <option value="create" <?= $filters['action'] === 'create' ? 'selected' : '' ?>>Create</option>
                                <option value="update" <?= $filters['action'] === 'update' ? 'selected' : '' ?>>Update</option>
                                <option value="delete" <?= $filters['action'] === 'delete' ? 'selected' : '' ?>>Delete</option>
                                <option value="login" <?= $filters['action'] === 'login' ? 'selected' : '' ?>>Login</option>
                                <option value="logout" <?= $filters['action'] === 'logout' ? 'selected' : '' ?>>Logout</option>
                                <option value="login_failed" <?= $filters['action'] === 'login_failed' ? 'selected' : '' ?>>Failed Login</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Resource Type</label>
                            <select name="resource_type" class="form-select">
                                <option value="">All Resources</option>
                                <option value="customer" <?= $filters['resource_type'] === 'customer' ? 'selected' : '' ?>>Customer</option>
                                <option value="service" <?= $filters['resource_type'] === 'service' ? 'selected' : '' ?>>Service</option>
                                <option value="billing" <?= $filters['resource_type'] === 'billing' ? 'selected' : '' ?>>Billing</option>
                                <option value="auth" <?= $filters['resource_type'] === 'auth' ? 'selected' : '' ?>>Authentication</option>
                                <option value="permission" <?= $filters['resource_type'] === 'permission' ? 'selected' : '' ?>>Permission</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Date From</label>
                            <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($filters['date_from']) ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Date To</label>
                            <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($filters['date_to']) ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">&nbsp;</label>
                            <div>
                                <button type="submit" class="btn btn-primary">Filter</button>
                                <a href="audit_logs.php" class="btn btn-secondary">Clear</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Statistics -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="card bg-primary text-white">
                        <div class="card-body">
                            <h5 class="card-title">Total Entries</h5>
                            <h3><?= number_format($stats[0]['total_entries'] ?? 0) ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-success text-white">
                        <div class="card-body">
                            <h5 class="card-title">Unique Users</h5>
                            <h3><?= number_format($stats[0]['unique_users'] ?? 0) ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-info text-white">
                        <div class="card-body">
                            <h5 class="card-title">Resource Types</h5>
                            <h3><?= number_format($stats[0]['resource_types'] ?? 0) ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-warning text-white">
                        <div class="card-body">
                            <h5 class="card-title">Today's Activity</h5>
                            <h3><?= number_format(count(array_filter($logs, fn($log) => date('Y-m-d') === date('Y-m-d', strtotime($log['created_at'])))) ?></h3>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Audit Log Table -->
            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Timestamp</th>
                                    <th>User</th>
                                    <th>Action</th>
                                    <th>Resource</th>
                                    <th>Details</th>
                                    <th>IP Address</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td><?= date('M j, Y H:i:s', strtotime($log['created_at'])) ?></td>
                                    <td>
                                        <?= htmlspecialchars($log['username'] ?? 'Unknown') ?>
                                        <?php if ($log['first_name']): ?>
                                            <br><small class="text-muted"><?= htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= getActionBadgeClass($log['action']) ?>">
                                            <?= htmlspecialchars(ucfirst($log['action'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars(ucfirst($log['resource_type'])) ?>
                                        <?php if ($log['resource_id']): ?>
                                            #<?= $log['resource_id'] ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($log['new_values']): ?>
                                            <?php $details = json_decode($log['new_values'], true); ?>
                                            <?php if (isset($details['success'])): ?>
                                                <span class="badge bg-<?= $details['success'] ? 'success' : 'danger' ?>">
                                                    <?= $details['success'] ? 'Success' : 'Failed' ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if (isset($details['details'])): ?>
                                                <br><small><?= htmlspecialchars($details['details']) ?></small>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><code><?= htmlspecialchars($log['ip_address'] ?? 'Unknown') ?></code></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
function getActionBadgeClass($action) {
    $classes = [
        'create' => 'success',
        'update' => 'info',
        'delete' => 'danger',
        'login' => 'primary',
        'logout' => 'secondary',
        'login_failed' => 'danger',
        'permission_granted' => 'success',
        'permission_denied' => 'warning'
    ];
    
    return $classes[$action] ?? 'secondary';
}

include '../templates/footer.php';
?>
