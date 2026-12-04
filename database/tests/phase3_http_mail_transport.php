<?php

if (PHP_SAPI === 'cli-server' && getenv('APP_PHASE3_TEST_MAIL') === '1') {
    if (!defined('APP_AUTH_TEST_MODE')) {
        define('APP_AUTH_TEST_MODE', true);
    }
    $GLOBALS['app_auth_test_mail_transport'] = static function (
        string $recipient,
        string $subject,
        string $body
    ): bool {
        return getenv('APP_PHASE3_TEST_MAIL_FAIL') !== '1';
    };
}

if (PHP_SAPI === 'cli-server' && is_string(getenv('APP_PHASE3_TEST_ADMIN_EMAIL'))) {
    require_once dirname(__DIR__, 2) . '/app/helpers.php';
    app_session_start();
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_email'] = getenv('APP_PHASE3_TEST_ADMIN_EMAIL');
    $_SESSION['admin_csrf_token'] = str_repeat('a', 64);
}
