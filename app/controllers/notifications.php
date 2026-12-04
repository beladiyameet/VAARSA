<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__) . '/store_notifications.php';
app_session_start();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (!storeNotificationSchemaAvailable($conn)) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Order updates are temporarily unavailable.']);
    exit();
}

$requestedRole = $_GET['role'] ?? null;
$recipientType = null;
$recipientId = null;
$csrfKey = 'csrf_token';
if ($requestedRole === 'admin' && ($_SESSION['admin_logged_in'] ?? null) === true) {
    $adminEmail = $_SESSION['admin_email'] ?? null;
    if (!is_string($adminEmail) || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Your administrator session is invalid.']);
        exit();
    }
    $statement = $conn->prepare('SELECT id FROM admin WHERE email = ? LIMIT 1');
    $statement->bind_param('s', $adminEmail);
    $statement->execute();
    $admin = $statement->get_result()->fetch_assoc();
    $statement->close();
    if ($admin === null) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Your administrator session is invalid.']);
        exit();
    }
    $recipientType = 'admin';
    $recipientId = (int) $admin['id'];
    $csrfKey = 'admin_csrf_token';
} elseif (
    $requestedRole === 'customer'
    && ($customerSessionId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT)) !== false
    && $customerSessionId !== null
    && $customerSessionId > 0
) {
    $recipientType = 'customer';
    $recipientId = (int) $customerSessionId;
    if (!is_int($_SESSION['user_id'])) {
        $_SESSION['user_id'] = $recipientId;
    }
} elseif (!in_array($requestedRole, ['customer', 'admin'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Select a valid notification role.']);
    exit();
} else {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Sign in with the selected account to view updates.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $feed = storeNotificationList($conn, $recipientType, $recipientId);
    echo json_encode(['success' => true] + $feed, JSON_THROW_ON_ERROR);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit();
}
if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, $csrfKey)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
    exit();
}

$action = $_POST['action'] ?? null;
if (!is_string($action)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid notification action.']);
    exit();
}

$notificationId = null;
if (in_array($action, ['read', 'delete'], true)) {
    $notificationId = isset($_POST['id']) && is_string($_POST['id'])
        ? filter_var($_POST['id'], FILTER_VALIDATE_INT)
        : false;
    if ($notificationId === false || $notificationId < 1) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid notification.']);
        exit();
    }
}
try {
    storeNotificationApplyAction(
        $conn,
        $action,
        $recipientType,
        $recipientId,
        is_int($notificationId) ? $notificationId : null
    );
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid notification action.']);
    exit();
}
echo json_encode(['success' => true]);
