<?php
/**
 * Browse Events - Public Page
 * Event Management System 007
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Browse Events - Event Management System';
header('Cache-Control: public, max-age=30, stale-while-revalidate=120');

// Get search/filter parameters
$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
$search = mb_substr($search, 0, 120);
$dateFrom = is_string($_GET['date_from'] ?? null) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $_GET['date_from']) ? $_GET['date_from'] : '';
$dateTo = is_string($_GET['date_to'] ?? null) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $_GET['date_to']) ? $_GET['date_to'] : '';
$category = is_string($_GET['category'] ?? null) ? $_GET['category'] : '';
$city = is_string($_GET['city'] ?? null) ? trim($_GET['city']) : '';
$sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : 'date_asc';
$categories = getEventCategories();
if (!in_array($category, $categories, true)) $category = '';
if (strlen($city) > 100) $city = substr($city, 0, 100);
if (!in_array($sort, ['date_asc', 'price_asc', 'price_desc'], true)) $sort = 'date_asc';
$hasActiveFilters = $search !== '' || $category !== '' || $city !== '' || $dateFrom !== '' || $dateTo !== '';
$categoryIconPaths = [
    'Arts & Culture' => 'm12 3 2.8 5.7L21 12l-6.2 3.3L12 21l-2.8-5.7L3 12l6.2-3.3L12 3Z',
    'Community' => 'M16 20v-1.5a4.5 4.5 0 0 0-4.5-4.5h-3A4.5 4.5 0 0 0 4 18.5V20m6-9a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm6-6.5a3.5 3.5 0 0 1 0 6.8m2 3.2a4.5 4.5 0 0 1 3 4.3V20',
    'Food & Drink' => 'M7 3v7m4-7v7M7 7h4m-2 3v11m8-18v18m0-18c2.2 2.2 3 5.3 3 8h-3',
    'Health & Wellness' => 'M12 21s-8-4.5-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.5-8 11-8 11Zm0-13v6m-3-3h6',
    'Learning' => 'M3 5.5A2.5 2.5 0 0 1 5.5 3H20v17H5.5A2.5 2.5 0 0 1 3 17.5v-12ZM3 16a2.5 2.5 0 0 1 2.5-2.5H20M8 7h7m-7 3h7',
    'Music' => 'M9 18V5l12-2v13M9 18a3 3 0 1 1-3-3 3 3 0 0 1 3 3Zm12-2a3 3 0 1 1-3-3 3 3 0 0 1 3 3Z',
    'Nightlife' => 'M20.5 15.5A8.5 8.5 0 0 1 8.5 3.5 8.5 8.5 0 1 0 20.5 15.5ZM17 3v4m-2-2h4',
    'Sports' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm-6.4 2.7 12.8 12.6M18.5 5.5 5.7 18.3M3.3 9h17.4M3.3 15h17.4',
    'Technology' => 'M8 3H4v4m12-4h4v4M8 21H4v-4m12 4h4v-4M7 8h10v8H7zM10 11h4m-4 2h4',
    'Other' => 'm12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3Zm7 12 .9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15Z',
];
$categoryFilterParams = array_filter(
    ['search' => $search, 'city' => $city, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'sort' => $sort],
    static fn($value) => $value !== ''
);
$allCategoriesUrl = getBaseUrl() . 'browse_events.php' . ($categoryFilterParams ? '?' . http_build_query($categoryFilterParams) : '');

// Build query
$whereConditions = ["e.event_status = 'published'", "e.event_date > CURRENT_TIMESTAMP", "EXISTS (SELECT 1 FROM Organizers_007 approved_org WHERE approved_org.organizer_id = e.organizer_id AND approved_org.approval_status = 'approved')"];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "(e.event_name ILIKE ? OR e.event_description ILIKE ? OR e.event_category ILIKE ? OR EXISTS (SELECT 1 FROM Venues_007 sv WHERE sv.venue_id = e.venue_id AND sv.city ILIKE ?))";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($category !== '') {
    $whereConditions[] = 'e.event_category = ?';
    $params[] = $category;
}

if ($city !== '') {
    $whereConditions[] = 'EXISTS (SELECT 1 FROM Venues_007 cv WHERE cv.venue_id = e.venue_id AND cv.city ILIKE ?)';
    $params[] = '%' . $city . '%';
}

if (!empty($dateFrom)) {
    $whereConditions[] = "e.event_date >= ?";
    $params[] = $dateFrom . ' 00:00:00';
}

if (!empty($dateTo)) {
    $whereConditions[] = "e.event_date <= ?";
    $params[] = $dateTo . ' 23:59:59';
}

$whereClause = implode(" AND ", $whereConditions);

// Get events with pagination
$page = min(100000, max(1, (int)($_GET['page'] ?? 1)));
$perPage = 9;
$offset = ($page - 1) * $perPage;

try {
    $totalEvents = fetchOne("SELECT COUNT(*) as count FROM Events_007 e WHERE $whereClause", $params)['count'] ?? 0;
    
    $events = fetchAll("
        SELECT e.*, o.full_name as organizer_name, v.venue_name, v.city,
               (e.max_capacity - (SELECT COUNT(*) FROM Tickets_007 WHERE event_id = e.event_id AND ticket_status NOT IN ('cancelled', 'expired'))) as available_tickets
        FROM Events_007 e
        INNER JOIN Organizers_007 o ON e.organizer_id = o.organizer_id
        INNER JOIN Venues_007 v ON e.venue_id = v.venue_id
        WHERE $whereClause
        ORDER BY " . ($sort === 'price_asc' ? 'e.ticket_price ASC, e.event_date ASC' : ($sort === 'price_desc' ? 'e.ticket_price DESC, e.event_date ASC' : 'e.event_date ASC')) . "
        LIMIT $perPage OFFSET $offset
    ", $params);
    $loadError = false;
} catch (Exception $e) {
    $totalEvents = 0;
    $events = [];
    $loadError = true;
}

$totalPages = ceil($totalEvents / $perPage);
$showFeaturedEvents = $page === 1 && !$hasActiveFilters && $sort === 'date_asc' && count($events) > 3;
$browseEvents = $showFeaturedEvents ? array_slice($events, 3) : $events;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Browse upcoming events by date, place and category on EventMS.">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link href="<?php echo getAssetUrl('css/style.css'); ?>" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <!-- Main Content -->
    <main id="main-content" class="py-5 browse-page">
        <div class="container">
            <section class="discovery-hero" aria-labelledby="browse-heading">
                <div class="discovery-hero-copy">
                    <h1 id="browse-heading">Find your next<br><span>favorite thing.</span></h1>
                    <p>Live music, campus festivals, tech meetups, and nights worth remembering — all happening near you.</p>
                </div>
                <div class="discovery-hero-art" aria-hidden="true">
                    <span class="discovery-hero-art__spark discovery-hero-art__spark--one">✳</span>
                    <span class="discovery-hero-art__spark discovery-hero-art__spark--two">✦</span>
                    <div class="discovery-hero-ticket">
                        <svg viewBox="0 0 48 48" fill="none"><path d="M12 8v32m24-32v32M12 13h24M12 35h24M20 20v8m8-8v8" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/><circle cx="24" cy="24" r="3" fill="currentColor"/></svg>
                        <span>GOOD PLANS<br>START HERE</span>
                    </div>
                    <span class="discovery-hero-art__note">MAKE IT A NIGHT ✦</span>
                </div>
            </section>

            <form method="GET" class="browse-searchbar mb-4" role="search">
                <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?php echo htmlspecialchars($category, ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort, ENT_QUOTES, 'UTF-8'); ?>">
                <label class="browse-searchbar__field browse-searchbar__what" for="event-search">
                    <span>What</span>
                    <input id="event-search" type="search" name="search" placeholder="Artist, event, or vibe" value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
                </label>
                <label class="browse-searchbar__field browse-searchbar__where" for="event-city">
                    <span>Where</span>
                    <input id="event-city" type="search" name="city" placeholder="Any city" value="<?php echo htmlspecialchars($city, ENT_QUOTES, 'UTF-8'); ?>">
                </label>
                <div class="browse-searchbar__field browse-searchbar__when">
                    <span>When</span>
                    <div class="browse-searchbar__dates">
                        <label for="date-from"><span class="visually-hidden">From</span><input id="date-from" type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom, ENT_QUOTES, 'UTF-8'); ?>"></label>
                        <span aria-hidden="true">–</span>
                        <label for="date-to"><span class="visually-hidden">To</span><input id="date-to" type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo, ENT_QUOTES, 'UTF-8'); ?>"></label>
                    </div>
                </div>
                <button type="submit" class="browse-searchbar__submit">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="2"/><path d="m16 16 4.5 4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <span>Search</span>
                </button>
            </form>

            <nav id="event-category" class="category-filter-pills mb-4" aria-label="Filter events by category">
                <a class="category-filter-pill <?php echo $category === '' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($allCategoriesUrl, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $category === '' ? 'aria-current="page"' : ''; ?>>
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg><span>All events</span>
                </a>
                <?php foreach ($categories as $categoryOption): ?>
                    <a class="category-filter-pill <?php echo $category === $categoryOption ? 'active' : ''; ?>" href="<?php echo getBaseUrl(); ?>browse_events.php?<?php echo htmlspecialchars(http_build_query(array_merge($categoryFilterParams, ['category' => $categoryOption])), ENT_QUOTES, 'UTF-8'); ?>" <?php echo $category === $categoryOption ? 'aria-current="page"' : ''; ?>>
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="<?php echo htmlspecialchars($categoryIconPaths[$categoryOption] ?? $categoryIconPaths['Other'], ENT_QUOTES, 'UTF-8'); ?>" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span><?php echo htmlspecialchars($categoryOption, ENT_QUOTES, 'UTF-8'); ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="events-results-header mb-3">
                <div>
                    <h2><?php echo $totalEvents ? number_format((int)$totalEvents) . ' events to explore' : 'Find your next plan'; ?></h2>
                    <p><?php echo $totalEvents ? 'Big nights, new ideas, and good people are out there.' : 'Fresh experiences are just around the corner.'; ?></p>
                </div>
                <?php if ($search !== '' || $category !== '' || $city !== '' || $dateFrom !== '' || $dateTo !== ''): ?><a class="clear-filters-link" href="<?php echo getBaseUrl(); ?>browse_events.php">Reset filters</a><?php endif; ?>
                <form method="GET" class="browse-sort" aria-label="Sort events">
                    <?php foreach (['search' => $search, 'city' => $city, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'category' => $category] as $filterName => $filterValue): ?>
                        <?php if ($filterValue !== ''): ?><input type="hidden" name="<?php echo htmlspecialchars($filterName, ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo htmlspecialchars($filterValue, ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
                    <?php endforeach; ?>
                    <label for="event-sort">Sort by</label>
                    <select id="event-sort" name="sort">
                        <option value="date_asc" <?php echo $sort === 'date_asc' ? 'selected' : ''; ?>>Soonest</option>
                        <option value="price_asc" <?php echo $sort === 'price_asc' ? 'selected' : ''; ?>>Price: low to high</option>
                        <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>Price: high to low</option>
                    </select>
                    <button type="submit">Apply</button>
                </form>
            </div>

            <?php if ($showFeaturedEvents): ?>
                <section class="happening-soon" aria-labelledby="happening-soon-heading">
                    <div class="happening-soon__heading">
                        <div><p class="section-eyebrow">Good things coming up</p><h2 id="happening-soon-heading">Happening soon</h2></div>
                        <span>Pick a plan. Make a memory.</span>
                    </div>
                    <div class="row g-3">
                        <?php $usedFeaturedImages = []; foreach (array_slice($events, 0, 3) as $featuredEvent):
                            $featuredImage = getUniqueEventImageUrl($featuredEvent['event_id'], $featuredEvent['cover_image_path'] ?? null, $usedFeaturedImages, $featuredEvent['event_category'] ?? null);
                            $featuredTimestamp = strtotime((string)$featuredEvent['event_date']);
                            $featuredPrice = (float)$featuredEvent['ticket_price'] <= 0 ? 'Free' : 'GHS ' . number_format((float)$featuredEvent['ticket_price'], 2);
                        ?>
                            <div class="col-md-4">
                                <a class="featured-event-card" href="<?php echo getBaseUrl(); ?>event_details.php?event_id=<?php echo (int)$featuredEvent['event_id']; ?>">
                                    <div class="featured-event-card__art">
                                        <?php if ($featuredImage !== ''): ?>
<img src="<?php echo htmlspecialchars($featuredImage, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars((string)($featuredEvent['event_name'] ?? 'Featured event'), ENT_QUOTES, 'UTF-8'); ?>" width="480" height="270" loading="lazy" decoding="async">
                                        <?php else: ?>
                                            <span class="featured-event-card__fallback" aria-hidden="true"></span>
                                        <?php endif; ?>
                                        <span class="featured-event-card__badge">Happening soon</span>
                                    </div>
                                    <div class="featured-event-card__copy">
                                        <time datetime="<?php echo htmlspecialchars(date('c', $featuredTimestamp), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(strtoupper(date('D, M j · g:i A', $featuredTimestamp)), ENT_QUOTES, 'UTF-8'); ?></time>
                                        <h3><?php echo htmlspecialchars($featuredEvent['event_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                        <p><?php echo htmlspecialchars($featuredEvent['venue_name'] . ' · ' . $featuredEvent['city'], ENT_QUOTES, 'UTF-8'); ?></p>
                                        <strong><?php echo htmlspecialchars($featuredPrice, ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <h2 class="browse-grid-heading">More events to explore</h2>
            <?php endif; ?>

            <!-- Events Grid -->
            <div class="row g-4" data-loading-region="cards">
                <?php if ($loadError): ?>
                    <div class="col-12"><div class="backend-error-state" role="alert"><strong>Events could not be loaded.</strong><p class="mb-2">The connection may be unavailable or taking too long. Please try again.</p><a href="<?php echo getBaseUrl(); ?>browse_events.php">Reload events</a></div></div>
                <?php elseif (empty($events)): ?>
                    <div class="col-12">
                        <div class="empty-state discovery-empty-state">
                            <span class="discovery-empty-illustration" aria-hidden="true">
                                <svg viewBox="0 0 96 96" fill="none"><circle cx="48" cy="48" r="38" fill="currentColor" opacity=".12"/><path d="M31 25h34a5 5 0 0 1 5 5v38a5 5 0 0 1-5 5H31a5 5 0 0 1-5-5V30a5 5 0 0 1 5-5Z" fill="#fff" stroke="currentColor" stroke-width="3"/><path d="M39 42h18m-18 10h12m-12 10h9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/><path d="m68 20 2.5 5.5L76 28l-5.5 2.5L68 36l-2.5-5.5L60 28l5.5-2.5L68 20Z" fill="#F97316"/></svg>
                            </span>
                            <div class="discovery-empty-copy">
                                <p class="section-eyebrow">Search results</p>
                                <h3>No events found this time</h3>
                                <p>Try a different search or pick a category to uncover something new.</p>
                                <div class="discovery-empty-actions">
                                    <a href="<?php echo getBaseUrl(); ?>browse_events.php" class="btn btn-primary">Reset filters</a>
                                    <?php foreach (array_intersect(['Music', 'Nightlife', 'Food & Drink', 'Arts & Culture'], $categories) as $popularCategory): ?>
                                        <a class="discovery-quick-link" href="<?php echo getBaseUrl(); ?>browse_events.php?<?php echo htmlspecialchars(http_build_query(['category' => $popularCategory]), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($popularCategory, ENT_QUOTES, 'UTF-8'); ?></a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php $usedBrowseImages = $usedFeaturedImages ?? []; foreach ($browseEvents as $event):
                        $eventCardImage = getUniqueEventImageUrl($event['event_id'], $event['cover_image_path'] ?? null, $usedBrowseImages, $event['event_category'] ?? null);
                        $eventTimestamp = strtotime((string)$event['event_date']);
                        $eventDaysAway = (int)floor(($eventTimestamp - strtotime('today')) / 86400);
                        $eventAvailable = max(0, (int)($event['available_tickets'] ?? 0));
                        $eventCapacity = max(0, (int)($event['max_capacity'] ?? 0));
                        $eventFewTickets = $eventAvailable > 0 && $eventCapacity > 0 && $eventAvailable <= min(10, (int)ceil($eventCapacity * 0.1));
                        $eventCategory = trim((string)($event['event_category'] ?? 'Other'));
                        if ($eventCategory === '') $eventCategory = 'Other';
                        $eventCategoryClass = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $eventCategory), '-'));
                        $eventCategoryIcon = $categoryIconPaths[$eventCategory] ?? $categoryIconPaths['Other'];
                        $eventDetailsUrl = getBaseUrl() . 'event_details.php?event_id=' . (int)$event['event_id'];
                    ?>
                        <div class="col-xl-4 col-md-6">
                            <article class="card h-100 border-0 shadow-sm event-card">
                                <div class="event-card-media">
                                    <a class="event-card-cover-link" href="<?php echo htmlspecialchars($eventDetailsUrl, ENT_QUOTES, 'UTF-8'); ?>" aria-label="View event: <?php echo htmlspecialchars($event['event_name'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php if ($eventCardImage !== ''): ?>
                                            <img class="event-card-image" src="<?php echo htmlspecialchars($eventCardImage, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($event['event_name'], ENT_QUOTES, 'UTF-8'); ?>" width="640" height="360" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                        <?php else: ?>
                                            <span class="event-card-fallback event-card-fallback--<?php echo htmlspecialchars($eventCategoryClass, ENT_QUOTES, 'UTF-8'); ?>" role="img" aria-label="Colorful <?php echo htmlspecialchars($eventCategory, ENT_QUOTES, 'UTF-8'); ?> event artwork">
                                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="<?php echo htmlspecialchars($eventCategoryIcon, ENT_QUOTES, 'UTF-8'); ?>" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            </span>
                                        <?php endif; ?>
                                    </a>
                                    <span class="event-category-overlay">
                                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="<?php echo htmlspecialchars($eventCategoryIcon, ENT_QUOTES, 'UTF-8'); ?>" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        <?php echo htmlspecialchars($eventCategory, ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                    <a class="event-card-save" href="<?php echo htmlspecialchars($eventDetailsUrl . (isLoggedIn() && hasRole('attendee') ? '#event-save' : ''), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo isLoggedIn() && hasRole('attendee') ? 'Save ' . htmlspecialchars($event['event_name'], ENT_QUOTES, 'UTF-8') . ' to favorites' : 'View ' . htmlspecialchars($event['event_name'], ENT_QUOTES, 'UTF-8') . ' details'; ?>">
                                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20.8 8.7c0 5.1-8.8 10.1-8.8 10.1S3.2 13.8 3.2 8.7A4.7 4.7 0 0 1 12 6.1a4.7 4.7 0 0 1 8.8 2.6Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                                    </a>
                                    <?php if ($eventDaysAway >= 0 && $eventDaysAway <= 7): ?><span class="home-event-timing">This week</span><?php endif; ?>
                                </div>
                                <div class="card-body">
                                    <p class="event-card-date">
                                        <time datetime="<?php echo htmlspecialchars(date('c', $eventTimestamp), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(strtoupper(date('D, M j', $eventTimestamp) . ' · ' . date('g:i A', $eventTimestamp)), ENT_QUOTES, 'UTF-8'); ?></time>
                                    </p>
                                    <h2 class="card-title"><a href="<?php echo htmlspecialchars($eventDetailsUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($event['event_name'], ENT_QUOTES, 'UTF-8'); ?></a></h2>
                                    <p class="event-card-location">
                                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Zm-5 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>
                                        <span><?php echo htmlspecialchars($event['venue_name'] . ' · ' . $event['city'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </p>
                                    <p class="event-card-description"><?php echo htmlspecialchars(truncateText($event['event_description'] ?? '', 100), ENT_QUOTES, 'UTF-8'); ?></p>
                                </div>
                                <div class="card-footer event-card-footer">
                                    <div class="event-card-footer__meta">
                                        <span class="event-card-price"><?php echo (float)$event['ticket_price'] <= 0 ? 'Free' : 'GHS ' . number_format((float)$event['ticket_price'], 2); ?></span>
                                        <span class="event-card-host">Hosted by <?php echo htmlspecialchars($event['organizer_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                    <a href="<?php echo htmlspecialchars($eventDetailsUrl, ENT_QUOTES, 'UTF-8'); ?>" class="event-card-cta"><?php echo $eventAvailable > 0 ? 'Get tickets' : 'Sold out'; ?><span aria-hidden="true">→</span></a>
                                </div>
                            </article>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <nav aria-label="Page navigation" class="mt-4">
                    <ul class="pagination justify-content-center mb-0">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            <?php endif; ?>
            
            <p class="text-center text-muted mt-2">
                Showing <?php echo count($events); ?> of <?php echo $totalEvents; ?> events
            </p>
        </div>
    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
