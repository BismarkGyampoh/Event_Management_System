<?php
/**
 * Organizer Dashboard
 * Event Management System 007
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$approvalStatus = requireOrganizerApproval(true);

$pageTitle = 'Organizer Dashboard - Event Management System';
$organizerId = getCurrentUserId();

try {
    $marketStats = fetchOne("SELECT COUNT(*) FILTER (WHERE b.status = 'paid') AS paid_orders,
        COALESCE(SUM(b.gross_minor) FILTER (WHERE b.status IN ('paid','refund_pending')), 0) AS gross_minor,
        COALESCE(SUM(b.commission_minor) FILTER (WHERE b.status IN ('paid','refund_pending')), 0) AS commission_minor,
        COALESCE(SUM(b.gateway_fee_minor) FILTER (WHERE b.status IN ('paid','refund_pending')), 0) AS fees_minor,
        COALESCE(SUM(b.organizer_net_minor) FILTER (WHERE b.status IN ('paid','refund_pending')), 0) AS net_minor
        FROM BookingOrders_007 b WHERE b.organizer_id = ?", [$organizerId]);
} catch (Throwable $e) {
    error_log('Organizer payment summary could not be loaded.');
    $marketStats = null;
}

$analyticsError = false;
$myEvents = [];
$dailyAnalytics = [];
$upcomingEvents = [];
$attendanceEvents = [];
try {
    $myEvents = fetchAll("
        SELECT e.*, v.venue_name, v.city,
               (SELECT COUNT(*) FROM Tickets_007 t
                WHERE t.event_id = e.event_id AND t.ticket_status IN ('confirmed', 'checked_in', 'used')) AS tickets_sold,
               (SELECT COALESCE(SUM(p.amount), 0) FROM Tickets_007 t
                JOIN Payments_007 p ON p.ticket_id = t.ticket_id
                WHERE t.event_id = e.event_id AND t.booking_id IS NULL
                    AND t.ticket_status IN ('confirmed', 'checked_in', 'used')
                    AND p.payment_method = 'cash' AND p.payment_status = 'completed')
               + (SELECT COALESCE(SUM(GREATEST(0, b.gross_minor - COALESCE(refunds.refunded_minor, 0))), 0)::numeric / 100
                  FROM BookingOrders_007 b
                  JOIN LATERAL (
                      SELECT payment.marketplace_payment_id
                      FROM MarketplacePayments_007 payment
                      WHERE payment.booking_id = b.booking_id AND payment.status IN ('success', 'reversed')
                      ORDER BY payment.verified_at DESC NULLS LAST, payment.marketplace_payment_id DESC
                      LIMIT 1
                  ) mp ON TRUE
                  LEFT JOIN (
                      SELECT marketplace_payment_id, SUM(amount_minor) AS refunded_minor
                      FROM PaymentRefunds_007 WHERE status = 'processed'
                      GROUP BY marketplace_payment_id
                  ) refunds ON refunds.marketplace_payment_id = mp.marketplace_payment_id
                  WHERE b.event_id = e.event_id AND b.status <> 'refunded') AS revenue
        FROM Events_007 e
        INNER JOIN Venues_007 v ON e.venue_id = v.venue_id
        WHERE e.organizer_id = :organizer_id
        ORDER BY e.event_date DESC
    ", [':organizer_id' => $organizerId]);

    $dailyAnalytics = fetchAll("WITH processed_refunds AS (
            SELECT marketplace_payment_id, SUM(amount_minor) AS refunded_minor
            FROM PaymentRefunds_007 WHERE status = 'processed'
            GROUP BY marketplace_payment_id
        ), booking_ticket_counts AS (
            SELECT booking_id, COUNT(*) FILTER (WHERE ticket_status IN ('confirmed', 'checked_in', 'used')) AS tickets_sold
            FROM Tickets_007 WHERE booking_id IS NOT NULL GROUP BY booking_id
        ), daily_sources AS (
            SELECT COALESCE(b.paid_at, mp.verified_at)::date AS sale_date,
                COALESCE(tc.tickets_sold, 0)::bigint AS tickets_sold,
                GREATEST(0, b.gross_minor - COALESCE(r.refunded_minor, 0))::numeric / 100 AS revenue
            FROM BookingOrders_007 b
            JOIN LATERAL (
                SELECT payment.marketplace_payment_id, payment.verified_at
                FROM MarketplacePayments_007 payment
                WHERE payment.booking_id = b.booking_id AND payment.status IN ('success', 'reversed')
                ORDER BY payment.verified_at DESC NULLS LAST, payment.marketplace_payment_id DESC
                LIMIT 1
            ) mp ON TRUE
            LEFT JOIN processed_refunds r ON r.marketplace_payment_id = mp.marketplace_payment_id
            LEFT JOIN booking_ticket_counts tc ON tc.booking_id = b.booking_id
            WHERE b.organizer_id = ? AND b.status <> 'refunded'
                AND COALESCE(b.paid_at, mp.verified_at) >= CURRENT_DATE - INTERVAL '29 days'
            UNION ALL
            SELECT p.payment_date::date, COUNT(*)::bigint, COALESCE(SUM(p.amount), 0)
            FROM Payments_007 p JOIN Tickets_007 t ON t.ticket_id = p.ticket_id
            JOIN Events_007 e ON e.event_id = t.event_id
            WHERE e.organizer_id = ? AND t.booking_id IS NULL
                AND t.ticket_status IN ('confirmed', 'checked_in', 'used')
                AND p.payment_method = 'cash' AND p.payment_status = 'completed'
                AND p.payment_date >= CURRENT_DATE - INTERVAL '29 days'
            GROUP BY p.payment_date::date
        )
        SELECT sale_date::text AS sale_date, SUM(tickets_sold) AS tickets_sold,
            SUM(revenue) AS revenue
        FROM daily_sources GROUP BY sale_date ORDER BY sale_date", [$organizerId, $organizerId]);

    $upcomingEvents = fetchAll("SELECT event_id, event_name, event_date
        FROM Events_007
        WHERE organizer_id = ? AND event_status = 'published' AND event_date >= CURRENT_TIMESTAMP
        ORDER BY event_date ASC LIMIT 5", [$organizerId]);

    $attendanceEvents = fetchAll("SELECT e.event_id, e.event_name, e.event_date,
            COUNT(t.ticket_id) FILTER (WHERE t.ticket_status IN ('confirmed', 'checked_in', 'used')) AS tickets_sold,
            COUNT(t.ticket_id) FILTER (WHERE t.ticket_status = 'checked_in' OR t.check_in_time IS NOT NULL) AS checked_in
        FROM Events_007 e JOIN Tickets_007 t ON t.event_id = e.event_id
        WHERE e.organizer_id = ?
        GROUP BY e.event_id, e.event_name, e.event_date
        HAVING COUNT(t.ticket_id) FILTER (WHERE t.ticket_status = 'checked_in' OR t.check_in_time IS NOT NULL) > 0
        ORDER BY e.event_date DESC LIMIT 5", [$organizerId]);

    $stats = [
        'total_events' => count($myEvents),
        'published_events' => count(array_filter($myEvents, function ($event) { return $event['event_status'] === 'published'; })),
        'total_tickets' => array_sum(array_map(function ($event) { return (int)$event['tickets_sold']; }, $myEvents)),
        'total_revenue' => array_sum(array_map(function ($event) { return (float)$event['revenue']; }, $myEvents)),
    ];
} catch (Throwable $e) {
    error_log('Organizer analytics could not be loaded.');
    $analyticsError = true;
    $stats = ['total_events' => 0, 'published_events' => 0, 'total_tickets' => 0, 'total_revenue' => 0];
}

$recentRegistrations = [];
$recentTransactions = [];
$activityError = false;
try {
    $recentRegistrations = fetchAll("
        SELECT e.event_name, a.full_name, t.booking_date, t.ticket_status
        FROM Tickets_007 t
        JOIN Events_007 e ON e.event_id = t.event_id
        JOIN Attendees_007 a ON a.attendee_id = t.attendee_id
        WHERE e.organizer_id = ?
        ORDER BY t.booking_date DESC, t.ticket_id DESC
        LIMIT 6
    ", [$organizerId]);

    $recentTransactions = fetchAll("
        SELECT transaction_date, event_name, payment_method, payment_status, amount
        FROM (
            SELECT COALESCE(payment.verified_at, b.paid_at, b.created_at) AS transaction_date,
                e.event_name, 'Online'::text AS payment_method, b.status AS payment_status,
                b.gross_minor::numeric / 100 AS amount
            FROM BookingOrders_007 b
            JOIN Events_007 e ON e.event_id = b.event_id
            JOIN LATERAL (
                SELECT mp.status, mp.verified_at
                FROM MarketplacePayments_007 mp
                WHERE mp.booking_id = b.booking_id AND mp.status IN ('success', 'reversed')
                ORDER BY mp.verified_at DESC NULLS LAST, mp.marketplace_payment_id DESC
                LIMIT 1
            ) payment ON TRUE
            WHERE b.organizer_id = ?
            UNION ALL
            SELECT p.payment_date AS transaction_date, e.event_name,
                'Pay in person'::text AS payment_method, p.payment_status, p.amount
            FROM Payments_007 p
            JOIN Tickets_007 t ON t.ticket_id = p.ticket_id
            JOIN Events_007 e ON e.event_id = t.event_id
            WHERE e.organizer_id = ? AND p.payment_method = 'cash'
                AND p.payment_status = 'completed'
        ) activity
        ORDER BY transaction_date DESC
        LIMIT 6
    ", [$organizerId, $organizerId]);
} catch (Throwable $e) {
    error_log('Organizer recent activity could not be loaded.');
    $activityError = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Manage your EventMS events, ticket sales and attendee activity.">
    <title><?php echo $pageTitle; ?></title>
    <link href="<?php echo getAssetUrl('css/style.css'); ?>" rel="stylesheet">
    <script src="<?php echo getAssetUrl('js/chart.umd.min.js'); ?>" defer></script>
    <script src="<?php echo getAssetUrl('js/organizer-analytics.js'); ?>" defer></script>
<link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <nav class="col-md-3 col-lg-2 d-md-block bg-light sidebar dashboard-sidebar" id="sidebarMenu" aria-label="Organizer dashboard navigation">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link active" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_events.php">
                                <i class="fas fa-calendar me-2"></i>My Events
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="create_event.php">
                                <i class="fas fa-plus-circle me-2"></i>Create Event
                            </a>
                        </li>
                        <li class="nav-item"><a class="nav-link" href="check_in.php"><i class="fas fa-qrcode me-2"></i>Scan Entry</a></li>
                        <?php if ($approvalStatus === 'approved'): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="view_booking.php">
                                <i class="fas fa-ticket-alt me-2"></i>Bookings
                            </a>
                        </li>
                        <li class="nav-item"><a class="nav-link" href="payment_account.php"><i class="fas fa-university me-2"></i>Settlement account</a></li>
                        <li class="nav-item"><a class="nav-link" href="transactions.php"><i class="fas fa-receipt me-2"></i>Transactions</a></li>
                        <?php endif; ?>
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
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 role-dashboard organizer-dashboard">
                <header class="dashboard-page-header d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <div class="dashboard-heading-copy">
                        <p class="section-eyebrow mb-1">Your event workspace</p>
                        <h1>Organizer Dashboard</h1>
                    </div>
                    <a href="create_event.php" class="btn btn-primary">
                        <i class="fas fa-plus me-1"></i>Create Event
                    </a>
                </header>

                <?php if ($approvalStatus === 'pending'): ?>
                    <div class="alert alert-warning" role="status"><strong>Application under review.</strong> You can prepare event drafts and update your profile. Publishing, bookings, and settlement tools unlock after admin approval.</div>
                <?php endif; ?>

                <?php if ($analyticsError): ?>
                    <div class="alert alert-danger" role="alert">Analytics could not be loaded. Please refresh the page or try again later.</div>
                <?php endif; ?>
                
                <!-- Statistics Cards -->
                <?php if ($approvalStatus === 'approved' && !$analyticsError): ?><div class="row g-4 mb-4 dashboard-stat-grid" data-loading-region="stats">
                    <div class="col-md-3">
                        <div class="card text-center border-0 shadow-sm h-100">
                            <div class="card-body">
                                <i class="fas fa-calendar fa-2x text-primary mb-2"></i>
                                <h4 class="fw-bold"><?php echo number_format($stats['total_events']); ?></h4>
                                <p class="text-muted small mb-0">Total Events</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-center border-0 shadow-sm h-100">
                            <div class="card-body">
                                <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                                <h4 class="fw-bold"><?php echo number_format($stats['published_events']); ?></h4>
                                <p class="text-muted small mb-0">Published</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-center border-0 shadow-sm h-100">
                            <div class="card-body">
                                <i class="fas fa-ticket-alt fa-2x text-warning mb-2"></i>
                                <h4 class="fw-bold"><?php echo number_format($stats['total_tickets']); ?></h4>
                                <p class="text-muted small mb-0">Tickets Sold</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-center border-0 shadow-sm h-100">
                            <div class="card-body">
                                <i class="fas fa-coins fa-2x text-success mb-2"></i>
                                <h4 class="fw-bold"><?php echo formatCurrency($stats['total_revenue']); ?></h4>
                                <p class="text-muted small mb-0">Verified Revenue</p>
                            </div>
                        </div>
                    </div>
                </div><?php endif; ?>

                <?php if ($approvalStatus === 'approved' && $marketStats): ?>
                <section class="card border-0 shadow-sm mb-4 dashboard-panel"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Online payment overview</h2><a href="payment_account.php" class="btn btn-sm btn-outline-primary">Settlement account</a></div><div class="row g-3 mt-2"><div class="col-sm-6 col-lg"><small class="text-muted">Gross ticket sales</small><div class="fw-semibold">GHS <?php echo number_format(((int)$marketStats['gross_minor']) / 100, 2); ?></div></div><div class="col-sm-6 col-lg"><small class="text-muted">Platform commission</small><div class="fw-semibold">GHS <?php echo number_format(((int)$marketStats['commission_minor']) / 100, 2); ?></div></div><div class="col-sm-6 col-lg"><small class="text-muted">Gateway fees</small><div class="fw-semibold">GHS <?php echo number_format(((int)$marketStats['fees_minor']) / 100, 2); ?></div></div><div class="col-sm-6 col-lg"><small class="text-muted">Organizer allocation</small><div class="fw-semibold">GHS <?php echo number_format(((int)$marketStats['net_minor']) / 100, 2); ?></div></div></div><p class="small text-muted mt-3 mb-0">Organizer allocation is calculated from verified payments. It does not confirm that a settlement has reached your bank.</p></div></section>
                <?php endif; ?>
                
                <?php if ($approvalStatus === 'approved' && !$analyticsError): ?>
                <section class="row g-4 mb-4" aria-label="Organizer analytics">
                    <div class="col-lg-7">
                        <div class="card border-0 shadow-sm h-100 dashboard-panel">
                            <div class="card-header bg-white"><h2 class="h5 mb-0">Sales over the last 30 days</h2></div>
                            <div class="card-body">
                                <?php if ($dailyAnalytics): ?>
                                    <canvas id="organizer-sales-chart" role="img" aria-label="Daily verified revenue and tickets sold"
                                        data-labels="<?php echo htmlspecialchars(json_encode(array_column($dailyAnalytics, 'sale_date'), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
                                        data-revenue="<?php echo htmlspecialchars(json_encode(array_map('floatval', array_column($dailyAnalytics, 'revenue')), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
                                        data-tickets="<?php echo htmlspecialchars(json_encode(array_map('intval', array_column($dailyAnalytics, 'tickets_sold')), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"></canvas>
                                <?php else: ?>
                                    <p class="text-muted mb-0">No ticket sales were recorded in the last 30 days.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="card border-0 shadow-sm h-100 dashboard-panel">
                            <div class="card-header bg-white"><h2 class="h5 mb-0">Upcoming published events</h2></div>
                            <div class="card-body">
                                <?php if ($upcomingEvents): ?>
                                    <ul class="list-group list-group-flush">
                                        <?php foreach ($upcomingEvents as $upcoming): ?>
                                            <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                                                <span><?php echo htmlspecialchars($upcoming['event_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span>
                                                <time class="text-muted text-nowrap" datetime="<?php echo htmlspecialchars(date(DATE_ATOM, strtotime($upcoming['event_date'])), ENT_QUOTES, 'UTF-8'); ?>"><?php echo formatDate($upcoming['event_date']); ?></time>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <p class="text-muted mb-0">You have no upcoming published events.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="card border-0 shadow-sm dashboard-panel">
                            <div class="card-header bg-white"><h2 class="h5 mb-0">Attendance</h2></div>
                            <div class="card-body">
                                <?php if ($attendanceEvents): ?>
                                    <div class="table-responsive"><table class="table table-sm mb-0">
                                        <thead><tr><th>Event</th><th>Date</th><th>Tickets sold</th><th>Checked in</th><th>Attendance</th></tr></thead>
                                        <tbody><?php foreach ($attendanceEvents as $attendance): ?>
                                            <?php $attendanceRate = (int)$attendance['tickets_sold'] > 0 ? ((int)$attendance['checked_in'] / (int)$attendance['tickets_sold']) * 100 : 0; ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($attendance['event_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
                                                <td><?php echo formatDate($attendance['event_date']); ?></td>
                                                <td><?php echo number_format((int)$attendance['tickets_sold']); ?></td>
                                                <td><?php echo number_format((int)$attendance['checked_in']); ?></td>
                                                <td><?php echo number_format($attendanceRate, 1); ?>%</td>
                                            </tr>
                                        <?php endforeach; ?></tbody>
                                    </table></div>
                                <?php else: ?>
                                    <p class="text-muted mb-0">No check-ins have been recorded for your events yet.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <?php if ($approvalStatus === 'approved'): ?>
                <section class="row g-4 mb-4" aria-label="Recent registrations and transactions">
                    <div class="col-lg-6">
                        <div class="card dashboard-panel h-100">
                            <div class="card-header bg-white"><h2 class="h5 mb-0">Recent registrations</h2><a href="view_booking.php" class="btn btn-sm btn-outline-primary">View bookings</a></div>
                            <div class="card-body">
                                <?php if ($activityError): ?>
                                    <p class="text-muted mb-0">Recent registrations are temporarily unavailable.</p>
                                <?php elseif ($recentRegistrations): ?>
                                    <ul class="activity-list">
                                        <?php foreach ($recentRegistrations as $registration): ?>
                                            <li class="activity-list__item">
                                                <span class="activity-list__marker" aria-hidden="true"></span>
                                                <div class="activity-list__copy">
                                                    <strong><?php echo htmlspecialchars($registration['full_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></strong>
                                                    <span><?php echo htmlspecialchars($registration['event_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span>
                                                </div>
                                                <div class="activity-list__meta">
                                                    <span class="badge bg-<?php echo getStatusBadgeClass($registration['ticket_status']); ?>"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $registration['ticket_status']))); ?></span>
                                                    <time><?php echo htmlspecialchars(date('M j', strtotime($registration['booking_date']))); ?></time>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <p class="text-muted mb-0">No registrations have been recorded yet.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="card dashboard-panel h-100">
                            <div class="card-header bg-white"><h2 class="h5 mb-0">Recent transactions</h2><a href="transactions.php" class="btn btn-sm btn-outline-primary">View transactions</a></div>
                            <div class="card-body">
                                <?php if ($activityError): ?>
                                    <p class="text-muted mb-0">Recent transactions are temporarily unavailable.</p>
                                <?php elseif ($recentTransactions): ?>
                                    <ul class="activity-list">
                                        <?php foreach ($recentTransactions as $transaction): ?>
                                            <li class="activity-list__item">
                                                <span class="activity-list__marker activity-list__marker--payment" aria-hidden="true"></span>
                                                <div class="activity-list__copy">
                                                    <strong><?php echo htmlspecialchars($transaction['event_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></strong>
                                                    <span><?php echo htmlspecialchars($transaction['payment_method']); ?> · <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $transaction['payment_status']))); ?></span>
                                                </div>
                                                <div class="activity-list__meta">
                                                    <strong><?php echo htmlspecialchars(formatCurrency($transaction['amount'])); ?></strong>
                                                    <time><?php echo htmlspecialchars(date('M j', strtotime($transaction['transaction_date']))); ?></time>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <p class="text-muted mb-0">No completed transactions have been recorded yet.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <!-- My Events -->
                <div class="card border-0 shadow-sm dashboard-panel">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-calendar me-2"></i>My Events</h5>
                        <a href="my_events.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($myEvents)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-plus fa-4x text-muted mb-3"></i>
                                <h5 class="text-muted">No events yet</h5>
                                <p class="text-muted">Create your first event to get started!</p>
                                <a href="create_event.php" class="btn btn-primary">
                                    <i class="fas fa-plus me-1"></i>Create Event
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th>Event Name</th>
                                            <th>Date</th>
                                            <th>Venue</th>
                                            <th>Status</th>
                                            <th>Tickets</th>
                                                <?php if ($approvalStatus === 'approved'): ?><th>Revenue</th><?php endif; ?>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $usedOrganizerEventImages = []; ?>
                                        <?php foreach (array_slice($myEvents, 0, 5) as $event): ?>
                                            <tr>
                                                <td>
                                                    <div class="managed-event-cell">
                                                        <img class="event-thumb" src="<?php echo htmlspecialchars(getUniqueEventImageUrl($event['event_id'], $event['cover_image_path'] ?? null, $usedOrganizerEventImages, $event['event_category'] ?? null), ENT_QUOTES, 'UTF-8'); ?>" alt="" width="88" height="64" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                                        <strong><?php echo htmlspecialchars($event['event_name']); ?></strong>
                                                    </div>
                                                </td>
                                                <td><?php echo formatDate($event['event_date']); ?></td>
                                                <td><?php echo htmlspecialchars($event['venue_name']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo getStatusBadgeClass($event['event_status']); ?>">
                                                        <?php echo ucfirst($event['event_status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info">
                                                        <?php echo $event['tickets_sold']; ?>/<?php echo $event['max_capacity']; ?>
                                                    </span>
                                                </td>
                                                <?php if ($approvalStatus === 'approved'): ?><td class="fw-bold text-success"><?php echo formatCurrency($event['revenue']); ?></td><?php endif; ?>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="edit_event.php?id=<?php echo $event['event_id']; ?>" 
                                                           class="btn btn-outline-primary">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <?php if ($approvalStatus === 'approved'): ?><a href="view_booking.php?event_id=<?php echo $event['event_id']; ?>" 
                                                           class="btn btn-outline-info">
                                                            <i class="fas fa-ticket-alt"></i>
                                                        </a><?php endif; ?>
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
                
                <!-- Quick Actions -->
                <div class="row mt-4">
                    <?php if ($approvalStatus === 'approved'): ?><div class="col-lg-4">
                        <div class="card border-0 shadow-sm dashboard-panel">
                            <div class="card-body text-center">
                                <i class="fas fa-plus-circle fa-3x text-primary mb-3"></i>
                                <h5>Create New Event</h5>
                                <p class="text-muted">Add a new event to your portfolio</p>
                                <a href="create_event.php" class="btn btn-primary">Create Event</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="card border-0 shadow-sm dashboard-panel">
                            <div class="card-body text-center">
                                <i class="fas fa-ticket-alt fa-3x text-info mb-3"></i>
                                <h5>View Bookings</h5>
                                <p class="text-muted">See who booked your events</p>
                                <a href="view_booking.php" class="btn btn-info">View Bookings</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="card border-0 shadow-sm dashboard-panel">
                            <div class="card-body text-center">
                                <i class="fas fa-chart-line fa-3x text-success mb-3"></i>
                                <h5>Revenue Report</h5>
                                <p class="text-muted">Track your earnings</p>
                                <a href="my_events.php" class="btn btn-success">View Report</a>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>
    
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
