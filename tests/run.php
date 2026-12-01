<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/payments/Money.php';

function assertSameValue(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            $label . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true)
        );
    }
}

$tests = 0;
$run = function (string $label, callable $test) use (&$tests): void {
    $test();
    $tests++;
    fwrite(STDOUT, "PASS: {$label}\n");
};

$run('GHS to minor units', function (): void {
    assertSameValue(12550, Money::ghsToMinor('125.50'), '125.50 GHS');
    assertSameValue(1, Money::ghsToMinor('0.01'), '1 pesewa');
});

$run('Money commission calculation', function (): void {
    assertSameValue(100, Money::commission(1000, 1000), '10 percent commission');
    assertSameValue(0, Money::commission(50, 0), 'zero commission');
});

$run('Promo code format', function (): void {
    $valid = preg_match('/\A[A-Z0-9_-]{3,40}\z/', 'GHANA-2026');
    $invalid = preg_match('/\A[A-Z0-9_-]{3,40}\z/', 'bad code');
    assertSameValue(1, $valid, 'valid promo code');
    assertSameValue(0, $invalid, 'invalid promo code');
});

$run('Homepage inline scripts carry CSP nonces', function (): void {
    $homePage = file_get_contents(__DIR__ . '/../index.php');
    $scriptCount = is_string($homePage) ? preg_match_all('/<script\b([^>]*)>/i', $homePage, $matches) : false;
    if ($scriptCount === false || $scriptCount === 0) {
        throw new RuntimeException('Unable to inspect homepage scripts');
    }
    foreach ($matches[1] as $attributes) {
        if (stripos($attributes, 'src=') === false && stripos($attributes, 'nonce=') === false) {
            throw new RuntimeException('Homepage inline script is missing its CSP nonce');
        }
    }
});

$run('Published past event edit can preserve start date', function (): void {
    require_once __DIR__ . '/../includes/functions.php';
    assertSameValue(
        true,
        isPublishedEventStartTimeAllowed(
            'published',
            '2026-11-20 10:00:00',
            '2026-11-23 01:00:00',
            'published',
            '2026-11-20 10:00:00'
        ),
        'unchanged past start'
    );
    assertSameValue(
        false,
        isPublishedEventStartTimeAllowed(
            'published',
            '2026-11-20 10:00:00',
            '2026-11-23 01:00:00'
        ),
        'newly published past start'
    );
});

$run('Events without uploaded covers have no generated image', function (): void {
    require_once __DIR__ . '/../includes/functions.php';
    assertSameValue('', getEventImageUrl(123, null, 'Music'), 'missing cover');
    assertSameValue('', getEventImageUrl(123, 'event-covers/not-a-valid-upload.jpg', 'Music'), 'invalid cover');
    assertSameValue('', getUniqueEventImageUrl(123, null), 'missing unique cover');
});

$run('Database-backed cover data URLs remain visible after redeploy', function (): void {
    require_once __DIR__ . '/../includes/functions.php';
    $dataUrl = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAA';
    assertSameValue($dataUrl, getEventImageUrl(123, $dataUrl, 'Music'), 'data URL cover');
});

$run('Cover storage column is upgraded automatically', function (): void {
    $functions = file_get_contents(__DIR__ . '/../includes/functions.php');
    $editPage = file_get_contents(__DIR__ . '/../organizer/edit_event.php');
    $createPage = file_get_contents(__DIR__ . '/../organizer/create_event.php');
    if (!is_string($functions) || strpos($functions, 'ALTER COLUMN cover_image_path TYPE TEXT') === false) {
        throw new RuntimeException('Automatic cover storage repair is missing');
    }
    if (!is_string($editPage) || strpos($editPage, 'ensureEventCoverStorageColumn($pdo)') === false
        || !is_string($createPage) || strpos($createPage, 'ensureEventCoverStorageColumn($pdo)') === false) {
        throw new RuntimeException('Event forms do not run cover storage repair');
    }
});

$run('Pinterest images remain available only for UI use', function (): void {
    require_once __DIR__ . '/../includes/functions.php';
    $uiImage = getPinterestFallbackImageUrl(1095430309372421810);
    assertSameValue(true, is_string($uiImage), 'Pinterest UI resolver');
});

$run('Organizer upload markup starts without a dummy preview', function (): void {
    $createPage = file_get_contents(__DIR__ . '/../organizer/create_event.php');
    $editPage = file_get_contents(__DIR__ . '/../organizer/edit_event.php');
    if (!is_string($createPage) || strpos($createPage, 'event-cover-preview" hidden') === false) {
        throw new RuntimeException('Create event upload preview is not initially hidden');
    }
    if (!is_string($editPage) || strpos($editPage, '$currentCoverUrl === \'\' ? \'hidden\' : \'\'') === false) {
        throw new RuntimeException('Edit event preview does not hide missing or stale covers');
    }
});

$run('Organizer uploads reject low-resolution cover images', function (): void {
    $createPage = file_get_contents(__DIR__ . '/../organizer/create_event.php');
    $uploadHelper = file_get_contents(__DIR__ . '/../includes/functions.php');
    if (!is_string($createPage) || strpos($createPage, 'at least 480 by 480 pixels') === false) {
        throw new RuntimeException('Create event page does not explain image quality requirements');
    }
    if (!is_string($uploadHelper) || strpos($uploadHelper, '$imageSize[0]) < 480') === false
        && (!is_string($uploadHelper) || strpos($uploadHelper, '(int)$imageSize[0] < 480') === false)) {
        throw new RuntimeException('Upload validation does not reject low-resolution images');
    }
});

$run('Technical failures become simple user notifications', function (): void {
    require_once __DIR__ . '/../includes/functions.php';
    assertSameValue(
        'The image could not be added right now. Please try again shortly.',
        friendlyUserMessage('Image storage is unavailable'),
        'image storage notification'
    );
    assertSameValue(
        'Please refresh the page and try again.',
        friendlyUserMessage('Invalid CSRF form submission'),
        'form notification'
    );
});

$run('Promo checkout snapshot uses undiscounted line totals', function (): void {
    $paymentService = file_get_contents(__DIR__ . '/../includes/payments/PaymentService.php');
    if (!is_string($paymentService) || strpos($paymentService, '(int)$type[\'price_minor\'] * $quantity') === false) {
        throw new RuntimeException('Payment line totals are not snapshot safely');
    }
});

$run('Cash booking migration counts pending online reservations', function (): void {
    $setup = file_get_contents(__DIR__ . '/../database_setup_postgresql.sql');
    if (!is_string($setup) || strpos($setup, 'v_pending_reservations') === false
        || strpos($setup, 'BookingItems_007 bi') === false) {
        throw new RuntimeException('Cash reservation capacity migration is missing');
    }
});

$run('Check-in migration permits events during their scheduled window', function (): void {
    $checkIn = file_get_contents(__DIR__ . '/../organizer/check_in.php');
    if (!is_string($checkIn) || strpos($checkIn, 'e.event_date <= CURRENT_TIMESTAMP') === false
        || strpos($checkIn, 'e.end_date IS NULL OR e.end_date >= CURRENT_TIMESTAMP') === false) {
        throw new RuntimeException('Check-in scheduled window is missing');
    }
});

$run('Loading experience includes skeleton and timeout handling', function (): void {
    $javascript = file_get_contents(__DIR__ . '/../assets/js/script.js');
    $css = file_get_contents(__DIR__ . '/../assets/css/main.css');
    if (!is_string($javascript) || strpos($javascript, 'initializeLoadingRegions') === false
        || strpos($javascript, '30000') === false || strpos($javascript, 'showLoadingForForm') === false) {
        throw new RuntimeException('Loading or timeout handling is missing');
    }
    if (!is_string($css) || strpos($css, '.skeleton-region') === false
        || strpos($css, '.backend-error-state') === false) {
        throw new RuntimeException('Skeleton or backend error styles are missing');
    }
});

$run('Event creation redirects immediately after success', function (): void {
    $createPage = file_get_contents(__DIR__ . '/../organizer/create_event.php');
    if (!is_string($createPage) || strpos($createPage, '303') === false
        || strpos($createPage, 'Refresh: 2') !== false) {
        throw new RuntimeException('Event creation still uses an artificial delayed refresh');
    }
});

$run('Database migration includes feature tables', function (): void {
    $sql = file_get_contents(__DIR__ . '/../database_setup_postgresql.sql');
    foreach ([
        'PromoCodes_007',
        'PrivacyRequests_007',
        'EventReviews_007',
        'EventReports_007',
        'GenerateRecurringEvents_007',
    ] as $feature) {
        if (!is_string($sql) || strpos($sql, $feature) === false) {
            throw new RuntimeException('Migration missing ' . $feature);
        }
    }
});

fwrite(STDOUT, "{$tests} tests passed.\n");
