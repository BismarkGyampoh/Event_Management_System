<?php
/**
 * Home Page
 * Event Management System 007
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'EventMS | Events around Tarkwa & Takoradi';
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
$homeFeaturedEvent = $trendingEvents[0] ?? ($upcomingEvents[0] ?? null);
$homeFeaturedEventId = $homeFeaturedEvent ? (int)$homeFeaturedEvent['event_id'] : null;
$homeEventCards = [];
foreach ($events as $homeEvent) {
    if ((int)$homeEvent['event_id'] !== $homeFeaturedEventId) {
        $homeEventCards[] = $homeEvent;
    }
}
$homeCategoryCounts = [];
foreach ($events as $homeCategoryEvent) {
    $homeCategoryName = (string)($homeCategoryEvent['event_category'] ?? 'Other');
    $homeCategoryCounts[$homeCategoryName] = ($homeCategoryCounts[$homeCategoryName] ?? 0) + 1;
}
$categoryPhotos = [
    'Arts & Culture' => 'photo-1579783902614-a3fb3927b6a5',
    'Community' => 'photo-1511632765486-a01980e01a18',
    'Food & Drink' => 'photo-1555939594-58d7cb561ad1',
    'Health & Wellness' => 'photo-1545389336-cf090694435e',
    'Learning' => 'photo-1524178232363-1fb2b075b655',
    'Music' => 'photo-1516280440614-37939bbacd81',
    'Nightlife' => 'photo-1514525253161-7a46d19cd819',
    'Sports' => 'photo-1461896836934-ffe607ba8211',
    'Technology' => 'photo-1519389950473-47ba0277781c',
    'Other' => 'photo-1511795409834-ef04bbd61622',
];
foreach ($categoryPhotos as $categoryPhotoId) {
    $usedHomeImages[] = 'https://images.unsplash.com/' . $categoryPhotoId . '?auto=format&fit=crop&w=1200&q=80';
}
$homeEditorialPhotoIds = [
    'photo-1506157786151-b8491531f063', 'photo-1492684223066-81342ee5ff30', 'photo-1470229722913-7c0e2dbbafd3',
    'photo-1531123897727-8f129e1688ce', 'photo-1500648767791-00dcc994a43e', 'photo-1534528741775-53994a69daeb',
    'photo-1507504031003-b417219a0fde', 'photo-1517486808906-6ca8b3f04846',
    'photo-1501386761578-eac5c94b800a', 'photo-1414235077428-338989a2e8c0', 'photo-1529156069898-49953e39b3ac',
    'photo-1577083552431-6e5fd01aa342', 'photo-1506126613408-eca07ce68773', 'photo-1531482615713-2afd69097998',
];
foreach ($homeEditorialPhotoIds as $editorialPhotoId) {
    $usedHomeImages[] = 'https://images.unsplash.com/' . $editorialPhotoId . '?auto=format&fit=crop&w=1200&q=80';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="description" content="Find campus events, church gatherings, live music, food pop-ups and more around Tarkwa and Takoradi with EventMS.">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link href="<?php echo getAssetUrl('css/style.css'); ?>" rel="stylesheet">
    <link rel="icon" type="image/svg+xml" href="<?php echo getAssetUrl('favicon.svg'); ?>">
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <main id="main-content" class="home-page">
        <div class="wrap home-page__inner">
            <section class="home-hero" aria-labelledby="directory-heading">
                <div class="home-hero__copy">
                    <p class="home-eyebrow"><span aria-hidden="true"></span> Good plans start close to home</p>
                    <h1 id="directory-heading">Find your people. Make <em>a plan<svg class="hero-squiggle" viewBox="0 0 180 14" preserveAspectRatio="none" aria-hidden="true"><path d="M3 9C34 2 57 13 87 7s55-6 90 0"/></svg></em></h1>
                    <p class="home-hero__intro">From UMaT campus talks to live music by the coast, find something worth getting out for in Tarkwa and Takoradi.</p>
                    <a class="button" href="<?php echo getBaseUrl(); ?>browse_events.php">Explore all events <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-7-7 7 7-7 7"/></svg></a>
                </div>
                <div class="home-hero__art">
                    <figure class="hero-photo hero-photo--main"><img src="https://images.unsplash.com/photo-1506157786151-b8491531f063?auto=format&amp;fit=crop&amp;w=1200&amp;q=80" alt="Concert crowd gathered under warm lights at an outdoor music event" width="1200" height="900" fetchpriority="high" decoding="async"><figcaption class="hero-photo-caption">Saturday night, sorted.</figcaption></figure>
                    <figure class="hero-photo hero-photo--side"><img src="https://images.unsplash.com/photo-1492684223066-81342ee5ff30?auto=format&amp;fit=crop&amp;w=800&amp;q=80" alt="Friends meeting at a lively evening event" width="800" height="900" fetchpriority="high" decoding="async"></figure>
                    <figure class="hero-photo hero-photo--lower"><img src="https://images.unsplash.com/photo-1470229722913-7c0e2dbbafd3?auto=format&amp;fit=crop&amp;w=800&amp;q=80" alt="Musician performing on a small stage for a local crowd" width="800" height="650" fetchpriority="high" decoding="async"></figure>
                </div>
            </section>

            <section class="home-search-section" aria-labelledby="search-heading">
                <div class="home-search-heading">
                    <div>
                        <p class="section-eyebrow">Find your kind of fun</p>
                        <h2 id="search-heading">What are you in the mood for?</h2>
                    </div>
                    <p>Search by what you love, when you’re free, or where you want to go.</p>
                </div>
                <div class="home-search-panel">
                    <form id="filter-form" class="home-filter-form" action="<?php echo getBaseUrl(); ?>browse_events.php" method="GET" role="search">
                        <div class="home-filter-field home-filter-field--search">
                            <label for="homeEventSearch">What sounds good?</label>
                            <input id="homeEventSearch" type="search" name="search" placeholder="Music, campus, food…">
                        </div>
                        <div class="home-filter-field">
                            <label for="homeEventCity">City</label>
                            <input id="homeEventCity" type="search" name="city" placeholder="Tarkwa or Takoradi">
                        </div>
                        <div class="home-filter-field">
                            <label for="homeEventDate">From date</label>
                            <input id="homeEventDate" type="date" name="date_from">
                        </div>
                        <div class="home-filter-field">
                            <label for="homeEventCategory">Category</label>
                            <select id="homeEventCategory" name="category">
                                <option value="">Any category</option>
                                <?php foreach (getEventCategories() as $homeCategory): ?>
                                    <option value="<?php echo htmlspecialchars($homeCategory, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($homeCategory, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="button home-search-button">Find events <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-7-7 7 7-7 7"/></svg></button>
                        <div class="home-filter-controls">
                            <div class="home-availability" role="group" aria-label="Filter by availability status">
                                <span class="home-availability__label">Availability</span>
                                <button type="button" data-status-filter="all" aria-pressed="true" class="status-pill is-active">All</button>
                                <button type="button" data-status-filter="upcoming" aria-pressed="false" class="status-pill">Available</button>
                                <button type="button" data-status-filter="soldout" aria-pressed="false" class="status-pill">Sold out</button>
                            </div>
                            <div class="home-filter-field home-date-range">
                                <label for="date-select">Date range</label>
                                <select id="date-select">
                                    <option value="all">Any date</option>
                                    <option value="week">Next 7 days</option>
                                    <option value="month">This month</option>
                                    <option value="next30">Next 30 days</option>
                                </select>
                            </div>
                            <div class="home-filter-actions">
                                <button id="clear-filters-btn" type="button" class="home-clear-button">Clear filters</button>
                            </div>
                        </div>
                    </form>
                </div>
            </section>

            <section id="popular-categories" class="home-category-strip" aria-labelledby="categories-heading">
                <div class="home-section-heading">
                    <div><p class="section-eyebrow">Choose your atmosphere</p><h2 id="categories-heading">Browse by category</h2></div>
                    <a class="clear-filters-link" href="<?php echo getBaseUrl(); ?>browse_events.php">See all events</a>
                </div>
                <nav class="category-grid" aria-label="Event categories">
                    <?php foreach (getEventCategories() as $homeCategory): $categoryPhotoId = $categoryPhotos[$homeCategory] ?? $categoryPhotos['Other']; ?>
                        <a class="category-tile" href="<?php echo getBaseUrl(); ?>browse_events.php?category=<?php echo rawurlencode($homeCategory); ?>">
                            <img class="category-tile__image" src="https://images.unsplash.com/<?php echo htmlspecialchars($categoryPhotoId, ENT_QUOTES, 'UTF-8'); ?>?auto=format&amp;fit=crop&amp;w=900&amp;q=80" alt="<?php echo htmlspecialchars($homeCategory, ENT_QUOTES, 'UTF-8'); ?> event gathering" width="900" height="700" loading="lazy" decoding="async">
                            <span class="category-tile__name"><svg class="category-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.5 14.6 9l6.1.9-4.4 4.3 1 6.1-5.3-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3.5Z"/></svg><?php echo htmlspecialchars($homeCategory, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="category-count"><?php echo (int)($homeCategoryCounts[$homeCategory] ?? 0); ?> events listed</span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </section>

            <?php if ($homeFeaturedEvent):
                $featuredId = (int)$homeFeaturedEvent['event_id'];
                $featuredTitle = (string)($homeFeaturedEvent['event_name'] ?? '');
                $featuredCategory = (string)($homeFeaturedEvent['event_category'] ?? 'Other');
                $featuredTimestamp = strtotime((string)$homeFeaturedEvent['event_date']);
                $featuredDate = date('Y-m-d', $featuredTimestamp);
                $featuredDaysAway = (int)floor(($featuredTimestamp - strtotime('today')) / 86400);
                $featuredAvailable = max(0, (int)($homeFeaturedEvent['available_tickets'] ?? 0));
                $featuredCapacity = max(0, (int)($homeFeaturedEvent['max_capacity'] ?? 0));
                $featuredStatus = $featuredAvailable > 0 ? 'upcoming' : 'soldout';
                $featuredPrice = (float)($homeFeaturedEvent['ticket_price'] ?? 0);
                $featuredVenue = (string)($homeFeaturedEvent['venue_name'] ?? '') . ' · ' . (string)($homeFeaturedEvent['city'] ?? '');
                $featuredImage = getUniqueEventImageUrl($featuredId, $homeFeaturedEvent['cover_image_path'] ?? null, $usedHomeImages, $featuredCategory);
                $featuredIsTrending = (int)($homeFeaturedEvent['recent_ticket_sales'] ?? 0) > 0;
                $featuredFewTickets = $featuredAvailable > 0 && $featuredCapacity > 0 && $featuredAvailable <= min(10, (int)ceil($featuredCapacity * 0.1));
            ?>
                <section class="home-featured-section" aria-labelledby="featured-heading">
                    <div class="home-section-heading">
                        <div>
                            <p class="section-eyebrow"><?php echo $featuredIsTrending ? 'Getting noticed this month' : 'A plan worth making'; ?></p>
                            <h2 id="featured-heading"><?php echo $featuredIsTrending ? 'Trending now' : 'Up next'; ?></h2>
                        </div>
                        <?php if ($featuredIsTrending): ?><span class="home-featured-live"><span aria-hidden="true"></span> Popular right now</span><?php endif; ?>
                    </div>
                    <article class="home-event-card home-filterable-event home-featured-event"
                        data-title="<?php echo htmlspecialchars($featuredTitle, ENT_QUOTES, 'UTF-8'); ?>"
                        data-category="<?php echo htmlspecialchars($featuredCategory, ENT_QUOTES, 'UTF-8'); ?>"
                        data-date="<?php echo htmlspecialchars($featuredDate, ENT_QUOTES, 'UTF-8'); ?>"
                        data-status="<?php echo htmlspecialchars($featuredStatus, ENT_QUOTES, 'UTF-8'); ?>"
                        data-venue="<?php echo htmlspecialchars($featuredVenue, ENT_QUOTES, 'UTF-8'); ?>"
                        data-featured-event>
                        <div class="home-event-card__media home-featured-event__media">
                            <img src="<?php echo htmlspecialchars($featuredImage, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars('Photography for ' . $featuredTitle, ENT_QUOTES, 'UTF-8'); ?>" width="1200" height="900" loading="lazy" decoding="async">
                            <a class="home-save-link" href="<?php echo htmlspecialchars(getBaseUrl() . 'event_details.php?event_id=' . $featuredId . (isLoggedIn() && hasRole('attendee') ? '#event-save' : ''), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(isLoggedIn() && hasRole('attendee') ? 'Save ' . $featuredTitle . ' to favorites' : 'View ' . $featuredTitle . ' details', ENT_QUOTES, 'UTF-8'); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 8.7c0 5.1-8.8 10.1-8.8 10.1S3.2 13.8 3.2 8.7A4.7 4.7 0 0 1 12 6.1a4.7 4.7 0 0 1 8.8 2.6Z"/></svg></a>
                            <time datetime="<?php echo htmlspecialchars($featuredDate, ENT_QUOTES, 'UTF-8'); ?>" class="home-event-date"><?php echo htmlspecialchars(date('M d', $featuredTimestamp), ENT_QUOTES, 'UTF-8'); ?></time>
                            <span class="home-event-category home-event-category--overlay"><?php echo htmlspecialchars($featuredCategory, ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php if ($featuredDaysAway >= 0 && $featuredDaysAway <= 7): ?><span class="home-event-timing">This week</span><?php endif; ?>
                        </div>
                        <div class="home-featured-event__content">
                            <div class="home-event-card__meta">
                                <span class="home-event-category"><?php echo htmlspecialchars($featuredCategory, ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php if ($featuredIsTrending): ?><span class="home-trending-tag"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 17 10 12l3 3 6-7M13 8h6v6"/></svg> Trending</span><?php endif; ?>
                            </div>
                            <h3><?php echo htmlspecialchars($featuredTitle, ENT_QUOTES, 'UTF-8'); ?></h3>
                            <p class="home-featured-event__venue"><?php echo htmlspecialchars($featuredVenue, ENT_QUOTES, 'UTF-8'); ?></p>
                            <p class="home-event-card__byline">Hosted by <?php echo htmlspecialchars((string)($homeFeaturedEvent['organizer_name'] ?? 'Event organizer'), ENT_QUOTES, 'UTF-8'); ?></p>
                            <div class="home-featured-event__details">
                                <span><?php echo htmlspecialchars(date('l, M j', $featuredTimestamp), ENT_QUOTES, 'UTF-8'); ?></span>
                                <strong><?php echo htmlspecialchars($featuredPrice <= 0 ? 'Free' : formatCurrency($featuredPrice), ENT_QUOTES, 'UTF-8'); ?></strong>
                            </div>
                            <div class="home-featured-event__footer">
                                <span class="home-featured-event__availability">
                                    <?php if ($featuredAvailable <= 0): ?>
                                        Sold out
                                    <?php elseif ($featuredFewTickets): ?>
                                        Few tickets left · <?php echo $featuredAvailable; ?> remaining
                                    <?php else: ?>
                                        <?php echo $featuredAvailable; ?> tickets available
                                    <?php endif; ?>
                                </span>
                                <a class="button" href="<?php echo htmlspecialchars(getBaseUrl() . 'event_details.php?event_id=' . $featuredId, ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo $featuredAvailable > 0 ? 'View event' : 'View details'; ?> <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
                                </a>
                            </div>
                        </div>
                    </article>
                </section>
            <?php endif; ?>

            <section id="browse-events" class="home-events-section" aria-labelledby="events-heading">
                <?php if ($homeLoadError): ?>
                    <div class="home-error-state" role="alert">Events could not be loaded. Please try again later.</div>
                <?php endif; ?>
                <div class="home-events-heading">
                    <div>
                        <p class="section-eyebrow">A little inspiration</p>
                        <h2 id="events-heading">Upcoming events</h2>
                    </div>
                    <span id="results-count" aria-live="polite" class="home-results-count"><?php echo htmlspecialchars((string)count($events), ENT_QUOTES, 'UTF-8'); ?> EVENTS LISTED</span>
                </div>
                <div id="events-grid" class="home-events-grid">
                    <?php foreach ($homeEventCards as $event):
                        $eventId = (int)$event['event_id'];
                        $eventTitle = (string)($event['event_name'] ?? '');
                        $eventCategory = (string)($event['event_category'] ?? 'Other');
                        $eventTimestamp = strtotime($event['event_date']);
                        $eventDateValue = date('Y-m-d', $eventTimestamp);
                        $eventDaysAway = (int)floor(($eventTimestamp - strtotime('today')) / 86400);
                        $eventAvailableSeats = max(0, (int)($event['available_tickets'] ?? 0));
                        $eventCapacity = max(0, (int)($event['max_capacity'] ?? 0));
                        $eventFewTickets = $eventAvailableSeats > 0 && $eventCapacity > 0 && $eventAvailableSeats <= min(10, (int)ceil($eventCapacity * 0.1));
                        $eventStatus = $eventAvailableSeats > 0 ? 'upcoming' : 'soldout';
                        $eventIsTrending = (int)($event['recent_ticket_sales'] ?? 0) > 0;
                        $eventPrice = (float)($event['ticket_price'] ?? 0);
                        $eventVenue = (string)($event['venue_name'] ?? '') . ' · ' . (string)($event['city'] ?? '');
                        $eventCardImage = getUniqueEventImageUrl($eventId, $event['cover_image_path'] ?? null, $usedHomeImages, $eventCategory);
                    ?>
                        <article class="home-event-card home-filterable-event"
                            data-event-id="<?php echo htmlspecialchars((string)$eventId, ENT_QUOTES, 'UTF-8'); ?>"
                            data-title="<?php echo htmlspecialchars($eventTitle, ENT_QUOTES, 'UTF-8'); ?>"
                            data-category="<?php echo htmlspecialchars($eventCategory, ENT_QUOTES, 'UTF-8'); ?>"
                            data-date="<?php echo htmlspecialchars($eventDateValue, ENT_QUOTES, 'UTF-8'); ?>"
                            data-status="<?php echo htmlspecialchars($eventStatus, ENT_QUOTES, 'UTF-8'); ?>"
                            data-venue="<?php echo htmlspecialchars($eventVenue, ENT_QUOTES, 'UTF-8'); ?>"
                            data-price="<?php echo htmlspecialchars(number_format($eventPrice, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                            data-seats-left="<?php echo htmlspecialchars((string)$eventAvailableSeats, ENT_QUOTES, 'UTF-8'); ?>"
                            data-seats-total="<?php echo htmlspecialchars((string)$eventCapacity, ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="home-event-card__media">
                                <img src="<?php echo htmlspecialchars($eventCardImage, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars('Photography for ' . $eventTitle, ENT_QUOTES, 'UTF-8'); ?>" width="900" height="600" loading="lazy" decoding="async">
                                <a class="home-save-link" href="<?php echo htmlspecialchars(getBaseUrl() . 'event_details.php?event_id=' . $eventId . (isLoggedIn() && hasRole('attendee') ? '#event-save' : ''), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(isLoggedIn() && hasRole('attendee') ? 'Save ' . $eventTitle . ' to favorites' : 'View ' . $eventTitle . ' details', ENT_QUOTES, 'UTF-8'); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 8.7c0 5.1-8.8 10.1-8.8 10.1S3.2 13.8 3.2 8.7A4.7 4.7 0 0 1 12 6.1a4.7 4.7 0 0 1 8.8 2.6Z"/></svg></a>
                                <time datetime="<?php echo htmlspecialchars($eventDateValue, ENT_QUOTES, 'UTF-8'); ?>" class="home-event-date"><?php echo htmlspecialchars(date('M d', $eventTimestamp), ENT_QUOTES, 'UTF-8'); ?></time>
                                <span class="home-event-category home-event-category--overlay"><?php echo htmlspecialchars($eventCategory, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($eventDaysAway >= 0 && $eventDaysAway <= 7): ?><span class="home-event-timing">This week</span><?php endif; ?>
                                <span role="status" class="home-event-status <?php echo htmlspecialchars($eventAvailableSeats > 0 ? 'is-available' : 'is-sold-out', ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($eventAvailableSeats > 0 ? 'Available' : 'Sold Out', ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                            <div class="home-event-card__body">
                                <div class="home-event-card__meta">
                                    <span class="home-event-category"><?php echo htmlspecialchars($eventCategory, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if ($eventIsTrending): ?><span class="home-trending-tag"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 17 10 12l3 3 6-7M13 8h6v6"/></svg> Trending</span><?php endif; ?>
                                    <span class="home-event-price"><?php echo htmlspecialchars($eventPrice <= 0 ? 'Free' : formatCurrency($eventPrice), ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                                <h3><?php echo htmlspecialchars($eventTitle, ENT_QUOTES, 'UTF-8'); ?></h3>
                                <p><?php echo htmlspecialchars($eventVenue, ENT_QUOTES, 'UTF-8'); ?></p>
                                <p class="home-event-card__byline">Hosted by <?php echo htmlspecialchars((string)($event['organizer_name'] ?? 'Event organizer'), ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                            <footer class="home-event-card__footer">
                                <span><?php echo $eventFewTickets ? 'Few tickets left · ' : ''; ?><?php echo htmlspecialchars($eventAvailableSeats . ' / ' . $eventCapacity . ' seats left', ENT_QUOTES, 'UTF-8'); ?></span>
                                <a class="button button--small" href="<?php echo htmlspecialchars(getBaseUrl() . 'event_details.php?event_id=' . $eventId, ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($eventAvailableSeats > 0 ? 'Register' : 'View details', ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                            </footer>
                        </article>
                    <?php endforeach; ?>
                </div>
                <div id="empty-state" class="home-empty-state hidden">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4M11 8v6m-3-3h6"/></svg>
                    <h2>No matching events</h2>
                    <p>No published events match the current search or filters.</p>
                </div>
                <?php if (empty($events) && !$homeLoadError): ?>
                    <section class="home-no-events" aria-labelledby="sample-events-title">
                        <div class="home-no-events__intro">
                            <img src="https://images.unsplash.com/photo-1517486808906-6ca8b3f04846?auto=format&amp;fit=crop&amp;w=900&amp;q=80" alt="Friends sharing a relaxed outdoor gathering" width="900" height="600" loading="lazy" decoding="async">
                            <div><p class="section-eyebrow">The calendar is taking a breath</p><h3 id="sample-events-title">Nothing on the books just yet.</h3><p>We’re finding the next good gatherings. Here are a few ideas to get the imagination going.</p><a class="button" href="<?php echo getBaseUrl(); ?>browse_events.php">Explore all events</a></div>
                        </div>
                        <p class="home-no-events__label">Sample event ideas</p>
                        <div class="home-no-events__grid">
                            <?php $sampleIdeas = [
                                ['Sunset jazz near Market Circle', 'Music', 'photo-1501386761578-eac5c94b800a', 'A small stage, warm lights, and room to dance.'],
                                ['Axim Road supper club', 'Food & Drink', 'photo-1414235077428-338989a2e8c0', 'A long table celebrating the kitchens down the road.'],
                                ['UMaT makers market', 'Community', 'photo-1529156069898-49953e39b3ac', 'Student makers, fresh fruit, and good coffee.'],
                                ['Sunday choir gathering in Tarkwa', 'Community', 'photo-1577083552431-6e5fd01aa342', 'Familiar songs and a few new faces at the hall.'],
                                ['Tarkwa sunrise stretch', 'Health & Wellness', 'photo-1506126613408-eca07ce68773', 'A gentle outdoor reset before the day begins.'],
                                ['Takoradi tech & tea', 'Technology', 'photo-1531482615713-2afd69097998', 'An informal meetup for curious minds.'],
                            ]; foreach ($sampleIdeas as $sampleIdea): ?>
                                <article class="home-sample-event">
                                    <img src="https://images.unsplash.com/<?php echo htmlspecialchars($sampleIdea[2], ENT_QUOTES, 'UTF-8'); ?>?auto=format&amp;fit=crop&amp;w=800&amp;q=80" alt="<?php echo htmlspecialchars($sampleIdea[3], ENT_QUOTES, 'UTF-8'); ?>" width="800" height="560" loading="lazy" decoding="async">
                                    <div><span><?php echo htmlspecialchars($sampleIdea[1], ENT_QUOTES, 'UTF-8'); ?> · Sample idea</span><h4><?php echo htmlspecialchars($sampleIdea[0], ENT_QUOTES, 'UTF-8'); ?></h4></div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </section>

            <section id="how-it-works" class="home-steps" aria-labelledby="steps-heading">
                <div class="home-section-heading">
                    <div><p class="section-eyebrow">From scroll to showtime</p><h2 id="steps-heading">Three small steps. One good day.</h2></div>
                </div>
                <div class="home-steps-grid">
                    <article class="home-step-card"><span>01</span><h3>Pick your kind of day</h3><p>Find a campus talk, a match, or somewhere new to eat.</p></article>
                    <article class="home-step-card"><span>02</span><h3>Save your spot</h3><p>Choose a ticket and keep the details together.</p></article>
                    <article class="home-step-card"><span>03</span><h3>Meet us there</h3><p>Bring your people. We’ll see you in the crowd.</p></article>
                </div>
            </section>

            <section class="home-testimonials" aria-labelledby="testimonials-heading">
                <div class="home-section-heading">
                    <div><p class="section-eyebrow">Word gets around</p><h2 id="testimonials-heading">A few notes from the crowd</h2></div>
                    <p class="home-section-intro">From first-year students to the people who bring the whole room together.</p>
                </div>
                <div class="testimonials-grid">
                    <article class="testimonial-card"><blockquote>“I found a weekend plan without scrolling five different WhatsApp groups. That alone is a win.”</blockquote><div class="testimonial-person"><img src="https://images.unsplash.com/photo-1531123897727-8f129e1688ce?auto=format&amp;fit=crop&amp;w=160&amp;q=80" alt="Portrait of Ama, a university student" width="160" height="160" loading="lazy" decoding="async"><div><strong>Ama</strong><span>UMaT student</span></div></div></article>
                    <article class="testimonial-card"><blockquote>“We shared our church fundraiser here and people actually knew where to be and when.”</blockquote><div class="testimonial-person"><img src="https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&amp;fit=crop&amp;w=160&amp;q=80" alt="Portrait of Kofi, a community organizer" width="160" height="160" loading="lazy" decoding="async"><div><strong>Kofi</strong><span>Community organizer, Tarkwa</span></div></div></article>
                    <article class="testimonial-card"><blockquote>“A friend sent me a food pop-up in Takoradi. We went for lunch and stayed until closing.”</blockquote><div class="testimonial-person"><img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&amp;fit=crop&amp;w=160&amp;q=80" alt="Portrait of Efua, a young professional" width="160" height="160" loading="lazy" decoding="async"><div><strong>Efua</strong><span>Young professional, Takoradi</span></div></div></article>
                </div>
            </section>
        </div>
        <section class="organizer-cta" aria-labelledby="organizer-cta-heading">
            <img class="organizer-cta__image" src="https://images.unsplash.com/photo-1507504031003-b417219a0fde?auto=format&amp;fit=crop&amp;w=1800&amp;q=85" alt="Neighbors gathered outdoors for a community celebration" width="1800" height="900" loading="lazy" decoding="async">
            <div class="organizer-cta__copy"><p class="section-eyebrow">For the ones who bring people together</p><h2 id="organizer-cta-heading">No more asking the group chat who’s organizing.</h2><p>Put your church gathering, campus event, or small business pop-up in one place.</p><a class="button button--light" href="<?php echo getBaseUrl(); ?>organizer/apply.php">Host an event</a></div>
        </section>
    </main>

    <script nonce="<?php echo htmlspecialchars(APP_CSP_NONCE, ENT_QUOTES, 'UTF-8'); ?>">
        (() => {
            const form = document.getElementById('filter-form');
            const search = document.getElementById('homeEventSearch');
            const dateFrom = document.getElementById('homeEventDate');
            const city = document.getElementById('homeEventCity');
            const category = document.getElementById('homeEventCategory');
            const dateRange = document.getElementById('date-select');
            const pills = [...document.querySelectorAll('.status-pill')];
            const cards = [...document.querySelectorAll('.home-filterable-event')];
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
                    if (card.hasAttribute('data-featured-event')) {
                        card.closest('.home-featured-section').classList.toggle('hidden', !show);
                    }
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
                    item.classList.toggle('is-active', selected);
                    item.setAttribute('aria-pressed', String(selected));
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
