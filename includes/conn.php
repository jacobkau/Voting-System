<?php
if (defined('CONN_LOADED')) {
    return;
}
define('CONN_LOADED', true);

// =====================================================================
// 1. PHP TIMEZONE
// =====================================================================
date_default_timezone_set('Africa/Nairobi');

// =====================================================================
// 2. PROXY DETECTION
// =====================================================================
if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])
    && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

// =====================================================================
// 3. SESSION SAVE PATH
// =====================================================================
$sessCandidates = [
    session_save_path(),
    sys_get_temp_dir(),
    '/tmp',
    __DIR__ . '/../tmp_sessions',
];

$chosenSessionPath = null;
foreach ($sessCandidates as $p) {
    if ($p && is_dir($p) && is_writable($p)) {
        $chosenSessionPath = $p;
        break;
    }
}

if ($chosenSessionPath === null) {
    $custom = __DIR__ . '/../tmp_sessions';
    if (!is_dir($custom)) {
        @mkdir($custom, 0700, true);
    }
    if (is_dir($custom) && is_writable($custom)) {
        $chosenSessionPath = $custom;
    }
}

if ($chosenSessionPath !== null) {
    if (session_status() === PHP_SESSION_NONE) {
        session_save_path($chosenSessionPath);
    }
} else {
    error_log("SESSION ERROR: no writable session path found.");
}

// =====================================================================
// 4. SESSION COOKIE PARAMS + START
// =====================================================================
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// =====================================================================
// 5. HTTPS ENFORCEMENT + SECURITY HEADERS
// =====================================================================
if (php_sapi_name() !== 'cli'
    && !headers_sent()
    && empty($GLOBALS['__https_enforced'])) {

    $GLOBALS['__https_enforced'] = true;

    $isHttps =
        (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])
            && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (!empty($_SERVER['HTTP_X_FORWARDED_SSL'])
            && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
        || (!empty($_SERVER['HTTP_CF_VISITOR'])
            && strpos($_SERVER['HTTP_CF_VISITOR'], 'https') !== false);

    if (!$isHttps) {
        $host       = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
        $requestUri = $_SERVER['REQUEST_URI'] ?? '/';

        if (!empty($host)) {
            header('Location: https://' . $host . $requestUri, true, 301);
            exit;
        }
    }

    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// =====================================================================
// 6. DATABASE CONNECTION (MongoDB)
// =====================================================================

if (!function_exists('conn_fail')) {
    function conn_fail(string $logMessage): void {
        error_log($logMessage);

        if (php_sapi_name() === 'cli') {
            fwrite(STDERR, $logMessage . "\n");
            exit(1);
        }

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo "Database temporarily unavailable. Please try again shortly.";
        exit;
    }
}

// Require the MongoDB PHP Library (installed via Composer)
require_once __DIR__ . '/vendor/autoload.php';

$uri = getenv('MONGO_URI');

if (!$uri) {
    conn_fail("MONGO_URI is missing from the environment.");
}

try {
    // Connect to MongoDB Atlas
    $client = new MongoDB\Client($uri);
    
    // Select your database (MUST match the database name used in migrate.php)
    $db = $client->voting_system_db; 

    // NOTE: If you have older code that still uses $conn->prepare(), 
    // it will break here. You must update your other files to use $db->collection_name->find() etc.

} catch (Exception $e) {
    conn_fail("MongoDB connection failed: " . $e->getMessage());
}

// =====================================================================
// 7. ELECTION STATUS HELPER
// =====================================================================
if (!function_exists('effectiveElectionStatus')) {
    function effectiveElectionStatus(array $e): string {
        // 1. Manual override in force?
        if (!empty($e['manual_status'])) {
            if (empty($e['manual_until'])) {
                return $e['manual_status'];
            }
            if (strtotime($e['manual_until']) > time()) {
                return $e['manual_status'];
            }
        }

        // 2. Derive from dates
        $now   = time();
        $start = !empty($e['start_date']) ? strtotime($e['start_date']) : null;
        $end   = !empty($e['end_date'])   ? strtotime($e['end_date'])   : null;

        if ($start !== null && $now < $start) {
            return 'upcoming';
        }
        if ($end !== null && $now > $end) {
            return 'completed';
        }
        if ($start !== null && $end !== null && $now >= $start && $now <= $end) {
            return 'active';
        }

        return $e['status'] ?? 'upcoming';
    }
}
