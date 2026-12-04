<?php

declare(strict_types=1);

define('APP_AUTH_TEST_MODE', true);
require_once dirname(__DIR__, 2) . '/app/account_security.php';

if (!extension_loaded('openssl')) {
    throw new RuntimeException('OpenSSL is required for the local SMTP diagnostic test.');
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
};

$temporaryFiles = [];
$serverSource = <<<'PHP'
<?php
$port = (int) $argv[1];
$mode = $argv[2];
$certificateFile = $argv[3];
$server = stream_socket_server('tcp://127.0.0.1:' . $port, $errorCode, $errorMessage);
if ($server === false) {
    exit(2);
}
echo "READY\n";
flush();
$client = @stream_socket_accept($server, 10);
if ($client === false) {
    exit(3);
}
stream_set_timeout($client, 10);
$reply = static function (string $response) use ($client): void {
    fwrite($client, $response . "\r\n");
    fflush($client);
};
if ($mode === 'greeting_timeout') {
    usleep(16000000);
}
$readLine = static function () use ($client): string {
    $line = fgets($client);
    return is_string($line) ? rtrim($line, "\r\n") : '';
};
$reply('220 fake SMTP ready');
$tlsActive = false;
while (($command = $readLine()) !== '') {
    $upper = strtoupper($command);
    if (strpos($upper, 'EHLO ') === 0) {
        if (!$tlsActive) {
            $reply('250-localhost');
            $reply('250 STARTTLS');
        } else {
            $reply('250-localhost');
            $reply('250 AUTH LOGIN');
        }
    } elseif ($upper === 'STARTTLS') {
        $reply('220 begin TLS');
        if ($mode === 'tls_failure') {
            fclose($client);
            fclose($server);
            exit(0);
        }
        stream_context_set_option($client, [
            'ssl' => [
                'local_cert' => $certificateFile,
                'allow_self_signed' => true,
                'verify_peer' => false,
            ],
        ]);
        $crypto = @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
        if ($crypto !== true) {
            exit(4);
        }
        $tlsActive = true;
    } elseif ($upper === 'AUTH LOGIN') {
        $reply('334 VXNlcm5hbWU6');
        $readLine();
        $reply('334 UGFzc3dvcmQ6');
        $readLine();
        if ($mode === 'auth_reject') {
            $reply('535 5.7.8 Authentication credentials invalid');
            break;
        }
        $reply('235 2.7.0 Authentication successful');
    } elseif (strpos($upper, 'MAIL FROM:') === 0) {
        if ($mode === 'mail_from_reject') {
            $reply('553 5.1.7 sender rejected');
            break;
        }
        $reply('250 sender accepted');
    } elseif (strpos($upper, 'RCPT TO:') === 0) {
        if ($mode === 'recipient_reject') {
            $reply('550 5.1.1 recipient not found qa-smtp-test@example.test');
            break;
        }
        $reply('250 recipient accepted');
    } elseif ($upper === 'DATA') {
        if ($mode === 'data_reject') {
            $reply('554 5.6.0 DATA rejected');
            break;
        }
        $reply('354 send data');
        while (($dataLine = $readLine()) !== '.' && $dataLine !== '') {
        }
        if ($mode === 'final_reject') {
            $reply('451 4.3.0 temporary submission failure synthetic-test-password');
            break;
        }
        $reply('250 2.0.0 queued for processing');
    } elseif ($upper === 'QUIT') {
        $reply('221 bye');
        break;
    } else {
        $reply('500 unsupported test command');
        break;
    }
}
fclose($client);
fclose($server);
PHP;

$serverFile = tempnam(sys_get_temp_dir(), 'smtp-test-server-');
$certificateFile = tempnam(sys_get_temp_dir(), 'smtp-test-cert-');
$caFile = tempnam(sys_get_temp_dir(), 'smtp-test-ca-');
$keyFile = tempnam(sys_get_temp_dir(), 'smtp-test-key-');
$logFile = tempnam(sys_get_temp_dir(), 'smtp-test-log-');
foreach ([$serverFile, $certificateFile, $caFile, $keyFile, $logFile] as $temporaryFile) {
    if (!is_string($temporaryFile)) {
        throw new RuntimeException('Unable to create temporary SMTP test files.');
    }
    $temporaryFiles[] = $temporaryFile;
}

try {
    file_put_contents($serverFile, $serverSource);
    $opensslExecutable = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . '..'
        . DIRECTORY_SEPARATOR . 'apache' . DIRECTORY_SEPARATOR . 'bin'
        . DIRECTORY_SEPARATOR . 'openssl.exe';
    $opensslConfig = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . '..'
        . DIRECTORY_SEPARATOR . 'apache' . DIRECTORY_SEPARATOR . 'conf'
        . DIRECTORY_SEPARATOR . 'openssl.cnf';
    if (!is_file($opensslConfig)) {
        $opensslExecutable = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras'
            . DIRECTORY_SEPARATOR . 'openssl' . DIRECTORY_SEPARATOR . 'openssl.exe';
        $opensslConfig = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras'
            . DIRECTORY_SEPARATOR . 'openssl' . DIRECTORY_SEPARATOR . 'openssl.cnf';
    }
    if (!is_file($opensslExecutable) || !is_file($opensslConfig)) {
        throw new RuntimeException('OpenSSL CLI and configuration are required for the local SMTP TLS test.');
    }
    $certificateProcess = proc_open(
        [
            $opensslExecutable,
            'req',
            '-x509',
            '-newkey',
            'rsa:2048',
            '-nodes',
            '-keyout',
            $keyFile,
            '-out',
            $caFile,
            '-days',
            '1',
            '-subj',
            '/CN=localhost',
            '-addext',
            'subjectAltName=DNS:localhost',
            '-config',
            $opensslConfig,
        ],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $certificatePipes
    );
    if (!is_resource($certificateProcess)) {
        throw new RuntimeException('Unable to launch OpenSSL for the local SMTP TLS test.');
    }
    fclose($certificatePipes[0]);
    stream_get_contents($certificatePipes[1]);
    stream_get_contents($certificatePipes[2]);
    fclose($certificatePipes[1]);
    fclose($certificatePipes[2]);
    if (proc_close($certificateProcess) !== 0) {
        throw new RuntimeException('Unable to generate the local SMTP test certificate.');
    }
    file_put_contents($certificateFile, file_get_contents($caFile) . file_get_contents($keyFile));

    putenv('APP_PRIVATE_MAIL_CONFIG=' . sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'no-smtp-config-for-test.php');
    putenv('APP_SMTP_HOST=localhost');
    putenv('APP_SMTP_PORT=587');
    putenv('APP_SMTP_ENCRYPTION=tls');
    putenv('APP_SMTP_USERNAME=synthetic-test-user');
    putenv('APP_SMTP_PASSWORD=synthetic-test-password');
    putenv('APP_MAIL_FROM=sender@example.test');
    putenv('APP_AUTH_TEST_CA_FILE=' . $caFile);
    ini_set('error_log', $logFile);

    $runScenario = static function (
        string $scenario,
        ?string $serverMode,
        string $expectedStage,
        string $expectedOutcome,
        ?int $expectedCode
    ) use ($serverFile, $certificateFile, $logFile, $assert): void {
        file_put_contents($logFile, '');
        $reservedPort = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if ($reservedPort === false) {
            throw new RuntimeException('Unable to reserve a local SMTP test port.');
        }
        $address = stream_socket_get_name($reservedPort, false);
        fclose($reservedPort);
        if (!is_string($address) || strpos($address, ':') === false) {
            throw new RuntimeException('Unable to determine a local SMTP test port.');
        }
        $port = (int) substr($address, strrpos($address, ':') + 1);
        putenv('APP_SMTP_PORT=' . $port);

        $pipes = [];
        $process = null;
        if ($serverMode !== null) {
            $process = proc_open(
                [PHP_BINARY, $serverFile, (string) $port, $serverMode, $certificateFile],
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start local SMTP test server.');
            }
            stream_set_timeout($pipes[1], 10);
            if (trim((string) fgets($pipes[1])) !== 'READY') {
                proc_terminate($process);
                throw new RuntimeException('Local SMTP test server did not become ready.');
            }
        }

        $accepted = appAuthSendEmail(
            'qa-smtp-test@example.test',
            'SMTP diagnostic test',
            "Synthetic body with token " . str_repeat('a', 64)
        );
        if ($process !== null) {
            fclose($pipes[0]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        $log = (string) file_get_contents($logFile);
        preg_match('/\{[^\r\n]*\}/', $log, $matches);
        $diagnostic = isset($matches[0]) ? json_decode($matches[0], true) : null;
        $assert(is_array($diagnostic), $scenario . ' writes structured diagnostics');
        $assert(
            ($diagnostic['stage'] ?? null) === $expectedStage &&
            ($diagnostic['outcome'] ?? null) === $expectedOutcome,
            $scenario . ' identifies the expected SMTP stage and outcome (observed '
                . (string) ($diagnostic['stage'] ?? 'missing') . '/'
                . (string) ($diagnostic['outcome'] ?? 'missing') . ')'
        );
        $assert(
            ($diagnostic['response_code'] ?? null) === $expectedCode,
            $scenario . ' records the expected numeric SMTP response when available'
        );
        if ($expectedStage === 'tls_negotiation' && $expectedCode === null) {
            $assert(
                !isset($diagnostic['response_code']) && !isset($diagnostic['response']),
                'TLS handshake failure does not misreport STARTTLS acceptance as a failure response'
            );
        }
        $assert(
            strpos($log, 'synthetic-test-password') === false &&
            strpos($log, 'synthetic-test-user') === false &&
            strpos($log, 'qa-smtp-test@example.test') === false &&
            strpos($log, str_repeat('a', 64)) === false,
            $scenario . ' diagnostics omit credentials, recipient, and token-like data'
        );
        $assert(
            $accepted === ($expectedOutcome === 'accepted'),
            $scenario . ' returns success only for server acceptance'
        );
        if ($expectedStage === 'smtp_authentication') {
            $assert(!isset($diagnostic['response']), 'authentication response text is omitted');
        }
        if ($expectedStage === 'server_acceptance') {
            $assert(
                ($diagnostic['inbox_delivery'] ?? null) === 'unconfirmed',
                'SMTP acceptance is explicitly not reported as inbox delivery'
            );
        }
    };

    $runScenario('connection failure', null, 'dns_connect', 'failed', null);
    $runScenario('server greeting timeout', 'greeting_timeout', 'server_greeting', 'failed', null);
    $runScenario('TLS negotiation failure', 'tls_failure', 'tls_negotiation', 'failed', null);
    $runScenario('authentication rejection', 'auth_reject', 'smtp_authentication', 'failed', 535);
    $runScenario('MAIL FROM rejection', 'mail_from_reject', 'mail_from', 'failed', 553);
    $runScenario('recipient rejection', 'recipient_reject', 'rcpt_to', 'failed', 550);
    $runScenario('DATA rejection', 'data_reject', 'data_submission', 'failed', 554);
    $runScenario('final server rejection', 'final_reject', 'final_server_response', 'failed', 451);
    $runScenario('server acceptance', 'accept', 'server_acceptance', 'accepted', 250);
} finally {
    foreach ($temporaryFiles as $temporaryFile) {
        if (is_file($temporaryFile)) {
            unlink($temporaryFile);
        }
    }
}
