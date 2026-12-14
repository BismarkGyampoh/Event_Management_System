<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/payments/Money.php';
requireOrganizerApproval();
$organizerId = (int)getCurrentUserId();
$eventId = (int)($_GET['event_id'] ?? $_POST['event_id'] ?? 0);
$event = fetchOne('SELECT event_id, event_name, max_capacity FROM Events_007 WHERE event_id = ? AND organizer_id = ?', [$eventId, $organizerId]);
if (!$event) { http_response_code(404); exit('Event not found.'); }
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken()) {
        $message = 'Invalid form submission.';
    } elseif (($_POST['action'] ?? '') === 'save_promo') {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)($_POST['code'] ?? ''))));
        $discountPercent = filter_var($_POST['discount_percent'] ?? null, FILTER_VALIDATE_FLOAT);
        $maxUses = filter_var($_POST['max_uses'] ?? null, FILTER_VALIDATE_INT);
        $startsRaw = trim((string)($_POST['starts_at'] ?? ''));
        $endsRaw = trim((string)($_POST['ends_at'] ?? ''));
        if (!preg_match('/\A[A-Z0-9_-]{3,40}\z/', $code)
            || $discountPercent === false || $discountPercent <= 0 || $discountPercent > 100
            || $maxUses === false || $maxUses < 1) {
            $message = 'Enter a valid promo code, discount, and usage limit.';
        } else {
            $startsAt = $startsRaw !== '' ? parseEventDateTime($startsRaw) : null;
            $endsAt = $endsRaw !== '' ? parseEventDateTime($endsRaw) : null;
            if (($startsRaw !== '' && $startsAt === null) || ($endsRaw !== '' && $endsAt === null)
                || ($startsAt !== null && $endsAt !== null && $endsAt <= $startsAt)) {
                $message = 'Enter valid promo start and end dates.';
            } else {
                $discountBps = (int)round(((float)$discountPercent) * 100);
                executeQuery(
                    "INSERT INTO PromoCodes_007
                        (organizer_id, event_id, code, discount_bps, max_uses, starts_at, ends_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON CONFLICT (organizer_id, code) DO UPDATE
                     SET discount_bps = EXCLUDED.discount_bps, max_uses = EXCLUDED.max_uses,
                         starts_at = EXCLUDED.starts_at, ends_at = EXCLUDED.ends_at,
                         event_id = EXCLUDED.event_id, is_active = TRUE",
                    [$organizerId, $eventId, $code, $discountBps, $maxUses, $startsAt, $endsAt]
                );
                $message = 'Promo code saved.';
            }
        }
    } else {
        $typeId = (int)($_POST['ticket_type_id'] ?? 0);
        $name = trim((string)($_POST['type_name'] ?? ''));
        try {
            if (!preg_match('/\A[\pL\pN][\pL\pN &()_\-]{0,79}\z/u', $name)) throw new InvalidArgumentException('Enter a valid ticket type name.');
            $priceMinor = Money::ghsToMinor((string)($_POST['price'] ?? ''));
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($quantity === false || $quantity < 1) throw new InvalidArgumentException('Ticket quantity must be at least one.');
            $pdo = getDbConnection();
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT max_capacity FROM Events_007 WHERE event_id = ? AND organizer_id = ? FOR UPDATE');
            $lock->execute([$eventId, $organizerId]);
            $capacity = (int)$lock->fetchColumn();
            if (!$capacity) throw new RuntimeException('Event is no longer available.');
            $existingStmt = $pdo->prepare('SELECT * FROM TicketTypes_007 WHERE event_id = ? AND ticket_type_id = ? FOR UPDATE');
            $existingStmt->execute([$eventId, $typeId]);
            $existing = $typeId ? $existingStmt->fetch() : false;
            if ($typeId && !$existing) throw new RuntimeException('Ticket type not found.');
            $totals = $pdo->prepare('SELECT COALESCE(SUM(quantity),0) FROM TicketTypes_007 WHERE event_id = ? AND is_active = TRUE AND ticket_type_id <> ?');
            $totals->execute([$eventId, $typeId]);
            if ((int)$totals->fetchColumn() + $quantity > $capacity) throw new InvalidArgumentException('Active ticket quantities cannot exceed the event capacity.');
            if ($existing) {
                $sales = $pdo->prepare("SELECT COUNT(*) + COALESCE((SELECT SUM(bi.quantity) FROM BookingItems_007 bi JOIN BookingOrders_007 b ON b.booking_id = bi.booking_id WHERE bi.ticket_type_id = ? AND b.status = 'pending' AND b.expires_at > CURRENT_TIMESTAMP),0) FROM Tickets_007 WHERE ticket_type_id = ? AND ticket_status NOT IN ('cancelled','expired')");
                $sales->execute([$typeId, $typeId]);
                if ($quantity < (int)$sales->fetchColumn()) throw new InvalidArgumentException('Quantity cannot be lower than sold tickets and active reservations.');
                $stmt = $pdo->prepare('UPDATE TicketTypes_007 SET type_name = ?, price_minor = ?, quantity = ? WHERE ticket_type_id = ? AND event_id = ?');
                $stmt->execute([$name, $priceMinor, $quantity, $typeId, $eventId]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO TicketTypes_007 (event_id, type_name, price_minor, quantity) VALUES (?, ?, ?, ?)');
                $stmt->execute([$eventId, $name, $priceMinor, $quantity]);
            }
            $pdo->commit();
            $message = 'Ticket type saved.';
        } catch (PDOException $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $message = 'The ticket option could not be saved. Check the name and try again.';
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $message = $e instanceof InvalidArgumentException ? friendlyUserMessage($e->getMessage()) : 'The ticket option could not be saved.';
        }
    }
}
$types = fetchAll("SELECT t.*, (SELECT COUNT(*) FROM Tickets_007 x WHERE x.ticket_type_id = t.ticket_type_id AND x.ticket_status NOT IN ('cancelled','expired')) AS sold FROM TicketTypes_007 t WHERE event_id = ? ORDER BY ticket_type_id", [$eventId]);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Ticket types</title><link href="../assets/css/style.css" rel="stylesheet"><link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head><body><?php include __DIR__ . '/../includes/header.php'; ?><main class="container py-4"><h1 class="h2">Ticket types: <?php echo htmlspecialchars($event['event_name']); ?></h1><?php if ($message): ?><div class="alert alert-info"><?php echo htmlspecialchars($message); ?></div><?php endif; ?><div class="table-responsive mb-4"><table class="table"><thead><tr><th>Type</th><th>Price</th><th>Sold</th><th>Quantity</th><th>Action</th></tr></thead><tbody><?php foreach ($types as $type): ?><tr><td><?php echo htmlspecialchars($type['type_name']); ?></td><td>GHS <?php echo number_format(((int)$type['price_minor']) / 100, 2); ?></td><td><?php echo (int)$type['sold']; ?></td><td><?php echo (int)$type['quantity']; ?></td><td><form method="post" class="row g-2"><?php echo csrfTokenField(); ?><input type="hidden" name="event_id" value="<?php echo $eventId; ?>"><input type="hidden" name="ticket_type_id" value="<?php echo (int)$type['ticket_type_id']; ?>"><div class="col"><input class="form-control form-control-sm" name="type_name" maxlength="80" value="<?php echo htmlspecialchars($type['type_name']); ?>" required></div><div class="col"><input class="form-control form-control-sm" name="price" inputmode="decimal" value="<?php echo number_format(((int)$type['price_minor']) / 100, 2, '.', ''); ?>" required></div><div class="col"><input class="form-control form-control-sm" name="quantity" type="number" min="1" value="<?php echo (int)$type['quantity']; ?>" required></div><div class="col-auto"><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr><?php endforeach; ?></tbody></table></div><h2 class="h4">Add ticket type</h2><form method="post" class="row g-2"><?php echo csrfTokenField(); ?><input type="hidden" name="event_id" value="<?php echo $eventId; ?>"><div class="col-md-4"><label class="form-label" for="type_name">Name</label><input class="form-control" name="type_name" id="type_name" maxlength="80" required></div><div class="col-md-3"><label class="form-label" for="price">Price (GHS)</label><input class="form-control" name="price" id="price" inputmode="decimal" required></div><div class="col-md-3"><label class="form-label" for="quantity">Quantity</label><input class="form-control" name="quantity" id="quantity" type="number" min="1" max="<?php echo (int)$event['max_capacity']; ?>" required></div><div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary">Add type</button></div></form>
<section class="card mt-4"><div class="card-body"><h2 class="h4">Promo code</h2><form method="post" class="row g-3"><?php echo csrfTokenField(); ?><input type="hidden" name="action" value="save_promo"><input type="hidden" name="event_id" value="<?php echo $eventId; ?>"><div class="col-md-3"><label class="form-label" for="promo-code">Code</label><input class="form-control" id="promo-code" name="code" maxlength="40" pattern="[A-Za-z0-9_-]{3,40}" required></div><div class="col-md-2"><label class="form-label" for="discount-percent">Discount %</label><input class="form-control" id="discount-percent" name="discount_percent" type="number" min="0.01" max="100" step="0.01" required></div><div class="col-md-2"><label class="form-label" for="max-uses">Max uses</label><input class="form-control" id="max-uses" name="max_uses" type="number" min="1" value="100" required></div><div class="col-md-2"><label class="form-label" for="starts-at">Starts</label><input class="form-control" id="starts-at" name="starts_at" type="datetime-local"></div><div class="col-md-3"><label class="form-label" for="ends-at">Ends</label><input class="form-control" id="ends-at" name="ends_at" type="datetime-local"></div><div class="col-12"><button class="btn btn-primary">Save promo code</button></div></form></div></section></main><?php include __DIR__ . '/../includes/footer.php'; ?></body></html>
