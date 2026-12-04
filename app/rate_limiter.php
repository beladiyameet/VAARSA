<?php

declare(strict_types=1);

/**
 * Vaarsa Unified Rate Limiter & Threat Protection System
 *
 * Protects both customer (user) and administrative endpoints against
 * brute-force attacks, spam submissions, inventory denial-of-service,
 * credential stuffing, and resource exhaustion.
 */

function rateLimiterClientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (filter_var($ip, FILTER_VALIDATE_IP)) {
        return (string) $ip;
    }
    return '127.0.0.1';
}

function rateLimiterGetRules(string $scope): array
{
    static $defaultRules = [
        'customer_login'      => ['pair' => 5,  'account' => 10, 'ip' => 50,  'window' => 15],
        'customer_register'   => ['pair' => 5,  'account' => 5,  'ip' => 15,  'window' => 15],
        'customer_contact'    => ['pair' => 5,  'account' => 5,  'ip' => 15,  'window' => 15],
        'customer_order'      => ['pair' => 10, 'account' => 10, 'ip' => 25,  'window' => 15],
        'customer_coupon'     => ['pair' => 10, 'account' => 10, 'ip' => 30,  'window' => 15],
        'customer_review'     => ['pair' => 5,  'account' => 5,  'ip' => 15,  'window' => 15],
        'password_reset'      => ['pair' => 5,  'account' => 5,  'ip' => 20,  'window' => 15],
        'admin_login'         => ['pair' => 5,  'account' => 5,  'ip' => 25,  'window' => 15],
        'admin_backup'        => ['pair' => 5,  'account' => 5,  'ip' => 10,  'window' => 15],
        'admin_create_staff'  => ['pair' => 10, 'account' => 10, 'ip' => 20,  'window' => 15],
        'admin_create_coupon' => ['pair' => 15, 'account' => 15, 'ip' => 30,  'window' => 15],
        'admin_resend_email'  => ['pair' => 20, 'account' => 20, 'ip' => 50,  'window' => 15],
        'cron_dispatcher'     => ['pair' => 10, 'account' => 10, 'ip' => 20,  'window' => 15],
    ];

    return $defaultRules[$scope] ?? ['pair' => 5, 'account' => 10, 'ip' => 30, 'window' => 15];
}

function rateLimiterBuckets(string $scope, string $identifier, ?string $clientIp = null): array
{
    $ip = $clientIp ?? rateLimiterClientIp();
    $rules = rateLimiterGetRules($scope);
    $accountHash = hash('sha256', strtolower(trim($identifier)));
    $ipHash = hash('sha256', $ip);

    return [
        ['type' => 'pair',    'hash' => hash('sha256', 'pair:' . $accountHash . ':' . $ipHash), 'limit' => $rules['pair']],
        ['type' => 'account', 'hash' => hash('sha256', 'account:' . $accountHash),              'limit' => $rules['account']],
        ['type' => 'ip',      'hash' => hash('sha256', 'ip:' . $ipHash),                       'limit' => $rules['ip']],
    ];
}

/**
 * Check whether an action in the specified scope is currently blocked.
 */
function rateLimiterIsBlocked(mysqli $conn, string $scope, string $identifier, ?string $clientIp = null): bool
{
    $rules = rateLimiterGetRules($scope);
    $windowMinutes = (int) $rules['window'];
    $buckets = rateLimiterBuckets($scope, $identifier, $clientIp);

    $stmt = $conn->prepare("
        SELECT bucket_hash, attempts FROM login_rate_limits
        WHERE scope = ? AND bucket_hash IN (?, ?, ?)
          AND window_started_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE)
    ");
    if (!$stmt) {
        return false;
    }

    $h0 = $buckets[0]['hash'];
    $h1 = $buckets[1]['hash'];
    $h2 = $buckets[2]['hash'];
    $stmt->bind_param('ssssi', $scope, $h0, $h1, $h2, $windowMinutes);
    $stmt->execute();
    $res = $stmt->get_result();
    $attemptsByBucket = [];
    while ($row = $res->fetch_assoc()) {
        $attemptsByBucket[$row['bucket_hash']] = (int) $row['attempts'];
    }
    $stmt->close();

    foreach ($buckets as $b) {
        $cnt = $attemptsByBucket[$b['hash']] ?? 0;
        if ($cnt >= $b['limit']) {
            return true;
        }
    }

    return false;
}

/**
 * Record an attempt/hit for the given scope and identifier.
 */
function rateLimiterHit(mysqli $conn, string $scope, string $identifier, ?string $clientIp = null): void
{
    $rules = rateLimiterGetRules($scope);
    $windowMinutes = (int) $rules['window'];
    $buckets = rateLimiterBuckets($scope, $identifier, $clientIp);

    $stmt = $conn->prepare("
        INSERT INTO login_rate_limits (scope, bucket_hash, attempts, window_started_at)
        VALUES (?, ?, 1, UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE
            attempts = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE), 1, attempts + 1),
            window_started_at = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE), UTC_TIMESTAMP(), window_started_at)
    ");
    if (!$stmt) {
        return;
    }

    foreach ($buckets as $b) {
        $h = $b['hash'];
        $stmt->bind_param('ssii', $scope, $h, $windowMinutes, $windowMinutes);
        $stmt->execute();
    }
    $stmt->close();

    // Occasional probabilistic cleanup
    if (random_int(1, 100) === 1) {
        $conn->query("DELETE FROM login_rate_limits WHERE window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 DAY)");
    }
}

/**
 * Reset rate limit counters after successful action (e.g. valid login).
 */
function rateLimiterReset(mysqli $conn, string $scope, string $identifier, ?string $clientIp = null): void
{
    $buckets = rateLimiterBuckets($scope, $identifier, $clientIp);
    $stmt = $conn->prepare("
        DELETE FROM login_rate_limits
        WHERE scope = ? AND bucket_hash IN (?, ?)
    ");
    if ($stmt) {
        $h0 = $buckets[0]['hash'];
        $h1 = $buckets[1]['hash'];
        $stmt->bind_param('sss', $scope, $h0, $h1);
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Get active rate limit status for administrative diagnostics.
 */
function rateLimiterGetActiveStatus(mysqli $conn, int $limit = 50): array
{
    $res = $conn->query("
        SELECT scope, bucket_hash, attempts, window_started_at
        FROM login_rate_limits
        WHERE window_started_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 60 MINUTE)
        ORDER BY attempts DESC, window_started_at DESC
        LIMIT " . (int) $limit
    );

    if (!$res) {
        return [];
    }

    return $res->fetch_all(MYSQLI_ASSOC);
}

/**
 * Clear rate limit records (admin reset).
 */
function rateLimiterClearAll(mysqli $conn, ?string $scope = null): int
{
    if ($scope !== null && $scope !== '') {
        $stmt = $conn->prepare("DELETE FROM login_rate_limits WHERE scope = ?");
        $stmt->bind_param('s', $scope);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }

    $conn->query("DELETE FROM login_rate_limits");
    return $conn->affected_rows;
}
