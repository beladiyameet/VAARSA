<?php
require_once __DIR__ . '/app/helpers.php';
app_session_start();

require_once __DIR__ . '/app/config/app.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    $conn = getDatabaseConnection();
}
