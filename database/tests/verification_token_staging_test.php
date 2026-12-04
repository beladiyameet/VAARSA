<?php

declare(strict_types=1);

define('APP_AUTH_TEST_MODE', true);
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/app/account_security.php';

$requiredDatabase = 'o_product_task4_restore_20261022';
$assertDatabase = static function () use ($conn, $requiredDatabase): void {
    $database = $conn->query('SELECT DATABASE()')->fetch_row()[0] ?? null;
    if ($database !== $requiredDatabase) {
        throw new RuntimeException('Refusing to run verification-token test outside isolated staging.');
    }
};

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
};

$assertDatabase();
$engineResult = $conn->query(
    "SELECT ENGINE FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'account_security_tokens'"
);
$engine = $engineResult->fetch_row()[0] ?? null;
if ($engine !== 'InnoDB') {
    throw new RuntimeException('Refusing to run verification-token test without transactional token storage.');
}

$assertDatabase();
$baselineUsers = (int) $conn->query('SELECT COUNT(*) FROM users')->fetch_row()[0];
$baselineTokens = (int) $conn->query('SELECT COUNT(*) FROM account_security_tokens')->fetch_row()[0];
$username = 'verification-fixture-' . bin2hex(random_bytes(8));
$email = $username . '@example.invalid';
$passwordHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
$conn->begin_transaction();

try {
    $assertDatabase();
    $insertUser = $conn->prepare(
        'INSERT INTO users (username, email, password, email_verified) VALUES (?, ?, ?, 0)'
    );
    $insertUser->bind_param('sss', $username, $email, $passwordHash);
    $insertUser->execute();
    $userId = (int) $conn->insert_id;
    $insertUser->close();

    $assertDatabase();
    $validToken = appAuthCreateToken($conn, $userId, 'verify_email', 3600);
    $assert(
        (int) $conn->query('SELECT @@in_transaction')->fetch_row()[0] === 1,
        'token creation preserves the caller-owned transaction'
    );

    $assertDatabase();
    $wrongPurposeApplied = false;
    $wrongPurposeAccepted = appAuthConsumeToken(
        $conn,
        $validToken,
        'reset_password',
        static function () use (&$wrongPurposeApplied): void {
            $wrongPurposeApplied = true;
        }
    );
    $assert(!$wrongPurposeAccepted && !$wrongPurposeApplied, 'valid token is rejected for the wrong purpose');
    $assert(
        (int) $conn->query('SELECT @@in_transaction')->fetch_row()[0] === 1,
        'wrong-purpose rejection preserves the caller-owned transaction'
    );

    $applyCount = 0;
    $assertDatabase();
    $accepted = appAuthConsumeToken(
        $conn,
        $validToken,
        'verify_email',
        static function (int $tokenUserId) use ($conn, $userId, &$applyCount): void {
            if ($tokenUserId !== $userId) {
                throw new RuntimeException('Verification token user association was incorrect.');
            }
            $updateUser = $conn->prepare(
                'UPDATE users SET email_verified = 1 WHERE id = ? AND email_verified = 0'
            );
            $updateUser->bind_param('i', $tokenUserId);
            $updateUser->execute();
            $applyCount += $updateUser->affected_rows;
            $updateUser->close();
        }
    );
    $assert($accepted && $applyCount === 1, 'unexpired verification token is accepted for its associated synthetic user');

    $assertDatabase();
    $replayApplied = false;
    $replayAccepted = appAuthConsumeToken(
        $conn,
        $validToken,
        'verify_email',
        static function () use (&$replayApplied): void {
            $replayApplied = true;
        }
    );
    $assert(!$replayAccepted && !$replayApplied, 'consumed verification token replay is rejected');
    $assert(
        (int) $conn->query('SELECT @@in_transaction')->fetch_row()[0] === 1,
        'replay rejection preserves the caller-owned transaction'
    );

    $assertDatabase();
    $expiredToken = appAuthCreateToken($conn, $userId, 'verify_email', 3600);
    $expiredHash = hash('sha256', $expiredToken);
    $expire = $conn->prepare(
        'UPDATE account_security_tokens
         SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND)
         WHERE token_hash = ?'
    );
    $expire->bind_param('s', $expiredHash);
    $expire->execute();
    $expire->close();

    $assertDatabase();
    $expiredApplied = false;
    $expiredAccepted = appAuthConsumeToken(
        $conn,
        $expiredToken,
        'verify_email',
        static function () use (&$expiredApplied): void {
            $expiredApplied = true;
        }
    );
    $assert(!$expiredAccepted && !$expiredApplied, 'expired verification token is rejected');

    $unknownToken = bin2hex(random_bytes(32));
    $assertDatabase();
    $unknownApplied = false;
    $unknownAccepted = appAuthConsumeToken(
        $conn,
        $unknownToken,
        'verify_email',
        static function () use (&$unknownApplied): void {
            $unknownApplied = true;
        }
    );
    $assert(!$unknownAccepted && !$unknownApplied, 'unknown well-formed token is rejected');
} finally {
    $conn->rollback();
}

$assertDatabase();
$assert(
    (int) $conn->query('SELECT COUNT(*) FROM users')->fetch_row()[0] === $baselineUsers,
    'synthetic user fixture was rolled back'
);
$assert(
    (int) $conn->query('SELECT COUNT(*) FROM account_security_tokens')->fetch_row()[0] === $baselineTokens,
    'synthetic token fixtures were rolled back'
);

