<?php
/**
 * Edit Event - Organizer Page
 * Event Management System 007
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$approvalStatus = requireOrganizerApproval(true);

$pageTitle = 'Edit Event - Organizer Dashboard';
$organizerId = getCurrentUserId();

$message = '';
$messageType = '';

// Get event ID
$eventId = (int)($_GET['id'] ?? 0);

if ($eventId <= 0) {
    setFlashMessage('danger', 'Invalid event ID.');
    redirect('my_events.php');
}

// Get event details
$event = fetchOne("
    SELECT e.*, v.venue_name, v.city, v.address, v.capacity AS venue_capacity
    FROM Events_007 e
    INNER JOIN Venues_007 v ON e.venue_id = v.venue_id
    WHERE e.event_id = :event_id AND e.organizer_id = :organizer_id
", [':event_id' => $eventId, ':organizer_id' => $organizerId]);

if (!$event) {
    setFlashMessage('danger', 'Event not found or you do not have permission to edit it.');
    redirect('my_events.php');
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken()) {
        $message = 'Invalid form submission.';
        $messageType = 'danger';
    } else {
        $eventName = sanitize($_POST['event_name'] ?? '');
        $eventDescription = sanitize($_POST['event_description'] ?? '');
        $eventCategory = $_POST['event_category'] ?? 'Other';
        $venueName = sanitize($_POST['venue_name'] ?? '');
        $venueAddress = sanitize($_POST['venue_address'] ?? '');
        $venueCity = sanitize($_POST['venue_city'] ?? '');
        $venueCapacity = filter_var($_POST['venue_capacity'] ?? null, FILTER_VALIDATE_INT);
        $eventDateRaw = $_POST['event_date'] ?? '';
        $endDateRaw = $_POST['end_date'] ?? '';
        $recurrenceRule = in_array($_POST['recurrence_rule'] ?? '', ['daily', 'weekly', 'monthly'], true)
            ? $_POST['recurrence_rule']
            : null;
        $recurrenceEndRaw = sanitize($_POST['recurrence_end'] ?? '');
        $recurrenceEnd = $recurrenceEndRaw !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $recurrenceEndRaw) : null;
        $recurrenceEndDate = $recurrenceEnd ? $recurrenceEnd->format('Y-m-d') : null;
        $ticketPriceRaw = trim((string)($_POST['ticket_price'] ?? ''));
        $ticketPrice = filter_var($ticketPriceRaw, FILTER_VALIDATE_FLOAT);
        $maxCapacity = filter_var($_POST['max_capacity'] ?? null, FILTER_VALIDATE_INT);
        $eventStatus = $_POST['event_status'] ?? 'draft';
        if ($approvalStatus === 'pending') $eventStatus = 'draft';
        $eventDate = parseEventDateTime($eventDateRaw);
        $endDate = $endDateRaw === '' ? null : parseEventDateTime($endDateRaw);
        $venue = $venueName !== '' && $venueAddress !== '' && $venueCity !== ''
            && $venueCapacity !== false && $venueCapacity > 0
            ? ['capacity' => $venueCapacity]
            : null;
        $coverFile = $_FILES['cover_image'] ?? null;
        $coverProvided = is_array($coverFile)
            && ($coverFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_string($coverFile['tmp_name'] ?? null)
            && $coverFile['tmp_name'] !== '';
        $coverMissing = empty($event['cover_image_path']) && !$coverProvided;
        $ticketsSold = fetchOne("SELECT COUNT(*) AS count FROM Tickets_007 WHERE event_id = :event_id AND ticket_status NOT IN ('cancelled', 'expired')", [':event_id' => $eventId]);
        $ticketAllocation = fetchOne("SELECT COALESCE(SUM(quantity), 0) AS allocated FROM TicketTypes_007 WHERE event_id = :event_id AND is_active = TRUE", [':event_id' => $eventId]);
        $currentStatusAllowsPast = in_array($eventStatus, ['draft', 'completed', 'cancelled'], true);
        $ghanaNow = (new DateTimeImmutable('now', new DateTimeZone('Africa/Accra')))->format('Y-m-d H:i:s');
        $originalEventDate = date('Y-m-d H:i:s', strtotime($event['event_date']));
        $publishedStartAllowed = isPublishedEventStartTimeAllowed(
            $eventStatus,
            $eventDate,
            $ghanaNow,
            $event['event_status'],
            $originalEventDate
        );

        if ($eventName === '' || !in_array($eventCategory, getEventCategories(), true)
            || $coverMissing
            || $eventDate === null || ($endDateRaw !== '' && $endDate === null)
            || ($endDate !== null && $endDate <= $eventDate) || !$venue
            || ($recurrenceRule !== null && ($recurrenceEndDate === null || $recurrenceEndDate < substr($eventDate, 0, 10)))
            || !preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/', $ticketPriceRaw)
            || $ticketPrice === false || $ticketPrice < 0
            || $maxCapacity === false || $maxCapacity < 1 || $maxCapacity > (int)$venue['capacity']
            || $maxCapacity < (int)($ticketsSold['count'] ?? 0)
            || $maxCapacity < (int)($ticketAllocation['allocated'] ?? 0)
            || !in_array($eventStatus, ['draft', 'published', 'cancelled', 'completed'], true)
            || (!$currentStatusAllowsPast && !$publishedStartAllowed)) {
            $message = 'Enter valid event details. Capacity must fit the venue and existing bookings; a newly published event needs a future start time.';
            $messageType = 'danger';
        } else {
            $newCoverImagePath = null;
            try {
                $pdo = getDbConnection();
                $pdo->beginTransaction();
                ensureEventCoverStorageColumn($pdo);
                $lockedApproval = $pdo->prepare('SELECT approval_status FROM Organizers_007 WHERE organizer_id = ? FOR UPDATE');
                $lockedApproval->execute([$organizerId]);
                $writeApprovalStatus = $lockedApproval->fetchColumn();
                if (!in_array($writeApprovalStatus, ['pending', 'approved'], true)) {
                    throw new RuntimeException('This organizer account is not active.');
                }
                if ($writeApprovalStatus === 'pending') $eventStatus = 'draft';
                $newCoverImagePath = saveEventCoverUpload($_FILES['cover_image'] ?? null);
                $oldData = fetchOne('SELECT * FROM Events_007 WHERE event_id = :event_id AND organizer_id = :organizer_id FOR UPDATE', [
                    ':event_id' => $eventId, ':organizer_id' => $organizerId
                ]);
                if (!$oldData) {
                    throw new RuntimeException('Event not found or no longer belongs to your account.');
                }
                $venueId = (int)$oldData['venue_id'];
                $updateVenue = $pdo->prepare(
                    'UPDATE Venues_007 SET venue_name = ?, address = ?, city = ?, capacity = ? WHERE venue_id = ?'
                );
                $updateVenue->execute([$venueName, $venueAddress, $venueCity, $venueCapacity, $venueId]);
                $lockedBookingCount = fetchOne("SELECT COUNT(*) AS count FROM Tickets_007 WHERE event_id = :event_id AND ticket_status NOT IN ('cancelled', 'expired')", [':event_id' => $eventId]);
                if ($maxCapacity < (int)($lockedBookingCount['count'] ?? 0)) {
                    throw new RuntimeException('Capacity cannot be lower than the number of active bookings.');
                }
                if ($eventStatus === 'cancelled' && $oldData['event_status'] !== 'cancelled') {
                    $checkedIn = fetchOne("SELECT COUNT(*) AS count FROM Tickets_007 WHERE event_id = :event_id AND ticket_status IN ('checked_in', 'used')", [':event_id' => $eventId]);
                    if ((int)($checkedIn['count'] ?? 0) > 0) {
                        throw new RuntimeException('An event with checked-in attendees cannot be cancelled from this page.');
                    }
                }

                $hasRecurrenceColumns = fetchOne(
                    "SELECT COUNT(*) AS count FROM information_schema.columns
                     WHERE table_schema = current_schema()
                       AND table_name = 'events_007'
                       AND column_name IN ('recurrence_rule', 'recurrence_end')"
                );
                $recurrenceSupported = (int)($hasRecurrenceColumns['count'] ?? 0) === 2;
                $sql = "UPDATE Events_007 SET 
                        venue_id = :venue_id, event_name = :event_name, event_description = :event_description, 
                        event_category = :event_category, cover_image_path = COALESCE(:cover_image_path, cover_image_path),
                        event_date = :event_date, end_date = :end_date, ticket_price = :ticket_price, 
                        max_capacity = :max_capacity, event_status = :event_status"
                        . ($recurrenceSupported ? ", recurrence_rule = :recurrence_rule, recurrence_end = :recurrence_end" : "")
                        . " WHERE event_id = :event_id AND organizer_id = :organizer_id";
                $stmt = $pdo->prepare($sql);
                $params = [
                    ':venue_id' => $venueId,
                    ':event_name' => $eventName,
                    ':event_description' => $eventDescription,
                    ':event_category' => $eventCategory,
                    ':cover_image_path' => $newCoverImagePath,
                    ':event_date' => $eventDate,
                    ':end_date' => $endDate,
                    ':ticket_price' => $ticketPrice,
                    ':max_capacity' => $maxCapacity,
                    ':event_status' => $eventStatus,
                    ':event_id' => $eventId,
                    ':organizer_id' => $organizerId
                ];
                if ($recurrenceSupported) {
                    $params[':recurrence_rule'] = $recurrenceRule;
                    $params[':recurrence_end'] = $recurrenceEndDate;
                }
                $stmt->execute($params);
                $pdo->prepare("UPDATE TicketTypes_007
                    SET price_minor = ROUND(CAST(? AS NUMERIC) * 100)::BIGINT
                    WHERE event_id = ? AND type_name = 'General Admission'")
                    ->execute([(string)$ticketPrice, $eventId]);
                
                if ($eventStatus === 'cancelled' && $oldData['event_status'] !== 'cancelled') {
                    $pdo->prepare("INSERT INTO PaymentRefunds_007 (marketplace_payment_id, requested_by, amount_minor, reason)
                        SELECT p.marketplace_payment_id, b.organizer_id, b.gross_minor, 'Event cancelled by organizer; administrator refund review required'
                        FROM BookingOrders_007 b JOIN MarketplacePayments_007 p ON p.booking_id = b.booking_id
                        WHERE b.event_id = ? AND b.status = 'paid' AND p.status = 'success'
                        ON CONFLICT (marketplace_payment_id) WHERE status IN ('requested','processing','needs_attention') DO NOTHING")
                        ->execute([$eventId]);
                    $pdo->prepare("UPDATE BookingOrders_007 b SET status = 'refund_pending', updated_at = CURRENT_TIMESTAMP
                        WHERE b.event_id = ? AND b.status = 'paid' AND EXISTS (SELECT 1 FROM MarketplacePayments_007 p WHERE p.booking_id = b.booking_id AND p.status = 'success')")
                        ->execute([$eventId]);
                    $pdo->prepare("UPDATE BookingOrders_007 SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE event_id = ? AND status = 'pending'")
                        ->execute([$eventId]);
                    $pdo->prepare("UPDATE MarketplacePayments_007 p SET status = 'cancelled' FROM BookingOrders_007 b WHERE b.booking_id = p.booking_id AND b.event_id = ? AND p.status IN ('initializing','pending')")
                        ->execute([$eventId]);
                    $pdo->prepare("UPDATE Tickets_007 SET ticket_status = 'cancelled' WHERE event_id = :event_id AND ticket_status IN ('booked', 'confirmed')")
                        ->execute([':event_id' => $eventId]);
                    $pdo->prepare("UPDATE Payments_007 SET payment_status = CASE WHEN payment_status = 'completed' THEN 'refund_pending' ELSE 'failed' END WHERE ticket_id IN (SELECT ticket_id FROM Tickets_007 WHERE event_id = :event_id) AND payment_status IN ('pending', 'completed')")
                        ->execute([':event_id' => $eventId]);
                    $pdo->prepare("UPDATE EventWaitlist_007 SET status = 'expired' WHERE event_id = :event_id AND status IN ('waiting', 'invited')")
                        ->execute([':event_id' => $eventId]);
                }

                logAuditAction($organizerId, 'organizer', 'UPDATE', 'Events_007', $eventId, $oldData, [
                    'venue_id' => $venueId, 'event_name' => $eventName, 'event_category' => $eventCategory,
                    'cover_image_updated' => $newCoverImagePath !== null, 'event_date' => $eventDate,
                    'end_date' => $endDate, 'ticket_price' => $ticketPrice,
                    'max_capacity' => $maxCapacity, 'event_status' => $eventStatus
                ]);
                $pdo->commit();
                $notificationType = $eventStatus === 'cancelled' ? 'event_cancelled' : 'event_updated';
                try {
                    $notificationTableExists = fetchOne(
                        "SELECT EXISTS (
                            SELECT 1 FROM information_schema.tables
                            WHERE table_schema = current_schema()
                              AND table_name = 'notificationoutbox_007'
                        ) AS exists"
                    );
                    if (isDatabaseBooleanTrue($notificationTableExists['exists'] ?? false)) {
                        $bookingsToNotify = fetchAll(
                            'SELECT booking_id FROM BookingOrders_007 WHERE event_id = ? AND status IN (\'paid\',\'refund_pending\',\'cancelled\')',
                            [$eventId]
                        );
                        foreach ($bookingsToNotify as $bookingToNotify) {
                            executeQuery(
                                "INSERT INTO NotificationOutbox_007 (event_type, booking_id, idempotency_key)
                                 VALUES (?, ?, ?) ON CONFLICT (idempotency_key) DO NOTHING",
                                [$notificationType, (int)$bookingToNotify['booking_id'], $notificationType . '-' . (int)$bookingToNotify['booking_id']]
                            );
                        }
                    }
                } catch (Throwable $notificationError) {
                    error_log('Organizer event update notification could not be queued: ' . $notificationError->getMessage());
                }
                $newCoverImagePath = null;
                
                // Refresh event data
                $event = fetchOne("SELECT * FROM Events_007 WHERE event_id = :event_id", [':event_id' => $eventId]);
                
                $message = 'Event updated successfully!';
                $messageType = 'success';
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($newCoverImagePath !== null) {
                    $newImageFile = __DIR__ . '/../assets/' . str_replace('/', DIRECTORY_SEPARATOR, $newCoverImagePath);
                    if (is_file($newImageFile)) unlink($newImageFile);
                }
                error_log('Organizer event update failed: ' . $e->getMessage());
                if ($e instanceof PDOException
                    && (in_array($e->getCode(), ['42703', '42P01', '22001'], true)
                        || stripos($e->getMessage(), 'character varying') !== false
                        || stripos($e->getMessage(), 'value too long') !== false)) {
                    $message = 'The image storage update is not ready. Please refresh and try again.';
                } elseif (($e instanceof PDOException && in_array($e->getCode(), ['42703', '42P01'], true))
                    || stripos($e->getMessage(), 'does not exist') !== false
                    || stripos($e->getMessage(), 'relation') !== false) {
                    $message = 'This update could not be saved yet. Please refresh and try again.';
                } elseif ($e instanceof RuntimeException) {
                    $message = friendlyUserMessage($e->getMessage());
                } else {
                    $message = 'We could not update this event. Please review the details and try again.';
                }
                $messageType = 'danger';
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
    <title><?php echo $pageTitle; ?></title>
    <link href="<?php echo getAssetUrl('css/style.css'); ?>" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <nav class="col-md-3 col-lg-2 d-md-block bg-light sidebar collapse show" id="sidebarMenu">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_events.php">
                                <i class="fas fa-calendar me-2"></i>My Events
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="create_event.php">
                                <i class="fas fa-plus-circle me-2"></i>Create Event
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="view_booking.php">
                                <i class="fas fa-ticket-alt me-2"></i>Bookings
                            </a>
                        </li>
                        <li class="nav-item"><a class="nav-link" href="check_in.php"><i class="fas fa-qrcode me-2"></i>Scan Entry</a></li>
                        <li class="nav-item"><a class="nav-link" href="payment_account.php"><i class="fas fa-university me-2"></i>Settlement account</a></li>
                        <li class="nav-item"><a class="nav-link" href="transactions.php"><i class="fas fa-receipt me-2"></i>Transactions</a></li>
                        <li class="nav-item">
                            <a class="nav-link" href="profile.php">
                                <i class="fas fa-user me-2"></i>Profile
                            </a>
                        </li>
                        <li class="nav-item mt-3">
                            <a class="nav-link text-danger" href="../logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-edit me-2"></i>Edit Event</h1>
                </div>
                
                <?php if (!empty($message)): ?>
                    <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Event Details</h5>
                                <span class="badge bg-<?php echo getStatusBadgeClass($event['event_status']); ?>">
                                    <?php echo ucfirst($event['event_status']); ?>
                                </span>
                            </div>
                            <div class="card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <?php echo csrfTokenField(); ?>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Event Name *</label>
                                        <input type="text" class="form-control" name="event_name" required 
                                               value="<?php echo htmlspecialchars($event['event_name']); ?>">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Description</label>
                                        <textarea class="form-control" name="event_description" rows="4"><?php echo htmlspecialchars($event['event_description'] ?? ''); ?></textarea>
                                    </div>

                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label" for="eventCategory">Category *</label>
                                            <select class="form-select" id="eventCategory" name="event_category" required>
                                                <?php foreach (getEventCategories() as $category): ?>
                                                    <option value="<?php echo htmlspecialchars($category); ?>" <?php echo ($event['event_category'] ?? 'Other') === $category ? 'selected' : ''; ?>><?php echo htmlspecialchars($category); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="eventCover"><?php echo empty($event['cover_image_path']) ? 'Event cover photo *' : 'Change cover photo'; ?></label>
                                            <input class="form-control" type="file" id="eventCover" name="cover_image" accept="image/jpeg,image/png,image/webp" data-preview-target="event-cover-preview" <?php echo empty($event['cover_image_path']) ? 'required' : ''; ?>>
                                            <small class="text-muted">Upload a clear JPEG, PNG, or WebP photo at least 480 by 480 pixels, up to 5 MB.</small>
                                            <?php $currentCoverUrl = getEventImageUrl($event['event_id'], $event['cover_image_path'] ?? null, $event['event_category'] ?? null); ?>
                                            <figure class="cover-image-preview" id="event-cover-preview" <?php echo $currentCoverUrl === '' ? 'hidden' : ''; ?>>
                                                <?php if ($currentCoverUrl !== ''): ?>
                                                <img src="<?php echo htmlspecialchars($currentCoverUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Current event cover photo" data-event-image>
                                                <?php endif; ?>
                                                <figcaption>Current cover photo. Selecting a new image will replace this preview.</figcaption>
                                            </figure>
                                        </div>
                                    </div>
                                    
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label" for="venue-name">Venue name *</label>
                                            <input id="venue-name" type="text" class="form-control" name="venue_name" required
                                                   value="<?php echo htmlspecialchars($event['venue_name']); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="venue-address">Venue address *</label>
                                            <input id="venue-address" type="text" class="form-control" name="venue_address" required
                                                   value="<?php echo htmlspecialchars($event['address']); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="venue-city">City / Town *</label>
                                            <input id="venue-city" type="text" class="form-control" name="venue_city" required
                                                   value="<?php echo htmlspecialchars($event['city']); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="venue-capacity">Venue capacity *</label>
                                            <input id="venue-capacity" type="number" class="form-control" name="venue_capacity" required min="1"
                                                   value="<?php echo (int)$event['venue_capacity']; ?>">
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label">Event Status</label>
                                            <select class="form-select" name="event_status">
                                                <option value="draft" <?php echo $event['event_status'] === 'draft' ? 'selected' : ''; ?>>Draft</option>
                                                <?php if ($approvalStatus === 'approved'): ?>
                                                <option value="published" <?php echo $event['event_status'] === 'published' ? 'selected' : ''; ?>>Published</option>
                                                <option value="cancelled" <?php echo $event['event_status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                                <option value="completed" <?php echo $event['event_status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                                <?php endif; ?>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Start Date & Time *</label>
                                            <input type="datetime-local" class="form-control" name="event_date" required 
                                                   min="<?php echo date('Y-m-d\TH:i'); ?>" step="60"
                                                   value="<?php echo date('Y-m-d\TH:i', strtotime($event['event_date'])); ?>">
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label">End Date & Time</label>
                                            <input type="datetime-local" class="form-control" name="end_date" 
                                                   step="60"
                                                   value="<?php echo $event['end_date'] ? date('Y-m-d\TH:i', strtotime($event['end_date'])) : ''; ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="edit-recurrence-rule">Repeat schedule</label>
                                            <select id="edit-recurrence-rule" class="form-select" name="recurrence_rule">
                                                <option value="">Does not repeat</option>
                                                <option value="daily" <?php echo ($event['recurrence_rule'] ?? '') === 'daily' ? 'selected' : ''; ?>>Daily</option>
                                                <option value="weekly" <?php echo ($event['recurrence_rule'] ?? '') === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                                                <option value="monthly" <?php echo ($event['recurrence_rule'] ?? '') === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="edit-recurrence-end">Repeat until</label>
                                            <input id="edit-recurrence-end" type="date" class="form-control" name="recurrence_end"
                                                   value="<?php echo htmlspecialchars($event['recurrence_end'] ?? ''); ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Ticket Price (GHS) *</label>
                                            <input type="number" class="form-control" name="ticket_price" required 
                                                   min="0" step="0.01" value="<?php echo $event['ticket_price']; ?>">
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label">Max Capacity *</label>
                                            <input type="number" class="form-control" name="max_capacity" required 
                                                   min="1" value="<?php echo $event['max_capacity']; ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save me-1"></i>Update Event
                                        </button>
                                        <a href="my_events.php" class="btn btn-outline-secondary">
                                            <i class="fas fa-arrow-left me-1"></i>Back
                                        </a>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-4">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white">
                                <h5 class="mb-0">Event Stats</h5>
                            </div>
                            <div class="card-body">
                                <?php
                                $ticketsSold = fetchOne("SELECT COUNT(*) as count FROM Tickets_007 WHERE event_id = :event_id AND ticket_status NOT IN ('cancelled', 'expired')", [':event_id' => $eventId])['count'] ?? 0;
                                $revenue = fetchOne("
                                    SELECT COALESCE(SUM(amount), 0) as total 
                                    FROM Payments_007 
                                    WHERE ticket_id IN (SELECT ticket_id FROM Tickets_007 WHERE event_id = :event_id)
                                    AND payment_status = 'completed'
                                ", [':event_id' => $eventId])['total'] ?? 0;
                                ?>
                                <div class="mb-2">
                                    <strong>Tickets Sold:</strong>
                                    <span class="float-end"><?php echo $ticketsSold; ?>/<?php echo $event['max_capacity']; ?></span>
                                </div>
                                <div class="mb-2">
                                    <strong>Revenue:</strong>
                                    <span class="float-end fw-bold text-success"><?php echo formatCurrency($revenue); ?></span>
                                </div>
                                <div>
                                    <strong>Created:</strong>
                                    <span class="float-end"><?php echo formatDate($event['created_at']); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
