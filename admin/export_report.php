<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['admin']);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}

$sql = "WITH online_orders AS (
        SELECT b.booking_id, b.event_id,
            GREATEST(0, b.gross_minor - COALESCE(SUM(r.amount_minor) FILTER (WHERE r.status = 'processed'), 0)) AS net_minor
        FROM BookingOrders_007 b
        JOIN LATERAL (
            SELECT payment.marketplace_payment_id
            FROM MarketplacePayments_007 payment
            WHERE payment.booking_id = b.booking_id AND payment.status IN ('success', 'reversed')
            ORDER BY payment.verified_at DESC NULLS LAST, payment.marketplace_payment_id DESC
            LIMIT 1
        ) p ON TRUE
        LEFT JOIN PaymentRefunds_007 r ON r.marketplace_payment_id = p.marketplace_payment_id
        WHERE b.status <> 'refunded'
        GROUP BY b.booking_id
    ), online_revenue_by_event AS (
        SELECT event_id, COALESCE(SUM(net_minor), 0)::numeric / 100 AS revenue
        FROM online_orders
        GROUP BY event_id
    ), online_tickets_by_event AS (
        SELECT o.event_id,
            COUNT(t.ticket_id) FILTER (WHERE t.ticket_status IN ('confirmed', 'checked_in', 'used')) AS tickets_sold
        FROM online_orders o JOIN Tickets_007 t ON t.booking_id = o.booking_id
        GROUP BY o.event_id
    ), cash_by_event AS (
        SELECT t.event_id, COUNT(t.ticket_id) AS tickets_sold, COALESCE(SUM(p.amount), 0) AS revenue
        FROM Tickets_007 t
        JOIN Payments_007 p ON p.ticket_id = t.ticket_id AND p.payment_status = 'completed'
        WHERE t.booking_id IS NULL AND t.ticket_status IN ('confirmed', 'checked_in', 'used')
        GROUP BY t.event_id
    )
    SELECT e.event_id, e.event_name, o.full_name AS organizer_name,
        COALESCE(onlineTickets.tickets_sold, 0) + COALESCE(cash.tickets_sold, 0) AS tickets_sold,
        COALESCE(onlineRevenue.revenue, 0) + COALESCE(cash.revenue, 0) AS verified_revenue
    FROM Events_007 e
    JOIN Organizers_007 o ON o.organizer_id = e.organizer_id
    LEFT JOIN online_revenue_by_event onlineRevenue ON onlineRevenue.event_id = e.event_id
    LEFT JOIN online_tickets_by_event onlineTickets ON onlineTickets.event_id = e.event_id
    LEFT JOIN cash_by_event cash ON cash.event_id = e.event_id
    ORDER BY e.event_date DESC, e.event_id";

$rows = getDbConnection()->query($sql);
$filename = 'event-report-' . gmdate('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: private, no-store, max-age=0');
$output = fopen('php://output', 'w');
if ($output === false) {
    http_response_code(500);
    exit;
}
fputcsv($output, ['event_id', 'event_name', 'organizer_name', 'tickets_sold', 'verified_revenue_GHS'], ',', '"', '');
while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
    $values = [
        (int)$row['event_id'],
        safeReportCsvCell($row['event_name']),
        safeReportCsvCell($row['organizer_name']),
        (int)$row['tickets_sold'],
        number_format((float)$row['verified_revenue'], 2, '.', ''),
    ];
    fputcsv($output, $values, ',', '"', '');
}
fclose($output);

function safeReportCsvCell($value): string
{
    $value = $value === null ? '' : (string)$value;
    return preg_match('/^[\x00-\x20]*[=+@-]/', $value) ? "'" . $value : $value;
}
