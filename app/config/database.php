<?php

declare(strict_types=1);

if (!function_exists('getDatabaseConfig')) {
    function getDatabaseConfig(): array
    {
        // 1. Optional database.local.php for shared hosting (e.g. InfinityFree / cPanel)
        $localConfigFile = __DIR__ . '/database.local.php';
        if (is_file($localConfigFile) && is_readable($localConfigFile)) {
            $localConfig = require $localConfigFile;
            if (is_array($localConfig)) {
                return [
                    'host' => $localConfig['host'] ?? 'localhost',
                    'username' => $localConfig['username'] ?? ($localConfig['user'] ?? 'root'),
                    'password' => $localConfig['password'] ?? ($localConfig['pass'] ?? ''),
                    'database' => $localConfig['database'] ?? ($localConfig['name'] ?? 'o_product'),
                    'port' => (int) ($localConfig['port'] ?? 3306),
                ];
            }
        }

        // 2. Optional .env file loader for shared hosting environments
        $envFile = dirname(__DIR__, 2) . '/.env';
        if (is_file($envFile) && is_readable($envFile)) {
            $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines !== false) {
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, '#')) {
                        continue;
                    }
                    if (str_contains($line, '=')) {
                        [$name, $value] = explode('=', $line, 2);
                        $name = trim($name);
                        $value = trim($value);
                        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                            (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                            $value = substr($value, 1, -1);
                        }
                        if (getenv($name) === false) {
                            putenv("{$name}={$value}");
                            $_ENV[$name] = $value;
                        }
                    }
                }
            }
        }

        $appEnv = strtolower((string) (getenv('APP_ENV') ?: 'development'));
        $host = getenv('DB_HOST') ?: 'localhost';
        $username = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: 'root');
        $password = getenv('DB_PASSWORD') ?: (getenv('DB_PASS') ?: '');
        $database = getenv('DB_NAME') ?: 'o_product';
        $port = (int) (getenv('DB_PORT') ?: 3306);

        $passwordFile = getenv('DB_PASSWORD_FILE');
        if ($password === '' && is_string($passwordFile) && $passwordFile !== '' && is_readable($passwordFile)) {
            $filePassword = trim((string) file_get_contents($passwordFile));
            if ($filePassword !== '') {
                $password = $filePassword;
            }
        }

        if ($appEnv === 'production' || $appEnv === 'staging') {
            if ($username === '' || $database === '' || ($password === '' && $host !== 'localhost' && $host !== '127.0.0.1')) {
                throw new RuntimeException(ucfirst($appEnv) . ' database settings must be supplied via environment variables or a secure secret file.');
            }
        }

        return [
            'host' => $host,
            'username' => $username,
            'password' => $password,
            'database' => $database,
            'port' => $port,
        ];
    }
}

if (!function_exists('getDatabaseConnection')) {
    function getDatabaseConnection(): mysqli
    {
        static $connection = null;

        if ($connection instanceof mysqli) {
            return $connection;
        }

        $config = getDatabaseConfig();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $host = $config['host'];
        $port = $config['port'];
        $username = $config['username'];
        $password = $config['password'];
        $database = $config['database'];

        $socketPath = is_file('/var/run/mysqld/mysqld.sock') ? '/var/run/mysqld/mysqld.sock' : null;

        // Connection candidates
        $attempts = [];
        if ($host === 'localhost' || $host === '127.0.0.1') {
            $attempts[] = ['host' => '127.0.0.1', 'port' => $port, 'socket' => null];
            if ($socketPath !== null) {
                $attempts[] = ['host' => 'localhost', 'port' => $port, 'socket' => $socketPath];
            }
            $attempts[] = ['host' => 'localhost', 'port' => $port, 'socket' => null];
        } else {
            $attempts[] = ['host' => $host, 'port' => $port, 'socket' => null];
        }

        $sslCa = getenv('DB_SSL_CA') ?: null;
        $maxRetries = 3;
        $lastException = null;

        for ($retry = 0; $retry < $maxRetries; $retry++) {
            foreach ($attempts as $target) {
                try {
                    $conn = mysqli_init();
                    if (!$conn) {
                        throw new mysqli_sql_exception('Unable to initialize mysqli object.');
                    }
                    if ($sslCa !== null && is_readable($sslCa)) {
                        $conn->ssl_set(null, null, $sslCa, null, null);
                        $flags = MYSQLI_CLIENT_SSL;
                    } else {
                        $flags = 0;
                    }

                    $connected = @$conn->real_connect(
                        $target['host'],
                        $username,
                        $password,
                        $database,
                        $target['port'],
                        $target['socket'],
                        $flags
                    );

                    if ($connected && !$conn->connect_error) {
                        $connection = $conn;
                        return $connection;
                    }
                } catch (mysqli_sql_exception $e) {
                    $lastException = $e;
                }
            }

            if ($retry < $maxRetries - 1) {
                usleep(750000);
            }
        }

        $errorMessage = $lastException ? $lastException->getMessage() : 'Database connection timed out';
        error_log('Database connection failure: ' . $errorMessage);

        if (PHP_SAPI === 'cli') {
            throw new RuntimeException('Database connection failed. Check the database service and DB_* settings.', 0, $lastException);
        }

        http_response_code(503);
        header('Retry-After: 4');
        echo '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="4">
    <title>Vaarsa — Service Initializing</title>
    <link rel="icon" href="img/vaarsa-logo.png" type="image/png">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #f8fafc; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px; }
        .warmup-card { background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 18px; padding: 40px 32px; max-width: 460px; text-align: center; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); }
        .warmup-spinner { width: 44px; height: 44px; border: 3px solid rgba(16, 185, 129, 0.2); border-top-color: #10b981; border-radius: 50%; animation: spin 1s linear infinite; margin: 0 auto 24px; }
        @keyframes spin { to { transform: rotate(360deg); } }
        h1 { font-size: 22px; font-weight: 700; color: #fff; margin-bottom: 12px; }
        p { color: #94a3b8; font-size: 14px; line-height: 1.6; margin-bottom: 24px; }
        .warmup-badge { display: inline-flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 600; color: #10b981; background: rgba(16,185,129,0.12); padding: 6px 14px; border-radius: 9999px; margin-bottom: 24px; }
        .warmup-badge::before { content: ""; width: 8px; height: 8px; background: #10b981; border-radius: 50%; display: inline-block; animation: pulse 2s infinite; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.4; } }
        .btn-reload { display: inline-block; background: #10b981; color: #fff; text-decoration: none; padding: 12px 28px; border-radius: 10px; font-weight: 600; font-size: 14px; transition: background 0.2s; }
        .btn-reload:hover { background: #059669; }
    </style>
</head>
<body>
    <div class="warmup-card">
        <div class="warmup-spinner"></div>
        <div class="warmup-badge">Cloud Container Initializing</div>
        <h1>Vaarsa is Warming Up</h1>
        <p>The database service is starting up in the cloud container. This page will automatically refresh in a few seconds.</p>
        <a href="" class="btn-reload">Reload Now</a>
    </div>
</body>
</html>';
        exit;
    }
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    $conn = getDatabaseConnection();
}
