<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['attendee']);
$attendeeId = (int)getCurrentUserId();
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken()) {
        $message = 'Invalid form submission.';
        $messageType = 'danger';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        executeQuery(
            "INSERT INTO PrivacyRequests_007 (user_type, user_id, request_type, details)
             VALUES ('attendee', ?, 'delete', 'Attendee submitted account deletion request')",
            [$attendeeId]
        );
        $message = 'Deletion request submitted for administrator review.';
        $messageType = 'success';
    } elseif (($_POST['action'] ?? '') === 'export') {
        $profile = fetchOne('SELECT email, full_name, phone, address, loyalty_points, created_at FROM Attendees_007 WHERE attendee_id = ?', [$attendeeId]);
        $bookings = fetchAll(
            "SELECT t.ticket_number, t.ticket_status, t.booking_date, e.event_name, e.event_date
             FROM Tickets_007 t JOIN Events_007 e ON e.event_id = t.event_id
             WHERE t.attendee_id = ? ORDER BY t.booking_date DESC",
            [$attendeeId]
        );
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="eventms-attendee-data.json"');
        echo json_encode(['profile' => $profile, 'bookings' => $bookings], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
$pageTitle = 'Privacy';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo htmlspecialchars($pageTitle); ?></title><link href="../assets/css/style.css" rel="stylesheet"></head><body><?php include __DIR__ . '/../includes/header.php'; ?><main class="container py-5"><h1 class="h2">Privacy and data</h1><?php if ($message): ?><div class="alert alert-<?php echo $messageType; ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?><div class="row g-4"><div class="col-md-6"><section class="card card-body"><h2 class="h4">Export your data</h2><p>Download your profile and booking history as JSON.</p><form method="post"><?php echo csrfTokenField(); ?><input type="hidden" name="action" value="export"><button class="btn btn-primary">Download data</button></form></section></div><div class="col-md-6"><section class="card card-body"><h2 class="h4">Request deletion</h2><p>Submit an administrator-reviewed deletion request. Active bookings may affect completion.</p><form method="post"><?php echo csrfTokenField(); ?><input type="hidden" name="action" value="delete"><button class="btn btn-outline-danger" data-confirm-click="Submit an account deletion request?">Request deletion</button></form></section></div></div></main><?php include __DIR__ . '/../includes/footer.php'; ?></body></html>
