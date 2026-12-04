<?php
require_once __DIR__ . '/config.php';

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if ($userId === false || $userId === null || $userId < 1) {
    redirect(customerLoginUrl('profile.php'));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Your session expired. Refresh the page and try again.');
}

$password = isset($_POST['current_password']) && is_string($_POST['current_password'])
    ? $_POST['current_password']
    : '';
if (($_POST['confirm_delete'] ?? null) !== '1' || $password === '' || strlen($password) > 4096) {
    $_SESSION['account_delete_error'] = strlen($password) > 4096
        ? 'Your current password must be no more than 4096 bytes.'
        : 'Confirm the deletion and enter your current password to continue.';
    redirect('profile.php');
}

$transactionStarted = false;
try {
    $conn->begin_transaction();
    $transactionStarted = true;

    $userStatement = $conn->prepare('SELECT password FROM users WHERE id = ? FOR UPDATE');
    $userStatement->bind_param('i', $userId);
    $userStatement->execute();
    $user = $userStatement->get_result()->fetch_assoc();
    $userStatement->close();

    if (!$user) {
        $conn->rollback();
        unset($_SESSION['user_id'], $_SESSION['username']);
        redirect(customerLoginUrl('profile.php'));
    }

    if (!password_verify($password, $user['password'])) {
        $conn->rollback();
        $_SESSION['account_delete_error'] = 'The current password is incorrect. Your account was not deleted.';
        redirect('profile.php');
    }

    $ordersStatement = $conn->prepare('SELECT id FROM orders WHERE user_id = ? LIMIT 1 FOR UPDATE');
    $ordersStatement->bind_param('i', $userId);
    $ordersStatement->execute();
    $hasOrders = $ordersStatement->get_result()->num_rows > 0;
    $ordersStatement->close();

    if ($hasOrders) {
        $conn->rollback();
        $_SESSION['account_delete_error'] = 'This account has order history and cannot be deleted. Existing orders and payment records were preserved.';
        redirect('profile.php');
    }

    $codMismatchStatement = $conn->prepare(
        'SELECT c.id
         FROM cod c
         JOIN orders o ON o.id = c.order_id
         WHERE c.user_id = ? AND o.user_id <> ?
         LIMIT 1 FOR UPDATE'
    );
    $codMismatchStatement->bind_param('ii', $userId, $userId);
    $codMismatchStatement->execute();
    $hasMismatchedCod = $codMismatchStatement->get_result()->num_rows > 0;
    $codMismatchStatement->close();

    if ($hasMismatchedCod) {
        $conn->rollback();
        $_SESSION['account_delete_error'] = 'This account has delivery details linked to another customer order. Support must review the records before deletion.';
        redirect('profile.php');
    }

    $codStatement = $conn->prepare('DELETE FROM cod WHERE user_id = ?');
    $codStatement->bind_param('i', $userId);
    $codStatement->execute();
    $codStatement->close();

    $deleteStatement = $conn->prepare('DELETE FROM users WHERE id = ?');
    $deleteStatement->bind_param('i', $userId);
    $deleteStatement->execute();
    $deleted = $deleteStatement->affected_rows === 1;
    $deleteStatement->close();

    if (!$deleted) {
        throw new RuntimeException('The customer account was not deleted.');
    }

    $conn->commit();
    $transactionStarted = false;

    $_SESSION = [];
    app_regenerate_session_id();
    $_SESSION['account_deleted_notice'] = 'Your account has been deleted.';
    redirect('login.php');
} catch (mysqli_sql_exception $error) {
    if ($transactionStarted) {
        $conn->rollback();
    }
    error_log('Customer account deletion failed: database error ' . $error->getCode());
    $_SESSION['account_delete_error'] = 'Your account could not be deleted right now. Please try again later.';
    redirect('profile.php');
} catch (Throwable $error) {
    if ($transactionStarted) {
        $conn->rollback();
    }
    error_log('Customer account deletion failed: ' . get_class($error));
    $_SESSION['account_delete_error'] = 'Your account could not be deleted right now. Please try again later.';
    redirect('profile.php');
}
