<?php

declare(strict_types=1);

/**
 * Vaarsa — Automated Outbox Email Dispatcher
 *
 * Execution modes:
 *   1. CLI: php cron_dispatcher.php (Local crontab or task scheduler)
 *   2. Web Cron: POST https://your-domain.com/cron_dispatcher.php
 *      Headers: Authorization: Bearer <CRON_SECRET> (or X-Cron-Token: <CRON_SECRET>)
 *      Body: token=<CRON_SECRET>
 */

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/store_notifications.php';
require_once __DIR__ . '/app/rate_limiter.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// ── 1. CLI Execution Mode ───────────────────────────────────────────────────
if (PHP_SAPI === 'cli' && getenv('CRON_SIMULATE_WEB') !== '1') {
    // Isolated test seam: never invoke SMTP or send real email in test mode
    if (getenv('CRON_TEST_MOCK_DISPATCH') === '1') {
        echo json_encode([
            'success'   => true,
            'mode'      => 'cli',
            'mock'      => true,
            'message'   => 'Test mock dispatcher invoked.',
            'timestamp' => date('c'),
        ], JSON_PRETTY_PRINT) . PHP_EOL;
        exit(0);
    }

    try {
        storeNotificationDeliverPendingOrderEmails($conn, 15);
        echo json_encode([
            'success'   => true,
            'mode'      => 'cli',
            'message'   => 'Pending order event emails dispatched.',
            'timestamp' => date('c'),
        ], JSON_PRETTY_PRINT) . PHP_EOL;
        exit(0);
    } catch (Throwable $e) {
        error_log('CLI Cron dispatcher error: ' . $e->getMessage());
        fwrite(STDERR, 'Cron dispatcher error: An unexpected error occurred.' . PHP_EOL);
        exit(1);
    }
}

// ── 2. Web Mode: Strict Method Gating (POST Only) ───────────────────────────
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($requestMethod !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode([
        'success' => false,
        'error'   => 'Method Not Allowed. Use POST.',
    ]);
    exit();
}

// ── 3. Web Mode: Configuration Validation (Fail Closed) ─────────────────────
$cronSecret = getenv('CRON_SECRET');
if (!is_string($cronSecret) || trim($cronSecret) === '') {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Cron dispatcher is not configured.',
    ]);
    exit();
}

// ── 4. Web Mode: Token Extraction & Verification ────────────────────────────
$providedToken = '';

// Priority 1: Authorization: Bearer <token>
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($authHeader === '' && function_exists('apache_request_headers')) {
    $requestHeaders = apache_request_headers();
    $authHeader = $requestHeaders['Authorization'] ?? ($requestHeaders['authorization'] ?? '');
}

if ($authHeader !== '' && preg_match('/\ABearer\s+(\S+)\z/i', trim($authHeader), $tokenMatches) === 1) {
    $providedToken = $tokenMatches[1];
} elseif (isset($_SERVER['HTTP_X_CRON_TOKEN']) && is_string($_SERVER['HTTP_X_CRON_TOKEN'])) {
    // Priority 2: X-Cron-Token header
    $providedToken = trim($_SERVER['HTTP_X_CRON_TOKEN']);
} elseif (isset($_POST['token']) && is_string($_POST['token'])) {
    // Priority 3: POST body parameter (never query string GET parameter)
    $providedToken = trim($_POST['token']);
}

if ($providedToken === '' || !hash_equals($cronSecret, $providedToken)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error'   => 'Access denied. Invalid or missing authentication token.',
    ]);
    exit();
}

// ── 5. Web Mode: Rate Limiting & Cooldown Protection ────────────────────────
$clientIp = rateLimiterClientIp();
$isBlocked = false;

try {
    $isBlocked = rateLimiterIsBlocked($conn, 'cron_dispatcher', 'system_cron', $clientIp);
} catch (Throwable $rlError) {
    error_log('Cron dispatcher rate limiter check error.');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Security verification failed.',
    ]);
    exit();
}

if ($isBlocked) {
    http_response_code(429);
    header('Retry-After: 60');
    echo json_encode([
        'success' => false,
        'error'   => 'Too Many Requests. Cooldown active.',
    ]);
    exit();
}

try {
    rateLimiterHit($conn, 'cron_dispatcher', 'system_cron', $clientIp);
} catch (Throwable $rlHitError) {
    error_log('Cron dispatcher rate limiter hit error.');
}

// ── 6. Web Mode: Dispatch Execution ─────────────────────────────────────────
// Isolated test seam: never invoke SMTP or send real email in test mode
$isMockDispatch = getenv('CRON_TEST_MOCK_DISPATCH') === '1'
    || (isset($_SERVER['HTTP_X_CRON_MOCK']) && $_SERVER['HTTP_X_CRON_MOCK'] === '1' && (getenv('APP_ENV') !== 'production'));

if ($isMockDispatch) {
    echo json_encode([
        'success'   => true,
        'mode'      => 'web_cron',
        'mock'      => true,
        'message'   => 'Test mock dispatcher executed.',
        'timestamp' => date('c'),
    ]);
    exit();
}

try {
    storeNotificationDeliverPendingOrderEmails($conn, 15);
    echo json_encode([
        'success'   => true,
        'mode'      => 'web_cron',
        'message'   => 'Pending order event emails processed.',
        'timestamp' => date('c'),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    error_log('Web Cron dispatcher delivery error.');
    echo json_encode([
        'success' => false,
        'error'   => 'Email dispatcher service encountered an error.',
    ]);
}
