<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer/ResendMailer.php';

if (isLoggedIn() && (hasRole('organizer') || hasRole('admin'))) {
    redirect(getBaseUrl() . (hasRole('admin') ? 'admin/dashboard.php' : 'organizer/dashboard.php'));
}

$attendeeSession = isLoggedIn() && hasRole('attendee');
$errors = [];
$username = '';
$fullName = '';
$email = '';
$phone = '';
$companyName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken()) $errors[] = 'Your form session expired. Please try again.';

    $username = trim((string)($_POST['username'] ?? ''));
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $companyName = trim((string)($_POST['company_name'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if (!preg_match('/\A[a-zA-Z0-9_.-]{3,50}\z/', $username)) {
        $errors[] = 'Use a username with 3–50 letters, numbers, dots, dashes, or underscores.';
    }
    if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) $errors[] = 'Enter a name between 2 and 100 characters.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) $errors[] = 'Enter a valid email address.';
    if (strlen($phone) > 20) $errors[] = 'Phone number must be 20 characters or fewer.';
    if (mb_strlen($companyName) > 100) $errors[] = 'Organization name must be 100 characters or fewer.';
    if (strlen($password) < 12) $errors[] = 'Use a password with at least 12 characters.';
    if (!hash_equals($password, $confirmPassword)) $errors[] = 'The passwords do not match.';

    $adminUsername = getenv('APP_ADMIN_USERNAME') ?: '';
    if ($adminUsername !== '' && strtolower($username) === strtolower($adminUsername)) {
        $errors[] = 'That username is not available.';
    }

    if (!$errors) {
        try {
            $existing = fetchOne(
                'SELECT email FROM Attendees_007 WHERE LOWER(email) = :attendee_email
                 UNION ALL SELECT email FROM Organizers_007 WHERE LOWER(email) = :organizer_email LIMIT 1',
                [':attendee_email' => $email, ':organizer_email' => $email]
            );
            $existingUsername = fetchOne('SELECT organizer_id FROM Organizers_007 WHERE LOWER(username) = LOWER(?)', [$username]);
            if ($existing || $existingUsername) $errors[] = 'We could not submit the application with these details. If you already have an account, sign in and contact support for help.';

            if (!$errors) {
                $pdo = getDbConnection();
                $pdo->beginTransaction();
                try {
                    $insert = $pdo->prepare("INSERT INTO Organizers_007
                        (username, password, email, full_name, phone, company_name, approval_status)
                        VALUES (?, ?, ?, ?, ?, ?, 'pending') RETURNING organizer_id");
                    $insert->execute([
                        $username,
                        password_hash($password, PASSWORD_DEFAULT),
                        $email,
                        $fullName,
                        $phone !== '' ? $phone : null,
                        $companyName !== '' ? $companyName : null,
                    ]);
                    $organizerId = (int)$insert->fetchColumn();
                    logAuditAction($organizerId, 'organizer', 'APPLICATION', 'Organizers_007', $organizerId, [], [
                        'username' => $username,
                        'email' => $email,
                        'full_name' => $fullName,
                        'company_name' => $companyName,
                        'approval_status' => 'pending',
                    ]);
                    $verificationToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
                    $verificationHash = hash('sha256', $verificationToken);
                    $pdo->prepare("INSERT INTO AccountTokens_007 (token_hash, user_type, user_id, purpose, expires_at)
                        VALUES (?, 'organizer', ?, 'email_verification', CURRENT_TIMESTAMP + INTERVAL '24 hours')")
                        ->execute([$verificationHash, $organizerId]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $e;
                }

                try {
                    (new ResendMailer())->send(
                        $email,
                        'Verify your EventMS organizer email',
                        '<p>Verify your organizer account by opening this link:</p><p><a href="' . htmlspecialchars(getBaseUrl() . 'verify_email.php?token=' . rawurlencode($verificationToken)) . '">Verify email address</a></p><p>This link expires in 24 hours.</p>',
                        'email-verification-organizer-' . $organizerId
                    );
                } catch (Throwable $e) {
                    error_log('Organizer verification email delivery failed.');
                }

                if ($attendeeSession) {
                    setFlashMessage('success', 'Your organizer application is submitted. Sign out and sign in with the new organizer email and password to prepare draft events.');
                    redirect(getBaseUrl() . 'organizer/apply.php');
                }

                session_regenerate_id(true);
                $_SESSION['user_id'] = $organizerId;
                $_SESSION['user_role'] = 'organizer';
                $_SESSION['user_name'] = $fullName;
                $_SESSION['user_email'] = $email;
                setFlashMessage('warning', 'Your application is submitted. You can prepare draft events while an administrator reviews it.');
                redirect(getBaseUrl() . 'organizer/dashboard.php');
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') $errors[] = 'We could not submit the application with these details. If you already have an account, sign in and contact support for help.';
            else {
                error_log('Organizer application could not be saved.');
                $errors[] = 'We could not submit your application right now. Please try again.';
            }
        } catch (Throwable $e) {
            error_log('Organizer application could not be saved.');
            $errors[] = 'We could not submit your application right now. Please try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Apply for an EventMS organizer account and prepare your event drafts while we review your application.">
  <title>Apply to organize | EventMS</title>
  <link href="<?php echo getAssetUrl('css/main.css'); ?>" rel="stylesheet">
  <link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body class="auth-page">
  <div class="container">
    <div class="row justify-content-center">
      <aside class="col-md-6 auth-story">
        <img src="<?php echo htmlspecialchars(getPinterestFallbackImageUrl(729090627223392499), ENT_QUOTES, 'UTF-8'); ?>" alt="People gathered at a live music event" width="900" height="1100" fetchpriority="high">
        <div class="auth-story__copy"><a class="wordmark wordmark--footer" href="<?php echo getBaseUrl(); ?>"><span class="wordmark__symbol" aria-hidden="true">e</span>eventms</a><p>Bring your next good idea to life.</p></div>
      </aside>
      <main id="main-content" class="col-md-6">
        <div class="login-card">
          <p class="section-eyebrow">For event organizers</p>
          <h1 class="h3">Apply to host on EventMS</h1>
          <p class="text-muted">Send us your details. You can prepare draft events while your application is reviewed; publishing and payment tools open after approval.</p>
          <p class="small text-muted">Organizer accounts are separate from attendee accounts. Use an email address that is not already registered with EventMS.</p>
          <?php displayFlashMessages(); ?>

          <?php if ($errors): ?><div class="alert alert-danger" role="alert"><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error); ?></li><?php endforeach; ?></ul></div><?php endif; ?>

          <form method="post" action="<?php echo getBaseUrl(); ?>organizer/apply.php">
            <?php echo csrfTokenField(); ?>
            <div class="mb-3"><label class="form-label" for="org-full-name">Your name</label><input class="form-control" id="org-full-name" name="full_name" autocomplete="name" maxlength="100" value="<?php echo htmlspecialchars($fullName); ?>" required></div>
            <div class="mb-3"><label class="form-label" for="org-company">Organization or business name <span class="text-muted">(optional)</span></label><input class="form-control" id="org-company" name="company_name" autocomplete="organization" maxlength="100" value="<?php echo htmlspecialchars($companyName); ?>"></div>
            <div class="mb-3"><label class="form-label" for="org-email">Email address</label><input class="form-control" type="email" id="org-email" name="email" autocomplete="email" maxlength="100" value="<?php echo htmlspecialchars($email); ?>" required></div>
            <div class="mb-3"><label class="form-label" for="org-phone">Phone <span class="text-muted">(optional)</span></label><input class="form-control" type="tel" id="org-phone" name="phone" autocomplete="tel" maxlength="20" value="<?php echo htmlspecialchars($phone); ?>"></div>
            <div class="mb-3"><label class="form-label" for="org-username">Username</label><input class="form-control" id="org-username" name="username" autocomplete="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9_.-]{3,50}" value="<?php echo htmlspecialchars($username); ?>" required></div>
            <div class="mb-3"><label class="form-label" for="org-password">Password</label><input class="form-control" type="password" id="org-password" name="password" autocomplete="new-password" minlength="12" required><button class="password-toggle" type="button" data-password-target="org-password" aria-label="Show password">Show</button></div>
            <div class="mb-4"><label class="form-label" for="org-confirm-password">Confirm password</label><input class="form-control" type="password" id="org-confirm-password" name="confirm_password" autocomplete="new-password" minlength="12" required><button class="password-toggle" type="button" data-password-target="org-confirm-password" aria-label="Show confirmation password">Show</button></div>
            <button class="btn btn-primary w-100" type="submit">Submit application</button>
          </form>
          <p class="mt-4 mb-0 text-muted">Already applied? <a href="<?php echo getBaseUrl(); ?>login.php">Sign in to check your workspace</a>.</p>
          <p class="mt-2 mb-0"><a class="small" href="<?php echo getBaseUrl(); ?>">Back to events</a></p>
        </div>
      </main>
    </div>
  </div>
  <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
