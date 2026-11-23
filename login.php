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
require_once __DIR__ . '/includes/mailer/ResendMailer.php';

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
$identifier = '';
$organizerAccountBlocked = false;
$showTotpForm = false;
$verificationNotice = '';

if (isset($_GET['cancel_admin_login'])) {
    unset($_SESSION['pending_admin_login']);
    redirect(getBaseUrl() . 'login.php');
}

$pendingAdminLogin = $_SESSION['pending_admin_login'] ?? null;
if (is_array($pendingAdminLogin)
    && isset($pendingAdminLogin['username'], $pendingAdminLogin['expires_at'])
    && is_string($pendingAdminLogin['username'])
    && (int)$pendingAdminLogin['expires_at'] > time()) {
    $showTotpForm = true;
} elseif (isset($_SESSION['pending_admin_login'])) {
    unset($_SESSION['pending_admin_login']);
    $error = 'Your verification step expired. Please sign in again.';
}

// Process login form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrfToken()) {
        error_log("CSRF token validation failed");
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(getBaseUrl() . 'login.php');
    }

    $authStep = is_string($_POST['auth_step'] ?? null) ? $_POST['auth_step'] : 'password';
    $user = null;
    $userType = null;
    $approvalStatus = '';

    if ($authStep === 'resend_verification') {
        $identifier = sanitize($_POST['identifier'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($identifier === '' || $password === '') {
            $error = 'Enter your username or email and password to resend verification.';
        } elseif (isLoginRateLimited($identifier)) {
            $error = 'Too many attempts. Wait 15 minutes and try again.';
        } else {
            $pdo = getDbConnection();
            $account = fetchOne(
                "SELECT organizer_id AS user_id, 'organizer' AS user_type, email, password
                 FROM Organizers_007 WHERE LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?)
                 UNION ALL
                 SELECT attendee_id AS user_id, 'attendee' AS user_type, email, password
                 FROM Attendees_007 WHERE LOWER(email) = LOWER(?)
                 LIMIT 1",
                [$identifier, $identifier, $identifier]
            );
            if (!$account || !password_verify($password, $account['password'])) {
                recordLoginFailure($identifier);
                $error = 'The account details could not be verified.';
            } else {
                $verifiedAt = fetchOne(
                    $account['user_type'] === 'organizer'
                        ? 'SELECT email_verified_at FROM Organizers_007 WHERE organizer_id = ?'
                        : 'SELECT email_verified_at FROM Attendees_007 WHERE attendee_id = ?',
                    [(int)$account['user_id']]
                );
                if (!empty($verifiedAt['email_verified_at'])) {
                    $verificationNotice = 'Your email address is already verified. Sign in normally.';
                } else {
                    $pdo->beginTransaction();
                    $pdo->prepare("UPDATE AccountTokens_007 SET consumed_at = CURRENT_TIMESTAMP
                        WHERE user_type = ? AND user_id = ? AND purpose = 'email_verification' AND consumed_at IS NULL")
                        ->execute([$account['user_type'], (int)$account['user_id']]);
                    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
                    $hash = hash('sha256', $token);
                    $pdo->prepare("INSERT INTO AccountTokens_007 (token_hash, user_type, user_id, purpose, expires_at)
                        VALUES (?, ?, ?, 'email_verification', CURRENT_TIMESTAMP + INTERVAL '24 hours')")
                        ->execute([$hash, $account['user_type'], (int)$account['user_id']]);
                    $pdo->commit();
                    try {
                        (new ResendMailer())->send(
                            $account['email'],
                            'Verify your EventMS email',
                            '<p>Verify your EventMS account by opening this link:</p><p><a href="' . htmlspecialchars(getBaseUrl() . 'verify_email.php?token=' . rawurlencode($token)) . '">Verify email address</a></p><p>This link expires in 24 hours.</p>',
                            'email-verification-' . $account['user_type'] . '-' . (int)$account['user_id'] . '-' . $hash
                        );
                        $verificationNotice = 'A new verification email has been sent. Check your inbox and spam folder.';
                    } catch (Throwable $e) {
                        error_log('Verification email resend failed.');
                        $error = 'We could not send the verification email. Please contact support or try again shortly.';
                    }
                }
            }
        }
    } elseif ($authStep === 'totp') {
        $pendingAdminLogin = $_SESSION['pending_admin_login'] ?? null;
        if (!is_array($pendingAdminLogin)
            || !isset($pendingAdminLogin['username'], $pendingAdminLogin['expires_at'], $pendingAdminLogin['attempts'])
            || !is_string($pendingAdminLogin['username'])
            || (int)$pendingAdminLogin['expires_at'] <= time()) {
            unset($_SESSION['pending_admin_login']);
            $showTotpForm = false;
            $error = 'Your verification step expired. Please sign in again.';
        } else {
            $identifier = $pendingAdminLogin['username'];
            $showTotpForm = true;
            if (isLoginRateLimited($identifier)) {
                http_response_code(429);
                $error = 'Too many unsuccessful attempts. Wait 15 minutes and try again.';
            } else {
                $adminTotpSecret = getenv('APP_ADMIN_TOTP_SECRET') ?: '';
                if ($adminTotpSecret === '') {
                    error_log('Administrator TOTP is not configured.');
                    unset($_SESSION['pending_admin_login']);
                    $showTotpForm = false;
                    $error = 'Administrator sign-in is unavailable. Contact the system operator.';
                } elseif (verifyTotpCode(
                    $adminTotpSecret,
                    is_string($_POST['totp_code'] ?? null) ? $_POST['totp_code'] : ''
                )) {
                    $user = ['id' => 1, 'name' => 'System Administrator', 'email' => ''];
                    $userType = 'admin';
                    unset($_SESSION['pending_admin_login']);
                    $showTotpForm = false;
                } else {
                    recordLoginFailure($identifier);
                    $pendingAdminLogin['attempts'] = (int)$pendingAdminLogin['attempts'] + 1;
                    if ($pendingAdminLogin['attempts'] >= 5) {
                        unset($_SESSION['pending_admin_login']);
                        $showTotpForm = false;
                        $error = 'Too many incorrect verification codes. Sign in again to retry.';
                    } else {
                        $_SESSION['pending_admin_login'] = $pendingAdminLogin;
                        $error = 'Invalid authenticator code. Please try again.';
                    }
                }
            }
        }
    } elseif ($authStep === 'password') {
        unset($_SESSION['pending_admin_login']);
        $showTotpForm = false;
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
            try {
                $pdo = getDbConnection();

                // Admin credentials are supplied through the hosting environment.
                $adminUsername = getenv('APP_ADMIN_USERNAME');
                $adminPassword = getenv('APP_ADMIN_PASSWORD');
                if ($adminUsername !== false && $adminUsername !== ''
                    && $adminPassword !== false && $adminPassword !== ''
                    && hash_equals($adminUsername, $identifier)
                    && hash_equals($adminPassword, $password)) {
                    $adminTotpSecret = getenv('APP_ADMIN_TOTP_SECRET') ?: '';
                    if ($adminTotpSecret === '') {
                        error_log('Administrator TOTP is not configured.');
                        $organizerAccountBlocked = true;
                        $error = 'Administrator sign-in is unavailable. Contact the system operator.';
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['pending_admin_login'] = [
                            'username' => $adminUsername,
                            'expires_at' => time() + 300,
                            'attempts' => 0,
                        ];
                        $showTotpForm = true;
                    }
                } else {
                    // 2. Check Organizer credentials (username or email)
                    $sql = "SELECT organizer_id, username, password, full_name, email, email_verified_at, approval_status
                            FROM Organizers_007 
                            WHERE username = :identifier OR LOWER(email) = :identifier2";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([':identifier' => $identifier, ':identifier2' => strtolower($identifier)]);
                    $organizer = $stmt->fetch();

                    if ($organizer) {
                        $passwordValid = password_verify($password, $organizer['password']);

                        if ($passwordValid) {
                            if (empty($organizer['email_verified_at'])) {
                                $pendingVerification = fetchOne(
                                    "SELECT 1 FROM AccountTokens_007
                                     WHERE user_type = 'organizer' AND user_id = ?
                                       AND purpose = 'email_verification'
                                       AND consumed_at IS NULL AND expires_at > CURRENT_TIMESTAMP
                                     LIMIT 1",
                                    [$organizer['organizer_id']]
                                );
                                if ($pendingVerification) {
                                    $error = 'Verify your email address before signing in.';
                                    recordLoginFailure($identifier);
                                    $organizerAccountBlocked = true;
                                } else {
                                    executeQuery(
                                        'UPDATE Organizers_007 SET email_verified_at = CURRENT_TIMESTAMP WHERE organizer_id = ?',
                                        [$organizer['organizer_id']]
                                    );
                                    $organizer['email_verified_at'] = date('Y-m-d H:i:s');
                                }
                            }
                            if (empty($error)) {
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
                            }
                        } else {
                            error_log("Password verification failed for organizer: " . $organizer['username']);
                        }
                    }

                    // 3. Check Attendee credentials (email)
                    if ($user === null && !$organizerAccountBlocked) {
                        $sql = "SELECT attendee_id, email, password, full_name, loyalty_points, email_verified_at
                                FROM Attendees_007 
                                WHERE LOWER(email) = :email";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([':email' => strtolower($identifier)]);
                        $attendee = $stmt->fetch();

                        if ($attendee && password_verify($password, $attendee['password'])) {
                            if (empty($attendee['email_verified_at'])) {
                                $pendingVerification = fetchOne(
                                    "SELECT 1 FROM AccountTokens_007
                                     WHERE user_type = 'attendee' AND user_id = ?
                                       AND purpose = 'email_verification'
                                       AND consumed_at IS NULL AND expires_at > CURRENT_TIMESTAMP
                                     LIMIT 1",
                                    [$attendee['attendee_id']]
                                );
                                if ($pendingVerification) {
                                    $error = 'Verify your email address before signing in.';
                                    recordLoginFailure($identifier);
                                } else {
                                    executeQuery(
                                        'UPDATE Attendees_007 SET email_verified_at = CURRENT_TIMESTAMP WHERE attendee_id = ?',
                                        [$attendee['attendee_id']]
                                    );
                                }
                            }
                            if (empty($error)) {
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
                }
            } catch (Exception $e) {
                error_log('Login failed because of an internal application error.');
                $error = 'An error occurred. Please try again.';
            }
        }
    } else {
        unset($_SESSION['pending_admin_login']);
        $showTotpForm = false;
        $error = 'Invalid sign-in step. Please start again.';
    }

    if ($user !== null && $userType !== null) {
        clearLoginFailures($identifier);
        session_regenerate_id(true);
        unset($_SESSION['pending_admin_login']);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_role'] = $userType;
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_email'] = $user['email'];

        if ($userType === 'attendee' && isset($user['loyalty_points'])) {
            $_SESSION['loyalty_points'] = $user['loyalty_points'];
        }

        $auditTableMap = [
            'admin' => 'System',
            'organizer' => 'Organizers_007',
            'attendee' => 'Attendees_007'
        ];
        $auditTable = $auditTableMap[$userType] ?? 'System';
        logAuditAction($user['id'], $userType, 'LOGIN', $auditTable, $user['id']);

        if ($userType === 'organizer' && $approvalStatus === 'pending') {
            setFlashMessage('warning', 'Your application is being reviewed. You can complete your profile and prepare draft events while you wait for approval.');
        }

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
    } elseif (!$showTotpForm && !$organizerAccountBlocked && $error === '') {
        recordLoginFailure($identifier);
        $error = 'Invalid username/email or password. Please try again.';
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
                <img src="<?php echo htmlspecialchars(getPinterestFallbackImageUrl(1095430309372421810), ENT_QUOTES, 'UTF-8'); ?>" alt="People gathered at a live music event" width="900" height="1100" fetchpriority="high">
                <div class="auth-story__copy"><a class="wordmark wordmark--footer" href="<?php echo getBaseUrl(); ?>"><span class="wordmark__symbol" aria-hidden="true">e</span>eventms</a><p>Make room for a night you’ll remember.</p></div>
            </aside>
            <div class="col-md-6">
                <div class="login-card p-5">
                    <div class="text-center mb-4">
                        <i class="fas fa-calendar-alt fa-4x text-primary mb-3"></i>
                        <h1 class="h3 fw-bold"><?php echo $showTotpForm ? 'Two-step verification' : 'Sign in'; ?></h1>
                        <?php if ($showTotpForm): ?>
                            <p class="text-muted">Enter the current 6-digit code from your authenticator app.</p>
                        <?php else: ?>
                            <p class="text-muted">Sign in to your account</p>
                            <small class="text-muted fst-italic">
                                <i class="fas fa-info-circle me-1"></i>
                                Your role will be detected automatically
                            </small>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($verificationNotice)): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="status">
                            <?php echo htmlspecialchars($verificationNotice); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($showTotpForm): ?>
                        <form method="POST" action="">
                            <?php echo csrfTokenField(); ?>
                            <input type="hidden" name="auth_step" value="totp">
                            <div class="mb-3">
                                <label class="form-label" for="totp-code">Authenticator code</label>
                                <input class="form-control" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" id="totp-code" name="totp_code" placeholder="000000" required autofocus>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 py-2">Verify and sign in</button>
                        </form>
                        <p class="text-center mt-4 mb-0">
                            <a href="<?php echo getBaseUrl(); ?>login.php?cancel_admin_login=1">Use another account</a>
                        </p>
                    <?php else: ?>
                        <form method="POST" action="">
                            <?php echo csrfTokenField(); ?>
                            <input type="hidden" name="auth_step" value="password">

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

                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="remember" name="remember">
                                <label class="form-check-label" for="remember">Remember me</label>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 py-2">
                                <i class="fas fa-sign-in-alt me-2"></i>Sign In
                            </button>
                        </form>

                        <?php if (!empty($error) && stripos($error, 'Verify your email') !== false): ?>
                        <form method="POST" class="mt-3" action="">
                            <?php echo csrfTokenField(); ?>
                            <input type="hidden" name="auth_step" value="resend_verification">
                            <label class="form-label" for="resend-identifier">Username or email</label>
                            <input class="form-control mb-2" type="text" id="resend-identifier" name="identifier" value="<?php echo htmlspecialchars($identifier); ?>" required>
                            <label class="form-label" for="resend-password">Password</label>
                            <input class="form-control mb-3" type="password" id="resend-password" name="password" autocomplete="current-password" required>
                            <button type="submit" class="btn btn-outline-primary w-100">Resend verification email</button>
                        </form>
                        <?php endif; ?>

                        <section class="organizer-signup-cta" aria-labelledby="organizer-signup-title">
                            <h2 id="organizer-signup-title">Want to host events?</h2>
                            <p>Create an organizer account and submit it for admin approval.</p>
                            <a class="btn btn-outline-primary w-100" href="<?php echo getBaseUrl(); ?>organizer/apply.php">Apply for an organizer account</a>
                        </section>

                        <p class="text-center mt-3 mb-0"><a href="<?php echo getBaseUrl(); ?>forgot_password.php">Forgot your password?</a></p>
                        <p class="text-center text-muted mt-4 mb-0">
                            New to EventMS?
                            <a href="<?php echo getBaseUrl(); ?>register.php">Create an attendee account</a>
                        </p>
                        <div class="text-center mt-4">
                            <a href="<?php echo getBaseUrl(); ?>" class="text-muted text-decoration-none">
                                <i class="fas fa-arrow-left me-1"></i>Back to Home
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script src="<?php echo getAssetUrl('js/script.js'); ?>" defer></script>
</body>
</html>
