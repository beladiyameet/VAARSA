<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/helpers.php';

$sessionDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vaarsa-account-tab-test-' . bin2hex(random_bytes(8));
if (!mkdir($sessionDirectory) && !is_dir($sessionDirectory)) {
    throw new RuntimeException('Unable to create isolated session storage for the test.');
}
if (!session_save_path($sessionDirectory)) {
    rmdir($sessionDirectory);
    throw new RuntimeException('Unable to configure isolated session storage for the test.');
}

$tokens = [str_repeat('a', 64), str_repeat('b', 64)];
$identities = ['tab-A', 'tab-B'];
$sessionIds = [];
$sessionNames = [];
$cookiePaths = [];
$basePath = '/Online%20product%20selling%20system';

try {
    foreach ($tokens as $index => $token) {
        $_SERVER['REQUEST_URI'] = $basePath . '/account-tab/' . $token . '/login.php';
        session_id('');
        app_session_start();
        $sessionIds[$index] = session_id();
        $sessionNames[$index] = session_name();
        $cookiePaths[$index] = session_get_cookie_params()['path'];
        $_SESSION['test_identity'] = $identities[$index];
        session_write_close();
    }

    if (
        $sessionIds[0] === $sessionIds[1] ||
        $sessionNames[0] === $sessionNames[1] ||
        $cookiePaths[0] === $cookiePaths[1]
    ) {
        throw new RuntimeException('Separate account tabs must use distinct sessions and cookie scopes.');
    }

    foreach ($tokens as $index => $token) {
        $expectedCookiePath = $basePath . '/account-tab/' . $token . '/';
        if ($cookiePaths[$index] !== $expectedCookiePath) {
            throw new RuntimeException('An account-tab cookie was not scoped to its tab path.');
        }

        $_SERVER['REQUEST_URI'] = $basePath . '/account-tab/' . $token . '/profile.php';
        session_id($sessionIds[$index]);
        app_session_start();
        if (($_SESSION['test_identity'] ?? null) !== $identities[$index]) {
            throw new RuntimeException('An account-tab session did not retain its own identity.');
        }

        if ($index === 0) {
            $previousId = session_id();
            app_regenerate_session_id();
            $sessionIds[$index] = session_id();
            if ($sessionIds[$index] === $previousId) {
                throw new RuntimeException('Session-ID rotation did not replace the prior ID.');
            }
        }
        session_write_close();
    }

    foreach ($tokens as $index => $token) {
        $_SERVER['REQUEST_URI'] = $basePath . '/account-tab/' . $token . '/profile.php';
        session_id($sessionIds[$index]);
        app_session_start();
        if (($_SESSION['test_identity'] ?? null) !== $identities[$index]) {
            throw new RuntimeException('Session-ID rotation changed or crossed account-tab identity.');
        }
        session_destroy();
        session_write_close();
    }

    echo "PASS: account-tab sessions, cookie scopes, identity retention, and session-ID rotation.\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_abort();
    }
    foreach (scandir($sessionDirectory) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            $path = $sessionDirectory . DIRECTORY_SEPARATOR . $entry;
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
    rmdir($sessionDirectory);
}
