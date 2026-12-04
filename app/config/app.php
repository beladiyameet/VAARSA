<?php

declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__, 2));
}

if (!defined('APP_NAME')) {
    define('APP_NAME', 'Online Product Selling System');
}

if (!defined('APP_ENV')) {
    define('APP_ENV', getenv('APP_ENV') ?: 'development');
}

require_once __DIR__ . '/database.php';
require_once dirname(__DIR__) . '/account_security.php';
