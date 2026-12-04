<?php
require_once dirname(__DIR__, 2) . '/app/config/app.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    $conn = getDatabaseConnection();
}
