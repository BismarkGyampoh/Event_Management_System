<?php
/**
 * My Events - Organizer Page
 * Event Management System 007
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

requireOrganizerApproval(true);

$pageTitle = 'My Events - Organizer Dashboard';
$organizerId = getCurrentUserId();

try {
    $events = fetchAll("
        SELECT e.*, v.venue_name, v.city, v.address,
               (SELECT COUNT(*) FROM Tickets_007 WHERE event_id = e.event_id AND ticket_status NOT IN ('cancelled', 'expired')) as tickets_sold,
               (SELECT COALESCE(SUM(amount), 0) FROM Payments_007 
                WHERE ticket_id IN (SELECT ticket_id FROM Tickets_007 WHERE event_id = e.event_id) 
                AND payment_status = 'completed') as revenue
        FROM Events_007 e
        INNER JOIN Venues_007 v ON e.venue_id = v.venue_id
        WHERE e.organizer_id = :organizer_id
        ORDER BY e.event_date DESC
    ", [':organizer_id' => $organizerId]);
} catch (Exception $e) {
    $events = [];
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
                            <a class="nav-link active" href="my_events.php">
                                <i class="fas fa-calendar me-2"></i>My Events
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="create_event.php">
                                <i class="fas fa-plus-circle me-2"></i>Create Event
                            </a>
                        </li>
                        <li class="nav-item"><a class="nav-link" href="check_in.php"><i class="fas fa-qrcode me-2"></i>Scan Entry</a></li>
                        <li class="nav-item">
                            <a class="nav-link" href="view_booking.php">
                                <i class="fas fa-ticket-alt me-2"></i>Bookings
                            </a>
                        </li>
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
                    <h1 class="h2"><i class="fas fa-calendar me-2"></i>My Events</h1>
                    <a href="create_event.php" class="btn btn-primary">
                        <i class="fas fa-plus me-1"></i>Create Event
                    </a>
                </div>
                
                <?php displayFlashMessages(); ?>
                
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">All Events (<?php echo count($events); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($events)): ?>
                            <div class="empty-state">
                                <span class="empty-state-mark"><i class="far fa-calendar-plus"></i></span>
                                <h3>No events yet</h3>
                                <p class="text-muted">Create your first event to get started.</p>
                                <a href="create_event.php" class="btn btn-primary btn-lg">
                                    <i class="fas fa-plus me-2"></i>Create Event
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th>Event Name</th>
                                            <th>Date & Time</th>
                                            <th>Venue</th>
                                            <th>Ticket Price</th>
                                            <th>Status</th>
                                            <th>Tickets</th>
                                            <th>Revenue</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $usedEventImages = []; ?>
                                        <?php foreach ($events as $event): ?>
                                            <tr>
                                                <td>
                                                    <div class="managed-event-cell">
                                                        <img class="event-thumb" src="<?php echo htmlspecialchars(getUniqueEventImageUrl($event['event_id'], $event['cover_image_path'] ?? null, $usedEventImages, $event['event_category'] ?? null), ENT_QUOTES, 'UTF-8'); ?>" alt="" width="88" height="64" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                                        <div><strong><?php echo htmlspecialchars($event['event_name']); ?></strong>
                                                            <br><small class="text-muted"><?php echo truncateText($event['event_description'] ?? '', 50); ?></small></div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?php echo formatDate($event['event_date']); ?>
                                                </td>
                                                <td>
                                                    <?php echo htmlspecialchars($event['venue_name']); ?>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($event['city']); ?></small>
                                                </td>
                                                <td><?php echo formatCurrency($event['ticket_price']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo getStatusBadgeClass($event['event_status']); ?>">
                                                        <?php echo ucfirst($event['event_status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info">
                                                        <?php echo $event['tickets_sold']; ?>/<?php echo $event['max_capacity']; ?>
                                                    </span>
                                                    <progress class="progress progress--small mt-1" max="100" value="<?php echo min(100, ($event['tickets_sold'] / $event['max_capacity']) * 100); ?>" aria-label="Tickets sold"></progress>
                                                </td>
                                                <td class="fw-bold text-success"><?php echo formatCurrency($event['revenue']); ?></td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="edit_event.php?id=<?php echo $event['event_id']; ?>" 
                                                           class="btn btn-outline-primary" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="view_booking.php?event_id=<?php echo $event['event_id']; ?>" 
                                                           class="btn btn-outline-info" title="View Bookings">
                                                            <i class="fas fa-ticket-alt"></i>
                                                        </a>
                                                        <a href="ticket_types.php?event_id=<?php echo (int)$event['event_id']; ?>" class="btn btn-outline-success" title="Ticket types"><i class="fas fa-tags"></i></a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
