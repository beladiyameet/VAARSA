<?php

declare(strict_types=1);

/**
 * Vaarsa Rate Limiting & Threat Protection Test Suite
 * Validates rate limiting enforcement for both Admin and User scopes.
 */

require_once dirname(__DIR__) . '/app/helpers.php';
require_once dirname(__DIR__) . '/app/config/app.php';

$conn = getDatabaseConnection();

$testsPassed = 0;
$testsTotal = 0;

function assertCondition(bool $condition, string $message): void
{
    global $testsPassed, $testsTotal;
    $testsTotal++;
    if (!$condition) {
        echo "[FAIL] {$message}\n";
        exit(1);
    }
    echo "[PASS] {$message}\n";
    $testsPassed++;
}

echo "========================================================\n";
echo "   RUNNING RATE LIMITER VERIFICATION TEST SUITE        \n";
echo "========================================================\n\n";

$testIp = '198.51.100.' . random_int(1, 254);
$testUser = 'test_rl_user_' . bin2hex(random_bytes(4));
$testAdmin = 'test_rl_admin_' . bin2hex(random_bytes(4)) . '@vaarsa.local';

// Clean any pre-existing records for test
$conn->query("DELETE FROM login_rate_limits WHERE scope LIKE 'test_%'");

// ── Test 1: Configuration & Rules Inspection ─────────────────────────────────
echo "--- Test 1: Rule Configuration for User & Admin Scopes ---\n";
$userScopes = ['customer_login', 'customer_register', 'customer_contact', 'customer_order', 'customer_coupon', 'customer_review'];
foreach ($userScopes as $scope) {
    $rules = rateLimiterGetRules($scope);
    assertCondition(isset($rules['pair'], $rules['account'], $rules['ip'], $rules['window']), "User scope '$scope' has valid rate limit rules defined");
    assertCondition($rules['pair'] > 0 && $rules['window'] > 0, "User scope '$scope' has positive thresholds");
}

$adminScopes = ['admin_login', 'admin_backup', 'admin_create_staff', 'admin_create_coupon'];
foreach ($adminScopes as $scope) {
    $rules = rateLimiterGetRules($scope);
    assertCondition(isset($rules['pair'], $rules['account'], $rules['ip'], $rules['window']), "Admin scope '$scope' has valid rate limit rules defined");
    assertCondition($rules['pair'] > 0 && $rules['window'] > 0, "Admin scope '$scope' has positive thresholds");
}

// ── Test 2: Bucket Hashing & Integrity ───────────────────────────────────────
echo "\n--- Test 2: Bucket Generation & Hashing ---\n";
$buckets = rateLimiterBuckets('customer_order', $testUser, $testIp);
assertCondition(count($buckets) === 3, "rateLimiterBuckets returns 3 buckets (pair, account, ip)");
assertCondition($buckets[0]['type'] === 'pair' && strlen($buckets[0]['hash']) === 64, "Pair bucket hash is valid 64-char sha256");
assertCondition($buckets[1]['type'] === 'account' && strlen($buckets[1]['hash']) === 64, "Account bucket hash is valid 64-char sha256");
assertCondition($buckets[2]['type'] === 'ip' && strlen($buckets[2]['hash']) === 64, "IP bucket hash is valid 64-char sha256");

// ── Test 3: User Scope Rate Limiting (customer_contact) ──────────────────────
echo "\n--- Test 3: User Scope (customer_contact) Throttling ---\n";
assertCondition(!rateLimiterIsBlocked($conn, 'customer_contact', $testUser, $testIp), "Fresh user identifier is not blocked initially");

// Hit 5 times (limit is 5)
for ($i = 1; $i <= 5; $i++) {
    rateLimiterHit($conn, 'customer_contact', $testUser, $testIp);
}
assertCondition(rateLimiterIsBlocked($conn, 'customer_contact', $testUser, $testIp), "User identifier is blocked after reaching limit (5 attempts)");

// Reset test identifier
rateLimiterReset($conn, 'customer_contact', $testUser, $testIp);
assertCondition(!rateLimiterIsBlocked($conn, 'customer_contact', $testUser, $testIp), "rateLimiterReset clears account and unblocks user identifier");

// ── Test 4: User Scope Coupon Brute-Force (customer_coupon) ──────────────────
echo "\n--- Test 4: User Scope (customer_coupon) Brute-Force Protection ---\n";
$couponIdentifier = 'user_coupon_' . bin2hex(random_bytes(3));
assertCondition(!rateLimiterIsBlocked($conn, 'customer_coupon', $couponIdentifier, $testIp), "Fresh coupon tester is not blocked");

for ($i = 1; $i <= 10; $i++) {
    rateLimiterHit($conn, 'customer_coupon', $couponIdentifier, $testIp);
}
assertCondition(rateLimiterIsBlocked($conn, 'customer_coupon', $couponIdentifier, $testIp), "Coupon tester is blocked after 10 failed coupon attempts");

// Reset upon valid coupon
rateLimiterReset($conn, 'customer_coupon', $couponIdentifier, $testIp);
assertCondition(!rateLimiterIsBlocked($conn, 'customer_coupon', $couponIdentifier, $testIp), "rateLimiterReset unblocks coupon identifier");

// ── Test 5: Admin Scope (admin_backup) Rate Limiting ─────────────────────────
echo "\n--- Test 5: Admin Scope (admin_backup) Throttling ---\n";
assertCondition(!rateLimiterIsBlocked($conn, 'admin_backup', $testAdmin, $testIp), "Admin is not blocked initially for backup exports");

// Limit is 5
for ($i = 1; $i <= 5; $i++) {
    rateLimiterHit($conn, 'admin_backup', $testAdmin, $testIp);
}
assertCondition(rateLimiterIsBlocked($conn, 'admin_backup', $testAdmin, $testIp), "Admin is blocked after 5 backup downloads within window");

// ── Test 6: Admin Scope (admin_create_staff) Rate Limiting ───────────────────
echo "\n--- Test 6: Admin Scope (admin_create_staff) Throttling ---\n";
$staffActor = 'manager_' . bin2hex(random_bytes(3)) . '@vaarsa.local';
assertCondition(!rateLimiterIsBlocked($conn, 'admin_create_staff', $staffActor, $testIp), "Admin actor is not blocked for staff creation");

for ($i = 1; $i <= 10; $i++) {
    rateLimiterHit($conn, 'admin_create_staff', $staffActor, $testIp);
}
assertCondition(rateLimiterIsBlocked($conn, 'admin_create_staff', $staffActor, $testIp), "Admin actor is blocked after 10 staff creations");

// ── Test 7: Diagnostics & Active Throttles Retrieval ─────────────────────────
echo "\n--- Test 7: rateLimiterGetActiveStatus Diagnostics ---\n";
$activeStatus = rateLimiterGetActiveStatus($conn, 10);
assertCondition(is_array($activeStatus), "rateLimiterGetActiveStatus returns an array");
assertCondition(count($activeStatus) > 0, "rateLimiterGetActiveStatus contains recorded throttling records");
assertCondition(isset($activeStatus[0]['scope'], $activeStatus[0]['bucket_hash'], $activeStatus[0]['attempts'], $activeStatus[0]['window_started_at']), "Active records contain all required schema columns");

// ── Test 8: Admin Emergency Unlock (rateLimiterClearAll) ─────────────────────
echo "\n--- Test 8: Admin Emergency Reset Tool (rateLimiterClearAll) ---\n";
// Clear specifically admin_backup scope
$clearedBackup = rateLimiterClearAll($conn, 'admin_backup');
assertCondition($clearedBackup > 0, "rateLimiterClearAll selectively cleared admin_backup records");
assertCondition(!rateLimiterIsBlocked($conn, 'admin_backup', $testAdmin, $testIp), "Admin is immediately unblocked for backup exports");

// Clear all scopes
$clearedAll = rateLimiterClearAll($conn);
assertCondition($clearedAll >= 0, "rateLimiterClearAll successfully executed global reset");
assertCondition(!rateLimiterIsBlocked($conn, 'admin_create_staff', $staffActor, $testIp), "All admin and user scopes are unblocked after global reset");

echo "\n========================================================\n";
echo ">>> SUCCESS: ALL {$testsPassed}/{$testsTotal} RATE LIMITER TESTS PASSED <<<\n";
echo "========================================================\n";
