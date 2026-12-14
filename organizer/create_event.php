<?php
/**
 * Create Event - Organizer Page
 * Event Management System 007
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$approvalStatus = requireOrganizerApproval(true);

$pageTitle = 'Create Event - Organizer Dashboard';
$organizerId = getCurrentUserId();

$message = '';
$messageType = '';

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

        $ghanaNow = (new DateTimeImmutable('now', new DateTimeZone('Africa/Accra')))->format('Y-m-d H:i:s');
        $publishedStartAllowed = isPublishedEventStartTimeAllowed($eventStatus, $eventDate, $ghanaNow);
        if ($eventName === '') {
            $message = 'Enter an event name.';
            $messageType = 'danger';
        } elseif (!$coverProvided) {
            $message = 'Upload an actual cover photo for this event.';
            $messageType = 'danger';
        } elseif (!in_array($eventCategory, getEventCategories(), true)) {
            $message = 'Choose a valid event category.';
            $messageType = 'danger';
        } elseif (!$venue) {
            $message = 'Choose a valid venue.';
            $messageType = 'danger';
        } elseif ($eventDate === null) {
            $message = 'Enter a valid start date and time.';
            $messageType = 'danger';
        } elseif (!$publishedStartAllowed) {
            $message = 'For a published event, the start date and time must be in the future.';
            $messageType = 'danger';
        } elseif ($endDateRaw !== '' && $endDate === null) {
            $message = 'Enter a valid end date and time, or leave it blank.';
            $messageType = 'danger';
        } elseif ($endDate !== null && $endDate <= $eventDate) {
            $message = 'The end date and time must be after the start date and time.';
            $messageType = 'danger';
        } elseif ($recurrenceRule !== null && ($recurrenceEndDate === null || $recurrenceEndDate < substr($eventDate, 0, 10))) {
            $message = 'Recurring events require a recurrence end date on or after the start date.';
            $messageType = 'danger';
        } elseif (!preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/', $ticketPriceRaw)
            || $ticketPrice === false || $ticketPrice < 0) {
            $message = 'Enter a nonnegative ticket price with no more than two decimal places.';
            $messageType = 'danger';
        } elseif ($maxCapacity === false || $maxCapacity < 1) {
            $message = 'Enter an event capacity of at least 1.';
            $messageType = 'danger';
        } elseif ($maxCapacity > (int)$venue['capacity']) {
            $message = 'Event capacity cannot exceed the selected venue limit of ' . (int)$venue['capacity'] . '.';
            $messageType = 'danger';
        } elseif (!in_array($eventStatus, ['draft', 'published'], true)) {
            $message = 'Choose a valid publication status.';
            $messageType = 'danger';
        } else {
            $pdo = getDbConnection();
            $coverImagePath = null;
            try {
                $pdo->beginTransaction();
                ensureEventCoverStorageColumn($pdo);
                $lockedApproval = $pdo->prepare('SELECT approval_status FROM Organizers_007 WHERE organizer_id = ? FOR UPDATE');
                $lockedApproval->execute([$organizerId]);
                $writeApprovalStatus = $lockedApproval->fetchColumn();
                if (!in_array($writeApprovalStatus, ['pending', 'approved'], true)) {
                    throw new RuntimeException('This organizer account is not active.');
                }
                if ($writeApprovalStatus === 'pending') $eventStatus = 'draft';
                $coverImagePath = saveEventCoverUpload($_FILES['cover_image'] ?? null);
                $insertVenue = $pdo->prepare(
                    'INSERT INTO Venues_007 (venue_name, address, city, capacity)
                     VALUES (?, ?, ?, ?) RETURNING venue_id'
                );
                $insertVenue->execute([$venueName, $venueAddress, $venueCity, $venueCapacity]);
                $venueId = (int)$insertVenue->fetchColumn();
                $hasRecurrenceColumns = fetchOne(
                    "SELECT COUNT(*) AS count FROM information_schema.columns
                     WHERE table_schema = current_schema()
                       AND table_name = 'events_007'
                       AND column_name IN ('recurrence_rule', 'recurrence_end')"
                );
                $recurrenceSupported = (int)($hasRecurrenceColumns['count'] ?? 0) === 2;
                $sql = "INSERT INTO Events_007 
                        (organizer_id, venue_id, event_name, event_description, event_category, cover_image_path, event_date, end_date, ticket_price, max_capacity, event_status"
                        . ($recurrenceSupported ? ", recurrence_rule, recurrence_end" : "")
                        . ") VALUES (:organizer_id, :venue_id, :event_name, :event_description, :event_category, :cover_image_path, :event_date, :end_date, :ticket_price, :max_capacity, :event_status"
                        . ($recurrenceSupported ? ", :recurrence_rule, :recurrence_end" : "")
                        . ") RETURNING event_id";
                $stmt = getDbConnection()->prepare($sql);
                $params = [
                    ':organizer_id' => $organizerId,
                    ':venue_id' => $venueId,
                    ':event_name' => $eventName,
                    ':event_description' => $eventDescription,
                    ':event_category' => $eventCategory,
                    ':cover_image_path' => $coverImagePath,
                    ':event_date' => $eventDate,
                    ':end_date' => $endDate,
                    ':ticket_price' => $ticketPrice,
                    ':max_capacity' => $maxCapacity,
                    ':event_status' => $eventStatus
                ];
                if ($recurrenceSupported) {
                    $params[':recurrence_rule'] = $recurrenceRule;
                    $params[':recurrence_end'] = $recurrenceEndDate;
                }
                $stmt->execute($params);
                
                $newEventId = $stmt->fetchColumn();
                $ticketType = $pdo->prepare("INSERT INTO TicketTypes_007 (event_id, type_name, price_minor, quantity) VALUES (?, 'General Admission', ROUND(CAST(? AS NUMERIC) * 100)::BIGINT, ?)");
                $ticketType->execute([$newEventId, (string)($_POST['ticket_price'] ?? ''), $maxCapacity]);
                logAuditAction($organizerId, 'organizer', 'INSERT', 'Events_007', $newEventId, [], [
                    'event_name' => $eventName, 'event_category' => $eventCategory,
                    'venue_id' => $venueId, 'event_date' => $eventDate,
                    'end_date' => $endDate, 'ticket_price' => $ticketPrice,
                    'max_capacity' => $maxCapacity, 'event_status' => $eventStatus
                ]);
                $pdo->commit();
                
                $message = 'Event created successfully!';
                $messageType = 'success';
                
                header('Location: ' . getBaseUrl() . 'organizer/my_events.php', true, 303);
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Organizer event creation failed: ' . $e->getMessage());
                $message = friendlyUserMessage($e instanceof RuntimeException ? $e->getMessage() : 'We could not create this event. Please try again.');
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
    <meta name="description" content="Create and publish an event for attendees to discover on EventMS.">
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
                    <h1 class="h2"><i class="fas fa-plus-circle me-2"></i>Create New Event</h1>
                </div>
                
                <?php if (!empty($message)): ?>
                    <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <div class="row host-event-layout">
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white">
                                <h5 class="mb-0">Event Details</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <?php echo csrfTokenField(); ?>

                                    <div class="form-section-heading"><span>01</span><div><strong>Event basics</strong><small>Give people a clear first impression.</small></div></div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label" for="event-name">Event name *</label>
                                        <input id="event-name" type="text" class="form-control" name="event_name" required 
                                               placeholder="Enter event name" value="<?php echo htmlspecialchars($_POST['event_name'] ?? ''); ?>">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label" for="event-description">Description</label>
                                        <textarea id="event-description" class="form-control" name="event_description" rows="4" 
                                                  placeholder="Describe your event"><?php echo htmlspecialchars($_POST['event_description'] ?? ''); ?></textarea>
                                    </div>

                                    <div class="form-section-heading"><span>02</span><div><strong>Look and category</strong><small>Help the right audience find your event.</small></div></div>
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label" for="eventCategory">Category *</label>
                                            <select class="form-select" id="eventCategory" name="event_category" required>
                                                <?php foreach (getEventCategories() as $category): ?>
                                                    <option value="<?php echo htmlspecialchars($category); ?>" <?php echo (($_POST['event_category'] ?? 'Other') === $category) ? 'selected' : ''; ?>><?php echo htmlspecialchars($category); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="eventCover">Event cover photo *</label>
                                            <input class="form-control" type="file" id="eventCover" name="cover_image" accept="image/jpeg,image/png,image/webp" data-preview-target="event-cover-preview" required>
                                            <small class="text-muted">Upload a clear JPEG, PNG, or WebP photo at least 480 by 480 pixels, up to 5 MB.</small>
                                            <figure class="cover-image-preview" id="event-cover-preview" hidden>
                                                <img alt="Preview of the selected event cover">
                                                <figcaption>Cover photo preview</figcaption>
                                            </figure>
                                        </div>
                                    </div>
                                    
                                    <div class="form-section-heading"><span>03</span><div><strong>When and where</strong><small>Set the venue and event schedule.</small></div></div>
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label" for="venue-name">Venue name *</label>
                                            <input id="venue-name" type="text" class="form-control" name="venue_name" required
                                                   placeholder="Enter the venue name"
                                                   value="<?php echo htmlspecialchars($_POST['venue_name'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="venue-address">Venue address *</label>
                                            <input id="venue-address" type="text" class="form-control" name="venue_address" required
                                                   placeholder="Street or landmark"
                                                   value="<?php echo htmlspecialchars($_POST['venue_address'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="venue-city">City / Town *</label>
                                            <input id="venue-city" type="text" class="form-control" name="venue_city" required
                                                   placeholder="e.g. Accra"
                                                   value="<?php echo htmlspecialchars($_POST['venue_city'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="venue-capacity">Venue capacity *</label>
                                            <input id="venue-capacity" type="number" class="form-control" name="venue_capacity" required
                                                   min="1" placeholder="500"
                                                   value="<?php echo htmlspecialchars($_POST['venue_capacity'] ?? ''); ?>">
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label" for="event-status">Publication status</label>
                                            <select id="event-status" class="form-select" name="event_status">
                                                <option value="draft" <?php echo (($_POST['event_status'] ?? 'draft') === 'draft') ? 'selected' : ''; ?>>Draft</option>
                                                <?php if ($approvalStatus === 'approved'): ?><option value="published" <?php echo (($_POST['event_status'] ?? '') === 'published') ? 'selected' : ''; ?>>Published</option><?php endif; ?>
                                            </select>
                                            <small class="text-muted"><?php echo $approvalStatus === 'pending' ? 'Your application must be approved before events can be published.' : 'Published events are visible to attendees'; ?></small>
                                        </div>
                                    </div>
                                    
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label" for="event-start">Start date and time *</label>
                                            <input id="event-start" type="datetime-local" class="form-control" name="event_date" required 
                                                   min="<?php echo date('Y-m-d\TH:i'); ?>" step="60"
                                                   value="<?php echo htmlspecialchars($_POST['event_date'] ?? ''); ?>">
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label" for="event-end">End date and time</label>
                                            <input id="event-end" type="datetime-local" class="form-control" name="end_date" 
                                                   step="60"
                                                   value="<?php echo htmlspecialchars($_POST['end_date'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="recurrence-rule">Repeat schedule</label>
                                            <select id="recurrence-rule" class="form-select" name="recurrence_rule">
                                                <option value="">Does not repeat</option>
                                                <option value="daily" <?php echo (($_POST['recurrence_rule'] ?? '') === 'daily') ? 'selected' : ''; ?>>Daily</option>
                                                <option value="weekly" <?php echo (($_POST['recurrence_rule'] ?? '') === 'weekly') ? 'selected' : ''; ?>>Weekly</option>
                                                <option value="monthly" <?php echo (($_POST['recurrence_rule'] ?? '') === 'monthly') ? 'selected' : ''; ?>>Monthly</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="recurrence-end">Repeat until</label>
                                            <input id="recurrence-end" type="date" class="form-control" name="recurrence_end"
                                                   value="<?php echo htmlspecialchars($_POST['recurrence_end'] ?? ''); ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="form-section-heading"><span>04</span><div><strong>Tickets and capacity</strong><small>You can add more ticket categories after creating the event.</small></div></div>
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label" for="ticket-price">Starting ticket price (GHS) *</label>
                                            <input id="ticket-price" type="number" class="form-control" name="ticket_price" required 
                                                   min="0" step="0.01" placeholder="0.00" 
                                                   value="<?php echo htmlspecialchars($_POST['ticket_price'] ?? ''); ?>">
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label" for="max-capacity">Event capacity *</label>
                                            <input id="max-capacity" type="number" class="form-control" name="max_capacity" required 
                                                   min="1" placeholder="100" 
                                                   value="<?php echo htmlspecialchars($_POST['max_capacity'] ?? ''); ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save me-1"></i>Create Event
                                        </button>
                                        <a href="my_events.php" class="btn btn-outline-secondary">
                                            <i class="fas fa-times me-1"></i>Cancel
                                        </a>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <aside class="col-lg-4" aria-label="Live event preview">
                        <div class="host-event-preview" data-host-event-preview>
                            <p class="section-eyebrow">Live preview</p>
                            <h2>How your event will look</h2>
                            <article class="host-event-preview__card">
                                <div class="host-event-preview__art">
                                    <span class="host-event-preview__fallback" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none"><path d="M9 18V5l12-2v13M9 18a3 3 0 1 1-3-3 3 3 0 0 1 3 3Zm12-2a3 3 0 1 1-3-3 3 3 0 0 1 3 3Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    </span>
                                    <img id="host-preview-image" alt="Selected event cover preview" hidden>
                                    <span class="host-event-preview__category"><?php echo htmlspecialchars($_POST['event_category'] ?? 'Your category', ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                                <div class="host-event-preview__body">
                                    <p class="host-event-preview__date" id="host-preview-date">Date and time</p>
                                    <h3 id="host-preview-title">Your event name</h3>
                                    <p class="host-event-preview__city">
                                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z" stroke="currentColor" stroke-width="1.7"/></svg>
                                        <span id="host-preview-city">City or town</span>
                                    </p>
                                    <div class="host-event-preview__footer"><span id="host-preview-price">Set your ticket price</span><span>Hosted by you</span></div>
                                </div>
                            </article>
                            <p class="host-event-preview__hint">Your event card updates as you fill in the details.</p>
                            <div class="host-event-preview__tips">
                                <strong>Make it easy to say yes</strong>
                                <span>Use a clear title, vivid cover, and a complete location.</span>
                            </div>
                        </div>
                    </aside>
                </div>
            </main>
        </div>
    </div>
    
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
