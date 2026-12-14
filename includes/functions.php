<?php
/**
 * Helper Functions
 * Event Management System 007
 */

/**
 * Get base URL of the application (always returns project root)
 * @return string
 */
function getBaseUrl() {
    $canonicalUrl = getenv('APP_CANONICAL_URL') ?: (getenv('RENDER_EXTERNAL_URL') ?: '');
    $canonical = $canonicalUrl !== '' ? parse_url($canonicalUrl) : false;
    $canonicalHost = is_array($canonical) ? ($canonical['host'] ?? '') : '';
    $canonicalScheme = is_array($canonical) ? strtolower((string)($canonical['scheme'] ?? '')) : '';
    $validCanonical = is_string($canonicalHost)
        && preg_match('/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/i', $canonicalHost)
        && in_array($canonicalScheme, ['http', 'https'], true);

    if ($validCanonical) {
        $protocol = $canonicalScheme;
        $host = $canonicalHost . (isset($canonical['port']) ? ':' . (int)$canonical['port'] : '');
    } else {
        $requestHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $isLocalHost = preg_match('/\A(?:localhost|127(?:\.\d{1,3}){3}|\[::1\])(?::\d{1,5})?\z/i', $requestHost) === 1;
        $host = $isLocalHost ? $requestHost : 'localhost';
        $forwardedProtocol = getenv('APP_TRUST_PROXY') === '1'
            ? strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')[0]))
            : '';
        $protocol = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || $forwardedProtocol === 'https' ? 'https' : 'http';
    }
    $basePath = is_array($canonical) ? ($canonical['path'] ?? '') : getenv('APP_BASE_PATH');

    if ($basePath === false) {
        $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $applicationRoot = realpath(__DIR__ . '/..');

        if ($documentRoot !== false && $applicationRoot !== false
            && strpos($applicationRoot, $documentRoot) === 0) {
            $basePath = substr($applicationRoot, strlen($documentRoot));
        } else {
            $basePath = '';
        }
    }

    $basePath = '/' . trim(str_replace('\\', '/', $basePath), '/');
    return $protocol . '://' . $host . ($basePath === '/' ? '' : $basePath) . '/';
}

/** Verify a six-digit RFC 6238 TOTP using a Base32 secret. */
function verifyTotpCode($secret, $code, $timestamp = null) {
    $secret = strtoupper(preg_replace('/[\s=-]/', '', (string)$secret));
    if (strlen($secret) < 16 || !preg_match('/\A[A-Z2-7]+\z/', $secret)
        || !preg_match('/\A\d{6}\z/', (string)$code)) return false;

    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $buffer = 0;
    $bits = 0;
    $key = '';
    foreach (str_split($secret) as $character) {
        $buffer = ($buffer << 5) | strpos($alphabet, $character);
        $bits += 5;
        if ($bits >= 8) {
            $bits -= 8;
            $key .= chr(($buffer >> $bits) & 0xff);
            $buffer &= $bits > 0 ? (1 << $bits) - 1 : 0;
        }
    }
    if ($key === '') return false;

    $counter = (int)floor(($timestamp ?? time()) / 30);
    for ($window = -1; $window <= 1; $window++) {
        $step = $counter + $window;
        if ($step < 0) continue;
        $message = pack('N2', ($step >> 32) & 0xffffffff, $step & 0xffffffff);
        $hash = hash_hmac('sha1', $message, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $number = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);
        if (hash_equals(sprintf('%06d', $number % 1000000), (string)$code)) return true;
    }
    return false;
}

/**
 * Get asset URL
 * @param string $path
 * @return string
 */
function getAssetUrl($path) {
    $assetPath = ltrim($path, '/');
    $filePath = __DIR__ . '/../assets/' . str_replace('/', DIRECTORY_SEPARATOR, $assetPath);
    $version = is_file($filePath) ? filemtime($filePath) : false;
    $url = getBaseUrl() . 'assets/' . $assetPath;

    return $version !== false ? $url . '?v=' . $version : $url;
}

/** Return the organizer cover or a category-matched photographic fallback. */
function getEventImageUrl($eventId, $coverImagePath = null, $category = null) {
    if (is_string($coverImagePath)
        && preg_match('/\Adata:image\/(?:jpeg|png|webp);base64,[A-Za-z0-9+\/]+={0,2}\z/', $coverImagePath)) {
        return $coverImagePath;
    }
    if (is_string($coverImagePath)
        && preg_match('/\Aevent-covers\/[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $coverImagePath)) {
        $localPath = __DIR__ . '/../assets/' . str_replace('/', DIRECTORY_SEPARATOR, $coverImagePath);
        if (is_file($localPath)) {
            return getAssetUrl($coverImagePath);
        }
    }
    return getCategoryEventImageUrl($category, abs((int)$eventId));
}

/** Choose from distinct photography sets so neighboring event cards do not repeat. */
function getCategoryEventImageUrl($category, $variant = 0) {
    static $photos = [
        'Arts & Culture' => ['photo-1579783902614-a3fb3927b6a5', 'photo-1531058020387-3be344556be6', 'photo-1577083552431-6e5fd01aa342', 'photo-1579783900882-c0d3dad7b119'],
        'Community' => ['photo-1511632765486-a01980e01a18', 'photo-1529156069898-49953e39b3ac', 'photo-1517457373958-b7bdd4587205', 'photo-1517486808906-6ca8b3f04846'],
        'Food & Drink' => ['photo-1555939594-58d7cb561ad1', 'photo-1517248135467-4c7edcad34c4', 'photo-1414235077428-338989a2e8c0', 'photo-1504674900247-0877df9cc836'],
        'Health & Wellness' => ['photo-1545389336-cf090694435e', 'photo-1506126613408-eca07ce68773', 'photo-1518611012118-696072aa579a', 'photo-1544367567-0f2fcb009e0b'],
        'Learning' => ['photo-1524178232363-1fb2b075b655', 'photo-1523580494863-6f3031224c94', 'photo-1509062522246-3755977927d7', 'photo-1516321318423-f06f85e504b3'],
        'Music' => ['photo-1516280440614-37939bbacd81', 'photo-1501386761578-eac5c94b800a', 'photo-1524368535928-5b5e00ddc76b', 'photo-1470229722913-7c0e2dbbafd3'],
        'Nightlife' => ['photo-1514525253161-7a46d19cd819', 'photo-1470229722913-7c0e2dbbafd3', 'photo-1492684223066-81342ee5ff30', 'photo-1506157786151-b8491531f063'],
        'Sports' => ['photo-1461896836934-ffe607ba8211', 'photo-1507035895480-2b3156c31fc8', 'photo-1517649763962-0c623066013b', 'photo-1531415074968-036ba1b575da'],
        'Technology' => ['photo-1519389950473-47ba0277781c', 'photo-1517245386807-bb43f82c33c4', 'photo-1531482615713-2afd69097998', 'photo-1552664730-d307ca884978'],
        'Other' => ['photo-1511795409834-ef04bbd61622', 'photo-1519167758481-83f550bb49b3', 'photo-1511578314322-379afb476865', 'photo-1507504031003-b417219a0fde'],
    ];
    $category = is_string($category) && isset($photos[$category]) ? $category : 'Other';
    $photoId = $photos[$category][abs((int)$variant) % count($photos[$category])];
    return 'https://images.unsplash.com/' . $photoId . '?auto=format&fit=crop&w=1200&q=80';
}

/** Pinterest photography used only in designed UI areas, never as an event cover. */
function getPinterestFallbackImageUrl($eventId) {
    $pins = [
        'https://www.pinterest.com/pin/1095430309372421810/',
        'https://www.pinterest.com/pin/892557219907230974/',
        'https://www.pinterest.com/pin/729090627223392499/',
        'https://www.pinterest.com/pin/339036678203701371/',
    ];
    $pinUrl = $pins[abs((int)$eventId) % count($pins)];
    $cacheKey = 'pinterest_oembed_' . md5($pinUrl);
    $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $cacheKey . '.json';
    if (is_file($cacheFile) && filemtime($cacheFile) > time() - 86400) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && filter_var($cached['thumbnail_url'] ?? null, FILTER_VALIDATE_URL)) {
            return (string)$cached['thumbnail_url'];
        }
    }

    $oembedUrl = 'https://www.pinterest.com/oembed.json?url=' . rawurlencode($pinUrl);
    $payload = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($oembedUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_USERAGENT => 'EventMS/1.0',
        ]);
        $payload = curl_exec($ch);
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $payload = @file_get_contents($oembedUrl);
    }
    if (is_string($payload) && $payload !== '') {
        $data = json_decode($payload, true);
        $thumbnailUrl = $data['thumbnail_url'] ?? null;
        if (filter_var($thumbnailUrl, FILTER_VALIDATE_URL)) {
            @file_put_contents($cacheFile, json_encode(['thumbnail_url' => $thumbnailUrl]));
            return (string)$thumbnailUrl;
        }
    }
    return '';
}

/** Choose a distinct photographic fallback for each card on the current page. */
function getUniqueEventImageUrl($eventId, $coverImagePath = null, &$usedImageUrls = [], $category = null) {
    $imageUrl = getEventImageUrl($eventId, $coverImagePath, $category);
    if (!in_array($imageUrl, $usedImageUrls, true)) {
        $usedImageUrls[] = $imageUrl;
        return $imageUrl;
    }
    for ($variant = 0; $variant < 4; $variant++) {
        $fallbackUrl = getCategoryEventImageUrl($category, (int)$eventId + $variant + 1);
        if (!in_array($fallbackUrl, $usedImageUrls, true)) {
            $usedImageUrls[] = $fallbackUrl;
            return $fallbackUrl;
        }
    }
    $fallbackUrl = getCategoryEventImageUrl('Other', count($usedImageUrls));
    $usedImageUrls[] = $fallbackUrl;
    return $fallbackUrl;
}

function getEventCategories() {
    return ['Arts & Culture', 'Community', 'Food & Drink', 'Health & Wellness', 'Learning', 'Music', 'Nightlife', 'Sports', 'Technology', 'Other'];
}

/** Normalize PostgreSQL boolean values when the driver returns native bools or t/f strings. */
function isDatabaseBooleanTrue($value) {
    return $value === true || $value === 1 || $value === '1'
        || (is_string($value) && in_array(strtolower($value), ['t', 'true', 'yes'], true));
}

function expireStaleReservations() {
    try {
        fetchOne('SELECT ExpireReservations_007() AS expired_count');
    } catch (Throwable $e) {
        error_log('Reservation expiry task could not run.');
    }
}

/**
 * Convert internal error wording into a short, useful notification for users.
 */
function friendlyUserMessage($message) {
    $message = trim((string)$message);
    $lower = strtolower($message);

    if (strpos($lower, 'migration') !== false || strpos($lower, 'database') !== false
        || strpos($lower, 'pdo') !== false || strpos($lower, 'sql') !== false
        || strpos($lower, 'relation') !== false || strpos($lower, 'column') !== false) {
        return 'This change could not be saved yet. Please refresh and try again.';
    }
    if (strpos($lower, 'provider') !== false || strpos($lower, 'subaccount') !== false
        || strpos($lower, 'paystack') !== false) {
        return 'Payment setup could not be confirmed right now. Review the details and try again.';
    }
    if (strpos($lower, 'csrf') !== false || strpos($lower, 'form submission') !== false) {
        return 'Please refresh the page and try again.';
    }
    if (strpos($lower, 'upload') !== false && strpos($lower, 'unavailable') !== false) {
        return 'The image could not be added. Please try again shortly.';
    }
    if (strpos($lower, 'image storage') !== false || strpos($lower, 'storage is unavailable') !== false) {
        return 'The image could not be added right now. Please try again shortly.';
    }

    return $message !== '' ? $message : 'We could not complete the request. Please try again.';
}

function saveEventCoverUpload($file) {
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || !isset($file['tmp_name'], $file['size'])
        || (int)$file['size'] < 1 || (int)$file['size'] > 5 * 1024 * 1024
        || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Choose an image smaller than 5 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $imageSize = @getimagesize($file['tmp_name']);
    if (!isset($extensions[$mime]) || $imageSize === false) {
        throw new RuntimeException('Use a valid JPEG, PNG, or WebP image.');
    }
    if ((int)$imageSize[0] < 480 || (int)$imageSize[1] < 480) {
        throw new RuntimeException('Choose a clearer image at least 480 by 480 pixels.');
    }

    $imageData = @file_get_contents($file['tmp_name']);
    if (!is_string($imageData) || $imageData === '') {
        throw new RuntimeException('The event image could not be saved.');
    }
    return 'data:' . $mime . ';base64,' . base64_encode($imageData);
}

function ensureEventCoverStorageColumn($pdo) {
    $pdo->exec('ALTER TABLE Events_007 ADD COLUMN IF NOT EXISTS cover_image_path TEXT');
    $pdo->exec('ALTER TABLE Events_007 ALTER COLUMN cover_image_path TYPE TEXT');
}

/**
 * Redirect to a URL
 * @param string $url
 */
function redirect($url) {
    header("Location: " . $url);
    exit;
}

/**
 * Check if user is logged in
 * @return bool
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Check if user has specific role
 * @param string|array $roles
 * @return bool
 */
function hasRole($roles) {
    if (!isLoggedIn()) {
        return false;
    }
    
    $userRole = $_SESSION['user_role'] ?? '';
    
    if (is_array($roles)) {
        return in_array($userRole, $roles);
    }
    
    return $userRole === $roles;
}

/**
 * Require user to be logged in
 */
function requireLogin() {
    if (!isLoggedIn()) {
        setFlashMessage('warning', 'Please login to access this page.');
        redirect(getBaseUrl() . 'login.php');
    }
}

/**
 * Require specific role(s)
 * @param string|array $roles
 */
function requireRole($roles) {
    requireLogin();
    
    if (!hasRole($roles)) {
        setFlashMessage('danger', 'You do not have permission to access this page.');
        
        // Redirect to appropriate dashboard based on role
        $userRole = $_SESSION['user_role'] ?? '';
        switch ($userRole) {
            case 'admin':
                redirect(getBaseUrl() . 'admin/dashboard.php');
                break;
            case 'organizer':
                redirect(getBaseUrl() . 'organizer/dashboard.php');
                break;
            case 'attendee':
                redirect(getBaseUrl() . 'attendee/dashboard.php');
                break;
            default:
                redirect(getBaseUrl() . 'login.php');
        }
    }
}

/** Return the current organizer's approval state from PostgreSQL, not the session. */
function getOrganizerApprovalStatus($organizerId = null) {
    if ($organizerId === null) {
        if (!hasRole('organizer')) return null;
        $organizerId = (int)getCurrentUserId();
    }
    $row = fetchOne('SELECT approval_status FROM Organizers_007 WHERE organizer_id = ?', [(int)$organizerId]);
    return $row ? (string)($row['approval_status'] ?? 'approved') : null;
}

/**
 * Gate organizer tools against the live approval state.
 * Pending applicants may use the draft workspace only when explicitly allowed.
 */
function requireOrganizerApproval($allowPendingDraftWorkspace = false) {
    requireRole(['organizer']);
    $status = getOrganizerApprovalStatus();
    if ($status === 'approved') return $status;
    if ($status === 'pending' && $allowPendingDraftWorkspace) return $status;

    if ($status === 'pending') {
        setFlashMessage('warning', 'Your organizer application is still under review. You can work on drafts while you wait.');
        redirect(getBaseUrl() . 'organizer/dashboard.php');
    }

    $message = $status === 'rejected'
        ? 'Your organizer application was not approved. Contact EventMS support if you need help.'
        : ($status === 'banned'
            ? 'Your organizer account is not active. Contact EventMS support if you need help.'
            : 'We could not confirm your organizer account status. Please sign in again later.');
    $_SESSION = [];
    session_regenerate_id(true);
    setFlashMessage('danger', $message);
    redirect(getBaseUrl() . 'login.php');
}

/**
 * Set flash message
 * @param string $type
 * @param string $message
 */
function setFlashMessage($type, $message) {
    $_SESSION['flash_message'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Display flash message and clear it
 */
function displayFlashMessages() {
    if (isset($_SESSION['flash_message'])) {
        $flash = $_SESSION['flash_message'];
        echo '<div class="alert alert-' . htmlspecialchars($flash['type']) . ' alert-dismissible fade show" role="alert">';
        echo htmlspecialchars($flash['message']);
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        echo '</div>';
        unset($_SESSION['flash_message']);
    }
}

/**
 * Sanitize input
 * @param string $data
 * @return string
 */
function sanitize($data) {
    return trim(strip_tags((string)$data));
}

function parseEventDateTime($value) {
    if (!is_string($value) || $value === '') {
        return null;
    }
    $timezone = new DateTimeZone('Africa/Accra');
    foreach (['Y-m-d\\TH:i:s', 'Y-m-d\\TH:i'] as $format) {
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format($format) === $value) {
            return $date->format('Y-m-d H:i:s');
        }
    }
    return null;
}

function isPublishedEventStartTimeAllowed($eventStatus, $eventDate, $ghanaNow, $originalEventStatus = null, $originalEventDate = null) {
    if ($eventStatus !== 'published' || $eventDate === null || $eventDate > $ghanaNow) {
        return true;
    }

    // Existing published events may keep their original past start date while
    // organizers update non-date details, such as a cover photo.
    if ($originalEventStatus === 'published'
        && is_string($originalEventDate)
        && date('Y-m-d H:i:s', strtotime($originalEventDate)) === $eventDate) {
        return true;
    }

    return false;
}

function redactAuditValues($values) {
    if (!is_array($values)) {
        return $values;
    }
    foreach ($values as $key => $value) {
        if (preg_match('/password|secret|token|authorization/i', (string)$key)) {
            unset($values[$key]);
        } elseif (is_array($value)) {
            $values[$key] = redactAuditValues($value);
        }
    }
    return $values;
}

/**
 * Validate email format
 * @param string $email
 * @return bool
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Get database connection
 * @return PDO
 */

/**
 * Execute query and return single row
 * @param string $sql
 * @param array $params
 * @return array|null
 */
function fetchOne($sql, $params = []) {
    if (!function_exists('getDbConnection')) {
        require_once __DIR__ . '/../config/database.php';
    }
    $stmt = getDbConnection()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}

/**
 * Execute query and return all rows
 * @param string $sql
 * @param array $params
 * @return array
 */
function fetchAll($sql, $params = []) {
    if (!function_exists('getDbConnection')) {
        require_once __DIR__ . '/../config/database.php';
    }
    $stmt = getDbConnection()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Execute insert/update/delete query
 * @param string $sql
 * @param array $params
 * @return int|bool
 */
function executeQuery($sql, $params = []) {
    if (!function_exists('getDbConnection')) {
        require_once __DIR__ . '/../config/database.php';
    }
    $stmt = getDbConnection()->prepare($sql);
    return $stmt->execute($params);
}

/**
 * Hash password securely
 * @param string $password
 * @return string
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Verify password
 * @param string $password
 * @param string $hash
 * @return bool
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Format date for display
 * @param string $date
 * @param string $format
 * @return string
 */
function formatDate($date, $format = 'M d, Y h:i A') {
    if (empty($date)) {
        return '-';
    }
    return date($format, strtotime($date));
}

/**
 * Format currency (Ghana Cedis)
 * @param float $amount
 * @return string
 */
function formatCurrency($amount) {
    return 'GH₵' . number_format($amount, 2);
}

/**
 * Format phone number
 * @param string $phone
 * @return string
 */
function formatPhone($phone) {
    if (empty($phone)) {
        return '-';
    }
    return preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1-$2-$3', $phone);
}

/**
 * Get status badge class
 * @param string $status
 * @return string
 */
function getStatusBadgeClass($status) {
    $statusClasses = [
        'published' => 'success',
        'draft' => 'secondary',
        'cancelled' => 'danger',
        'expired' => 'secondary',
        'completed' => 'info',
        'booked' => 'success',
        'confirmed' => 'success',
        'checked_in' => 'info',
        'used' => 'secondary',
        'pending' => 'warning',
        'refund_pending' => 'warning',
        'failed' => 'danger',
        'refunded' => 'secondary'
    ];
    
    return $statusClasses[$status] ?? 'secondary';
}

/**
 * Get loyalty tier based on points
 * @param int $points
 * @return string
 */
function getLoyaltyTier($points) {
    if ($points >= 1000) {
        return 'Platinum';
    } elseif ($points >= 500) {
        return 'Gold';
    } elseif ($points >= 100) {
        return 'Silver';
    } else {
        return 'Bronze';
    }
}

/**
 * Generate ticket number
 * @param int $eventId
 * @return string
 */
function generateTicketNumber($eventId) {
    return 'TKT-' . $eventId . '-' . time() . '-' . rand(100, 999);
}

/**
 * Check if event has available tickets
 * @param int $eventId
 * @return bool
 */
function hasAvailableTickets($eventId) {
    $sql = "SELECT (max_capacity - (SELECT COUNT(*) FROM Tickets_007 WHERE event_id = :event_id1 AND ticket_status != 'cancelled')) AS available 
            FROM Events_007 WHERE event_id = :event_id2";
    $result = fetchOne($sql, [':event_id1' => $eventId, ':event_id2' => $eventId]);
    
    return $result && $result['available'] > 0;
}

/**
 * Get available tickets count for an event
 * @param int $eventId
 * @return int
 */
function getAvailableTickets($eventId) {
    $sql = "SELECT (max_capacity - (SELECT COUNT(*) FROM Tickets_007 WHERE event_id = :event_id1 AND ticket_status != 'cancelled')) AS available 
            FROM Events_007 WHERE event_id = :event_id2";
    $result = fetchOne($sql, [':event_id1' => $eventId, ':event_id2' => $eventId]);
    
    return $result ? max(0, (int)$result['available']) : 0;
}

/**
 * Get current user's ID
 * @return int|null
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user's role
 * @return string|null
 */
function getCurrentUserRole() {
    return $_SESSION['user_role'] ?? null;
}

/**
 * Get current user's name
 * @return string|null
 */
function getCurrentUserName() {
    return $_SESSION['user_name'] ?? null;
}

/**
 * Log action to audit log
 * @param int $userId
 * @param string $userType
 * @param string $actionType
 * @param string $tableName
 * @param int $recordId
 * @param array $oldValues
 * @param array $newValues
 */
function logAuditAction($userId, $userType, $actionType, $tableName = null, $recordId = null, $oldValues = [], $newValues = []) {
    $oldValues = redactAuditValues($oldValues);
    $newValues = redactAuditValues($newValues);
    $sql = "INSERT INTO Audit_Log_007 
            (user_id, user_type, action_type, table_name, record_id, old_values, new_values, ip_address, user_agent) 
            VALUES (:user_id, :user_type, :action_type, :table_name, :record_id, CAST(:old_values AS JSONB), CAST(:new_values AS JSONB), :ip_address, :user_agent)";
    
    $stmt = getDbConnection()->prepare($sql);
    $stmt->execute([
        ':user_id' => $userId,
        ':user_type' => $userType,
        ':action_type' => $actionType,
        ':table_name' => $tableName,
        ':record_id' => $recordId,
        ':old_values' => json_encode($oldValues),
        ':new_values' => json_encode($newValues),
        ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? '',
        ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
    ]);
}

/**
 * Get user IP address
 * @return string
 */
function getUserIP() {
    return $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
}

/**
 * Truncate text with ellipsis
 * @param string $text
 * @param int $length
 * @return string
 */
function truncateText($text, $length = 100) {
    if (strlen($text) <= $length) {
        return $text;
    }
    return substr($text, 0, $length) . '...';
}

/**
 * Convert array to HTML attributes
 * @param array $attributes
 * @return string
 */
function arrayToAttributes($attributes) {
    $html = '';
    foreach ($attributes as $key => $value) {
        $html .= ' ' . htmlspecialchars($key) . '="' . htmlspecialchars($value) . '"';
    }
    return $html;
}

/**
 * Create nonce for CSRF protection
 */
function createNonce() {
    if (empty($_SESSION['nonce'])) {
        $_SESSION['nonce'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['nonce'];
}

/**
 * Verify nonce for CSRF protection
 * @param string $nonce
 * @return bool
 */
function verifyNonce($nonce) {
    return isset($_SESSION['nonce']) && hash_equals($_SESSION['nonce'], $nonce);
}

/**
 * Generate CSRF token field
 * @return string
 */
function csrfTokenField() {
    $nonce = createNonce();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($nonce) . '">';
}

/**
 * Validate CSRF token from form
 * @return bool
 */
function validateCsrfToken() {
    if (!isset($_POST['csrf_token'])) {
        return false;
    }
    return verifyNonce($_POST['csrf_token']);
}

function getLoginRateLimitKeys($identifier = '') {
    $keys = [hash('sha256', 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'))];
    $identifier = strtolower(trim((string)$identifier));
    if ($identifier !== '') $keys[] = hash('sha256', 'account:' . $identifier);
    return array_values(array_unique($keys));
}

function isLoginRateLimited($identifier = '') {
    try {
        foreach (getLoginRateLimitKeys($identifier) as $key) {
            $attempt = fetchOne(
                'SELECT CASE WHEN locked_until > CURRENT_TIMESTAMP THEN 1 ELSE 0 END AS is_locked FROM LoginAttempts_007 WHERE ip_hash = :ip_hash',
                [':ip_hash' => $key]
            );
            if ($attempt && (int)$attempt['is_locked'] === 1) return true;
        }
        return false;
    } catch (Throwable $e) {
        error_log('Login rate limit storage is unavailable.');
        return true;
    }
}

function recordLoginFailure($identifier = '') {
    $sql = "INSERT INTO LoginAttempts_007 (ip_hash, attempts, window_started, locked_until)
            VALUES (:ip_hash, 1, CURRENT_TIMESTAMP, NULL)
            ON CONFLICT (ip_hash) DO UPDATE SET
                attempts = CASE WHEN LoginAttempts_007.window_started < CURRENT_TIMESTAMP - INTERVAL '15 minutes'
                    THEN 1 ELSE LoginAttempts_007.attempts + 1 END,
                window_started = CASE WHEN LoginAttempts_007.window_started < CURRENT_TIMESTAMP - INTERVAL '15 minutes'
                    THEN CURRENT_TIMESTAMP ELSE LoginAttempts_007.window_started END,
                locked_until = CASE
                    WHEN LoginAttempts_007.window_started < CURRENT_TIMESTAMP - INTERVAL '15 minutes' THEN NULL
                    WHEN LoginAttempts_007.attempts + 1 >= 10 THEN CURRENT_TIMESTAMP + INTERVAL '15 minutes'
                    ELSE LoginAttempts_007.locked_until END";
    try {
        foreach (getLoginRateLimitKeys($identifier) as $key) {
            executeQuery($sql, [':ip_hash' => $key]);
        }
    } catch (Throwable $e) {
        error_log('Could not record a login failure.');
    }
}

function clearLoginFailures($identifier = '') {
    try {
        foreach (getLoginRateLimitKeys($identifier) as $key) {
            executeQuery('DELETE FROM LoginAttempts_007 WHERE ip_hash = :ip_hash', [':ip_hash' => $key]);
        }
    } catch (Throwable $e) {
        error_log('Could not clear login failures.');
    }
}

/**
 * Pagination helper - get offset
 * @param int $page
 * @param int $perPage
 * @return int
 */
function getOffset($page, $perPage = 10) {
    return max(0, ($page - 1) * $perPage);
}

/**
 * Pagination helper - generate page links
 * @param int $totalItems
 * @param int $currentPage
 * @param int $perPage
 * @param string $url
 * @return string
 */
function paginate($totalItems, $currentPage, $perPage, $url) {
    $totalPages = ceil($totalItems / $perPage);
    
    if ($totalPages <= 1) {
        return '';
    }
    
    $html = '<nav aria-label="Page navigation"><ul class="pagination justify-content-center mb-0">';
    
    // Previous page link
    $prevDisabled = $currentPage <= 1 ? 'disabled' : '';
    $prevUrl = $currentPage > 1 ? $url . '?page=' . ($currentPage - 1) : '#';
    $html .= '<li class="page-item ' . $prevDisabled . '">';
    $html .= '<a class="page-link" href="' . $prevUrl . '" aria-label="Previous">';
    $html .= '<span aria-hidden="true">&laquo;</span></a></li>';
    
    // Page links
    for ($i = 1; $i <= $totalPages; $i++) {
        $active = $i === $currentPage ? 'active' : '';
        $html .= '<li class="page-item ' . $active . '">';
        $html .= '<a class="page-link" href="' . $url . '?page=' . $i . '">' . $i . '</a></li>';
    }
    
    // Next page link
    $nextDisabled = $currentPage >= $totalPages ? 'disabled' : '';
    $nextUrl = $currentPage < $totalPages ? $url . '?page=' . ($currentPage + 1) : '#';
    $html .= '<li class="page-item ' . $nextDisabled . '">';
    $html .= '<a class="page-link" href="' . $nextUrl . '" aria-label="Next">';
    $html .= '<span aria-hidden="true">&raquo;</span></a></li>';
    
    $html .= '</ul></nav>';
    
    return $html;
}

/**
 * Export data to CSV
 * @param array $data
 * @param string $filename
 */
function exportToCsv($data, $filename) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $output = fopen('php://output', 'w');
    
    if (!empty($data)) {
        // Write header
        fputcsv($output, array_keys($data[0]));
        
        // Write data
        foreach ($data as $row) {
            fputcsv($output, $row);
        }
    }
    
    fclose($output);
    exit;
}

/**
 * Debug function - display variable in formatted way
 * @param mixed $var
 * @param bool $die
 */
function debug($var, $die = true) {
    echo '<pre class="bg-light p-3 border">';
    print_r($var);
    echo '</pre>';
    
    if ($die) {
        die();
    }
}
