<?php

declare(strict_types=1);

const APP_AUTH_TOKEN_PURPOSES = ['verify_email', 'reset_password'];

function appAuthMailSettings(): array
{
    static $settings = null;
    if (is_array($settings)) {
        return $settings;
    }

    $loadedSettings = [];

    // Support optional app/config/mail.local.php for shared hosting (InfinityFree / cPanel)
    $localMailConfig = dirname(__DIR__) . '/config/mail.local.php';
    if (is_file($localMailConfig) && is_readable($localMailConfig)) {
        $localSettings = require $localMailConfig;
        if (is_array($localSettings)) {
            $loadedSettings = $localSettings;
        }
    }
    $configPathValue = getenv('APP_PRIVATE_MAIL_CONFIG');
    $configPath = is_string($configPathValue) && $configPathValue !== ''
        ? $configPathValue
        : (PHP_OS_FAMILY === 'Windows' ? 'C:\\xampp\\private\\vaarsa-mail.php' : '');

    if ($configPath !== '' && file_exists($configPath)) {
        $realConfigPath = realpath($configPath);
        if ($realConfigPath === false || !is_file($realConfigPath) || !is_readable($realConfigPath)) {
            throw new RuntimeException('The private mail configuration file is unavailable.');
        }

        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $realDocumentRoot = is_string($documentRoot) && $documentRoot !== ''
            ? realpath($documentRoot)
            : false;
        if ($realDocumentRoot !== false) {
            $rootPrefix = rtrim($realDocumentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            $normalizedRoot = PHP_OS_FAMILY === 'Windows' ? strtolower($rootPrefix) : $rootPrefix;
            $normalizedConfig = PHP_OS_FAMILY === 'Windows' ? strtolower($realConfigPath) : $realConfigPath;
            if (
                $normalizedConfig === rtrim($normalizedRoot, DIRECTORY_SEPARATOR) ||
                strpos($normalizedConfig, $normalizedRoot) === 0
            ) {
                throw new RuntimeException('The private mail configuration must be outside the web document root.');
            }
        }

        $fileSettings = require $realConfigPath;
        if (!is_array($fileSettings)) {
            throw new RuntimeException('The private mail configuration must return an array.');
        }
        foreach ([
            'APP_SMTP_HOST',
            'APP_SMTP_PORT',
            'APP_SMTP_ENCRYPTION',
            'APP_SMTP_USERNAME',
            'APP_SMTP_PASSWORD',
            'APP_MAIL_FROM',
            'APP_BASE_URL',
        ] as $name) {
            if (isset($fileSettings[$name]) && !is_string($fileSettings[$name])) {
                throw new RuntimeException('The private mail configuration contains an invalid setting.');
            }
        }
        $loadedSettings = $fileSettings;
    }

    $settings = $loadedSettings;

    return $settings;
}

function appAuthMailSetting(string $name): ?string
{
    $aliases = [
        'APP_SMTP_HOST'       => ['APP_SMTP_HOST', 'MAIL_HOST'],
        'APP_SMTP_PORT'       => ['APP_SMTP_PORT', 'MAIL_PORT'],
        'APP_SMTP_USERNAME'   => ['APP_SMTP_USERNAME', 'APP_SMTP_USER', 'MAIL_USERNAME'],
        'APP_SMTP_PASSWORD'   => ['APP_SMTP_PASSWORD', 'APP_SMTP_PASS', 'MAIL_PASSWORD'],
        'APP_SMTP_ENCRYPTION' => ['APP_SMTP_ENCRYPTION', 'MAIL_ENCRYPTION'],
        'APP_MAIL_FROM'       => ['APP_MAIL_FROM', 'MAIL_FROM_ADDRESS'],
    ];

    $candidates = $aliases[$name] ?? [$name];

    foreach ($candidates as $candidate) {
        $environmentValue = getenv($candidate);
        if (is_string($environmentValue) && $environmentValue !== '') {
            return $environmentValue;
        }
    }

    $settings = appAuthMailSettings();
    foreach ($candidates as $candidate) {
        $configuredValue = $settings[$candidate] ?? null;
        if (is_string($configuredValue) && $configuredValue !== '') {
            return $configuredValue;
        }
    }

    return null;
}

function appPasswordHashAlgorithm(): string
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

function appPasswordMaxBytes(): int
{
    return appPasswordHashAlgorithm() === PASSWORD_BCRYPT ? 72 : 4096;
}

function appPasswordHash(string $password): string
{
    if (appPasswordHashAlgorithm() === PASSWORD_BCRYPT && strlen($password) > 72) {
        throw new InvalidArgumentException('Passwords cannot exceed 72 bytes with bcrypt.');
    }

    return password_hash($password, appPasswordHashAlgorithm());
}

function appPasswordNeedsRehash(string $hash): bool
{
    return password_needs_rehash($hash, appPasswordHashAlgorithm());
}

function appAuthRateLimitBuckets(string $scope, string $identifier, string $clientIp): array
{
    $accountHash = hash('sha256', strtolower(trim($identifier)));
    $ipHash = hash('sha256', $clientIp);

    return [
        ['hash' => hash('sha256', 'account:' . $accountHash), 'limit' => 10],
        ['hash' => hash('sha256', 'pair:' . $accountHash . ':' . $ipHash), 'limit' => 5],
        ['hash' => hash('sha256', 'ip:' . $ipHash), 'limit' => 50],
    ];
}

function appAuthRateLimitBlocked(mysqli $conn, string $scope, string $identifier, string $clientIp): bool
{
    $buckets = appAuthRateLimitBuckets($scope, $identifier, $clientIp);
    $statement = $conn->prepare(
        'SELECT bucket_hash, attempts FROM login_rate_limits
         WHERE scope = ? AND bucket_hash IN (?, ?, ?)
           AND window_started_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)'
    );
    $statement->bind_param(
        'ssss',
        $scope,
        $buckets[0]['hash'],
        $buckets[1]['hash'],
        $buckets[2]['hash']
    );
    $statement->execute();
    $result = $statement->get_result();
    $attemptsByBucket = [];
    while ($row = $result->fetch_assoc()) {
        $attemptsByBucket[$row['bucket_hash']] = (int) $row['attempts'];
    }
    $statement->close();

    foreach ($buckets as $bucket) {
        if (($attemptsByBucket[$bucket['hash']] ?? 0) >= $bucket['limit']) {
            return true;
        }
    }

    return false;
}

function appAuthRateLimitRecordAttempt(mysqli $conn, string $scope, string $identifier, string $clientIp): void
{
    $statement = $conn->prepare(
        'INSERT INTO login_rate_limits (scope, bucket_hash, attempts, window_started_at)
         VALUES (?, ?, 1, UTC_TIMESTAMP())
         ON DUPLICATE KEY UPDATE
             attempts = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), 1, attempts + 1),
             window_started_at = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), UTC_TIMESTAMP(), window_started_at)'
    );
    foreach (appAuthRateLimitBuckets($scope, $identifier, $clientIp) as $bucket) {
        $statement->bind_param('ss', $scope, $bucket['hash']);
        $statement->execute();
    }
    $statement->close();

    if (random_int(1, 100) === 1) {
        $conn->query(
            'DELETE FROM login_rate_limits
             WHERE window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)'
        );
    }
}

function appAuthRateLimitReset(mysqli $conn, string $scope, string $identifier, string $clientIp): void
{
    $buckets = appAuthRateLimitBuckets($scope, $identifier, $clientIp);
    $statement = $conn->prepare(
        'DELETE FROM login_rate_limits
         WHERE scope = ? AND bucket_hash IN (?, ?)'
    );
    $statement->bind_param('sss', $scope, $buckets[0]['hash'], $buckets[1]['hash']);
    $statement->execute();
    $statement->close();
}

function appAuthCreateToken(mysqli $conn, int $userId, string $purpose, int $lifetimeSeconds): string
{
    if (
        $userId < 1 ||
        !in_array($purpose, APP_AUTH_TOKEN_PURPOSES, true) ||
        $lifetimeSeconds < 60 ||
        $lifetimeSeconds > 604800
    ) {
        throw new InvalidArgumentException('Invalid account token parameters.');
    }

    $ownsTransaction = (int) $conn->query('SELECT @@in_transaction')->fetch_row()[0] === 0;
    if ($ownsTransaction) {
        $conn->begin_transaction();
    }
    try {
        $revoke = $conn->prepare(
            'UPDATE account_security_tokens SET consumed_at = UTC_TIMESTAMP()
             WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL'
        );
        $revoke->bind_param('is', $userId, $purpose);
        $revoke->execute();
        $revoke->close();

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $lifetimeSeconds);
        $insert = $conn->prepare(
            'INSERT INTO account_security_tokens (user_id, purpose, token_hash, expires_at)
             VALUES (?, ?, ?, ?)'
        );
        $insert->bind_param('isss', $userId, $purpose, $tokenHash, $expiresAt);
        $insert->execute();
        $insert->close();
        if ($ownsTransaction) {
            $conn->commit();
        }

        return $token;
    } catch (Throwable $error) {
        if ($ownsTransaction) {
            $conn->rollback();
        }
        throw $error;
    }
}

function appAuthConsumeToken(mysqli $conn, string $token, string $purpose, callable $apply): bool
{
    if (
        preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1 ||
        !in_array($purpose, APP_AUTH_TOKEN_PURPOSES, true)
    ) {
        return false;
    }

    $ownsTransaction = (int) $conn->query('SELECT @@in_transaction')->fetch_row()[0] === 0;
    if ($ownsTransaction) {
        $conn->begin_transaction();
    }
    try {
        $tokenHash = hash('sha256', $token);
        $statement = $conn->prepare(
            'SELECT id, user_id FROM account_security_tokens
             WHERE token_hash = ? AND purpose = ? AND consumed_at IS NULL
               AND expires_at > UTC_TIMESTAMP()
             FOR UPDATE'
        );
        $statement->bind_param('ss', $tokenHash, $purpose);
        $statement->execute();
        $record = $statement->get_result()->fetch_assoc();
        $statement->close();
        if ($record === null) {
            if ($ownsTransaction) {
                $conn->rollback();
            }
            return false;
        }

        $apply((int) $record['user_id']);
        $consume = $conn->prepare(
            'UPDATE account_security_tokens SET consumed_at = UTC_TIMESTAMP()
             WHERE id = ? AND consumed_at IS NULL'
        );
        $tokenId = (int) $record['id'];
        $consume->bind_param('i', $tokenId);
        $consume->execute();
        $wasConsumed = $consume->affected_rows === 1;
        $consume->close();
        if (!$wasConsumed) {
            throw new RuntimeException('The account token could not be consumed.');
        }

        $revokeOthers = $conn->prepare(
            'UPDATE account_security_tokens SET consumed_at = UTC_TIMESTAMP()
             WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL'
        );
        $userId = (int) $record['user_id'];
        $revokeOthers->bind_param('is', $userId, $purpose);
        $revokeOthers->execute();
        $revokeOthers->close();
        if ($ownsTransaction) {
            $conn->commit();
        }

        return true;
    } catch (Throwable $error) {
        if ($ownsTransaction) {
            $conn->rollback();
        }
        throw $error;
    }
}

function appAuthTokenFailureStatus(mysqli $conn, string $token, string $purpose): string
{
    if (
        preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1 ||
        !in_array($purpose, APP_AUTH_TOKEN_PURPOSES, true)
    ) {
        return 'invalid';
    }

    $tokenHash = hash('sha256', $token);
    $statement = $conn->prepare(
        'SELECT CASE
             WHEN consumed_at IS NOT NULL THEN \'used\'
             WHEN expires_at <= UTC_TIMESTAMP() THEN \'expired\'
             ELSE \'invalid\'
         END AS token_status
         FROM account_security_tokens
         WHERE token_hash = ? AND purpose = ?
         LIMIT 1'
    );
    $statement->bind_param('ss', $tokenHash, $purpose);
    $statement->execute();
    $record = $statement->get_result()->fetch_assoc();
    $statement->close();

    $status = $record['token_status'] ?? 'invalid';

    return in_array($status, ['used', 'expired'], true) ? $status : 'invalid';
}

function appConfiguredPublicBaseUrl(): ?string
{
    $databaseName = getenv('DB_NAME');
    $baseUrlOverride = getenv('APP_BASE_URL');
    if (
        is_string($databaseName) &&
        $databaseName !== '' &&
        $databaseName !== 'o_product' &&
        (!is_string($baseUrlOverride) || $baseUrlOverride === '')
    ) {
        return null;
    }

    $baseUrl = appAuthMailSetting('APP_BASE_URL') ?? '';
    if ($baseUrl === '' && isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) && trim($_SERVER['HTTP_HOST']) !== '') {
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (getenv('APP_FORCE_HTTPS') === '1') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ? 'https' : 'http';
        $baseUrl = $scheme . '://' . trim($_SERVER['HTTP_HOST']);
    }
    if (
        $baseUrl === '' ||
        trim($baseUrl) !== $baseUrl ||
        preg_match('/[\x00-\x20\x7f\\\\]/', $baseUrl) === 1 ||
        preg_match('/%(?![a-f0-9]{2})/i', $baseUrl) === 1
    ) {
        return null;
    }

    $baseUrl = rtrim($baseUrl, '/');
    $parts = parse_url($baseUrl);
    if (
        $parts === false ||
        !isset($parts['scheme'], $parts['host']) ||
        !in_array(strtolower($parts['scheme']), ['http', 'https'], true) ||
        isset($parts['user']) ||
        isset($parts['pass']) ||
        isset($parts['query']) ||
        isset($parts['fragment'])
    ) {
        return null;
    }

    $host = rtrim(strtolower(trim($parts['host'], '[]')), '.');
    $path = $parts['path'] ?? '';
    $decodedPath = rawurldecode($path);
    $isIpAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;
    $isPublicIpAddress = $isIpAddress && filter_var(
        $host,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) !== false;
    $isValidDomain = !$isIpAddress
        && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    $isLocalHost = $host === 'localhost'
        || substr($host, -10) === '.localhost'
        || substr($host, -6) === '.local'
        || substr($host, -5) === '.test'
        || substr($host, -8) === '.invalid'
        || substr($host, -8) === '.example'
        || (!$isIpAddress && strpos($host, '.') === false)
        || ($isIpAddress && !$isPublicIpAddress);
    $isPublicHost = $isPublicIpAddress
        || ($isValidDomain && strpos($host, '.') !== false && !$isLocalHost);

    if (
        $host === '' ||
        (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535)) ||
        ($path !== '' && $path[0] !== '/') ||
        strpos($decodedPath, '\\') !== false ||
        preg_match('#(?:\A|/)\.{1,2}(?:/|\z)#', $decodedPath) === 1 ||
        preg_match('/[\x00-\x1f\x7f]/', $decodedPath) === 1
    ) {
        return null;
    }

    $production = strtolower((string) (getenv('APP_ENV') ?: 'development')) === 'production';
    $https = strtolower($parts['scheme']) === 'https';
    if (
        (!$https && !$isLocalHost) ||
        ($production && (!$https || !$isPublicHost)) ||
        (!$isIpAddress && !$isValidDomain)
    ) {
        return null;
    }

    return $baseUrl;
}

function appAuthActionUrl(string $page, string $token): ?string
{
    if (!in_array($page, ['verify_email.php', 'reset_password.php'], true)) {
        throw new InvalidArgumentException('Invalid account action page.');
    }
    if (preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
        return null;
    }
    $baseUrl = appConfiguredPublicBaseUrl();

    return $baseUrl === null ? null : $baseUrl . '/' . $page . '#token=' . rawurlencode($token);
}

function appPublicPageUrl(string $page): ?string
{
    if (!in_array($page, ['Home.php', 'my_orders.php'], true)) {
        throw new InvalidArgumentException('Invalid public application page.');
    }
    $baseUrl = appConfiguredPublicBaseUrl();

    return $baseUrl === null ? null : $baseUrl . '/' . $page;
}

final class AppAuthSmtpException extends RuntimeException
{
    public string $stage;
    public ?int $responseCode;
    public ?string $response;

    public function __construct(string $stage, string $message, ?int $responseCode = null, ?string $response = null)
    {
        parent::__construct($message);
        $this->stage = $stage;
        $this->responseCode = $responseCode;
        $this->response = $response;
    }
}

function appAuthSmtpSafeResponse(string $response): string
{
    foreach (['APP_SMTP_USERNAME', 'APP_SMTP_PASSWORD'] as $settingName) {
        $credential = appAuthMailSetting($settingName) ?? '';
        if ($credential === '') {
            continue;
        }
        $variants = [
            $credential,
            base64_encode($credential),
            preg_replace('/\s+/', '', $credential) ?? '',
        ];
        foreach ($variants as $variant) {
            if ($variant !== '') {
                $response = str_ireplace($variant, '[redacted]', $response);
            }
        }
    }
    $response = preg_replace('/[\x00-\x1f\x7f]+/', ' ', $response) ?? '';
    $response = preg_replace('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', '[email]', $response) ?? '';
    $response = preg_replace('/\b[a-f0-9]{32,}\b/i', '[redacted]', $response) ?? '';
    $response = preg_replace('/\b[A-Za-z0-9+\/]{24,}={0,2}\b/', '[redacted]', $response) ?? '';
    $response = preg_replace('/\b(?:password|passwd|secret|token|credential)\b.*$/i', '[redacted]', $response) ?? '';

    return substr(trim($response), 0, 120);
}

function appAuthSmtpDiagnostic(
    string $stage,
    string $outcome,
    ?int $responseCode = null,
    ?string $response = null
): void {
    $diagnostic = [
        'event' => 'account_email_smtp',
        'stage' => $stage,
        'outcome' => $outcome,
    ];
    if ($responseCode !== null) {
        $diagnostic['response_code'] = $responseCode;
    }
    if ($response !== null && $stage !== 'smtp_authentication') {
        $diagnostic['response'] = appAuthSmtpSafeResponse($response);
    }
    if ($stage === 'server_acceptance') {
        $diagnostic['inbox_delivery'] = 'unconfirmed';
    }

    error_log((string) json_encode($diagnostic, JSON_UNESCAPED_SLASHES));
}

function appAuthSmtpReply($socket, string $stage): array
{
    $responseCode = null;
    $responseLines = [];
    do {
        $line = stream_get_line($socket, 2048, "\n");
        if (!is_string($line) || preg_match('/\A([0-9]{3})([ -])/', rtrim($line, "\r"), $matches) !== 1) {
            throw new AppAuthSmtpException($stage, 'Invalid SMTP response.');
        }
        $code = (int) $matches[1];
        if ($responseCode !== null && $code !== $responseCode) {
            throw new AppAuthSmtpException($stage, 'Inconsistent SMTP response.');
        }
        $responseCode = $code;
        $responseLines[] = substr(rtrim(substr($line, 4), "\r\n"), 0, 300);
    } while ($matches[2] === '-');

    return ['code' => $responseCode, 'response' => implode(' ', $responseLines)];
}

function appAuthSmtpCommand($socket, string $command, array $expectedCodes, string $stage): array
{
    $length = strlen($command . "\r\n");
    $written = 0;
    while ($written < $length) {
        $bytes = @fwrite($socket, substr($command . "\r\n", $written));
        if (!is_int($bytes) || $bytes < 1) {
            throw new AppAuthSmtpException($stage, 'Unable to write SMTP command.');
        }
        $written += $bytes;
    }
    $reply = appAuthSmtpReply($socket, $stage);
    if (!in_array($reply['code'], $expectedCodes, true)) {
        throw new AppAuthSmtpException($stage, 'SMTP command was rejected.', $reply['code'], $reply['response']);
    }

    return $reply;
}

function appAuthSendSmtpEmail(
    string $recipient,
    string $from,
    string $subject,
    string $body,
    ?string $htmlBody = null
): bool {
    $host = appAuthMailSetting('APP_SMTP_HOST') ?? '';
    $portValue = appAuthMailSetting('APP_SMTP_PORT');
    $port = $portValue === null ? 587 : filter_var($portValue, FILTER_VALIDATE_INT);
    $encryption = strtolower(appAuthMailSetting('APP_SMTP_ENCRYPTION') ?? 'tls');
    $username = appAuthMailSetting('APP_SMTP_USERNAME') ?? '';
    $password = appAuthMailSetting('APP_SMTP_PASSWORD') ?? '';
    $hasUsername = $username !== '';
    $hasPassword = $password !== '';
    $validHost = filter_var($host, FILTER_VALIDATE_IP) !== false
        || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    $isLoopbackHost = strtolower(rtrim($host, '.')) === 'localhost'
        || substr(strtolower(rtrim($host, '.')), -10) === '.localhost';
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        $isLoopbackHost = $isLoopbackHost || (int) explode('.', $host)[0] === 127;
    } elseif (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
        $packedHost = inet_pton($host);
        $packedLoopback = inet_pton('::1');
        $isLoopbackHost = $isLoopbackHost || ($packedHost !== false && $packedHost === $packedLoopback);
    }

    if (
        !$validHost ||
        !is_int($port) ||
        $port < 1 ||
        $port > 65535 ||
        !in_array($encryption, ['tls', 'ssl', 'none'], true) ||
        preg_match('/[\x00-\x20\x7f]/', $host) === 1 ||
        preg_match('/[\r\n\x00]/', $username) === 1 ||
        $hasUsername !== $hasPassword ||
        ($encryption === 'none' && (
            strtolower((string) (getenv('APP_ENV') ?: 'development')) === 'production' ||
            $hasUsername ||
            !$isLoopbackHost
        ))
    ) {
        appAuthSmtpDiagnostic('configuration', 'failed');
        return false;
    }

    $sslOptions = [
        'verify_peer' => true,
        'verify_peer_name' => true,
        'allow_self_signed' => false,
        'peer_name' => $host,
    ];
    $testCaFile = getenv('APP_AUTH_TEST_CA_FILE');
    if (
        PHP_SAPI === 'cli' &&
        defined('APP_AUTH_TEST_MODE') &&
        APP_AUTH_TEST_MODE === true &&
        is_string($testCaFile) &&
        $testCaFile !== '' &&
        is_readable($testCaFile)
    ) {
        $sslOptions['cafile'] = $testCaFile;
    }
    $context = stream_context_create(['ssl' => $sslOptions]);
    $targetHost = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
        ? '[' . $host . ']'
        : $host;
    $scheme = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
    $socket = @stream_socket_client(
        $scheme . $targetHost . ':' . $port,
        $errorCode,
        $errorMessage,
        15,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if ($socket === false) {
        appAuthSmtpDiagnostic('dns_connect', 'failed');
        return false;
    }

    stream_set_timeout($socket, 15);
    $stage = 'server_greeting';
    try {
        $greeting = appAuthSmtpReply($socket, $stage);
        if ($greeting['code'] !== 220) {
            throw new AppAuthSmtpException($stage, 'SMTP server greeting was rejected.', $greeting['code'], $greeting['response']);
        }
        $stage = 'smtp_ehlo';
        appAuthSmtpCommand($socket, 'EHLO localhost', [250], $stage);
        if ($encryption === 'tls') {
            $stage = 'tls_negotiation';
            appAuthSmtpCommand($socket, 'STARTTLS', [220], $stage);
            if (@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new AppAuthSmtpException(
                    $stage,
                    'SMTP TLS negotiation failed.'
                );
            }
            $stage = 'smtp_ehlo';
            appAuthSmtpCommand($socket, 'EHLO localhost', [250], $stage);
        }
        if ($hasUsername) {
            $stage = 'smtp_authentication';
            appAuthSmtpCommand($socket, 'AUTH LOGIN', [334], $stage);
            appAuthSmtpCommand($socket, base64_encode($username), [334], $stage);
            appAuthSmtpCommand($socket, base64_encode($password), [235], $stage);
        }

        $subjectHeader = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $stage = 'mail_from';
        appAuthSmtpCommand($socket, 'MAIL FROM:<' . $from . '>', [250], $stage);
        $stage = 'rcpt_to';
        appAuthSmtpCommand($socket, 'RCPT TO:<' . $recipient . '>', [250, 251], $stage);
        $stage = 'data_submission';
        appAuthSmtpCommand($socket, 'DATA', [354], $stage);

        $normalizedBody = preg_replace("/\r\n|\r|\n/", "\r\n", $body);
        if (!is_string($normalizedBody)) {
            throw new RuntimeException('Unable to encode SMTP message body.');
        }
        $encodedBody = quoted_printable_encode($normalizedBody);
        $encodedBody = preg_replace('/(^|\r\n)\./', '$1..', $encodedBody);
        if (!is_string($encodedBody)) {
            throw new RuntimeException('Unable to encode SMTP message body.');
        }

        if ($htmlBody !== null && $htmlBody !== '') {
            $logoPath = dirname(__DIR__) . '/img/vaarsa-logo-email.png';
            if (!file_exists($logoPath)) {
                $logoPath = dirname(__DIR__) . '/img/vaarsa-logo.png';
            }
            $hasInlineLogo = file_exists($logoPath) && is_readable($logoPath);

            $htmlToSend = $htmlBody;
            if ($hasInlineLogo) {
                // Replace any image src pointing to vaarsa-logo with cid:vaarsa-logo
                $htmlToSend = (string) preg_replace('/src="[^"]*vaarsa-logo[^"]*"/i', 'src="cid:vaarsa-logo"', $htmlToSend);
            }

            $normalizedHtml = preg_replace("/\r\n|\r|\n/", "\r\n", $htmlToSend);
            if (!is_string($normalizedHtml)) {
                throw new RuntimeException('Unable to encode SMTP HTML message body.');
            }
            $encodedHtml = quoted_printable_encode($normalizedHtml);
            $encodedHtml = preg_replace('/(^|\r\n)\./', '$1..', $encodedHtml);
            if (!is_string($encodedHtml)) {
                throw new RuntimeException('Unable to encode SMTP HTML message body.');
            }

            if ($hasInlineLogo) {
                $logoBinary = file_get_contents($logoPath);
                if ($logoBinary !== false) {
                    $logoBase64 = chunk_split(base64_encode($logoBinary), 76, "\r\n");
                    $altBoundary = '=_Vaarsa_Alt_' . bin2hex(random_bytes(16));
                    $relBoundary = '=_Vaarsa_Rel_' . bin2hex(random_bytes(16));

                    $message = 'From: Vaarsa <' . $from . ">\r\n"
                        . 'To: <' . $recipient . ">\r\n"
                        . 'Subject: ' . $subjectHeader . "\r\n"
                        . "MIME-Version: 1.0\r\n"
                        . "Content-Type: multipart/alternative; boundary=\"{$altBoundary}\"\r\n\r\n"
                        . "--{$altBoundary}\r\n"
                        . "Content-Type: text/plain; charset=UTF-8\r\n"
                        . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
                        . $encodedBody . "\r\n\r\n"
                        . "--{$altBoundary}\r\n"
                        . "Content-Type: multipart/related; boundary=\"{$relBoundary}\"\r\n\r\n"
                        . "--{$relBoundary}\r\n"
                        . "Content-Type: text/html; charset=UTF-8\r\n"
                        . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
                        . $encodedHtml . "\r\n\r\n"
                        . "--{$relBoundary}\r\n"
                        . "Content-Type: image/png; name=\"vaarsa-logo.png\"\r\n"
                        . "Content-Transfer-Encoding: base64\r\n"
                        . "Content-ID: <vaarsa-logo>\r\n"
                        . "Content-Disposition: inline; filename=\"vaarsa-logo.png\"\r\n\r\n"
                        . $logoBase64 . "\r\n"
                        . "--{$relBoundary}--\r\n\r\n"
                        . "--{$altBoundary}--\r\n.\r\n";
                } else {
                    $hasInlineLogo = false;
                }
            }

            if (!$hasInlineLogo) {
                $boundary = '=_Vaarsa_' . bin2hex(random_bytes(16));
                $message = 'From: Vaarsa <' . $from . ">\r\n"
                    . 'To: <' . $recipient . ">\r\n"
                    . 'Subject: ' . $subjectHeader . "\r\n"
                    . "MIME-Version: 1.0\r\n"
                    . "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n\r\n"
                    . "--{$boundary}\r\n"
                    . "Content-Type: text/plain; charset=UTF-8\r\n"
                    . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
                    . $encodedBody . "\r\n\r\n"
                    . "--{$boundary}\r\n"
                    . "Content-Type: text/html; charset=UTF-8\r\n"
                    . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
                    . $encodedHtml . "\r\n\r\n"
                    . "--{$boundary}--\r\n.\r\n";
            }
        } else {
            $message = 'From: Vaarsa <' . $from . ">\r\n"
                . 'To: <' . $recipient . ">\r\n"
                . 'Subject: ' . $subjectHeader . "\r\n"
                . "MIME-Version: 1.0\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
                . $encodedBody . "\r\n.\r\n";
        }

        $messageLength = strlen($message);
        $messageWritten = 0;
        while ($messageWritten < $messageLength) {
            $bytes = @fwrite($socket, substr($message, $messageWritten));
            if (!is_int($bytes) || $bytes < 1) {
                throw new AppAuthSmtpException($stage, 'Unable to write SMTP message.');
            }
            $messageWritten += $bytes;
        }
        $stage = 'final_server_response';
        $finalReply = appAuthSmtpReply($socket, $stage);
        if ($finalReply['code'] !== 250) {
            throw new AppAuthSmtpException(
                $stage,
                'SMTP server did not accept the message.',
                $finalReply['code'],
                $finalReply['response']
            );
        }
        appAuthSmtpDiagnostic('server_acceptance', 'accepted', $finalReply['code'], $finalReply['response']);
        @fwrite($socket, "QUIT\r\n");
        fclose($socket);

        return true;
    } catch (AppAuthSmtpException $error) {
        fclose($socket);
        appAuthSmtpDiagnostic(
            $error->stage,
            'failed',
            $error->responseCode,
            $error->response
        );
        return false;
    } catch (Throwable $error) {
        fclose($socket);
        appAuthSmtpDiagnostic($stage, 'failed');
        return false;
    }
}

function appAuthSendEmail(
    string $recipient,
    string $subject,
    string $body,
    ?string $htmlBody = null
): bool {
    $testTransportAllowed = PHP_SAPI === 'cli'
        || (PHP_SAPI === 'cli-server' && getenv('APP_PHASE3_TEST_MAIL') === '1');
    if (
        $testTransportAllowed &&
        defined('APP_AUTH_TEST_MODE') &&
        APP_AUTH_TEST_MODE === true &&
        is_callable($GLOBALS['app_auth_test_mail_transport'] ?? null)
    ) {
        $transport = $GLOBALS['app_auth_test_mail_transport'];
        try {
            $reflection = new ReflectionFunction($transport);
            if ($reflection->getNumberOfParameters() >= 4) {
                return (bool) call_user_func($transport, $recipient, $subject, $body, $htmlBody);
            }
        } catch (Throwable $reflectionError) {
            // Ignore reflection issues and invoke standard signature
        }
        return (bool) call_user_func($transport, $recipient, $subject, $body);
    }

    $from = appAuthMailSetting('APP_MAIL_FROM') ?? '';
    if (
        filter_var($recipient, FILTER_VALIDATE_EMAIL) === false ||
        filter_var($from, FILTER_VALIDATE_EMAIL) === false ||
        preg_match('/[\r\n\x00]/', $subject) === 1
    ) {
        appAuthSmtpDiagnostic('configuration', 'failed');
        return false;
    }

    return appAuthSendSmtpEmail($recipient, $from, $subject, $body, $htmlBody);
}

function appAuthSendVerificationEmail(string $recipient, string $token): bool
{
    $url = appAuthActionUrl('verify_email.php', $token);
    if ($url === null) {
        error_log('Account verification email delivery is not configured.');
        return false;
    }

    require_once __DIR__ . '/email_templates.php';
    $payload = buildVerificationEmail($url);

    return appAuthSendEmail(
        $recipient,
        $payload['subject'],
        $payload['text'],
        $payload['html']
    );
}

function appAuthSendPasswordResetEmail(string $recipient, string $token): bool
{
    $url = appAuthActionUrl('reset_password.php', $token);
    if ($url === null) {
        error_log('Password reset email delivery is not configured.');
        return false;
    }

    require_once __DIR__ . '/email_templates.php';
    $payload = buildPasswordResetEmail($url);

    return appAuthSendEmail(
        $recipient,
        $payload['subject'],
        $payload['text'],
        $payload['html']
    );
}
