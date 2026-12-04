<?php

declare(strict_types=1);

define('APP_AUTH_TEST_MODE', true);
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/app/account_security.php';

if ($conn->query('SELECT DATABASE()')->fetch_row()[0] !== 'o_product_task4_restore_20261022') {
    throw new RuntimeException('Refusing to run: select the isolated account-security staging database.');
}
if (
    $conn->query("SHOW COLUMNS FROM users LIKE 'email_verified'")->num_rows !== 1 ||
    $conn->query("SHOW TABLES LIKE 'account_security_tokens'")->num_rows !== 1 ||
    $conn->query("SHOW TABLES LIKE 'login_rate_limits'")->num_rows !== 1
) {
    throw new RuntimeException('Apply the account-security migration to isolated staging before this test.');
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
};

$preferredPasswordHash = appPasswordHash('Preferred-Hash-Phase2-98');
$assert(
    password_verify('Preferred-Hash-Phase2-98', $preferredPasswordHash) &&
    !appPasswordNeedsRehash($preferredPasswordHash),
    'new password hashes use the preferred algorithm and verify'
);
if (defined('PASSWORD_ARGON2ID') && PASSWORD_DEFAULT !== PASSWORD_ARGON2ID) {
    $legacyDefaultHash = password_hash('Legacy-Hash-Phase2-98', PASSWORD_DEFAULT);
    $assert(appPasswordNeedsRehash($legacyDefaultHash), 'legacy default password hashes are eligible for upgrade at sign-in');
}

$baseline = [];
foreach (['users', 'orders', 'cod', 'products', 'shopping', 'account_security_tokens', 'login_rate_limits'] as $table) {
    $baseline[$table] = (int) $conn->query("SELECT COUNT(*) FROM `$table`")->fetch_row()[0];
}
$username = 'phase2-auth-' . bin2hex(random_bytes(8));
$email = $username . '@example.invalid';
$password = 'Initial-Phase2-Password-98';
$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$sentMessages = [];
$GLOBALS['app_auth_test_mail_transport'] = static function (string $recipient, string $subject, string $body) use (&$sentMessages): bool {
    $sentMessages[] = ['recipient' => $recipient, 'subject' => $subject, 'body' => $body];
    return true;
};
putenv('APP_BASE_URL=http://localhost/Online%20product%20selling%20system');
putenv('APP_ENV=development');
$urlTestToken = str_repeat('a', 64);
$assert(
    appAuthActionUrl('verify_email.php', $urlTestToken) ===
        'http://localhost/Online%20product%20selling%20system/verify_email.php#token=' . $urlTestToken,
    'development action URLs preserve the configured local application path'
);
putenv('APP_ENV=production');
putenv('APP_BASE_URL=https://accounts.example.com/store');
$assert(
    appAuthActionUrl('reset_password.php', $urlTestToken) ===
        'https://accounts.example.com/store/reset_password.php#token=' . $urlTestToken,
    'production action URLs accept HTTPS public hosts'
);
putenv('APP_BASE_URL=http://accounts.example.com/store');
$assert(appAuthActionUrl('verify_email.php', $urlTestToken) === null, 'production action URLs reject HTTP');
putenv('APP_BASE_URL=https://localhost/store');
$assert(appAuthActionUrl('verify_email.php', $urlTestToken) === null, 'production action URLs reject localhost');
putenv('APP_BASE_URL=https://localhost./store');
$assert(appAuthActionUrl('verify_email.php', $urlTestToken) === null, 'production action URLs reject localhost with a trailing dot');
putenv('APP_BASE_URL=https://192.168.1.20/store');
$assert(appAuthActionUrl('verify_email.php', $urlTestToken) === null, 'production action URLs reject private IP addresses');
putenv('APP_BASE_URL=https://accounts.example.com/store?next=/');
$assert(appAuthActionUrl('verify_email.php', $urlTestToken) === null, 'action URLs reject query strings');
putenv('APP_BASE_URL=https://accounts.example.com/store#section');
$assert(appAuthActionUrl('verify_email.php', $urlTestToken) === null, 'action URLs reject preconfigured fragments');
putenv('APP_BASE_URL=https://accounts.example.com/%2e%2e/admin');
$assert(appAuthActionUrl('verify_email.php', $urlTestToken) === null, 'action URLs reject parent-directory path segments');
$assert(appAuthActionUrl('verify_email.php', 'not-a-token') === null, 'action URLs reject malformed tokens');
putenv('APP_ENV=development');
putenv('APP_BASE_URL=http://accounts.example.com/store');
$assert(appAuthActionUrl('verify_email.php', $urlTestToken) === null, 'non-HTTPS public action URLs are rejected even outside production mode');
putenv('APP_BASE_URL=http://localhost/Online%20product%20selling%20system');

$conn->begin_transaction();
try {
    $insert = $conn->prepare('INSERT INTO users (username, email, password, email_verified) VALUES (?, ?, ?, 0)');
    $insert->bind_param('sss', $username, $email, $passwordHash);
    $insert->execute();
    $userId = (int) $conn->insert_id;
    $insert->close();

    $verifyToken = appAuthCreateToken($conn, $userId, 'verify_email', 86400);
    $assert(appAuthSendVerificationEmail($email, $verifyToken), 'verification email uses the configured test transport');
    $assert(
        count($sentMessages) === 1 &&
        strpos($sentMessages[0]['body'], 'verify_email.php#token=' . $verifyToken) !== false,
        'verification link carries the token in a URL fragment, not the request path or query'
    );
    $storedToken = $conn->query(
        "SELECT token_hash FROM account_security_tokens WHERE user_id = $userId AND purpose = 'verify_email'"
    )->fetch_assoc();
    $assert(
        $storedToken !== null &&
        $storedToken['token_hash'] === hash('sha256', $verifyToken) &&
        $storedToken['token_hash'] !== $verifyToken,
        'verification tokens are stored only as one-way hashes'
    );

    $verified = appAuthConsumeToken(
        $conn,
        $verifyToken,
        'verify_email',
        static function (int $tokenUserId) use ($conn, $assert): void {
            $statement = $conn->prepare('UPDATE users SET email_verified = 1 WHERE id = ? AND email_verified = 0');
            $statement->bind_param('i', $tokenUserId);
            $statement->execute();
            $assert($statement->affected_rows === 1, 'verification marks only the token owner email as verified');
            $statement->close();
        }
    );
    $assert($verified, 'valid verification token is accepted once');
    $assert(
        !appAuthConsumeToken($conn, $verifyToken, 'verify_email', static function (): void {}),
        'verification token replay is rejected'
    );
    $assert(
        !appAuthConsumeToken($conn, $verifyToken, 'reset_password', static function (): void {}),
        'verification tokens cannot be used for password resets'
    );
    $expiredVerificationToken = appAuthCreateToken($conn, $userId, 'verify_email', 86400);
    $expiredVerificationHash = hash('sha256', $expiredVerificationToken);
    $expireVerification = $conn->prepare(
        'UPDATE account_security_tokens SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE token_hash = ?'
    );
    $expireVerification->bind_param('s', $expiredVerificationHash);
    $expireVerification->execute();
    $expireVerification->close();
    $assert(
        !appAuthConsumeToken($conn, $expiredVerificationToken, 'verify_email', static function (): void {}),
        'expired verification token is rejected'
    );

    $resetToken = appAuthCreateToken($conn, $userId, 'reset_password', 1800);
    $assert(appAuthSendPasswordResetEmail($email, $resetToken), 'password reset email uses the configured test transport');
    $assert(
        strpos($sentMessages[1]['body'], 'reset_password.php#token=' . $resetToken) !== false,
        'reset token is sent only in the link fragment'
    );
    $newPasswordHash = password_hash('New-Phase2-Password-98', PASSWORD_DEFAULT);
    $reset = appAuthConsumeToken(
        $conn,
        $resetToken,
        'reset_password',
        static function (int $tokenUserId) use ($conn, $newPasswordHash): void {
            $statement = $conn->prepare('UPDATE users SET password = ?, email_verified = 1 WHERE id = ?');
            $statement->bind_param('si', $newPasswordHash, $tokenUserId);
            $statement->execute();
            $statement->close();
        }
    );
    $savedHash = $conn->query("SELECT password FROM users WHERE id = $userId")->fetch_row()[0];
    $assert($reset && password_verify('New-Phase2-Password-98', $savedHash), 'valid reset token changes the password hash');
    $assert(!password_verify('Initial-Phase2-Password-98', $savedHash), 'old password no longer verifies after reset');

    $expiredToken = appAuthCreateToken($conn, $userId, 'reset_password', 1800);
    $expiredHash = hash('sha256', $expiredToken);
    $expire = $conn->prepare('UPDATE account_security_tokens SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE token_hash = ?');
    $expire->bind_param('s', $expiredHash);
    $expire->execute();
    $expire->close();
    $assert(
        !appAuthConsumeToken($conn, $expiredToken, 'reset_password', static function (): void {}),
        'expired reset token is rejected'
    );

    $duplicateUsername = strtoupper($username);
    try {
        $duplicate = $conn->prepare('INSERT INTO users (username, email, password) VALUES (?, ?, ?)');
        $duplicateEmail = 'other-' . $username . '@example.invalid';
        $duplicate->bind_param('sss', $duplicateUsername, $duplicateEmail, $passwordHash);
        $duplicate->execute();
        $duplicate->close();
        $assert(false, 'unique username index rejects case-insensitive duplicate');
    } catch (mysqli_sql_exception $error) {
        $assert((int) $error->getCode() === 1062, 'unique username index rejects case-insensitive duplicate');
    }
    try {
        $duplicate = $conn->prepare('INSERT INTO users (username, email, password) VALUES (?, ?, ?)');
        $duplicateName = 'other-' . $username;
        $duplicateEmail = strtoupper($email);
        $duplicate->bind_param('sss', $duplicateName, $duplicateEmail, $passwordHash);
        $duplicate->execute();
        $duplicate->close();
        $assert(false, 'unique email index rejects case-insensitive duplicate');
    } catch (mysqli_sql_exception $error) {
        $assert((int) $error->getCode() === 1062, 'unique email index rejects case-insensitive duplicate');
    }

    $rateIdentifier = $username . '-rate';
    $rateIp = '192.0.2.88';
    $assert(!appAuthRateLimitBlocked($conn, 'customer_login', $rateIdentifier, $rateIp), 'fresh login identifier is not blocked');
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        appAuthRateLimitRecordAttempt($conn, 'customer_login', $rateIdentifier, $rateIp);
    }
    $_SESSION = ['unrelated_session' => 'first'];
    $blockedFromFirstSession = appAuthRateLimitBlocked($conn, 'customer_login', $rateIdentifier, $rateIp);
    $_SESSION = ['unrelated_session' => 'second'];
    $blockedFromSecondSession = appAuthRateLimitBlocked($conn, 'customer_login', $rateIdentifier, $rateIp);
    $assert($blockedFromFirstSession && $blockedFromSecondSession, 'rate limit persists across independent PHP sessions');
    $assert(
        !appAuthRateLimitBlocked($conn, 'admin_login', $rateIdentifier, $rateIp),
        'customer login failures do not consume the administrator login scope'
    );
    appAuthRateLimitReset($conn, 'customer_login', $rateIdentifier, $rateIp);
    $assert(!appAuthRateLimitBlocked($conn, 'customer_login', $rateIdentifier, $rateIp), 'successful-login reset clears account and account/IP buckets');
} finally {
    $conn->rollback();
    unset($GLOBALS['app_auth_test_mail_transport']);
}

foreach ($baseline as $table => $count) {
    $after = (int) $conn->query("SELECT COUNT(*) FROM `$table`")->fetch_row()[0];
    $assert($after === $count, "$table row count is unchanged after rollback");
}
$assert(
    (int) $conn->query("SELECT COUNT(*) FROM users WHERE username = '" . $conn->real_escape_string($username) . "'")->fetch_row()[0] === 0,
    'synthetic staging customer was rolled back'
);
