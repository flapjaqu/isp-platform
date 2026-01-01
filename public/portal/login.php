<?php
/**
 * Customer Portal Login
 * Authentication page for customer portal
 */

define('ISP_PLATFORM', true);
require_once '../includes/config.php';

// Redirect if already logged in
$auth = new Auth();
if ($auth->isLoggedIn() && $auth->hasRole('customer')) {
    redirect('portal/dashboard.php');
}

$error = '';
$success = '';

// Handle login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize_input($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        $result = $auth->login($username, $password, $remember);
        
        if ($result['success']) {
            // Verify this is a customer account
            if ($result['user']['role'] === 'customer') {
                $_SESSION['success'] = 'Welcome back, ' . $result['user']['first_name'] . '!';
                redirect('portal/dashboard.php');
            } else {
                $auth->logout();
                $error = 'This portal is for customers only. Staff should use the admin portal.';
            }
        } else {
            $error = $result['message'];
        }
    }
}

// Handle password reset
if (isset($_GET['reset']) && $_GET['reset'] === 'success') {
    $success = 'Password reset instructions have been sent to your email.';
}

if (isset($_GET['reset']) && $_GET['reset'] === 'completed') {
    $success = 'Your password has been reset successfully.';
}

$page_title = 'Customer Login - ISP Platform';
include '../templates/portal_header.php';
?>

<div class="container-fluid vh-100">
    <div class="row h-100">
        <!-- Left side - Login form -->
        <div class="col-lg-6 d-flex align-items-center justify-content-center">
            <div class="w-100" style="max-width: 400px;">
                <div class="text-center mb-4">
                    <h2 class="fw-bold text-primary">ISP Platform</h2>
                    <p class="text-muted">Customer Portal</p>
                </div>
                
                <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <div class="card shadow">
                    <div class="card-body p-4">
                        <form method="POST">
                            <div class="mb-3">
                                <label for="username" class="form-label">Username or Email</label>
                                <input type="text" class="form-control" id="username" name="username" 
                                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" 
                                       required autofocus>
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                            
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="remember" name="remember">
                                <label class="form-check-label" for="remember">
                                    Remember me
                                </label>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary">
                                    Sign In
                                </button>
                            </div>
                        </form>
                        
                        <div class="mt-3 text-center">
                            <a href="forgot-password.php" class="text-decoration-none">
                                Forgot your password?
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="text-center mt-3">
                    <small class="text-muted">
                        Don't have an account? 
                        <a href="register.php" class="text-decoration-none">Sign up</a>
                    </small>
                </div>
            </div>
        </div>
        
        <!-- Right side - Hero section -->
        <div class="col-lg-6 d-none d-lg-flex align-items-center justify-content-center bg-primary bg-gradient">
            <div class="text-white text-center p-5">
                <h1 class="display-4 fw-bold mb-4">Welcome Back</h1>
                <p class="lead mb-4">
                    Manage your internet services, view billing information, 
                    and get support all in one place.
                </p>
                
                <div class="row mt-5">
                    <div class="col-md-4 mb-4">
                        <div class="text-center">
                            <i class="fas fa-wifi fa-3x mb-3"></i>
                            <h5>Service Management</h5>
                            <p class="small">View and manage your internet services</p>
                        </div>
                    </div>
                    <div class="col-md-4 mb-4">
                        <div class="text-center">
                            <i class="fas fa-credit-card fa-3x mb-3"></i>
                            <h5>Easy Payments</h5>
                            <p class="small">Pay bills online with secure payment options</p>
                        </div>
                    </div>
                    <div class="col-md-4 mb-4">
                        <div class="text-center">
                            <i class="fas fa-headset fa-3x mb-3"></i>
                            <h5>24/7 Support</h5>
                            <p class="small">Get help whenever you need it</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../templates/portal_footer.php'; ?>
