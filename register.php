<?php
/**
 * Attendee registration.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer/ResendMailer.php';

if (isLoggedIn()) {
    redirect(getBaseUrl() . 'attendee/dashboard.php');
}

$errors = [];
$fullName = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken()) {
        $errors[] = 'Your form session expired. Please try again.';
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
        $errors[] = 'Enter a name between 2 and 100 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($phone) > 20) {
        $errors[] = 'Phone number must be 20 characters or fewer.';
    }
    if (strlen($password) < 12) {
        $errors[] = 'Use a password with at least 12 characters.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'The passwords do not match.';
    }

    if (!$errors) {
        try {
            $existingAccount = fetchOne(
                'SELECT email FROM Attendees_007 WHERE LOWER(email) = :email
                 UNION ALL
                 SELECT email FROM Organizers_007 WHERE LOWER(email) = :organizer_email
                 LIMIT 1',
                [':email' => $email, ':organizer_email' => $email]
            );

            if ($existingAccount) {
                setFlashMessage('info', 'An account already uses this email. Sign in or reset your password.');
                redirect(getBaseUrl() . 'login.php');
            } else {
                $pdo = getDbConnection();
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare(
                        'INSERT INTO Attendees_007 (email, password, full_name, phone)
                         VALUES (:email, :password, :full_name, :phone)
                         RETURNING attendee_id'
                    );
                    $stmt->execute([
                        ':email' => $email,
                        ':password' => password_hash($password, PASSWORD_DEFAULT),
                        ':full_name' => $fullName,
                        ':phone' => $phone !== '' ? $phone : null,
                    ]);
                    $attendeeId = (int)$stmt->fetchColumn();
                    logAuditAction($attendeeId, 'attendee', 'REGISTER', 'Attendees_007', $attendeeId);
                    $verificationToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
                    $verificationHash = hash('sha256', $verificationToken);
                    $pdo->prepare("INSERT INTO AccountTokens_007 (token_hash, user_type, user_id, purpose, expires_at)
                        VALUES (?, 'attendee', ?, 'email_verification', CURRENT_TIMESTAMP + INTERVAL '24 hours')")
                        ->execute([$verificationHash, $attendeeId]);
                    $pdo->commit();
                    try {
                        (new ResendMailer())->send(
                            $email,
                            'Verify your EventMS email',
                            '<p>Verify your EventMS account by opening this link:</p><p><a href="' . htmlspecialchars(getBaseUrl() . 'verify_email.php?token=' . rawurlencode($verificationToken)) . '">Verify email address</a></p><p>This link expires in 24 hours.</p>',
                            'email-verification-attendee-' . $attendeeId
                        );
                    } catch (Throwable $e) {
                        error_log('Attendee verification email delivery failed.');
                    }
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }

                setFlashMessage('success', 'Account created. A verification email was sent. Check your inbox and spam folder.');
                redirect(getBaseUrl() . 'login.php');
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                setFlashMessage('info', 'If the details were eligible, your account is ready. Sign in to continue.');
                redirect(getBaseUrl() . 'login.php');
            } else {
                error_log('Attendee registration error: ' . $e->getMessage());
                $errors[] = 'We could not create your account right now. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Create an EventMS attendee account to keep your event plans and tickets together.">
    <title>Create attendee account - EventMS</title>
    <link href="<?php echo getAssetUrl('css/main.css'); ?>" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body class="auth-page d-flex align-items-center py-5">
    <div class="container">
        <div class="row justify-content-center">
            <aside class="col-md-6 auth-story">
                <img src="<?php echo htmlspecialchars(getPinterestFallbackImageUrl(892557219907230974), ENT_QUOTES, 'UTF-8'); ?>" alt="People gathered at a live music event" width="900" height="1100" fetchpriority="high">
                <div class="auth-story__copy"><a class="wordmark wordmark--footer" href="<?php echo getBaseUrl(); ?>"><span class="wordmark__symbol" aria-hidden="true">e</span>eventms</a><p>Make room for a night you’ll remember.</p></div>
            </aside>
            <div class="col-md-6">
                <div class="login-card">
                    <div class="text-center mb-4">
                        <i class="fas fa-calendar-alt text-primary mb-3"></i>
                        <h1 class="h3 fw-bold">Join EventMS</h1>
          <p class="text-muted mb-0">Create an attendee account to book events.</p>
                    </div>

                    <?php if ($errors): ?>
                        <div class="alert alert-danger" role="alert">
                            <ul class="mb-0">
                                <?php foreach ($errors as $error): ?>
                                    <li><?php echo htmlspecialchars($error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?php echo getBaseUrl(); ?>register.php">
                        <?php echo csrfTokenField(); ?>
                        <div class="mb-3">
                            <label class="form-label" for="full_name">Full name</label>
                            <input class="form-control" id="full_name" name="full_name" autocomplete="name"
                                   maxlength="100" value="<?php echo htmlspecialchars($fullName); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="email">Email address</label>
                            <input class="form-control" type="email" id="email" name="email" autocomplete="email"
                                   maxlength="100" value="<?php echo htmlspecialchars($email); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="phone">Phone <span class="text-muted">(optional)</span></label>
                            <input class="form-control" type="tel" id="phone" name="phone" autocomplete="tel"
                                   maxlength="20" value="<?php echo htmlspecialchars($phone); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="password">Password</label>
                            <input class="form-control" type="password" id="password" name="password"
                                   autocomplete="new-password" minlength="12" required>
                            <button class="password-toggle" type="button" data-password-target="password" aria-label="Show password">Show</button>
                            <small class="form-text text-muted">Use at least 12 characters.</small>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="confirm_password">Confirm password</label>
                            <input class="form-control" type="password" id="confirm_password" name="confirm_password"
                                   autocomplete="new-password" minlength="12" required>
                            <button class="password-toggle" type="button" data-password-target="confirm_password" aria-label="Show confirmation password">Show</button>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Create account</button>
                    </form>

                    <p class="text-center text-muted mt-4 mb-0">
                        Already have an account?
                        <a href="<?php echo getBaseUrl(); ?>login.php">Sign in</a>
                    </p>
                    <p class="text-center mt-3 mb-0">Planning to host events? <a href="<?php echo getBaseUrl(); ?>organizer/apply.php">Apply for an organizer account</a></p>
                    <p class="text-center mt-3 mb-0">
                        <a class="small text-muted" href="<?php echo getBaseUrl(); ?>">Back to events</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
    <script src="<?php echo getAssetUrl('js/script.js'); ?>" defer></script>
</body>
</html>
