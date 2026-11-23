<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/mailer/ResendMailer.php';

$pdo = getDbConnection();
$sent = 0;
$failed = 0;
$batchSize = 25;

for ($i = 0; $i < $batchSize; $i++) {
    $pdo->beginTransaction();
    $claim = $pdo->query("SELECT notification_id, booking_id, event_type, idempotency_key, attempts FROM NotificationOutbox_007
        WHERE (status = 'queued' AND available_at <= CURRENT_TIMESTAMP)
           OR (status = 'processing' AND claimed_at < CURRENT_TIMESTAMP - INTERVAL '10 minutes')
        ORDER BY created_at, notification_id LIMIT 1 FOR UPDATE SKIP LOCKED");
    $item = $claim->fetch();
    if (!$item) {
        $pdo->commit();
        break;
    }
    $pdo->prepare("UPDATE NotificationOutbox_007 SET status = 'processing', attempts = attempts + 1, claimed_at = CURRENT_TIMESTAMP WHERE notification_id = ?")->execute([$item['notification_id']]);
    $pdo->commit();

    try {
        $stmt = $pdo->prepare("SELECT b.booking_reference, b.status AS booking_status, a.email, a.full_name, e.event_name
            FROM BookingOrders_007 b
            JOIN Attendees_007 a ON a.attendee_id = b.attendee_id
            JOIN Events_007 e ON e.event_id = b.event_id
            WHERE b.booking_id = ?");
        $stmt->execute([$item['booking_id']]);
        $booking = $stmt->fetch();
        if (!$booking) throw new RuntimeException('booking_not_paid');
        $name = htmlspecialchars((string)$booking['full_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $event = htmlspecialchars((string)$booking['event_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $reference = htmlspecialchars((string)$booking['booking_reference'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $subject = 'Your EventMS booking update';
        $body = '<p>Hello ' . $name . ',</p>';
        switch ($item['event_type']) {
            case 'booking_cancelled':
                $subject = 'Your EventMS booking was cancelled';
                $body .= '<p>Your booking for <strong>' . $event . '</strong> was cancelled. Reference: <strong>' . $reference . '</strong></p>';
                break;
            case 'event_cancelled':
                $subject = 'An EventMS event was cancelled';
                $body .= '<p><strong>' . $event . '</strong> has been cancelled. Contact the organizer about refund arrangements.</p>';
                break;
            case 'event_updated':
                $subject = 'An EventMS event was updated';
                $body .= '<p><strong>' . $event . '</strong> has been updated. Review the latest date and venue details.</p>';
                break;
            case 'refund_processed':
                $subject = 'Your EventMS refund status changed';
                $body .= '<p>The refund for <strong>' . $event . '</strong> was processed or rejected. Reference: <strong>' . $reference . '</strong></p>';
                break;
            case 'refund_rejected':
                $subject = 'Refund request not approved';
                $body .= '<p>The refund request for <strong>' . $event . '</strong> was not approved. Reference: <strong>' . $reference . '</strong></p>';
                break;
            case 'refund_failed':
                $subject = 'Refund could not be completed';
                $body .= '<p>The refund for <strong>' . $event . '</strong> could not be completed. It needs administrator review. Reference: <strong>' . $reference . '</strong></p>';
                break;
            case 'checkin_confirmed':
                $subject = 'Check-in confirmed';
                $body .= '<p>Your check-in for <strong>' . $event . '</strong> was confirmed.</p>';
                break;
            default:
                $subject = 'Your event booking is confirmed';
                $body .= '<p>Your payment for <strong>' . $event . '</strong> has been verified.</p><p>Booking reference: <strong>' . $reference . '</strong></p>';
        }
        (new ResendMailer())->send($booking['email'], $subject, $body, $item['idempotency_key']);
        $pdo->prepare("UPDATE NotificationOutbox_007 SET status = 'sent', sent_at = CURRENT_TIMESTAMP, claimed_at = NULL, last_error_code = NULL WHERE notification_id = ?")->execute([$item['notification_id']]);
        $sent++;
    } catch (Throwable $e) {
        $attempt = (int)$item['attempts'] + 1;
        $retryMinutes = min(1440, 5 * (2 ** min(8, max(0, $attempt - 1))));
        $state = $attempt >= 8 ? 'failed' : 'queued';
        $stmt = $pdo->prepare("UPDATE NotificationOutbox_007 SET status = ?, available_at = CURRENT_TIMESTAMP + (? * INTERVAL '1 minute'), claimed_at = NULL, last_error_code = 'delivery_failed' WHERE notification_id = ?");
        $stmt->execute([$state, $retryMinutes, $item['notification_id']]);
        error_log('Notification outbox delivery failed.');
        $failed++;
    }
}

fwrite(STDOUT, 'Notification outbox: ' . $sent . ' sent; ' . $failed . ' delivery failures this run.' . PHP_EOL);
