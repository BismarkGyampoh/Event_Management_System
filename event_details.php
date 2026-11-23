<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$eventId = filter_var($_GET['event_id'] ?? null, FILTER_VALIDATE_INT);
if (!$eventId || $eventId < 1) { http_response_code(404); exit('Event not found.'); }
$event = fetchOne("SELECT e.*, o.full_name AS organizer_name, o.company_name, v.venue_name, v.address, v.city, v.amenities
    FROM Events_007 e JOIN Organizers_007 o ON o.organizer_id = e.organizer_id
    JOIN Venues_007 v ON v.venue_id = e.venue_id WHERE e.event_id = ? AND e.event_status = 'published' AND e.event_date > CURRENT_TIMESTAMP AND o.approval_status = 'approved'", [$eventId]);
if (!$event) { http_response_code(404); exit('This event is not available.'); }

$isFavorite = false;
$canReview = false;
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isLoggedIn() && hasRole('attendee')) {
    $attendeeId = (int)getCurrentUserId();
    if (!validateCsrfToken()) {
        $message = 'Invalid form submission.';
        $messageType = 'danger';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'favorite') {
                $exists = fetchOne(
                    'SELECT 1 FROM EventFavorites_007 WHERE attendee_id = ? AND event_id = ?',
                    [$attendeeId, $eventId]
                );
                if ($exists) {
                    executeQuery(
                        'DELETE FROM EventFavorites_007 WHERE attendee_id = ? AND event_id = ?',
                        [$attendeeId, $eventId]
                    );
                    $message = 'Removed from your favorites.';
                } else {
                    executeQuery(
                        'INSERT INTO EventFavorites_007 (attendee_id, event_id) VALUES (?, ?) ON CONFLICT DO NOTHING',
                        [$attendeeId, $eventId]
                    );
                    $message = 'Saved to your favorites.';
                }
                $messageType = 'success';
            } elseif ($action === 'review') {
                $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT);
                $reviewText = sanitize($_POST['review_text'] ?? '');
                $eligible = fetchOne(
                    "SELECT 1 FROM Tickets_007 WHERE event_id = ? AND attendee_id = ? AND ticket_status IN ('checked_in', 'used') LIMIT 1",
                    [$eventId, $attendeeId]
                );
                if (!$eligible || $rating === false || $rating < 1 || $rating > 5) {
                    throw new RuntimeException('Only attendees who attended this event can submit a 1–5 star review.');
                }
                executeQuery(
                    "INSERT INTO EventReviews_007 (event_id, attendee_id, rating, review_text)
                     VALUES (?, ?, ?, ?) ON CONFLICT (event_id, attendee_id)
                     DO UPDATE SET rating = EXCLUDED.rating, review_text = EXCLUDED.review_text, updated_at = CURRENT_TIMESTAMP",
                    [$eventId, $attendeeId, $rating, $reviewText !== '' ? $reviewText : null]
                );
                $message = 'Your review was saved.';
                $messageType = 'success';
            } elseif ($action === 'report') {
                $reason = (string)($_POST['reason'] ?? '');
                $details = sanitize($_POST['details'] ?? '');
                $allowedReasons = ['misleading', 'fraud', 'unsafe', 'copyright', 'inappropriate', 'other'];
                if (!in_array($reason, $allowedReasons, true)) {
                    throw new RuntimeException('Choose a valid report reason.');
                }
                executeQuery(
                    'INSERT INTO EventReports_007 (event_id, attendee_id, reason, details) VALUES (?, ?, ?, ?)',
                    [$eventId, $attendeeId, $reason, $details !== '' ? $details : null]
                );
                $message = 'Thank you. This event was sent for administrator review.';
                $messageType = 'success';
            }
        } catch (Throwable $e) {
            $message = $e instanceof RuntimeException ? friendlyUserMessage($e->getMessage()) : 'We could not save your action.';
            $messageType = 'danger';
        }
    }
}

$event['available_tickets'] = 0;
try {
    $available = fetchOne("SELECT GREATEST(0, ? -
        (SELECT COUNT(*) FROM Tickets_007 t WHERE t.event_id = ? AND t.ticket_status NOT IN ('cancelled','expired')) -
        COALESCE((SELECT SUM(bi.quantity) FROM BookingItems_007 bi JOIN BookingOrders_007 b ON b.booking_id = bi.booking_id
            WHERE b.event_id = ? AND b.status = 'pending' AND b.expires_at > CURRENT_TIMESTAMP), 0)) AS available",
        [$event['max_capacity'], $eventId, $eventId]);
    $event['available_tickets'] = (int)($available['available'] ?? 0);
} catch (Throwable $e) {
    $event['available_tickets'] = getAvailableTickets($eventId);
}

$ticketTypes = [];
try {
    $ticketTypes = fetchAll("SELECT t.ticket_type_id, t.type_name, t.description, t.price_minor, t.quantity,
        GREATEST(0, t.quantity
          - (SELECT COUNT(*) FROM Tickets_007 x WHERE x.ticket_type_id = t.ticket_type_id AND x.ticket_status NOT IN ('cancelled','expired'))
          - COALESCE((SELECT SUM(bi.quantity) FROM BookingItems_007 bi JOIN BookingOrders_007 b ON b.booking_id = bi.booking_id
              WHERE bi.ticket_type_id = t.ticket_type_id AND b.status = 'pending' AND b.expires_at > CURRENT_TIMESTAMP), 0)) AS available
        FROM TicketTypes_007 t WHERE t.event_id = ? AND t.is_active = TRUE
          AND (t.sales_start IS NULL OR t.sales_start <= CURRENT_TIMESTAMP)
          AND (t.sales_end IS NULL OR t.sales_end > CURRENT_TIMESTAMP)
        ORDER BY t.price_minor, t.ticket_type_id", [$eventId]);
} catch (Throwable $e) {
    // The legacy event price remains available to show if the ticket-category migration is pending.
}
$relatedEvents = [];
try {
    $relatedEvents = fetchAll("
        SELECT e.*, o.full_name AS organizer_name, v.venue_name, v.city,
               GREATEST(0, e.max_capacity - (
                   SELECT COUNT(*) FROM Tickets_007 available
                   WHERE available.event_id = e.event_id
                     AND available.ticket_status NOT IN ('cancelled', 'expired')
               )) AS available_tickets
        FROM Events_007 e
        JOIN Organizers_007 o ON o.organizer_id = e.organizer_id
        JOIN Venues_007 v ON v.venue_id = e.venue_id
        WHERE e.event_id <> ?
          AND e.event_status = 'published'
          AND e.event_date > CURRENT_TIMESTAMP
          AND o.approval_status = 'approved'
        ORDER BY CASE WHEN e.event_category = ? THEN 0 ELSE 1 END, e.event_date ASC
        LIMIT 3
    ", [$eventId, $event['event_category'] ?? 'Other']);
} catch (Throwable $e) {
    $relatedEvents = [];
}
$reviewSummary = ['review_count' => 0, 'average_rating' => 0];
$reviews = [];
try {
    $reviewSummary = fetchOne(
        'SELECT COUNT(*) AS review_count, COALESCE(AVG(rating), 0) AS average_rating
         FROM EventReviews_007 WHERE event_id = ?',
        [$eventId]
    );
    $reviews = fetchAll(
        'SELECT r.rating, r.review_text, r.created_at, r.updated_at, a.full_name
         FROM EventReviews_007 r JOIN Attendees_007 a ON a.attendee_id = r.attendee_id
         WHERE r.event_id = ? ORDER BY r.updated_at DESC LIMIT 10',
        [$eventId]
    );
    if (isLoggedIn() && hasRole('attendee')) {
        $attendeeId = (int)getCurrentUserId();
        $isFavorite = (bool)fetchOne(
            'SELECT 1 AS saved FROM EventFavorites_007 WHERE attendee_id = ? AND event_id = ?',
            [$attendeeId, $eventId]
        );
        $canReview = (bool)fetchOne(
            "SELECT 1 AS eligible FROM Tickets_007
             WHERE event_id = ? AND attendee_id = ? AND ticket_status IN ('checked_in', 'used') LIMIT 1",
            [$eventId, $attendeeId]
        );
    }
} catch (Throwable $e) {
    // Engagement tables may not be migrated yet; core event details remain available.
}
$pageTitle = $event['event_name'] . ' | EventMS';
header('Cache-Control: public, max-age=30, stale-while-revalidate=120');
$eventImage = getEventImageUrl($event['event_id'], $event['cover_image_path'] ?? null, $event['event_category'] ?? null);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?php echo htmlspecialchars(truncateText($event['event_description'] ?? '', 155)); ?>">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link href="<?php echo getAssetUrl('css/main.css'); ?>" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main id="main-content" class="event-details-page">
    <div class="container py-4 py-lg-5">
        <a class="event-back-link" href="browse_events.php"><i class="fas fa-arrow-left me-2" aria-hidden="true"></i>Back to explore</a>
        <?php if ($message): ?><div class="alert alert-<?php echo $messageType; ?> mt-3"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
        <div class="event-detail-hero mt-3" data-loading-region="cards">
            <img src="<?php echo htmlspecialchars($eventImage); ?>" alt="Photography for <?php echo htmlspecialchars($event['event_category'] ?? 'this event'); ?>" width="1200" height="800" fetchpriority="high">
            <div class="event-detail-image-overlay"></div>
            <span class="event-detail-category"><?php echo htmlspecialchars($event['event_category'] ?? 'Event'); ?></span>
            <div class="event-detail-hero-copy"><p class="event-detail-kicker">An experience to look forward to</p><h1><?php echo htmlspecialchars($event['event_name']); ?></h1><div class="event-detail-meta"><span><i class="far fa-calendar me-2" aria-hidden="true"></i><?php echo htmlspecialchars(date('D, M j', strtotime($event['event_date']))); ?></span><span><i class="fas fa-location-dot me-2" aria-hidden="true"></i><?php echo htmlspecialchars($event['city']); ?></span><span><i class="far fa-user me-2" aria-hidden="true"></i><?php echo htmlspecialchars($event['organizer_name']); ?></span></div></div>
        </div>
        <div class="row g-4 g-xl-5 mt-1">
            <div class="col-lg-8">
                <section class="event-detail-section"><p class="section-eyebrow">The details</p><h2>About this event</h2><div class="event-description"><?php echo nl2br(htmlspecialchars($event['event_description'] ?: 'More information about this event will be shared by the organizer.')); ?></div></section>
                <section class="event-facts-grid" aria-label="Event information">
                    <div class="event-fact"><span class="event-fact-icon"><i class="far fa-calendar" aria-hidden="true"></i></span><div><small>Date and time</small><strong><?php echo htmlspecialchars(date('D, M j, Y', strtotime($event['event_date']))); ?></strong><span><?php echo htmlspecialchars(date('g:i A', strtotime($event['event_date']))); ?><?php if (!empty($event['end_date'])): ?> - <?php echo htmlspecialchars(date('g:i A', strtotime($event['end_date']))); ?><?php endif; ?></span></div></div>
                    <div class="event-fact"><span class="event-fact-icon"><i class="fas fa-location-dot" aria-hidden="true"></i></span><div><small>Location</small><strong><?php echo htmlspecialchars($event['venue_name']); ?></strong><span><?php echo htmlspecialchars(trim($event['address'] . ', ' . $event['city'], ', ')); ?></span></div></div>
                    <div class="event-fact"><span class="event-fact-icon"><i class="fas fa-ticket" aria-hidden="true"></i></span><div><small>Availability</small><strong><?php echo (int)$event['available_tickets']; ?> spots left</strong><span>Limited by venue capacity</span></div></div>
                    <div class="event-fact"><span class="event-fact-icon"><i class="fas fa-user-group" aria-hidden="true"></i></span><div><small>Hosted by</small><strong><?php echo htmlspecialchars($event['organizer_name']); ?></strong><span><?php echo htmlspecialchars($event['company_name'] ?: 'Event organizer'); ?></span></div></div>
                </section>
                <?php if (!empty($event['amenities'])): ?><section class="event-detail-section mt-5"><p class="section-eyebrow">At the venue</p><h2>Good to know</h2><p><?php echo nl2br(htmlspecialchars($event['amenities'])); ?></p></section><?php endif; ?>
            </div>
            <aside class="col-lg-4" aria-label="Tickets and booking">
                <div class="ticket-selection-card">
                    <p class="section-eyebrow">Your place awaits</p><h2>Tickets</h2>
                    <?php if ($ticketTypes): ?>
                        <div class="ticket-options"><?php foreach ($ticketTypes as $ticketType): ?><div class="ticket-option"><div><strong><?php echo htmlspecialchars($ticketType['type_name']); ?></strong><?php if (!empty($ticketType['description'])): ?><small><?php echo htmlspecialchars($ticketType['description']); ?></small><?php endif; ?><small><?php echo (int)$ticketType['available']; ?> available</small></div><strong class="ticket-option-price"><?php echo (int)$ticketType['price_minor'] === 0 ? 'Free' : 'GHS ' . number_format(((int)$ticketType['price_minor']) / 100, 2); ?></strong></div><?php endforeach; ?></div>
                    <?php else: ?>
                        <div class="ticket-option"><div><strong>General admission</strong><small><?php echo (int)$event['available_tickets']; ?> available</small></div><strong class="ticket-option-price"><?php echo ((float)$event['ticket_price']) <= 0 ? 'Free' : htmlspecialchars(formatCurrency($event['ticket_price'])); ?></strong></div>
                    <?php endif; ?>
                    <?php if ((int)$event['available_tickets'] > 0): ?>
                        <?php if (isLoggedIn() && hasRole('attendee')): ?><a class="btn btn-primary btn-lg w-100 mt-4" href="attendee/book_ticket.php?event_id=<?php echo (int)$event['event_id']; ?>">Choose tickets <i class="fas fa-arrow-right ms-2" aria-hidden="true"></i></a>
                        <?php else: ?><a class="btn btn-primary btn-lg w-100 mt-4" href="login.php">Sign in to book <i class="fas fa-arrow-right ms-2" aria-hidden="true"></i></a><p class="small text-muted text-center mt-2 mb-0">Sign in as an attendee to reserve your tickets.</p><?php endif; ?>
                    <?php else: ?><button class="btn btn-secondary w-100 mt-4" disabled>Sold out</button><?php endif; ?>
                    <div class="secure-booking-note"><i class="fas fa-shield-halved" aria-hidden="true"></i><span>Clear booking details before you confirm. Payment methods appear at checkout when enabled.</span></div>
                </div>
            </aside>
        </div>
        <section class="event-detail-section mt-5" aria-labelledby="event-feedback-heading">
            <p class="section-eyebrow">Community feedback</p>
            <h2 id="event-feedback-heading">Reviews and ratings</h2>
            <p class="text-muted">
                <?php echo number_format((float)$reviewSummary['average_rating'], 1); ?> / 5
                (<?php echo (int)$reviewSummary['review_count']; ?> review<?php echo (int)$reviewSummary['review_count'] === 1 ? '' : 's'; ?>)
            </p>
            <?php if (isLoggedIn() && hasRole('attendee')): ?>
                <div class="d-flex flex-wrap gap-2 mb-4">
                    <form method="post">
                        <?php echo csrfTokenField(); ?>
                        <input type="hidden" name="action" value="favorite">
                        <button class="btn btn-outline-primary" type="submit">
                            <?php echo $isFavorite ? 'Remove from favorites' : 'Save to favorites'; ?>
                        </button>
                    </form>
                    <form method="post" class="d-flex gap-2">
                        <?php echo csrfTokenField(); ?>
                        <input type="hidden" name="action" value="report">
                        <label class="visually-hidden" for="report-reason">Report reason</label>
                        <select id="report-reason" class="form-select" name="reason" required>
                            <option value="">Report event</option>
                            <option value="misleading">Misleading</option>
                            <option value="fraud">Possible fraud</option>
                            <option value="unsafe">Safety concern</option>
                            <option value="copyright">Copyright</option>
                            <option value="inappropriate">Inappropriate</option>
                            <option value="other">Other</option>
                        </select>
                        <button class="btn btn-outline-danger" type="submit">Submit</button>
                    </form>
                </div>
                <?php if ($canReview): ?>
                    <form method="post" class="card card-body mb-4">
                        <?php echo csrfTokenField(); ?>
                        <input type="hidden" name="action" value="review">
                        <label class="form-label" for="review-rating">Your rating</label>
                        <select id="review-rating" class="form-select mb-3" name="rating" required>
                            <option value="">Choose 1–5 stars</option>
                            <?php for ($rating = 5; $rating >= 1; $rating--): ?>
                                <option value="<?php echo $rating; ?>"><?php echo $rating; ?> star<?php echo $rating === 1 ? '' : 's'; ?></option>
                            <?php endfor; ?>
                        </select>
                        <label class="form-label" for="review-text">Review</label>
                        <textarea id="review-text" class="form-control mb-3" name="review_text" maxlength="1000" rows="3" placeholder="Share your experience"></textarea>
                        <button class="btn btn-primary" type="submit">Post review</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($reviews): ?>
                <div class="d-grid gap-3">
                    <?php foreach ($reviews as $review): ?>
                        <article class="card card-body">
                            <strong><?php echo htmlspecialchars($review['full_name']); ?></strong>
                            <span class="text-warning"><?php echo str_repeat('★', (int)$review['rating']); ?><span class="text-muted"><?php echo str_repeat('☆', 5 - (int)$review['rating']); ?></span></span>
                            <?php if (!empty($review['review_text'])): ?><p class="mb-0 mt-2"><?php echo nl2br(htmlspecialchars($review['review_text'])); ?></p><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted mb-0">No reviews yet.</p>
            <?php endif; ?>
        </section>
        <?php if ($relatedEvents): ?>
        <section class="related-events-section" aria-labelledby="related-events-heading">
            <div class="home-section-heading">
                <div>
                    <p class="section-eyebrow">Keep exploring</p>
                    <h2 id="related-events-heading">More to look forward to</h2>
                </div>
                <a class="btn btn-outline-primary" href="<?php echo getBaseUrl(); ?>browse_events.php">Browse all events</a>
            </div>
            <div class="row g-4">
                <?php $usedRelatedImages = []; foreach ($relatedEvents as $relatedEvent): $relatedImage = getUniqueEventImageUrl($relatedEvent['event_id'], $relatedEvent['cover_image_path'] ?? null, $usedRelatedImages, $relatedEvent['event_category'] ?? null); ?>
                    <div class="col-xl-4 col-md-6">
                        <a class="card h-100 event-card" href="<?php echo getBaseUrl(); ?>event_details.php?event_id=<?php echo (int)$relatedEvent['event_id']; ?>" aria-label="View event: <?php echo htmlspecialchars($relatedEvent['event_name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="event-card-media">
                                <img class="event-card-image" src="<?php echo htmlspecialchars($relatedImage, ENT_QUOTES, 'UTF-8'); ?>" alt="Photography for <?php echo htmlspecialchars($relatedEvent['event_category'] ?? 'an upcoming event'); ?>" width="640" height="480" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                <time class="event-date-chip" datetime="<?php echo htmlspecialchars(date('Y-m-d', strtotime($relatedEvent['event_date']))); ?>">
                                    <span><?php echo htmlspecialchars(date('M', strtotime($relatedEvent['event_date']))); ?></span>
                                    <strong><?php echo htmlspecialchars(date('d', strtotime($relatedEvent['event_date']))); ?></strong>
                                </time>
                            </div>
                            <div class="card-body">
                                <span class="event-category-label"><?php echo htmlspecialchars($relatedEvent['event_category'] ?? 'Other'); ?></span>
                                <h3 class="card-title"><?php echo htmlspecialchars($relatedEvent['event_name']); ?></h3>
                                <p class="text-muted small"><?php echo htmlspecialchars($relatedEvent['venue_name']); ?> · <?php echo htmlspecialchars($relatedEvent['city']); ?></p>
                                <span class="fw-bold text-primary"><?php echo (float)$relatedEvent['ticket_price'] <= 0 ? 'Free' : 'From ' . htmlspecialchars(formatCurrency($relatedEvent['ticket_price'])); ?></span>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    </div>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body></html>
