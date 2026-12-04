<?php
require_once __DIR__ . '/app/config/app.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    $conn = getDatabaseConnection();
}
