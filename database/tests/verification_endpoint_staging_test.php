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
        throw new RuntimeException('Refusing verification endpoint test outside isolated staging.');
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
    throw new RuntimeException('Refusing endpoint test without transactional token storage.');
}

$projectRoot = dirname(__DIR__, 2);
$routerFile = tempnam(sys_get_temp_dir(), 'verify-endpoint-router-');
$serverLog = tempnam(sys_get_temp_dir(), 'verify-endpoint-server-');
if (!is_string($routerFile) || !is_string($serverLog)) {
    throw new RuntimeException('Unable to create isolated endpoint test files.');
}
$routerSource = "<?php\n"
    . '$requestPath = parse_url((string) ($_SERVER[\'REQUEST_URI\'] ?? \'\'), PHP_URL_PATH);' . "\n"
    . "if (\$requestPath === '/__staging_db_guard') {\n"
    . '    require ' . var_export($projectRoot . DIRECTORY_SEPARATOR . 'config.php', true) . ";\n"
    . "    header('Content-Type: application/json');\n"
    . "    echo json_encode(['database' => \$conn->query('SELECT DATABASE()')->fetch_row()[0] ?? null]);\n"
    . "    exit;\n"
    . "}\n"
    . "return false;\n";
file_put_contents($routerFile, $routerSource);

$fixtureUsername = 'verify-http-' . bin2hex(random_bytes(10));
$fixtureEmail = $fixtureUsername . '@example.invalid';
$fixturePasswordHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
$fixtureUserId = null;
$fixtureToken = null;
$fixtureCommitted = false;
$serverProcess = null;
$serverPort = null;
$assertionsPassed = 0;
$check = static function (bool $condition, string $message) use ($assert, &$assertionsPassed): void {
    $assert($condition, $message);
    $assertionsPassed++;
};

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
    foreach ($responseHeaders as $header) {
        if (preg_match('/\AHTTP\/\S+\s+([0-9]{3})\b/', $header, $matches) === 1) {
            $status = (int) $matches[1];
            break;
        }
    }
    $setCookie = null;
    $location = null;
    foreach ($responseHeaders as $header) {
        if (stripos($header, 'Set-Cookie:') === 0) {
            $setCookie = trim(substr($header, strlen('Set-Cookie:')));
        } elseif (stripos($header, 'Location:') === 0) {
            $location = trim(substr($header, strlen('Location:')));
        }
    }

    return [
        'status' => $status,
        'body' => is_string($responseBody) ? $responseBody : '',
        'cookie' => $setCookie,
        'location' => $location,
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
        throw new RuntimeException('The actual PHP endpoint process is not connected to the required staging database.');
    }
};

try {
    $assertDatabase();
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

        $assertDatabase();
        $fixtureToken = appAuthCreateToken($conn, $fixtureUserId, 'verify_email', 3600);
        $conn->commit();
        $fixtureCommitted = true;
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    }

    $assertDatabase();
    $reservedSocket = stream_socket_server('tcp://127.0.0.1:0', $socketErrorCode, $socketErrorMessage);
    if ($reservedSocket === false) {
        throw new RuntimeException('Unable to reserve a local PHP endpoint port.');
    }
    $socketAddress = stream_socket_get_name($reservedSocket, false);
    fclose($reservedSocket);
    if (!is_string($socketAddress) || strpos($socketAddress, ':') === false) {
        throw new RuntimeException('Unable to determine a local PHP endpoint port.');
    }
    $serverPort = (int) substr($socketAddress, strrpos($socketAddress, ':') + 1);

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
        throw new RuntimeException('Unable to start the isolated PHP endpoint server.');
    }
    fclose($serverPipes[0]);

    $serverReady = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $status = proc_get_status($serverProcess);
        if (!$status['running']) {
            throw new RuntimeException('The isolated PHP endpoint server stopped during startup.');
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
        throw new RuntimeException('The isolated PHP endpoint server did not become ready.');
    }

    $probeServerDatabase();
    $page = $httpRequest('http://127.0.0.1:' . $serverPort . '/verify_email.php#token=' . $fixtureToken);
    $check($page['status'] === 200, 'real PHP verification endpoint serves the form');
    $csrfMatch = [];
    $check(
        preg_match('/<input type="hidden" name="csrf_token" value="([^"]+)"/', $page['body'], $csrfMatch) === 1,
        'endpoint issues a CSRF value in the real session'
    );
    if ($page['cookie'] === null || !isset($csrfMatch[1])) {
        throw new RuntimeException('The endpoint did not establish the expected CSRF-protected session.');
    }
    $cookie = explode(';', $page['cookie'], 2)[0];
    $csrfToken = html_entity_decode($csrfMatch[1], ENT_QUOTES, 'UTF-8');

    $probeServerDatabase();
    $assertDatabase();
    $invalidCsrf = $httpRequest(
        'http://127.0.0.1:' . $serverPort . '/verify_email.php',
        http_build_query(['csrf_token' => str_repeat('0', 64), 'token' => $fixtureToken]),
        $cookie
    );
    $check($invalidCsrf['status'] === 403, 'verification endpoint rejects an invalid CSRF value');
    $check(
        (int) $conn->query('SELECT email_verified FROM users WHERE id = ' . (int) $fixtureUserId)->fetch_row()[0] === 0,
        'CSRF rejection leaves the synthetic account unverified'
    );

    $probeServerDatabase();
    $assertDatabase();
    $validPost = $httpRequest(
        'http://127.0.0.1:' . $serverPort . '/verify_email.php',
        http_build_query(['csrf_token' => $csrfToken, 'token' => $fixtureToken]),
        $cookie
    );
    $check(
        $validPost['status'] === 302 && $validPost['location'] === 'login.php',
        'real endpoint accepts valid token and redirects after verification'
    );

    $assertDatabase();
    $stateStatement = $conn->prepare(
        'SELECT u.email_verified, t.consumed_at
         FROM users u
         JOIN account_security_tokens t ON t.user_id = u.id
         WHERE u.id = ? AND t.purpose = ? AND t.token_hash = ?'
    );
    $purpose = 'verify_email';
    $fixtureTokenHash = hash('sha256', $fixtureToken);
    $stateStatement->bind_param('iss', $fixtureUserId, $purpose, $fixtureTokenHash);
    $stateStatement->execute();
    $verifiedState = $stateStatement->get_result()->fetch_assoc();
    $stateStatement->close();
    $check(
        $verifiedState !== null &&
            (int) $verifiedState['email_verified'] === 1 &&
            $verifiedState['consumed_at'] !== null,
        'endpoint commits account verification and token consumption together'
    );

    $probeServerDatabase();
    $replay = $httpRequest(
        'http://127.0.0.1:' . $serverPort . '/verify_email.php',
        http_build_query(['csrf_token' => $csrfToken, 'token' => $fixtureToken]),
        $cookie
    );
    $check(
        $replay['status'] === 400 &&
            strpos($replay['body'], 'This verification link has already been used.') !== false,
        'real endpoint rejects replay with a safe used-token response'
    );
} finally {
    if (is_resource($serverProcess)) {
        proc_terminate($serverProcess);
        proc_close($serverProcess);
    }

    if ($fixtureCommitted && is_int($fixtureUserId)) {
        $assertDatabase();
        $conn->begin_transaction();
        try {
            $assertDatabase();
            $deleteUser = $conn->prepare(
                'DELETE FROM users WHERE id = ? AND username = ? AND email = ?'
            );
            $deleteUser->bind_param('iss', $fixtureUserId, $fixtureUsername, $fixtureEmail);
            $deleteUser->execute();
            $deleted = $deleteUser->affected_rows;
            $deleteUser->close();
            if ($deleted !== 1) {
                throw new RuntimeException('Synthetic endpoint fixture cleanup did not remove exactly one account.');
            }
            $conn->commit();
        } catch (Throwable $error) {
            $conn->rollback();
            throw $error;
        }

        $assertDatabase();
        $cleanupStatement = $conn->prepare(
            'SELECT
                 (SELECT COUNT(*) FROM users WHERE id = ?) AS user_count,
                 (SELECT COUNT(*) FROM account_security_tokens WHERE user_id = ?) AS token_count'
        );
        $cleanupStatement->bind_param('ii', $fixtureUserId, $fixtureUserId);
        $cleanupStatement->execute();
        $cleanup = $cleanupStatement->get_result()->fetch_assoc();
        $cleanupStatement->close();
        if ((int) $cleanup['user_count'] !== 0 || (int) $cleanup['token_count'] !== 0) {
            throw new RuntimeException('Synthetic endpoint fixture cleanup could not be verified.');
        }
        echo "PASS: synthetic endpoint account and token cleanup verified." . PHP_EOL;
    }

    if (is_file($routerFile)) {
        unlink($routerFile);
    }
    if (is_file($serverLog)) {
        unlink($serverLog);
    }
}

echo 'PASS: real PHP verification endpoint integration (' . $assertionsPassed . ' assertions).' . PHP_EOL;
