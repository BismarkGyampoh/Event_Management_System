<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['attendee']);
$attendeeId = (int)getCurrentUserId();
$events = [];
try {
    $events = fetchAll(
        "SELECT e.*, v.venue_name, v.city
         FROM EventFavorites_007 f
         JOIN Events_007 e ON e.event_id = f.event_id
         JOIN Venues_007 v ON v.venue_id = e.venue_id
         JOIN Organizers_007 o ON o.organizer_id = e.organizer_id
         WHERE f.attendee_id = ?
           AND e.event_status = 'published'
           AND e.event_date > CURRENT_TIMESTAMP
           AND o.approval_status = 'approved'
         ORDER BY e.event_date ASC",
        [$attendeeId]
    );
} catch (Throwable $e) {
    $events = [];
}
$pageTitle = 'My Favorites';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link href="<?php echo getAssetUrl('css/style.css'); ?>" rel="stylesheet">
    <link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body>
<?php include __DIR__ . '/../includes/header.php'; ?>
<main class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h2">My favorite events</h1>
        <a class="btn btn-outline-primary" href="browse_events.php">Browse events</a>
    </div>
    <?php if (!$events): ?>
        <div class="empty-state"><h2>No favorites yet</h2><p class="text-muted">Save events while browsing to find them here.</p></div>
    <?php else: ?>
        <div class="row g-4">
            <?php $usedImages = []; foreach ($events as $event): ?>
                <div class="col-md-6 col-xl-4">
                    <a class="card h-100 event-card" href="../event_details.php?event_id=<?php echo (int)$event['event_id']; ?>">
                        <div class="event-card-media">
                            <img class="event-card-image" src="<?php echo htmlspecialchars(getUniqueEventImageUrl($event['event_id'], $event['cover_image_path'] ?? null, $usedImages, $event['event_category'] ?? null)); ?>" alt="">
                        </div>
                        <div class="card-body">
                            <span class="event-category-label"><?php echo htmlspecialchars($event['event_category'] ?? 'Other'); ?></span>
                            <h2 class="card-title"><?php echo htmlspecialchars($event['event_name']); ?></h2>
                            <p class="text-muted small mb-0"><?php echo htmlspecialchars($event['venue_name'] . ' · ' . $event['city']); ?></p>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
