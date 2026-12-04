<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';

$csrfToken = sessionCsrfToken('admin_csrf_token');
$accountingSchemaAvailable = adminReportingSchemaAvailable($conn);
$query = "SELECT id, username, email FROM users ORDER BY id DESC";
$result = $conn->query($query);
?>

<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>Customers | Vaarsa Admin</title>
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
     <main class="admin-content">
     <div class="admin-page-heading">
          <div><p class="admin-kicker"><i class="fa-solid fa-users"></i> Customer directory</p><h1>Customers</h1><p>Review and manage registered customer accounts.</p></div>
          <div><a href="dashboard.php" class="button"><i class="fa-solid fa-arrow-left"></i> Dashboard</a></div>
     </div>
     <?php
     $messages = [
          'deleted' => 'Customer and unlinked cash-on-delivery records were deleted.',
          'delete_failed' => 'The customer could not be deleted. Please check the database and try again.',
          'not_found' => 'That customer no longer exists.',
          'has_orders' => 'This customer has order history and cannot be deleted. Existing orders and customer data were preserved.',
          'self_delete' => 'You cannot delete your own account while logged in.',
     ];
     $message = isset($_GET['msg']) && is_string($_GET['msg']) ? ($messages[$_GET['msg']] ?? '') : '';
     ?>
     <?php if ($message !== ''): ?>
          <p class="admin-notice" role="status"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
     <?php endif; ?>
     <div class="admin-notice-banner">
          <i class="fa-solid fa-shield-halved"></i>
          <div>
               <strong>Protected Account Ledger</strong>
               <span>Customers with order history cannot be deleted so their historical orders, invoices, and COD records remain intact.</span>
          </div>
     </div>
     <div class="admin-table-wrap admin-table-wrap--customers" role="region" aria-label="Customers table" tabindex="0">
     <table>
          <thead>
          <tr>
               <th>ID</th>
               <th>Username</th>
               <th>Email Address</th>
               <th>Actions</th>
          </tr>
          </thead>
          <tbody>
          <?php while ($row = $result->fetch_assoc()): ?>
               <tr>
                    <td><strong>#<?= (int) $row['id'] ?></strong></td>
                    <td><strong><i class="fa-regular fa-user" style="color: #64748b; margin-right: 6px;"></i><?= htmlspecialchars($row['username']) ?></strong></td>
                    <td><a class="admin-chip-link admin-chip-link--email" href="mailto:<?= htmlspecialchars($row['email']) ?>"><i class="fa-regular fa-envelope"></i> <?= htmlspecialchars($row['email']) ?></a></td>
                    <td>
                         <div class="admin-table-actions">
                              <a class="button" href="edit_user.php?id=<?= (int) $row['id'] ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                              <form action="delete_user.php" method="post" style="display:inline; margin:0;" onsubmit="return confirm('Are you sure you want to delete this user?');">
                                   <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                   <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                   <button class="button button--danger" type="submit"><i class="fa-solid fa-trash-can"></i> Delete</button>
                              </form>
                         </div>
                    </td>
               </tr>
          <?php endwhile; ?>
          </tbody>
     </table>
     </div>
     </main>
</body>

</html>