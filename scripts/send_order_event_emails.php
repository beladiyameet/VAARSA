<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

require_once dirname(__DIR__) . '/app/config/app.php';
require_once dirname(__DIR__) . '/app/store_notifications.php';

try {
    storeNotificationDeliverPendingOrderEmails($conn, 20);
    echo "Order email outbox checked." . PHP_EOL;
} catch (Throwable $error) {
    error_log('Order email outbox worker failed.');
    fwrite(STDERR, "Order email processing is temporarily unavailable." . PHP_EOL);
    exit(1);
}
