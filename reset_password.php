<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer/ResendMailer.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? '';
$tokenValue = $requestMethod === 'POST' ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '');
$token = is_string($tokenValue) && preg_match('/\A[A-Za-z0-9_-]{43}\z/', $tokenValue) ? $tokenValue : '';
$error = '';
$completed = false;

if ($requestMethod === 'POST') {
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmation = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    if (!validateCsrfToken()) {
        $error = 'Your form session expired. Request a new reset link.';
    } elseif (strlen($password) < 12) {
        $error = 'Use a password with at least 12 characters.';
    } elseif (!hash_equals($password, $confirmation)) {
        $error = 'The passwords do not match.';
    } elseif ($token === '') {
        $error = 'This reset link is invalid or expired. Request a new one.';
    } else {
        $pdo = getDbConnection();
        try {
            $pdo->beginTransaction();
            $resetEmail = '';
            $stmt = $pdo->prepare("SELECT user_type, user_id FROM AccountTokens_007
                WHERE token_hash = ? AND purpose = 'password_reset'
                    AND consumed_at IS NULL AND expires_at > CURRENT_TIMESTAMP
                FOR UPDATE");
            $stmt->execute([hash('sha256', $token)]);
            $reset = $stmt->fetch();
            if (!$reset || !in_array($reset['user_type'], ['attendee', 'organizer'], true)) {
                throw new RuntimeException('Invalid reset token.');
            }

            if ($reset['user_type'] === 'attendee') {
                $update = $pdo->prepare('UPDATE Attendees_007 SET password = ? WHERE attendee_id = ? RETURNING email');
            } else {
                $update = $pdo->prepare('UPDATE Organizers_007 SET password = ? WHERE organizer_id = ? RETURNING email');
            }
            $update->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Reset account no longer exists.');
            }
            $resetEmail = (string)$update->fetchColumn();
            $pdo->prepare("UPDATE AccountTokens_007 SET consumed_at = CURRENT_TIMESTAMP
                WHERE user_type = ? AND user_id = ? AND purpose = 'password_reset' AND consumed_at IS NULL")
                ->execute([$reset['user_type'], $reset['user_id']]);
            $pdo->commit();
            $completed = true;
            try {
                (new ResendMailer())->send(
                    $resetEmail,
                    'Your EventMS password was changed',
                    '<p>Your EventMS password has been updated.</p>'
                        . '<p>If you did not make this change, contact EventMS support immediately.</p>',
                    'password-reset-confirmation-' . bin2hex(random_bytes(16))
                );
            } catch (Throwable $e) {
                error_log('Password reset confirmation email failed.');
            }
            $_SESSION = [];
            session_regenerate_id(true);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof RuntimeException) {
                $error = 'This reset link is invalid or expired. Request a new one.';
            } else {
                error_log('Password reset could not be completed.');
                $error = 'We could not update your password right now. Request a new reset link.';
            }
        }
    }
}

$tokenValid = false;
if (!$completed && $token !== '' && $error === '') {
    $check = getDbConnection()->prepare("SELECT 1 FROM AccountTokens_007
        WHERE token_hash = ? AND purpose = 'password_reset'
            AND consumed_at IS NULL AND expires_at > CURRENT_TIMESTAMP");
    $check->execute([hash('sha256', $token)]);
    $tokenValid = (bool)$check->fetchColumn();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Choose a new password | EventMS</title>
    <link href="<?php echo getAssetUrl('css/style.css'); ?>" rel="stylesheet">
    <link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body class="auth-page auth-page--recovery">
    <main id="main-content" class="container">
        <div class="row justify-content-center">
            <aside class="col-md-6 auth-story">
                <img src="<?php echo htmlspecialchars(getPinterestFallbackImageUrl(1095430309372421810), ENT_QUOTES, 'UTF-8'); ?>" alt="A live music event" width="900" height="1100" fetchpriority="high">
                <div class="auth-story__copy"><a class="wordmark wordmark--footer" href="<?php echo getBaseUrl(); ?>"><span class="wordmark__symbol" aria-hidden="true">e</span>eventms</a><p>A fresh start for your account.</p></div>
            </aside>
            <div class="col-md-6">
                <section class="login-card">
                    <p class="section-eyebrow">Account access</p>
                    <h1 class="h3">Choose a new password</h1>
                    <?php if ($completed): ?>
                        <div class="alert alert-success" role="status">Your password has been updated.</div>
                        <a class="btn btn-primary w-100" href="<?php echo getBaseUrl(); ?>login.php">Sign in</a>
                    <?php elseif ($error !== ''): ?>
                        <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
                        <a href="<?php echo getBaseUrl(); ?>forgot_password.php">Request another reset link</a>
                    <?php elseif ($tokenValid): ?>
                        <form method="post" action="<?php echo getBaseUrl(); ?>reset_password.php">
                            <?php echo csrfTokenField(); ?>
                            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                            <div class="mb-3">
                                <label class="form-label" for="password">New password</label>
                                <input class="form-control" type="password" id="password" name="password" autocomplete="new-password" minlength="12" required>
                            </div>
                            <div class="mb-4">
                                <label class="form-label" for="confirm-password">Confirm new password</label>
                                <input class="form-control" type="password" id="confirm-password" name="confirm_password" autocomplete="new-password" minlength="12" required>
                            </div>
                            <button class="btn btn-primary w-100" type="submit">Update password</button>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-danger" role="alert">This reset link is invalid or expired. Request a new one.</div>
                        <a href="<?php echo getBaseUrl(); ?>forgot_password.php">Request another reset link</a>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
