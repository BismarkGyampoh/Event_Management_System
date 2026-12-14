<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer/ResendMailer.php';

$submitted = false;
$email = '';
$error = '';

function passwordResetRateLimitKeys(string $email): array
{
    $keys = [hash('sha256', 'password-reset:ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'))];
    if ($email !== '') {
        $keys[] = hash('sha256', 'password-reset:account:' . strtolower($email));
    }
    return array_values(array_unique($keys));
}

function isPasswordResetRateLimited(array $keys): bool
{
    $stmt = getDbConnection()->prepare('SELECT locked_until > CURRENT_TIMESTAMP FROM LoginAttempts_007 WHERE ip_hash = ?');
    foreach ($keys as $key) {
        $stmt->execute([$key]);
        $locked = $stmt->fetchColumn();
        if ($locked === true || in_array(strtolower((string)$locked), ['1', 't', 'true'], true)) {
            return true;
        }
    }
    return false;
}

function recordPasswordResetAttempt(array $keys): void
{
    $sql = "INSERT INTO LoginAttempts_007 (ip_hash, attempts, window_started, locked_until)
        VALUES (?, 1, CURRENT_TIMESTAMP, NULL)
        ON CONFLICT (ip_hash) DO UPDATE SET
            attempts = CASE WHEN LoginAttempts_007.window_started < CURRENT_TIMESTAMP - INTERVAL '15 minutes'
                THEN 1 ELSE LoginAttempts_007.attempts + 1 END,
            window_started = CASE WHEN LoginAttempts_007.window_started < CURRENT_TIMESTAMP - INTERVAL '15 minutes'
                THEN CURRENT_TIMESTAMP ELSE LoginAttempts_007.window_started END,
            locked_until = CASE
                WHEN LoginAttempts_007.window_started < CURRENT_TIMESTAMP - INTERVAL '15 minutes' THEN NULL
                WHEN LoginAttempts_007.attempts + 1 >= 6 THEN CURRENT_TIMESTAMP + INTERVAL '15 minutes'
                ELSE LoginAttempts_007.locked_until END";
    $stmt = getDbConnection()->prepare($sql);
    foreach ($keys as $key) {
        $stmt->execute([$key]);
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $submitted = true;
    $rawEmail = $_POST['email'] ?? '';
    $email = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';
    if (!validateCsrfToken()) {
        $error = 'Your form session expired. Please try again.';
    } else {
        try {
            $keys = passwordResetRateLimitKeys(filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '');
            recordPasswordResetAttempt($keys);
            if (!isPasswordResetRateLimited($keys) && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 100) {
                $pdo = getDbConnection();
                $pdo->beginTransaction();
                try {
                    $attendee = $pdo->prepare('SELECT attendee_id AS user_id, email FROM Attendees_007 WHERE LOWER(email) = ? FOR UPDATE');
                    $attendee->execute([$email]);
                    $account = $attendee->fetch();
                    $userType = 'attendee';
                    if (!$account) {
                        $organizer = $pdo->prepare('SELECT organizer_id AS user_id, email FROM Organizers_007 WHERE LOWER(email) = ? FOR UPDATE');
                        $organizer->execute([$email]);
                        $account = $organizer->fetch();
                        $userType = 'organizer';
                    }

                    if ($account) {
                        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
                        $tokenHash = hash('sha256', $token);
                        $pdo->prepare("UPDATE AccountTokens_007 SET consumed_at = CURRENT_TIMESTAMP
                            WHERE user_type = ? AND user_id = ? AND purpose = 'password_reset' AND consumed_at IS NULL")
                            ->execute([$userType, $account['user_id']]);
                        $pdo->prepare("INSERT INTO AccountTokens_007 (token_hash, user_type, user_id, purpose, expires_at)
                            VALUES (?, ?, ?, 'password_reset', CURRENT_TIMESTAMP + INTERVAL '1 hour')")
                            ->execute([$tokenHash, $userType, $account['user_id']]);
                        $pdo->commit();

                        $resetUrl = getBaseUrl() . 'reset_password.php?token=' . rawurlencode($token);
                        try {
                            (new ResendMailer())->send(
                                $account['email'],
                                'Reset your EventMS password',
                                '<p>A password reset was requested for your EventMS account.</p>'
                                    . '<p><a href="' . htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">Reset your password</a></p>'
                                    . '<p>This link expires in one hour. If you did not request it, you can ignore this email.</p>',
                                'password-reset-' . $tokenHash
                            );
                        } catch (Throwable $e) {
                            $pdo->prepare("UPDATE AccountTokens_007 SET consumed_at = CURRENT_TIMESTAMP
                                WHERE token_hash = ? AND consumed_at IS NULL")->execute([$tokenHash]);
                            error_log('Password reset email delivery failed.');
                        }
                    } else {
                        $pdo->commit();
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            }
        } catch (Throwable $e) {
            error_log('Password reset request could not be processed.');
            $error = 'We could not process your request right now. Please try again.';
        }
    }
}
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset password | EventMS</title>
    <link href="<?php echo getAssetUrl('css/style.css'); ?>" rel="stylesheet">
    <link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body class="auth-page auth-page--recovery">
    <main id="main-content" class="container">
        <div class="row justify-content-center">
            <aside class="col-md-6 auth-story">
                <img src="<?php echo htmlspecialchars(getPinterestFallbackImageUrl(892557219907230974), ENT_QUOTES, 'UTF-8'); ?>" alt="Friends meeting at a community event" width="900" height="1100" fetchpriority="high">
                <div class="auth-story__copy"><a class="wordmark wordmark--footer" href="<?php echo getBaseUrl(); ?>"><span class="wordmark__symbol" aria-hidden="true">e</span>eventms</a><p>Your next good plan is waiting.</p></div>
            </aside>
            <div class="col-md-6">
                <section class="login-card">
                    <p class="section-eyebrow">Account access</p>
                    <h1 class="h3">Forgot your password?</h1>
                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
                    <?php elseif ($submitted): ?>
                        <div class="alert alert-info" role="status">If an account matches that email address, reset instructions will be sent.</div>
                    <?php else: ?>
                        <p class="text-muted">Enter your account email and we’ll send password reset instructions if an account matches.</p>
                    <?php endif; ?>
                    <form method="post" action="<?php echo getBaseUrl(); ?>forgot_password.php">
                        <?php echo csrfTokenField(); ?>
                        <div class="mb-3">
                            <label class="form-label" for="email">Email address</label>
                            <input class="form-control" type="email" id="email" name="email" autocomplete="email" maxlength="100" value="<?php echo htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" required>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Send reset instructions</button>
                    </form>
                    <p class="text-center mt-4 mb-0"><a href="<?php echo getBaseUrl(); ?>login.php">Back to sign in</a></p>
                </section>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
