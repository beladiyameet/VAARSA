<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('This integration test must run from the command line.');
}

define('APP_AUTH_TEST_MODE', true);
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/app/account_security.php';

$requiredDatabase = 'o_product_task4_restore_20261022';
$assertDatabase = static function () use ($conn, $requiredDatabase): void {
    $database = $conn->query('SELECT DATABASE()')->fetch_row()[0] ?? null;
    if ($database !== $requiredDatabase) {
        throw new RuntimeException('Refusing to run resend integration test outside isolated staging.');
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
if (($engineResult->fetch_row()[0] ?? null) !== 'InnoDB') {
    throw new RuntimeException('Refusing resend integration test without transactional token storage.');
}

$projectRoot = dirname(__DIR__, 2);
$routerFile = tempnam(sys_get_temp_dir(), 'resend-verification-router-');
$serverLog = tempnam(sys_get_temp_dir(), 'resend-verification-server-');
$transportResultFile = tempnam(sys_get_temp_dir(), 'resend-verification-transport-');
if (!is_string($routerFile) || !is_string($serverLog) || !is_string($transportResultFile)) {
    throw new RuntimeException('Unable to create isolated resend test files.');
}

$routerSource = "<?php\n"
    . "define('APP_AUTH_TEST_MODE', true);\n"
    . "putenv('APP_PHASE3_TEST_MAIL=1');\n"
    . "putenv('APP_ENV=development');\n"
    . "putenv('APP_BASE_URL=http://localhost/Online%20product%20selling%20system');\n"
    . "\$_SERVER['REMOTE_ADDR'] = '192.0.2.123';\n"
    . '$requestPath = parse_url((string) ($_SERVER[\'REQUEST_URI\'] ?? \'\'), PHP_URL_PATH);' . "\n"
    . "if (\$requestPath === '/__staging_db_guard') {\n"
    . '    require ' . var_export($projectRoot . DIRECTORY_SEPARATOR . 'config.php', true) . ";\n"
    . "    header('Content-Type: application/json');\n"
    . "    echo json_encode(['database' => \$conn->query('SELECT DATABASE()')->fetch_row()[0] ?? null]);\n"
    . "    exit;\n"
    . "}\n"
    . "if (\$requestPath === '/resend_verification.php') {\n"
    . "    \$GLOBALS['app_auth_test_mail_transport'] = static function (\$recipient, \$subject, \$body): bool {\n"
    . '        $validMessage = filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false'
    . "            && \$subject === 'Verify your Vaarsa email address'\n"
    . "            && preg_match('/verify_email\\.php#token=[a-f0-9]{64}/', \$body) === 1;\n"
    . '        file_put_contents(' . var_export($transportResultFile, true)
    . ", \$validMessage ? 'valid-message' : 'invalid-message');\n"
    . "        return \$validMessage && getenv('RESEND_TEST_MAIL_ACCEPTED') === '1';\n"
    . "    };\n"
    . '    require ' . var_export($projectRoot . DIRECTORY_SEPARATOR . 'resend_verification.php', true) . ";\n"
    . "    exit;\n"
    . "}\n"
    . "return false;\n";
file_put_contents($routerFile, $routerSource);

$fixtureRows = [];
$testClientIp = '192.0.2.123';
$scope = 'verify_email';
$serverProcess = null;
$serverPort = null;
$transportResult = null;

$httpRequest = static function (
    string $url,
    ?string $body = null,
    ?string $cookie = null
): array {
    $headers = ['Connection: close'];
    if ($cookie !== null) {
        $headers[] = 'Cookie: ' . $cookie;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $headers[] = 'Content-Length: ' . strlen($body);
    }
    $context = stream_context_create([
        'http' => [
            'method' => $body === null ? 'GET' : 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $body ?? '',
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 10,
        ],
    ]);
    $responseBody = file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $status = 0;
    $setCookie = null;
    foreach ($responseHeaders as $header) {
        if (preg_match('/\AHTTP\/\S+\s+([0-9]{3})\b/', $header, $matches) === 1) {
            $status = (int) $matches[1];
        } elseif (stripos($header, 'Set-Cookie:') === 0) {
            $setCookie = trim(substr($header, strlen('Set-Cookie:')));
        }
    }

    return [
        'status' => $status,
        'body' => is_string($responseBody) ? $responseBody : '',
        'cookie' => $setCookie,
    ];
};

$probeServerDatabase = static function () use (&$serverPort, $httpRequest, $requiredDatabase): void {
    $probe = $httpRequest('http://127.0.0.1:' . $serverPort . '/__staging_db_guard');
    $result = json_decode($probe['body'], true);
    if (
        $probe['status'] !== 200 ||
        !is_array($result) ||
        ($result['database'] ?? null) !== $requiredDatabase
    ) {
        throw new RuntimeException('Resend test HTTP process is not connected to required staging.');
    }
};

$stopServer = static function () use (&$serverProcess): void {
    if (is_resource($serverProcess)) {
        proc_terminate($serverProcess);
        proc_close($serverProcess);
        $serverProcess = null;
    }
};

try {
    foreach (['failure', 'success'] as $case) {
        $assertDatabase();
        $fixtureUsername = 'verify-resend-' . bin2hex(random_bytes(10));
        $fixtureEmail = $fixtureUsername . '@example.invalid';
        $fixturePasswordHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
        $conn->begin_transaction();
        try {
            $assertDatabase();
            $insertUser = $conn->prepare(
                'INSERT INTO users (username, email, password, email_verified) VALUES (?, ?, ?, 0)'
            );
            $insertUser->bind_param('sss', $fixtureUsername, $fixtureEmail, $fixturePasswordHash);
            $insertUser->execute();
            $fixtureUserId = (int) $conn->insert_id;
            $insertUser->close();

            $oldToken = appAuthCreateToken($conn, $fixtureUserId, 'verify_email', 3600);
            $conn->commit();
        } catch (Throwable $error) {
            $conn->rollback();
            throw $error;
        }
        $fixtureRows[] = [
            'id' => $fixtureUserId,
            'username' => $fixtureUsername,
            'email' => $fixtureEmail,
            'old_hash' => hash('sha256', $oldToken),
        ];

        $reservedSocket = stream_socket_server('tcp://127.0.0.1:0', $socketErrorCode, $socketErrorMessage);
        if ($reservedSocket === false) {
            throw new RuntimeException('Unable to reserve a local resend test port.');
        }
        $socketAddress = stream_socket_get_name($reservedSocket, false);
        fclose($reservedSocket);
        if (!is_string($socketAddress) || strpos($socketAddress, ':') === false) {
            throw new RuntimeException('Unable to determine a local resend test port.');
        }
        $serverPort = (int) substr($socketAddress, strrpos($socketAddress, ':') + 1);

        putenv('DB_NAME=' . $requiredDatabase);
        putenv('RESEND_TEST_MAIL_ACCEPTED=' . ($case === 'success' ? '1' : '0'));
        $serverProcess = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $serverPort, '-t', $projectRoot, $routerFile],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $serverLog, 'a'],
                2 => ['file', $serverLog, 'a'],
            ],
            $serverPipes,
            $projectRoot
        );
        if (!is_resource($serverProcess)) {
            throw new RuntimeException('Unable to start isolated resend endpoint server.');
        }
        fclose($serverPipes[0]);

        $serverReady = false;
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $status = proc_get_status($serverProcess);
            if (!$status['running']) {
                throw new RuntimeException('Resend test endpoint stopped during startup.');
            }
            $probeSocket = @stream_socket_client(
                'tcp://127.0.0.1:' . $serverPort,
                $probeErrorCode,
                $probeErrorMessage,
                0.2
            );
            if (is_resource($probeSocket)) {
                fclose($probeSocket);
                $serverReady = true;
                break;
            }
            usleep(100000);
        }
        if (!$serverReady) {
            throw new RuntimeException('Resend test endpoint did not become ready.');
        }

        $probeServerDatabase();
        $page = $httpRequest('http://127.0.0.1:' . $serverPort . '/resend_verification.php');
        $csrfMatch = [];
        $assert(
            $page['status'] === 200 &&
                preg_match('/<input type="hidden" name="csrf_token" value="([^"]+)"/', $page['body'], $csrfMatch) === 1 &&
                $page['cookie'] !== null,
            $case . ' resend page issues a real CSRF-protected form'
        );
        if ($page['cookie'] === null || !isset($csrfMatch[1])) {
            throw new RuntimeException('Resend endpoint did not issue the expected CSRF session.');
        }
        $cookie = explode(';', $page['cookie'], 2)[0];
        $csrfToken = html_entity_decode($csrfMatch[1], ENT_QUOTES, 'UTF-8');

        $assertDatabase();
        $probeServerDatabase();
        $response = $httpRequest(
            'http://127.0.0.1:' . $serverPort . '/resend_verification.php',
            http_build_query(['csrf_token' => $csrfToken, 'email' => $fixtureEmail]),
            $cookie
        );
        $assertDatabase();
        $assert(
            $response['status'] === 200 &&
                strpos($response['body'], 'If the account needs verification, we attempted to send a link.') !== false,
            $case . ' resend preserves the generic privacy-safe response'
        );
        $assert(
            is_file($transportResultFile) &&
                file_get_contents($transportResultFile) === 'valid-message',
            $case . ' resend passes a valid fragment URL to the isolated mail transport'
        );
        $expectedOutcome = $case === 'success' ? 'smtp_accepted' : 'smtp_rejected';
        $serverLogContent = file_get_contents($serverLog);
        $assert(
            is_string($serverLogContent) &&
                strpos($serverLogContent, 'Verification resend outcome: ' . $expectedOutcome . '.') !== false &&
                strpos($serverLogContent, $fixtureEmail) === false,
            $case . ' resend logs a sanitized outcome without the account email'
        );

        $state = $conn->prepare(
            "SELECT
                SUM(consumed_at IS NULL AND expires_at > UTC_TIMESTAMP()) AS active_tokens,
                SUM(token_hash = ? AND consumed_at IS NULL AND expires_at > UTC_TIMESTAMP()) AS old_token_active,
                SUM(token_hash = ? AND consumed_at IS NOT NULL) AS old_token_consumed
             FROM account_security_tokens
             WHERE user_id = ? AND purpose = 'verify_email'"
        );
        $state->bind_param(
            'ssi',
            $fixtureRows[count($fixtureRows) - 1]['old_hash'],
            $fixtureRows[count($fixtureRows) - 1]['old_hash'],
            $fixtureUserId
        );
        $state->execute();
        $tokenState = $state->get_result()->fetch_assoc();
        $state->close();

        if ($case === 'failure') {
            $assert(
                (int) $tokenState['active_tokens'] === 1 &&
                    (int) $tokenState['old_token_active'] === 1 &&
                    (int) $tokenState['old_token_consumed'] === 0,
                'failed delivery rolls back replacement and preserves the previous active token'
            );
        } else {
            $assert(
                (int) $tokenState['active_tokens'] === 1 &&
                    (int) $tokenState['old_token_active'] === 0 &&
                    (int) $tokenState['old_token_consumed'] === 1,
                'accepted delivery commits the new token and consumes the prior token'
            );
        }

        $stopServer();
        @unlink($transportResultFile);
    }
} finally {
    $stopServer();
    $assertDatabase();
    foreach ($fixtureRows as $fixture) {
        $deleteUser = $conn->prepare('DELETE FROM users WHERE id = ? AND username = ? AND email = ?');
        $deleteUser->bind_param('iss', $fixture['id'], $fixture['username'], $fixture['email']);
        $deleteUser->execute();
        $deleteUser->close();
    }

    foreach ($fixtureRows as $fixture) {
        $remaining = $conn->prepare(
            'SELECT COUNT(*) FROM users WHERE id = ? UNION ALL
             SELECT COUNT(*) FROM account_security_tokens WHERE user_id = ?'
        );
        $remaining->bind_param('ii', $fixture['id'], $fixture['id']);
        $remaining->execute();
        $counts = $remaining->get_result();
        $userCount = (int) ($counts->fetch_row()[0] ?? 0);
        $tokenCount = (int) ($counts->fetch_row()[0] ?? 0);
        $remaining->close();
        if ($userCount !== 0 || $tokenCount !== 0) {
            throw new RuntimeException('Resend integration fixture cleanup could not be verified.');
        }
    }
    foreach ($fixtureRows as $fixture) {
        foreach (appAuthRateLimitBuckets($scope, $fixture['email'], $testClientIp) as $bucket) {
            $deleteLimit = $conn->prepare(
                'DELETE FROM login_rate_limits WHERE scope = ? AND bucket_hash = ?'
            );
            $deleteLimit->bind_param('ss', $scope, $bucket['hash']);
            $deleteLimit->execute();
            $deleteLimit->close();
        }
    }
    @unlink($routerFile);
    @unlink($serverLog);
    @unlink($transportResultFile);
    $assertDatabase();
    echo "PASS: resend fixtures and synthetic rate-limit buckets cleaned up." . PHP_EOL;
}

echo "PASS: resend verification staging integration." . PHP_EOL;
