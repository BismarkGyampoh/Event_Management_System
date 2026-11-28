<?php
/**
 * Home Page
 * Event Management System 007
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Home - Event Management System';
header('Cache-Control: public, max-age=30, stale-while-revalidate=120');

// Get upcoming events
try {
    $sql = "SELECT e.*, o.full_name as organizer_name, v.venue_name, v.city,
                   (e.max_capacity - (SELECT COUNT(*) FROM Tickets_007 WHERE event_id = e.event_id AND ticket_status NOT IN ('cancelled', 'expired'))) as available_tickets
            FROM Events_007 e
            INNER JOIN Organizers_007 o ON e.organizer_id = o.organizer_id
            INNER JOIN Venues_007 v ON e.venue_id = v.venue_id
            WHERE e.event_status = 'published' AND e.event_date > CURRENT_TIMESTAMP AND o.approval_status = 'approved'
            ORDER BY e.event_date ASC
            LIMIT 3";
    $upcomingEvents = fetchAll($sql);
} catch (Exception $e) {
    $upcomingEvents = [];
    $homeLoadError = true;
}
if (!isset($homeLoadError)) $homeLoadError = false;

$trendingEvents = [];
try {
    $upcomingIds = array_map('intval', array_column($upcomingEvents, 'event_id'));
    $excludeUpcoming = $upcomingIds ? 'AND e.event_id NOT IN (' . implode(',', $upcomingIds) . ')' : '';
    $trendingEvents = fetchAll("
        SELECT e.*, o.full_name AS organizer_name, v.venue_name, v.city,
               COALESCE(sales.recent_ticket_sales, 0) AS recent_ticket_sales,
               GREATEST(0, e.max_capacity - (
                   SELECT COUNT(*) FROM Tickets_007 available
                   WHERE available.event_id = e.event_id
                     AND available.ticket_status NOT IN ('cancelled', 'expired')
               )) AS available_tickets
        FROM Events_007 e
        INNER JOIN Organizers_007 o ON o.organizer_id = e.organizer_id
        INNER JOIN Venues_007 v ON v.venue_id = e.venue_id
        INNER JOIN (
            SELECT event_id,
                COUNT(*) FILTER (WHERE booking_date >= CURRENT_TIMESTAMP - INTERVAL '30 days') AS recent_ticket_sales,
                COUNT(*) AS tickets_sold
            FROM Tickets_007
            WHERE ticket_status IN ('confirmed', 'checked_in', 'used')
            GROUP BY event_id
            HAVING COUNT(*) FILTER (WHERE booking_date >= CURRENT_TIMESTAMP - INTERVAL '30 days') > 0
        ) sales ON sales.event_id = e.event_id
        WHERE e.event_status = 'published'
          AND e.event_date > CURRENT_TIMESTAMP
          AND o.approval_status = 'approved'
          $excludeUpcoming
        ORDER BY sales.recent_ticket_sales DESC, sales.tickets_sold DESC, e.event_date ASC
        LIMIT 3
    ");
} catch (PDOException $e) {
    error_log('Unable to load trending events: ' . $e->getMessage());
    $trendingEvents = [];
    $homeLoadError = true;
}
$usedHomeImages = [];
$events = array_merge($upcomingEvents, $trendingEvents);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="description" content="Find live music, local gatherings and good things to do around Ghana with EventMS.">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link href="<?php echo getAssetUrl('css/main.css'); ?>" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script>
        globalThis.tailwind = globalThis.tailwind || {};
        globalThis.tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#D95D39',
                        'on-primary': '#141413',
                        'primary-hover': '#C8512E',
                        'primary-soft': '#FFEDE8',
                        'primary-text': '#A73918',
                        surface: '#F8F8F6',
                        'surface-card': '#FFFFFF',
                        'surface-subtle': '#F3F0EE',
                        'on-surface': '#141413',
                        'on-surface-variant': '#5F5E5D',
                        outline: '#787775',
                        'outline-variant': '#E2E2DF',
                        'ink-inverse': '#FFFFFF',
                        success: '#1E6B43',
                        'success-soft': '#E9F5EE',
                        error: '#BA1A1A',
                        'error-soft': '#FFDAD6',
                    },
                    spacing: {
                        xs: '4px',
                        sm: '8px',
                        md: '12px',
                        lg: '16px',
                        xl: '24px',
                        '2xl': '32px',
                        '3xl': '48px',
                    },
                    fontFamily: {
                        headline: ['Inter', 'sans-serif'],
                        title: ['Inter', 'sans-serif'],
                        body: ['Inter', 'sans-serif'],
                        label: ['Inter', 'sans-serif'],
                        mono: ['JetBrains Mono', 'monospace'],
                    },
                },
            },
        };
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono:wght@400;500;600&amp;display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=block" rel="stylesheet">
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <main id="main-content" class="min-h-screen bg-surface text-on-surface font-body antialiased">
        <div class="max-w-7xl mx-auto w-full px-lg md:px-xl py-2xl flex flex-col gap-xl">
            <section aria-labelledby="directory-heading" class="flex flex-col md:flex-row md:items-end justify-between gap-md pb-lg border-b border-outline-variant">
                <div class="flex flex-col gap-xs">
                    <h1 id="directory-heading" class="text-3xl md:text-4xl font-bold tracking-tight">Event Directory</h1>
                    <p class="text-sm text-on-surface-variant">Verified live music, technical meetups, workshops, and civic gatherings across Ghana.</p>
                </div>
                <span id="results-count" class="font-mono text-xs uppercase text-on-surface-variant tabular-nums"><?php echo htmlspecialchars((string)count($events), ENT_QUOTES, 'UTF-8'); ?> EVENTS LISTED</span>
            </section>

            <section aria-label="Search and filter events" class="bg-surface-card border border-outline-variant rounded p-md md:p-lg">
                <form id="filter-form" class="grid grid-cols-1 md:grid-cols-12 gap-md items-end" action="<?php echo getBaseUrl(); ?>browse_events.php" method="GET" role="search">
                    <div class="md:col-span-4">
                        <label class="block text-xs font-semibold mb-1" for="homeEventSearch">Search events</label>
                        <input id="homeEventSearch" type="search" name="search" placeholder="Title, venue, or city" class="w-full px-md py-sm rounded bg-surface border border-outline-variant text-on-surface placeholder:text-outline focus:outline-none focus:border-on-surface">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold mb-1" for="homeEventDate">From date</label>
                        <input id="homeEventDate" type="date" name="date_from" class="w-full px-md py-sm rounded bg-surface border border-outline-variant text-on-surface focus:outline-none focus:border-on-surface">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold mb-1" for="homeEventCity">City</label>
                        <input id="homeEventCity" type="search" name="city" placeholder="Any city" class="w-full px-md py-sm rounded bg-surface border border-outline-variant text-on-surface placeholder:text-outline focus:outline-none focus:border-on-surface">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold mb-1" for="homeEventCategory">Category</label>
                        <select id="homeEventCategory" name="category" class="w-full px-md py-sm rounded bg-surface border border-outline-variant text-on-surface focus:outline-none focus:border-on-surface">
                            <option value="">Any category</option>
                            <?php foreach (getEventCategories() as $homeCategory): ?>
                                <option value="<?php echo htmlspecialchars($homeCategory, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($homeCategory, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold mb-1" for="date-select">Date range</label>
                        <select id="date-select" class="w-full px-md py-sm rounded bg-surface border border-outline-variant text-on-surface focus:outline-none focus:border-on-surface">
                            <option value="all">Any date</option>
                            <option value="week">Next 7 days</option>
                            <option value="month">This month</option>
                            <option value="next30">Next 30 days</option>
                        </select>
                    </div>
                    <div class="md:col-span-12 flex flex-wrap items-center gap-xs" role="group" aria-label="Filter by availability status">
                        <span class="text-xs font-semibold text-on-surface-variant mr-1">Availability</span>
                        <button type="button" data-status-filter="all" class="status-pill px-sm py-xs rounded-sm font-mono text-xs uppercase border border-on-surface bg-on-surface text-ink-inverse">All</button>
                        <button type="button" data-status-filter="upcoming" class="status-pill px-sm py-xs rounded-sm font-mono text-xs uppercase border border-outline-variant bg-surface text-on-surface-variant">Available</button>
                        <button type="button" data-status-filter="soldout" class="status-pill px-sm py-xs rounded-sm font-mono text-xs uppercase border border-outline-variant bg-surface text-on-surface-variant">Sold out</button>
                        <button id="clear-filters-btn" type="button" class="ml-auto px-sm py-xs text-xs text-on-surface-variant underline">Clear filters</button>
                    </div>
                    <div class="md:col-span-12 flex justify-end">
                        <button type="submit" class="inline-flex items-center gap-xs px-lg py-sm rounded bg-primary text-on-primary font-semibold hover:bg-primary-hover">Search events</button>
                    </div>
                </form>
            </section>

            <section id="browse-events" aria-label="Upcoming events">
                <?php if ($homeLoadError): ?>
                    <div class="bg-error-soft border border-error rounded p-lg text-error" role="alert">Events could not be loaded. Please try again later.</div>
                <?php endif; ?>
                <div id="events-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-xl items-stretch">
                    <?php foreach ($events as $event):
                        $eventId = (int)$event['event_id'];
                        $eventTitle = (string)($event['event_name'] ?? '');
                        $eventCategory = (string)($event['event_category'] ?? 'Other');
                        $eventTimestamp = strtotime($event['event_date']);
                        $eventDateValue = date('Y-m-d', $eventTimestamp);
                        $eventAvailableSeats = max(0, (int)($event['available_tickets'] ?? 0));
                        $eventCapacity = max(0, (int)($event['max_capacity'] ?? 0));
                        $eventStatus = $eventAvailableSeats > 0 ? 'upcoming' : 'soldout';
                        $eventPrice = (float)($event['ticket_price'] ?? 0);
                        $eventVenue = (string)($event['venue_name'] ?? '') . ' · ' . (string)($event['city'] ?? '');
                        $eventCardImage = getUniqueEventImageUrl($eventId, $event['cover_image_path'] ?? null, $usedHomeImages, $eventCategory);
                    ?>
                        <article class="event-card flex flex-col h-full bg-surface-card border border-outline-variant rounded overflow-hidden hover:border-on-surface transition-colors"
                            data-event-id="<?php echo htmlspecialchars((string)$eventId, ENT_QUOTES, 'UTF-8'); ?>"
                            data-title="<?php echo htmlspecialchars($eventTitle, ENT_QUOTES, 'UTF-8'); ?>"
                            data-category="<?php echo htmlspecialchars($eventCategory, ENT_QUOTES, 'UTF-8'); ?>"
                            data-date="<?php echo htmlspecialchars($eventDateValue, ENT_QUOTES, 'UTF-8'); ?>"
                            data-status="<?php echo htmlspecialchars($eventStatus, ENT_QUOTES, 'UTF-8'); ?>"
                            data-venue="<?php echo htmlspecialchars($eventVenue, ENT_QUOTES, 'UTF-8'); ?>"
                            data-price="<?php echo htmlspecialchars(number_format($eventPrice, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                            data-seats-left="<?php echo htmlspecialchars((string)$eventAvailableSeats, ENT_QUOTES, 'UTF-8'); ?>"
                            data-seats-total="<?php echo htmlspecialchars((string)$eventCapacity, ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="relative aspect-video bg-surface-subtle border-b border-outline-variant overflow-hidden">
                                <img src="<?php echo htmlspecialchars($eventCardImage, ENT_QUOTES, 'UTF-8'); ?>" alt="Photography for <?php echo htmlspecialchars($eventCategory, ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-full object-cover" loading="lazy" decoding="async">
                                <time datetime="<?php echo htmlspecialchars($eventDateValue, ENT_QUOTES, 'UTF-8'); ?>" class="absolute top-md left-md inline-flex items-center px-sm py-xs rounded-sm bg-surface-card border border-outline-variant font-mono text-xs uppercase tabular-nums"><?php echo htmlspecialchars(date('M d', $eventTimestamp), ENT_QUOTES, 'UTF-8'); ?></time>
                                <span role="status" class="absolute top-md right-md inline-flex items-center px-sm py-xs rounded-sm font-mono text-xs uppercase <?php echo htmlspecialchars($eventAvailableSeats > 0 ? 'bg-success-soft text-success' : 'bg-error-soft text-error', ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($eventAvailableSeats > 0 ? 'Available' : 'Sold Out', ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                            <div class="flex-1 p-lg flex flex-col gap-sm">
                                <div class="flex items-center justify-between gap-sm">
                                    <span class="font-mono text-xs uppercase text-primary-text"><?php echo htmlspecialchars($eventCategory, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="font-mono text-sm font-semibold text-on-surface tabular-nums"><?php echo htmlspecialchars($eventPrice <= 0 ? 'Free' : formatCurrency($eventPrice), ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                                <h2 class="text-lg font-semibold text-on-surface"><?php echo htmlspecialchars($eventTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
                                <p class="text-sm text-on-surface-variant"><?php echo htmlspecialchars($eventVenue, ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                            <footer class="px-lg py-md border-t border-outline-variant bg-surface flex items-center justify-between gap-md">
                                <span class="font-mono text-sm text-on-surface-variant tabular-nums"><?php echo htmlspecialchars($eventAvailableSeats . ' / ' . $eventCapacity . ' seats left', ENT_QUOTES, 'UTF-8'); ?></span>
                                <a href="<?php echo htmlspecialchars(getBaseUrl() . 'event_details.php?event_id=' . $eventId, ENT_QUOTES, 'UTF-8'); ?>" class="inline-flex items-center justify-center px-md py-xs rounded bg-primary text-on-primary text-sm font-semibold hover:bg-primary-hover">
                                    <?php echo htmlspecialchars($eventAvailableSeats > 0 ? 'Register' : 'View details', ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                            </footer>
                        </article>
                    <?php endforeach; ?>
                </div>
                <div id="empty-state" class="hidden bg-surface-card border border-outline-variant rounded p-2xl text-center flex-col items-center gap-md">
                    <span class="material-symbols-outlined text-3xl text-on-surface-variant" aria-hidden="true">event_busy</span>
                    <h2 class="text-lg font-semibold text-on-surface">No matching events</h2>
                    <p class="text-sm text-on-surface-variant">No published events match the current search or filters.</p>
                </div>
                <?php if (empty($events) && !$homeLoadError): ?>
                    <p class="mt-lg text-center text-on-surface-variant">There are no upcoming published events right now.</p>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <script>
        (() => {
            const form = document.getElementById('filter-form');
            const search = document.getElementById('homeEventSearch');
            const dateFrom = document.getElementById('homeEventDate');
            const city = document.getElementById('homeEventCity');
            const category = document.getElementById('homeEventCategory');
            const dateRange = document.getElementById('date-select');
            const pills = [...document.querySelectorAll('.status-pill')];
            const cards = [...document.querySelectorAll('.event-card')];
            const count = document.getElementById('results-count');
            const empty = document.getElementById('empty-state');
            let activeStatus = 'all';

            function applyFilters() {
                const searchTerm = search.value.trim().toLowerCase();
                const cityTerm = city.value.trim().toLowerCase();
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                const rangeEnd = new Date(today);
                if (dateRange.value === 'week') rangeEnd.setDate(rangeEnd.getDate() + 7);
                if (dateRange.value === 'month') rangeEnd.setMonth(rangeEnd.getMonth() + 1, 0);
                if (dateRange.value === 'next30') rangeEnd.setDate(rangeEnd.getDate() + 30);
                let visible = 0;

                cards.forEach((card) => {
                    const eventDate = new Date(`${card.dataset.date}T00:00:00`);
                    const text = `${card.dataset.title} ${card.dataset.venue} ${card.dataset.category}`.toLowerCase();
                    const matchesQuery = (!searchTerm || text.includes(searchTerm)) && (!cityTerm || text.includes(cityTerm));
                    const matchesCategory = !category.value || card.dataset.category === category.value;
                    const matchesDateFrom = !dateFrom.value || card.dataset.date >= dateFrom.value;
                    const matchesRange = dateRange.value === 'all' || (eventDate >= today && eventDate <= rangeEnd);
                    const matchesStatus = activeStatus === 'all' || card.dataset.status === activeStatus;
                    const show = matchesQuery && matchesCategory && matchesDateFrom && matchesRange && matchesStatus;
                    card.classList.toggle('hidden', !show);
                    if (show) visible += 1;
                });

                count.textContent = `${visible} ${visible === 1 ? 'EVENT' : 'EVENTS'} LISTED`;
                empty.classList.toggle('hidden', visible > 0);
                empty.classList.toggle('flex', visible === 0);
            }

            pills.forEach((pill) => pill.addEventListener('click', () => {
                activeStatus = pill.dataset.statusFilter;
                pills.forEach((item) => {
                    const selected = item === pill;
                    item.classList.toggle('bg-on-surface', selected);
                    item.classList.toggle('text-ink-inverse', selected);
                    item.classList.toggle('border-on-surface', selected);
                    item.classList.toggle('bg-surface', !selected);
                    item.classList.toggle('text-on-surface-variant', !selected);
                    item.classList.toggle('border-outline-variant', !selected);
                });
                applyFilters();
            }));

            [search, dateFrom, city, category, dateRange].forEach((input) => {
                input.addEventListener(input === search || input === city ? 'input' : 'change', applyFilters);
            });
            document.getElementById('clear-filters-btn').addEventListener('click', () => {
                form.reset();
                pills[0].click();
            });
        })();
    </script>
    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
