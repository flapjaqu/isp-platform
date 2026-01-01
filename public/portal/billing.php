<?php
/**
 * Customer Billing Portal
 * Billing and payment management for customers
 */

define('ISP_PLATFORM', true);
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole('customer');

$billing = new Billing();
$action = $_GET['action'] ?? 'list';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $response = ['success' => false, 'message' => ''];
    
    switch ($_POST['action']) {
        case 'make_payment':
            $response = $billing->processPayment($_POST['invoice_id'], $_POST['payment_method'], $_POST['amount'] ?? null);
            break;
            
        case 'update_payment_method':
            $response = updatePaymentMethod($_SESSION['user_id'], $_POST);
            break;
    }
    
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }
    
    if ($response['success']) {
        $_SESSION['success'] = $response['message'] ?? 'Operation completed successfully';
        redirect('portal/billing.php');
    } else {
        $_SESSION['error'] = $response['message'] ?? 'Operation failed';
    }
}

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 10;

// Get customer data
$customer = new Customer();
$customer_data = $customer->getById($_SESSION['user_id']);

// Get data based on action
switch ($action) {
    case 'pay':
        $invoice = getInvoice($_GET['id'], $customer_data['id']);
        break;
        
    case 'payment-methods':
        $payment_methods = getPaymentMethods($_SESSION['user_id']);
        break;
        
    case 'list':
    default:
        $invoices = getInvoices($customer_data['id'], $page, $limit);
        $total_invoices = getInvoiceCount($customer_data['id']);
        $total_pages = ceil($total_invoices / $limit);
        break;
}

$page_title = 'Billing - ISP Platform';
include '../templates/portal_header.php';
?>

<div class="container-fluid py-4">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d Mary">
                inside
            </div>
        </div>
    </div>
</div>

<?php include '../templates/portal_footer.php'; ?>
