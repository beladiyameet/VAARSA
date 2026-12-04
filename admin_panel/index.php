<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/helpers.php';
app_session_start();

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit();
