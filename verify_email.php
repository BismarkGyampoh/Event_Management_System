<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
$message = '';
$messageType = 'danger';

if ($token === '' || !preg_match('/\A[A-Za-z0-9_-]{43,44}\z/', $token)) {
    $message = 'This verification link is invalid.';
} else {
    $pdo = getDbConnection();
    try {
        $pdo->beginTransaction();
        $record = $pdo->prepare("SELECT user_type, user_id FROM AccountTokens_007
            WHERE token_hash = ? AND purpose = 'email_verification'
              AND consumed_at IS NULL AND expires_at > CURRENT_TIMESTAMP
            FOR UPDATE");
        $record->execute([hash('sha256', $token)]);
        $verification = $record->fetch();
        if (!$verification) {
            throw new RuntimeException('This verification link has expired or was already used.');
        }
        $table = $verification['user_type'] === 'organizer' ? 'Organizers_007' : 'Attendees_007';
        $idColumn = $verification['user_type'] === 'organizer' ? 'organizer_id' : 'attendee_id';
        $update = $pdo->prepare("UPDATE {$table} SET email_verified_at = CURRENT_TIMESTAMP WHERE {$idColumn} = ?");
        $update->execute([(int)$verification['user_id']]);
        $pdo->prepare("UPDATE AccountTokens_007 SET consumed_at = CURRENT_TIMESTAMP
            WHERE user_type = ? AND user_id = ? AND purpose = 'email_verification'")
            ->execute([$verification['user_type'], (int)$verification['user_id']]);
        $pdo->commit();
        $message = 'Email verified successfully. You can now sign in.';
        $messageType = 'success';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = friendlyUserMessage($e instanceof RuntimeException ? $e->getMessage() : 'Email verification could not be completed.');
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Email verification - EventMS</title>
    <link href="<?php echo getAssetUrl('css/style.css'); ?>" rel="stylesheet">
</head>
<body class="auth-page d-flex align-items-center py-5">
    <main class="container">
        <div class="login-card text-center">
            <h1 class="h3">Email verification</h1>
            <div class="alert alert-<?php echo $messageType; ?>" role="alert"><?php echo htmlspecialchars($message); ?></div>
            <a class="btn btn-primary" href="<?php echo getBaseUrl(); ?>login.php">Sign in</a>
        </div>
    </main>
</body>
</html>
