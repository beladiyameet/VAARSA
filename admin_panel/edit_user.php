<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';

$csrfToken = sessionCsrfToken('admin_csrf_token');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
     http_response_code(400);
     exit('A valid user ID is required.');
}

$userStatement = $conn->prepare('SELECT id, username, email, email_verified FROM users WHERE id = ?');
$userStatement->bind_param('i', $id);
$userStatement->execute();
$user = $userStatement->get_result()->fetch_assoc();
$userStatement->close();

if (!$user) {
     http_response_code(404);
     exit('User not found.');
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
     $submittedToken = $_POST['csrf_token'] ?? null;
     if (!isValidSessionCsrfToken($submittedToken, 'admin_csrf_token')) {
          http_response_code(403);
          exit('Your session expired. Refresh the page and try again.');
     }

     $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
     $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
     $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

     if ($username === '' || strlen($username) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
          $message = 'Enter a username (maximum 100 characters) and a valid email.';
     } elseif ($password !== '' && strlen($password) < 8) {
          $message = 'A new password must contain at least 8 characters.';
     } elseif ($password !== '' && strlen($password) > appPasswordMaxBytes()) {
          $message = 'The new password exceeds the maximum supported byte length.';
     } else {
          $duplicateStatement = $conn->prepare('SELECT id FROM users WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1');
          $duplicateStatement->bind_param('ssi', $username, $email, $id);
          $duplicateStatement->execute();
          $hasDuplicate = $duplicateStatement->get_result()->num_rows > 0;
          $duplicateStatement->close();
          if ($hasDuplicate) {
               $message = 'That username or email address is already in use.';
          } else {
               $emailChanged = $email !== $user['email'];
               $emailVerified = $emailChanged ? 0 : (int) $user['email_verified'];
               $emailVerificationToken = null;
               try {
                    $conn->begin_transaction();
                    if ($password !== '') {
                         $passwordHash = appPasswordHash($password);
                         $statement = $conn->prepare(
                              'UPDATE users SET username = ?, email = ?, password = ?, email_verified = ? WHERE id = ?'
                         );
                         $statement->bind_param('sssii', $username, $email, $passwordHash, $emailVerified, $id);
                    } else {
                         $statement = $conn->prepare(
                              'UPDATE users SET username = ?, email = ?, email_verified = ? WHERE id = ?'
                         );
                         $statement->bind_param('ssii', $username, $email, $emailVerified, $id);
                    }
                    $statement->execute();
                    $statement->close();
                    if ($emailChanged) {
                         $emailVerificationToken = appAuthCreateToken($conn, $id, 'verify_email', 86400);
                    }
                    $adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';
                    logAdminActivity($conn, $adminActor, 'user_updated', 'user', $id, "Updated customer account #{$id} ({$username}, {$email})");
                    $conn->commit();
                    $message = 'User updated successfully.';
                    if ($emailChanged && is_string($emailVerificationToken)) {
                         $message = appAuthSendVerificationEmail($email, $emailVerificationToken)
                              ? 'User updated. The mail server accepted a verification link for the new address; inbox delivery is not confirmed.'
                              : 'User updated, but the mail server did not accept the verification message. The customer can request another link.';
                    }
                    $user['username'] = $username;
                    $user['email'] = $email;
               } catch (mysqli_sql_exception $error) {
                    $conn->rollback();
                    if ((int) $error->getCode() === 1062) {
                         $message = 'That username or email address is already in use.';
                    } else {
                         throw $error;
                    }
               } catch (Throwable $error) {
                    $conn->rollback();
                    throw $error;
               }
          }
     }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>Edit Customer | Vaarsa Admin</title>
     <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
     <link rel="preconnect" href="https://fonts.googleapis.com">
     <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
     <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
     <link rel="stylesheet" href="../css/app.css?v=20261024.4">
     <link rel="stylesheet" href="../css/all.min.css">
     <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
</head>
<body class="admin-page">
     <header class="admin-toolbar" role="banner">
          <a class="admin-brand" href="dashboard.php" aria-label="Vaarsa Admin Dashboard"><img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa"><span>ADMIN DESK</span></a>
          <nav aria-label="Admin navigation">
               <a href="dashboard.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
               <a href="view_orders.php"><i class="fa-solid fa-receipt"></i> Orders</a>
               <a href="inventory_ledger.php"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
               <a href="view_users.php" aria-current="page"><i class="fa-solid fa-users"></i> Users</a>
               <a href="content_manager.php"><i class="fa-solid fa-pen-to-square"></i> Edit Pages</a>

               <div class="admin-nav-dropdown">
                    <button type="button" class="admin-nav-dropdown-trigger" aria-haspopup="true">
                         <i class="fa-solid fa-sliders"></i> Operations <i class="fa-solid fa-chevron-down" style="font-size:10px; margin-left:2px;"></i>
                    </button>
                    <div class="admin-nav-dropdown-menu">
                         <a href="reports.php"><i class="fa-solid fa-chart-line"></i> Sales &amp; Profit</a>
                         <a href="coupons.php"><i class="fa-solid fa-ticket"></i> Coupons &amp; Discounts</a>
                         <a href="reviews.php"><i class="fa-solid fa-star"></i> Customer Reviews</a>
                         <a href="system_health.php"><i class="fa-solid fa-server"></i> System Health &amp; Backup</a>
                         <a href="admin_users.php"><i class="fa-solid fa-user-shield"></i> Admin Staff &amp; Roles</a>
                         <a href="email_monitor.php"><i class="fa-solid fa-envelope-open-text"></i> Email Monitor</a>
                         <a href="catalog_links.php"><i class="fa-solid fa-tags"></i> Shop Links</a>
                         <a href="view_contact_messages.php"><i class="fa-solid fa-envelope"></i> Inquiries</a>
                         <a href="audit_logs.php"><i class="fa-solid fa-clock-rotate-left"></i> Audit Logs</a>
                    </div>
               </div>

               <a href="../Home.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Store</a>
               <a href="logout.php" class="admin-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Sign out</a>
          </nav>
     </header>
     <main class="admin-content" style="margin-top: 28px;">
     <form class="admin-form" method="post">
          <div>
               <p class="admin-kicker"><i class="fa-solid fa-user-pen"></i> Customer account</p>
               <h1>Edit customer</h1>
               <p style="margin: 0 0 16px; color: var(--adm-muted); font-size: 14px;">Update user profile credentials or reset password.</p>
          </div>
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
          <?php if ($message !== ''): ?>
               <p class="message" role="status"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p>
          <?php endif; ?>
          <label for="username">Username</label>
          <input id="username" type="text" name="username" maxlength="100" value="<?php echo htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?>" required>
          <label for="email">Email</label>
          <input id="email" type="email" name="email" maxlength="100" value="<?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>" required>
          <label for="password">New password (optional)</label>
          <input id="password" type="password" name="password" minlength="8" autocomplete="new-password">
          <div style="display: flex; gap: 14px; align-items: center; margin-top: 14px; flex-wrap: wrap;">
               <button type="submit"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
               <a class="button" href="view_users.php" style="background: var(--adm-surface-alt); color: var(--adm-ink) !important; border: 1px solid var(--adm-line);"><i class="fa-solid fa-arrow-left"></i> Back to users</a>
          </div>
     </form>
     </main>
</body>
</html>
