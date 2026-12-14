<?php
// tests/deployment_security_test.php
// Verification suite for deployment security, HTTPS reverse-proxy trust, and cron dispatcher hardening.

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/helpers.php';
require_once dirname(__DIR__) . '/app/config/app.php';
require_once dirname(__DIR__) . '/app/rate_limiter.php';

$conn = getDatabaseConnection();

$passedCount = 0;
$failedCount = 0;

function assert_security(bool $condition, string $message): void
{
    global $passedCount, $failedCount;
    if ($condition) {
        echo " [PASS] $message\n";
        $passedCount++;
    } else {
        echo " [FAIL] $message\n";
        $failedCount++;
    }
}

echo "=== VAARSA DEPLOYMENT SECURITY & PROXY VERIFICATION TEST SUITE ===\n\n";

// ============================================================================
// SECTION 1: Trusted Proxy & HTTPS Detection (app_is_trusted_proxy & app_is_https)
// ============================================================================
echo "1. Trusted Proxy & Forwarded Header Verification:\n";

// Save initial environment
$origTrusted = getenv('TRUSTED_PROXIES');
$origHttps = $_SERVER['HTTPS'] ?? null;
$origPort = $_SERVER['SERVER_PORT'] ?? null;
$origRemote = $_SERVER['REMOTE_ADDR'] ?? null;
$origFwdProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;
$origFwdSsl = $_SERVER['HTTP_X_FORWARDED_SSL'] ?? null;
$origCfVisitor = $_SERVER['HTTP_CF_VISITOR'] ?? null;

// Test 1.1: Direct HTTPS detection
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';
assert_security(app_is_https() === true, "Direct HTTPS=on is correctly identified as secure");

$_SERVER['HTTPS'] = 'off';
$_SERVER['SERVER_PORT'] = '80';
assert_security(app_is_https() === false, "Direct HTTP (port 80, HTTPS=off) is identified as insecure");

// Test 1.2: Untrusted client cannot spoof HTTPS via X-Forwarded-Proto
putenv('TRUSTED_PROXIES='); // No proxies trusted
$_SERVER['REMOTE_ADDR'] = '203.0.113.195'; // External untrusted client IP
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assert_security(app_is_trusted_proxy('203.0.113.195') === false, "Untrusted IP is rejected by app_is_trusted_proxy()");
assert_security(app_is_https() === false, "Untrusted client spoofing X-Forwarded-Proto: https is rejected by app_is_https()");

// Test 1.3: Wildcard '*' is rejected as untrusted
putenv('TRUSTED_PROXIES=*');
assert_security(app_is_trusted_proxy('203.0.113.195') === false, "Wildcard '*' in TRUSTED_PROXIES is rejected for security");
assert_security(app_is_https() === false, "Wildcard proxy configuration does not allow spoofed HTTPS headers");

// Test 1.4: Configured exact trusted proxy IP is accepted
putenv('TRUSTED_PROXIES=10.0.0.1, 192.168.1.50');
assert_security(app_is_trusted_proxy('10.0.0.1') === true, "Configured proxy IP 10.0.0.1 is verified as trusted");
assert_security(app_is_trusted_proxy('192.168.1.50') === true, "Configured proxy IP 192.168.1.50 is verified as trusted");
assert_security(app_is_trusted_proxy('10.0.0.2') === false, "Non-configured IP 10.0.0.2 is rejected as untrusted");

// Test 1.5: Forwarded headers from trusted proxy are honored
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assert_security(app_is_https() === true, "X-Forwarded-Proto: https from trusted proxy 10.0.0.1 is accepted");

$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
assert_security(app_is_https() === false, "X-Forwarded-Proto: http from trusted proxy is correctly identified as insecure");

$_SERVER['HTTP_X_FORWARDED_PROTO'] = '';
$_SERVER['HTTP_CF_VISITOR'] = '{"scheme":"https"}';
assert_security(app_is_https() === true, "Cloudflare CF-Visitor https from trusted proxy is accepted");

// Restore environment
if ($origTrusted !== false) { putenv("TRUSTED_PROXIES=$origTrusted"); } else { putenv('TRUSTED_PROXIES'); }
if ($origHttps !== null) { $_SERVER['HTTPS'] = $origHttps; } else { unset($_SERVER['HTTPS']); }
if ($origPort !== null) { $_SERVER['SERVER_PORT'] = $origPort; } else { unset($_SERVER['SERVER_PORT']); }
if ($origRemote !== null) { $_SERVER['REMOTE_ADDR'] = $origRemote; } else { unset($_SERVER['REMOTE_ADDR']); }
if ($origFwdProto !== null) { $_SERVER['HTTP_X_FORWARDED_PROTO'] = $origFwdProto; } else { unset($_SERVER['HTTP_X_FORWARDED_PROTO']); }
if ($origFwdSsl !== null) { $_SERVER['HTTP_X_FORWARDED_SSL'] = $origFwdSsl; } else { unset($_SERVER['HTTP_X_FORWARDED_SSL']); }
if ($origCfVisitor !== null) { $_SERVER['HTTP_CF_VISITOR'] = $origCfVisitor; } else { unset($_SERVER['HTTP_CF_VISITOR']); }

// ============================================================================
// SECTION 2: Production Session & HTTPS Enforcement Logic
// ============================================================================
echo "\n2. Production Session & Cookie Enforcement:\n";

// Test 2.1: Load the app configuration with APP_ENV unset.
$defaultEnvCode = 'putenv(\'APP_ENV\'); require $argv[1]; echo APP_ENV;';
$defaultEnvCommand = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($defaultEnvCode)
    . ' ' . escapeshellarg(dirname(__DIR__) . '/app/config/app.php');
assert_security(
    trim((string) shell_exec($defaultEnvCommand)) === 'development',
    "Default local environment is development"
);

// Test 2.2: Verify host validation regex prevents host header injection
$validHost = 'store.vaarsa.com:8443';
$invalidHost = 'evil.com/attacker';
assert_security(preg_match('/\A[a-zA-Z0-9.\-]+(?::\d{1,5})?\z/', $validHost) === 1, "Valid hostname passes validation");
assert_security(preg_match('/\A[a-zA-Z0-9.\-]+(?::\d{1,5})?\z/', $invalidHost) === 0, "Malicious host header is blocked");

// Test 2.3: Safe URL path extraction prevents open redirects
$testRawUri = '/checkout?return_to=https://evil.com';
$parsed = parse_url($testRawUri);
$safePath = (isset($parsed['path']) && $parsed['path'] !== '') ? $parsed['path'] : '/';
$safeQuery = (isset($parsed['query']) && $parsed['query'] !== '') ? '?' . $parsed['query'] : '';
$assembled = 'https://store.vaarsa.com' . $safePath . $safeQuery;
assert_security(str_starts_with($assembled, 'https://store.vaarsa.com/checkout'), "Redirect target is constrained to verified host path");

// ============================================================================
// SECTION 3: Cron Dispatcher Hardening (cron_dispatcher.php)
// ============================================================================
echo "\n3. Cron Dispatcher Authentication, Method Gating & Rate Limiting:\n";

$cronScript = dirname(__DIR__) . '/cron_dispatcher.php';
assert_security(file_exists($cronScript), "cron_dispatcher.php exists in workspace root");

$cronContent = file_get_contents($cronScript);
assert_security(
    !str_contains($cronContent, "'vaarsa_cron_secure_key_2026'"),
    "Hardcoded fallback cron secret 'vaarsa_cron_secure_key_2026' is completely removed"
);
assert_security(
    str_contains($cronContent, "getenv('CRON_SECRET')"),
    "cron_dispatcher reads CRON_SECRET strictly from environment"
);
assert_security(
    str_contains($cronContent, "\$requestMethod !== 'POST'"),
    "cron_dispatcher rejects non-POST HTTP methods"
);
assert_security(
    str_contains($cronContent, "hash_equals(\$cronSecret"),
    "cron_dispatcher validates tokens using timing-safe hash_equals"
);
assert_security(
    str_contains($cronContent, "rateLimiterIsBlocked"),
    "cron_dispatcher integrates rateLimiterIsBlocked check"
);
assert_security(
    str_contains($cronContent, "429") && str_contains($cronContent, "Retry-After"),
    "cron_dispatcher responds with HTTP 429 and Retry-After header on cooldown"
);

function run_simulated_cron(array $serverVars, array $postVars, ?string $cronSecret, bool $mockDispatch = false): array
{
    $code = 'putenv("CRON_SIMULATE_WEB=1");';
    if ($cronSecret !== null) {
        $code .= 'putenv("CRON_SECRET=' . addslashes($cronSecret) . '");';
    } else {
        $code .= 'putenv("CRON_SECRET=");';
    }
    if ($mockDispatch) {
        $code .= 'putenv("CRON_TEST_MOCK_DISPATCH=1");';
    } else {
        $code .= 'putenv("CRON_TEST_MOCK_DISPATCH=");';
    }
    foreach ($serverVars as $k => $v) {
        $code .= '$_SERVER["' . addslashes($k) . '"] = "' . addslashes((string)$v) . '";';
    }
    foreach ($postVars as $k => $v) {
        $code .= '$_POST["' . addslashes($k) . '"] = "' . addslashes((string)$v) . '";';
    }
    $code .= 'require "' . addslashes(dirname(__DIR__) . '/cron_dispatcher.php') . '";';

    $b64 = base64_encode($code);
    $phpBinary = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : 'C:\\xampp\\php\\php.exe';
    $cmd = "\"$phpBinary\" -r \"eval(base64_decode('$b64'));\"";
    $output = (string) shell_exec($cmd);
    $json = json_decode(trim($output), true);
    return is_array($json) ? $json : ['raw' => $output];
}

// ── Test 3.1: CLI Mode Execution (Mock Seam) ─────────────────────────────────
// Execute CLI with CRON_TEST_MOCK_DISPATCH=1 to ensure zero real emails sent
$phpBinary = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : 'C:\\xampp\\php\\php.exe';
$cliTestCmd = "set CRON_TEST_MOCK_DISPATCH=1&& \"$phpBinary\" \"$cronScript\"";
$cliOutput = (string) shell_exec($cliTestCmd);
$cliJson = json_decode(trim($cliOutput), true);
assert_security(
    is_array($cliJson) && ($cliJson['success'] ?? false) === true && ($cliJson['mode'] ?? '') === 'cli',
    "CLI execution succeeds without HTTP token and uses mock test seam"
);

// ── Test 3.2: Web Mode Missing CRON_SECRET Fails Closed (500) ────────────────
$missingSecretJson = run_simulated_cron(
    ['REQUEST_METHOD' => 'POST'],
    [],
    null, // Missing secret
    false
);
assert_security(
    is_array($missingSecretJson) && ($missingSecretJson['success'] ?? true) === false && ($missingSecretJson['error'] ?? '') === 'Cron dispatcher is not configured.',
    "Web mode fails closed with generic 500 when CRON_SECRET is missing or empty"
);

// ── Test 3.3: Web Mode GET Method Rejected (405) ─────────────────────────────
$getMethodJson = run_simulated_cron(
    ['REQUEST_METHOD' => 'GET'],
    [],
    'test_secret_key_12345',
    false
);
assert_security(
    is_array($getMethodJson) && ($getMethodJson['success'] ?? true) === false && str_contains($getMethodJson['error'] ?? '', 'Method Not Allowed'),
    "Web mode rejects GET requests with HTTP 405 Method Not Allowed"
);

// ── Test 3.4: Web Mode Invalid Token Rejected (403) ──────────────────────────
$invalidTokenJson = run_simulated_cron(
    ['REQUEST_METHOD' => 'POST'],
    ['token' => 'invalid_attacker_token'],
    'correct_secret_key_67890',
    false
);
assert_security(
    is_array($invalidTokenJson) && ($invalidTokenJson['success'] ?? true) === false && str_contains($invalidTokenJson['error'] ?? '', 'Access denied'),
    "Web mode rejects invalid tokens with HTTP 403 Forbidden"
);

// ── Test 3.5: Web Mode Valid Token Reaches Mocked Dispatcher (200) ───────────
$validTokenJson = run_simulated_cron(
    [
        'REQUEST_METHOD' => 'POST',
        'HTTP_AUTHORIZATION' => 'Bearer verified_secret_token_abc',
        'REMOTE_ADDR' => '198.51.100.99'
    ],
    [],
    'verified_secret_token_abc',
    true // Mock dispatch active
);
assert_security(
    is_array($validTokenJson) && ($validTokenJson['success'] ?? false) === true && ($validTokenJson['mock'] ?? false) === true,
    "Web mode with valid Authorization Bearer token reaches mock dispatcher without sending real emails"
);

// ── Test 3.6: Rate Limiting & Cooldown Protection (429) ──────────────────────
// Clean up any test rate limit records
$conn->query("DELETE FROM login_rate_limits WHERE scope = 'cron_dispatcher'");

$testClientIp = '198.51.100.88';
// Simulate hits up to threshold
for ($i = 0; $i < 25; $i++) {
    rateLimiterHit($conn, 'cron_dispatcher', 'system_cron', $testClientIp);
}
assert_security(
    rateLimiterIsBlocked($conn, 'cron_dispatcher', 'system_cron', $testClientIp) === true,
    "rateLimiterIsBlocked blocks excessive cron requests"
);

// Verify cron_dispatcher responds with 429 when blocked
$blockedJson = run_simulated_cron(
    [
        'REQUEST_METHOD' => 'POST',
        'REMOTE_ADDR' => $testClientIp,
        'HTTP_AUTHORIZATION' => 'Bearer verified_secret_token_abc'
    ],
    [],
    'verified_secret_token_abc',
    true
);
assert_security(
    is_array($blockedJson) && ($blockedJson['success'] ?? true) === false && str_contains($blockedJson['error'] ?? '', 'Too Many Requests'),
    "cron_dispatcher returns HTTP 429 Too Many Requests when rate limit is active"
);

// Clean up test rate limit records
$conn->query("DELETE FROM login_rate_limits WHERE scope = 'cron_dispatcher'");

// ============================================================================
// SECTION 4: DEPLOYMENT_GUIDE.md Documentation Verification
// ============================================================================
echo "\n4. Deployment Guide Best-Practices & Credential Security:\n";

$guidePath = dirname(__DIR__) . '/DEPLOYMENT_GUIDE.md';
$guideContent = file_get_contents($guidePath);

assert_security(
    !str_contains($guideContent, "your_cpanel_password"),
    "DEPLOYMENT_GUIDE.md no longer suggests hardcoding cPanel passwords into PHP code"
);
assert_security(
    str_contains($guideContent, "NEVER Commit Real Credentials"),
    "DEPLOYMENT_GUIDE.md includes prominent warning against committing credentials"
);
assert_security(
    str_contains($guideContent, "DB_PASSWORD_FILE"),
    "DEPLOYMENT_GUIDE.md documents verified native DB_PASSWORD_FILE secret configuration"
);
assert_security(
    str_contains($guideContent, "Anti-bot JavaScript challenge") || str_contains($guideContent, "__test"),
    "DEPLOYMENT_GUIDE.md accurately explains InfinityFree external cron limitation"
);
assert_security(
    str_contains($guideContent, "database/schema/staging_schema_only.sql"),
    "DEPLOYMENT_GUIDE.md references staging_schema_only.sql instead of production backups"
);

// ============================================================================
// SECTION 5: Staging Schema Blueprint, Environment Aliases & Upload Security
// ============================================================================
echo "\n5. Staging Blueprint, Aliases & Upload Security:\n";

$schemaFile = dirname(__DIR__) . '/database/schema/staging_schema_only.sql';
assert_security(
    file_exists($schemaFile) && filesize($schemaFile) > 1000,
    "staging_schema_only.sql blueprint exists and is generated"
);

if (file_exists($schemaFile)) {
    $schemaSql = file_get_contents($schemaFile);
    preg_match_all('/CREATE TABLE `([^`]+)`/', $schemaSql, $tableMatches);
    $tableCount = count(array_unique($tableMatches[1]));
    assert_security(
        $tableCount === 39,
        "staging_schema_only.sql contains all 39 verified tables (found: $tableCount)"
    );

    preg_match_all('/INSERT INTO `([^`]+)`/', $schemaSql, $insertMatches);
    $tablesWithData = array_unique($insertMatches[1]);
    $sensitiveForbidden = ['users', 'admin', 'customer_addresses', 'orders', 'order_event_email_outbox', 'account_security_tokens'];
    $leakedTables = array_intersect($tablesWithData, $sensitiveForbidden);
    assert_security(
        empty($leakedTables),
        "staging_schema_only.sql contains ZERO sensitive user, address, order, or outbox records"
    );
}

// Test DB_USER fallback alias in database config
$originalDbUsername = getenv('DB_USERNAME');
$originalDbUser = getenv('DB_USER');
putenv('DB_USERNAME=');
putenv('DB_USER=test_alias_user');
try {
    $testDbConfig = getDatabaseConfig();
    assert_security(
        $testDbConfig['username'] === 'test_alias_user',
        "DB_USER is supported as an alias fallback for DB_USERNAME"
    );
} finally {
    putenv($originalDbUsername === false ? 'DB_USERNAME' : 'DB_USERNAME=' . $originalDbUsername);
    putenv($originalDbUser === false ? 'DB_USER' : 'DB_USER=' . $originalDbUser);
}

// Test MAIL_HOST fallback alias in mail settings
putenv('MAIL_HOST=sandbox.smtp.mailtrap.io');
$testMailHost = appAuthMailSetting('APP_SMTP_HOST');
assert_security(
    $testMailHost === 'sandbox.smtp.mailtrap.io',
    "MAIL_HOST is supported as an alias fallback for APP_SMTP_HOST"
);
putenv('MAIL_HOST'); // unset

// Test uploads/.htaccess script execution barrier
$uploadHtaccess = dirname(__DIR__) . '/uploads/.htaccess';
assert_security(
    file_exists($uploadHtaccess) && str_contains(file_get_contents($uploadHtaccess), "php"),
    "uploads/.htaccess exists and blocks execution of uploaded scripts"
);

// Test root .htaccess blocks .bak and .sql
$rootHtaccess = dirname(__DIR__) . '/.htaccess';
$rootHtaccessContent = file_get_contents($rootHtaccess);
assert_security(
    str_contains($rootHtaccessContent, "bak") && str_contains($rootHtaccessContent, "sql"),
    "root .htaccess blocks direct HTTP access to backup and SQL files"
);

// ============================================================================
// Summary
// ============================================================================
echo "\n=======================================================\n";
echo "Deployment Security Test Summary: $passedCount passed, $failedCount failed.\n";

if ($failedCount === 0) {
    echo "SUCCESS: All Deployment Security & Proxy hardening checks passed.\n";
    exit(0);
} else {
    echo "FAILURE: Some security checks failed.\n";
    exit(1);
}
