<?php
/**
 * Login Page
 * Event Management System 007
 * Auto-detects user role (Admin, Organizer, or Attendee)
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    $userRole = getCurrentUserRole();
    switch ($userRole) {
        case 'admin':
            redirect(getBaseUrl() . 'admin/dashboard.php');
            break;
        case 'organizer':
            redirect(getBaseUrl() . 'organizer/dashboard.php');
            break;
        case 'attendee':
            redirect(getBaseUrl() . 'attendee/dashboard.php');
            break;
        default:
            redirect(getBaseUrl());
    }
}

$error = '';
$identifier = ''; // Can be username or email
$organizerAccountBlocked = false;

// Process login form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrfToken()) {
        error_log("CSRF token validation failed");
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(getBaseUrl() . 'login.php');
    }
    
    $identifier = sanitize($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($identifier)) {
        $error = 'Please enter your username or email.';
    } elseif (empty($password)) {
        $error = 'Please enter your password.';
    } elseif (isLoginRateLimited($identifier)) {
        http_response_code(429);
        $error = 'Too many unsuccessful attempts. Wait 15 minutes and try again.';
    } else {
        // Auto-detect user type and authenticate
        try {
            $pdo = getDbConnection();
            $user = null;
            $userType = null;
            
            // Admin credentials are supplied through the hosting environment.
            $adminUsername = getenv('APP_ADMIN_USERNAME');
            $adminPassword = getenv('APP_ADMIN_PASSWORD');
            if ($adminUsername !== false && $adminUsername !== ''
                && $adminPassword !== false && $adminPassword !== ''
                && hash_equals($adminUsername, $identifier)
                && hash_equals($adminPassword, $password)) {
                $adminTotpSecret = getenv('APP_ADMIN_TOTP_SECRET') ?: '';
                if ($adminTotpSecret !== '' && verifyTotpCode($adminTotpSecret, $_POST['totp_code'] ?? '')) {
                    $user = ['id' => 1, 'name' => 'System Administrator', 'email' => ''];
                    $userType = 'admin';
                } else {
                    $organizerAccountBlocked = true;
                    $error = $adminTotpSecret === ''
                        ? 'Administrator sign-in is not configured. Contact the system operator.'
                        : 'Invalid username, password, or authenticator code.';
                }
            }
            
            // 2. Check Organizer credentials (username or email)
            if ($user === null) {
                $sql = "SELECT organizer_id, username, password, full_name, email, approval_status 
                        FROM Organizers_007 
                        WHERE username = :identifier OR LOWER(email) = :identifier2";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':identifier' => $identifier, ':identifier2' => strtolower($identifier)]);
                $organizer = $stmt->fetch();
                
                if ($organizer) {
                    $passwordValid = password_verify($password, $organizer['password']);
                    
                    if ($passwordValid) {
                        // Check approval status
                        $approvalStatus = $organizer['approval_status'] ?? 'approved';
                        if ($approvalStatus === 'pending') {
                            $user = [
                                'id' => $organizer['organizer_id'],
                                'name' => $organizer['full_name'],
                                'email' => $organizer['email']
                            ];
                            $userType = 'organizer';
                        } elseif ($approvalStatus === 'rejected') {
                            $error = 'Your account application has been rejected. Please contact support.';
                            $organizerAccountBlocked = true;
                        } elseif ($approvalStatus === 'banned') {
                            $error = 'Your account has been banned. Please contact support for assistance.';
                            $organizerAccountBlocked = true;
                        } else {
                            $user = [
                                'id' => $organizer['organizer_id'],
                                'name' => $organizer['full_name'],
                                'email' => $organizer['email']
                            ];
                            $userType = 'organizer';
                            error_log("Organizer login successful for: " . $organizer['username']);
                        }
                    } else {
                        error_log("Password verification failed for organizer: " . $organizer['username']);
                    }
                }
            }
            
            // 3. Check Attendee credentials (email)
            if ($user === null && !$organizerAccountBlocked) {
                $sql = "SELECT attendee_id, email, password, full_name, loyalty_points 
                        FROM Attendees_007 
                        WHERE LOWER(email) = :email";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':email' => strtolower($identifier)]);
                $attendee = $stmt->fetch();
                
                if ($attendee) {
                    $passwordValid = password_verify($password, $attendee['password']);
                    
                    if ($passwordValid) {
                        $user = [
                            'id' => $attendee['attendee_id'],
                            'name' => $attendee['full_name'],
                            'email' => $attendee['email'],
                            'loyalty_points' => $attendee['loyalty_points']
                        ];
                        $userType = 'attendee';
                    }
                }
            }
            
            // Set session based on detected user type
            if ($user !== null && $userType !== null) {
                clearLoginFailures($identifier);
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_role'] = $userType;
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                
                if ($userType === 'attendee' && isset($user['loyalty_points'])) {
                    $_SESSION['loyalty_points'] = $user['loyalty_points'];
                }
                
                // Log the login action
                // Map user types to their actual table names (no 'Admins_007' table exists)
                $auditTableMap = [
                    'admin'     => 'System',
                    'organizer' => 'Organizers_007',
                    'attendee'  => 'Attendees_007'
                ];
                $auditTable = $auditTableMap[$userType] ?? 'System';
                logAuditAction($user['id'], $userType, 'LOGIN', $auditTable, $user['id']);

                if ($userType === 'organizer' && ($approvalStatus ?? '') === 'pending') {
                    setFlashMessage('warning', 'Your application is being reviewed. You can complete your profile and prepare draft events while you wait for approval.');
                }
                
                // Redirect based on user type
                switch ($userType) {
                    case 'admin':
                        redirect(getBaseUrl() . 'admin/dashboard.php');
                        break;
                    case 'organizer':
                        redirect(getBaseUrl() . 'organizer/dashboard.php');
                        break;
                    case 'attendee':
                        redirect(getBaseUrl() . 'attendee/dashboard.php');
                        break;
                }
            } else {
                recordLoginFailure($identifier);
                $error = 'Invalid username/email or password. Please try again.';
            }
            
        } catch (Exception $e) {
            error_log('Login failed because of an internal application error.');
            $error = 'An error occurred. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sign in to manage your EventMS bookings or organiser account.">
    <title>Login - Event Management System</title>
    <link href="<?php echo getAssetUrl('css/main.css'); ?>" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body class="auth-page d-flex align-items-center py-5">
    <div class="container">
        <div class="row justify-content-center">
            <aside class="col-md-6 auth-story">
                <img src="<?php echo htmlspecialchars(getEventImageUrl(4, null, 'Music')); ?>" alt="People gathered at a live music event" width="900" height="1100" fetchpriority="high">
                <div class="auth-story__copy"><a class="wordmark wordmark--footer" href="<?php echo getBaseUrl(); ?>"><span class="wordmark__symbol" aria-hidden="true">e</span>eventms</a><p>Make room for a night you’ll remember.</p></div>
            </aside>
            <div class="col-md-6">
                <div class="login-card p-5">
                    <div class="text-center mb-4">
                        <i class="fas fa-calendar-alt fa-4x text-primary mb-3"></i>
                        <h1 class="h3 fw-bold">Sign in</h1>
                        <p class="text-muted">Sign in to your account</p>
                        <small class="text-muted fst-italic">
                            <i class="fas fa-info-circle me-1"></i>
                            Your role will be detected automatically
                        </small>
                    </div>
                    
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <?php echo csrfTokenField(); ?>
                        
                        <div class="mb-3">
                            <label class="form-label" for="identifier">Username or Email</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-user"></i></span>
                                <input type="text" class="form-control" id="identifier" name="identifier" 
                                       placeholder="Enter username or email" 
                                       value="<?php echo htmlspecialchars($identifier); ?>" required>
                            </div>
                            <small class="form-text text-muted">
                                Enter your username (for organizers/admins) or email (for attendees)
                            </small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label" for="password">Password</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                <input type="password" class="form-control" id="password" name="password" 
                                       placeholder="Enter password" required>
                                <button class="btn btn-outline-secondary" type="button" id="togglePassword" aria-label="Show password">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="totp-code">Authenticator code <span class="text-muted">(administrators only)</span></label>
                            <input class="form-control" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" id="totp-code" name="totp_code" placeholder="Enter 6-digit code">
                            <small class="text-muted">Leave blank when signing in as an attendee or organizer.</small>
                        </div>
                        
                        <div class="mb-3 form-check">
                            <input type="checkbox" class="form-check-input" id="remember" name="remember">
                            <label class="form-check-label" for="remember">Remember me</label>
                        </div>
                        
                        <button type="submit" class="btn btn-primary w-100 py-2">
                            <i class="fas fa-sign-in-alt me-2"></i>Sign In
                        </button>
                    </form>

                    <section class="organizer-signup-cta" aria-labelledby="organizer-signup-title">
                        <h2 id="organizer-signup-title">Want to host events?</h2>
                        <p>Create an organizer account and submit it for admin approval.</p>
                        <a class="btn btn-outline-primary w-100" href="<?php echo getBaseUrl(); ?>organizer/apply.php">Apply for an organizer account</a>
                    </section>
                    
                    <p class="text-center text-muted mt-4 mb-0">
                        New to EventMS?
                        <a href="<?php echo getBaseUrl(); ?>register.php">Create an attendee account</a>
                    </p>
                    <div class="text-center mt-4">
                        <a href="<?php echo getBaseUrl(); ?>" class="text-muted text-decoration-none">
                            <i class="fas fa-arrow-left me-1"></i>Back to Home
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="<?php echo getAssetUrl('js/script.js'); ?>" defer></script>
</body>
</html>
