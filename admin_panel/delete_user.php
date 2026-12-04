<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';

$csrfToken = $_POST['csrf_token'] ?? null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
     http_response_code(405);
     exit('Method not allowed.');
}
if (!isValidSessionCsrfToken($csrfToken, 'admin_csrf_token')) {
     http_response_code(403);
     exit('Your session expired. Refresh the page and try again.');
}

$adminEmail = $_SESSION['admin_email'] ?? null;
if (!is_string($adminEmail) || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
     http_response_code(403);
     exit('Your administrator session is invalid. Sign in again.');
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
     http_response_code(400);
     exit('A valid user ID is required.');
}

$transactionStarted = false;
try {
     $conn->begin_transaction();
     $transactionStarted = true;

     $lockUser = $conn->prepare('SELECT id, email FROM users WHERE id = ? FOR UPDATE');
     $lockUser->bind_param('i', $id);
     $lockUser->execute();
     $targetUser = $lockUser->get_result()->fetch_assoc();
     $lockUser->close();

     if ($targetUser === null) {
          $conn->rollback();
          header('Location: view_users.php?msg=not_found');
          exit();
     }

     if (strcasecmp($targetUser['email'], $adminEmail) === 0) {
          $conn->rollback();
          header('Location: view_users.php?msg=self_delete');
          exit();
     }

     $checkOrders = $conn->prepare('SELECT id FROM orders WHERE user_id = ? FOR UPDATE');
     $checkOrders->bind_param('i', $id);
     $checkOrders->execute();
     $hasOrders = $checkOrders->get_result()->num_rows > 0;
     $checkOrders->close();

     if ($hasOrders) {
          $conn->rollback();
          header('Location: view_users.php?msg=has_orders');
          exit();
     }

     $deleteCod = $conn->prepare(
          'DELETE FROM cod WHERE user_id = ?'
     );
     $deleteCod->bind_param('i', $id);
     $deleteCod->execute();
     $deleteCod->close();

     $deleteUser = $conn->prepare('DELETE FROM users WHERE id = ?');
     $deleteUser->bind_param('i', $id);
     $deleteUser->execute();
     $userDeleted = $deleteUser->affected_rows === 1;
     $deleteUser->close();

     if (!$userDeleted) {
          $conn->rollback();
          header('Location: view_users.php?msg=not_found');
          exit();
     }

     logAdminActivity($conn, $adminEmail, 'user_deleted', 'user', $id, "Deleted customer account #{$id} ({$targetUser['email']})");

     $conn->commit();
     header('Location: view_users.php?msg=deleted');
     exit();
} catch (mysqli_sql_exception $error) {
     if ($transactionStarted) {
          $conn->rollback();
     }
     error_log('Admin user deletion failed: database error ' . $error->getCode());
     header('Location: view_users.php?msg=delete_failed');
     exit();
} catch (Throwable $error) {
     if ($transactionStarted) {
          $conn->rollback();
     }
     error_log('Admin user deletion failed: ' . get_class($error));
     header('Location: view_users.php?msg=delete_failed');
     exit();
}