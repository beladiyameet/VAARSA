<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/helpers.php';
app_session_start();
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';
require_once dirname(__DIR__) . '/app/admin_auth.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

// Only Super Admins can manage administrative users and permissions
adminRequirePermission('manage_admins', 'dashboard.php');

$adminActor = adminCurrentEmail();
$flashSuccess = '';
$flashError = '';
$csrfToken = sessionCsrfToken('admin_csrf_token');

// ── Handle Admin Account Creation & Updates ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
        $flashError = 'Your security session expired. Please refresh and try again.';
    } else {
        $formAction = trim((string) ($_POST['form_action'] ?? ''));

        if ($formAction === 'create_admin') {
            if (rateLimiterIsBlocked($conn, 'admin_create_staff', $adminActor)) {
                $flashError = 'Rate limit exceeded for adding staff accounts. Please wait 15 minutes before creating more accounts.';
            } else {
                $name = trim((string) ($_POST['name'] ?? ''));
                $email = trim((string) ($_POST['email'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                $role = trim((string) ($_POST['role'] ?? 'order_manager'));

                $validRoles = ['super_admin', 'order_manager', 'catalog_editor', 'support'];

                if ($name === '' || strlen($name) > 100) {
                    rateLimiterHit($conn, 'admin_create_staff', $adminActor);
                    $flashError = 'Please enter a valid administrator full name (up to 100 characters).';
                } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    rateLimiterHit($conn, 'admin_create_staff', $adminActor);
                    $flashError = 'Please enter a valid administrative email address.';
                } elseif (strlen($password) < 8) {
                    rateLimiterHit($conn, 'admin_create_staff', $adminActor);
                    $flashError = 'Password must be at least 8 characters long for staff accounts.';
                } elseif (!in_array($role, $validRoles, true)) {
                    rateLimiterHit($conn, 'admin_create_staff', $adminActor);
                    $flashError = 'Please select a valid administrative role.';
                } else {
                    // Check if email already exists
                    $check = $conn->prepare("SELECT id FROM admin WHERE email = ? LIMIT 1");
                    $check->bind_param("s", $email);
                    $check->execute();
                    if ($check->get_result()->num_rows > 0) {
                        rateLimiterHit($conn, 'admin_create_staff', $adminActor);
                        $flashError = 'An administrative account with this email address already exists.';
                        $check->close();
                    } else {
                        $check->close();
                        $hashed = appPasswordHash($password);
                        $ins = $conn->prepare("INSERT INTO admin (name, email, password, role, is_active, created_at) VALUES (?, ?, ?, ?, 1, NOW())");
                        $ins->bind_param("ssss", $name, $email, $hashed, $role);
                        if ($ins->execute()) {
                            $newId = $conn->insert_id;
                            $ins->close();
                            rateLimiterHit($conn, 'admin_create_staff', $adminActor);
                            logAdminActivity($conn, $adminActor, 'admin_account_created', 'admin_users', (int) $newId, "Created new admin user '$email' with role '$role'");
                            $flashSuccess = "New administrator account for '$name' created successfully!";
                        } else {
                            $flashError = 'Failed to create administrator account. Database error.';
                        }
                    }
                }
            }
        } elseif ($formAction === 'toggle_status') {
            $targetId = filter_var($_POST['admin_id'] ?? 0, FILTER_VALIDATE_INT);
            if ($targetId && $targetId > 0) {
                // Prevent self-deactivation
                $stmt = $conn->prepare("SELECT email, is_active FROM admin WHERE id = ?");
                $stmt->bind_param("i", $targetId);
                $stmt->execute();
                $target = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($target && $target['email'] === $adminActor) {
                    $flashError = 'You cannot deactivate your own current Super Admin session.';
                } elseif ($target) {
                    $newStatus = ((int) $target['is_active'] === 1) ? 0 : 1;
                    $upd = $conn->prepare("UPDATE admin SET is_active = ? WHERE id = ?");
                    $upd->bind_param("ii", $newStatus, $targetId);
                    $upd->execute();
                    $upd->close();

                    $statusWord = $newStatus === 1 ? 'activated' : 'deactivated';
                    logAdminActivity($conn, $adminActor, 'admin_status_changed', 'admin_users', (int) $targetId, "Admin '{$target['email']}' was $statusWord");
                    $flashSuccess = "Admin account for '{$target['email']}' has been $statusWord.";
                }
            }
        }
    }
}

// ── Query All Admin Accounts ────────────────────────────────────────────────
$adminsList = [];
$res = $conn->query("SELECT id, name, email, role, is_active, last_login_at, created_at FROM admin ORDER BY id ASC");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $adminsList[] = $r;
    }
    $res->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Team Governance &amp; Permissions — Vaarsa Admin</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/app.css?v=20261024.4">
    <link rel="stylesheet" href="../css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
    <style>
        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 9px;
            border-radius: 5px;
            font-size: 11.5px;
            font-weight: 700;
        }
        .role-badge.super_admin { background: rgba(188, 134, 47, 0.2); color: #854d0e; border: 1px solid rgba(188, 134, 47, 0.4); }
        .role-badge.order_manager { background: rgba(30, 56, 34, 0.15); color: #166534; border: 1px solid rgba(30, 56, 34, 0.3); }
        .role-badge.catalog_editor { background: rgba(2, 132, 199, 0.15); color: #0369a1; border: 1px solid rgba(2, 132, 199, 0.3); }
        .role-badge.support { background: rgba(147, 51, 234, 0.15); color: #7e22ce; border: 1px solid rgba(147, 51, 234, 0.3); }
    </style>
</head>
<body class="admin-page">
    <header class="admin-toolbar" role="banner">
        <a class="admin-brand" href="dashboard.php" aria-label="Vaarsa Admin Dashboard">
            <img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa">
            <span>ADMIN DESK</span>
        </a>
        <nav aria-label="Admin Navigation">
            <a href="dashboard.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
            <a href="view_orders.php"><i class="fa-solid fa-receipt"></i> Orders</a>
            <a href="inventory_ledger.php"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
            <a href="view_users.php"><i class="fa-solid fa-users"></i> Users</a>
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
                         <a href="admin_users.php" class="is-active"><i class="fa-solid fa-user-shield"></i> Admin Staff &amp; Roles</a>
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

    <main class="admin-content" role="main">
        <div class="admin-page-heading">
            <div>
                <span class="admin-kicker"><i class="fa-solid fa-user-shield"></i> Staff Governance</span>
                <h1>Admin Team Roles &amp; Permissions</h1>
                <p>Manage administrative personnel, assign granular access rights, and control system authorization.</p>
            </div>
            <div>
                <a href="#new-admin" class="button"><i class="fa-solid fa-user-plus"></i> Add Admin Account</a>
            </div>
        </div>

        <?php if ($flashSuccess): ?>
            <p role="status" class="admin-notice"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <?php if ($flashError): ?>
            <p role="alert" class="error"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <!-- ── Current Admin Team Members ───────────────────────────────────── -->
        <section class="admin-insight-panel" style="margin-bottom: 28px;">
            <h3>Authorized Administrators (<?= count($adminsList) ?>)</h3>
            <p>Active and deactivated administrative staff accounts.</p>

            <table class="admin-table" style="margin-top: 14px;">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Staff Member</th>
                        <th>Assigned Role</th>
                        <th>Account Status</th>
                        <th>Last Login</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($adminsList as $adm): ?>
                        <tr>
                            <td>#<?= (int) $adm['id'] ?></td>
                            <td>
                                <strong><?= htmlspecialchars($adm['name'] ?: 'Administrator', ENT_QUOTES, 'UTF-8') ?></strong>
                                <small style="display:block; color:var(--adm-muted);"><?= htmlspecialchars($adm['email'], ENT_QUOTES, 'UTF-8') ?></small>
                            </td>
                            <td>
                                <span class="role-badge <?= htmlspecialchars($adm['role'], ENT_QUOTES, 'UTF-8') ?>">
                                    <i class="fa-solid fa-shield-halved"></i> <?= htmlspecialchars(adminRoleLabel($adm['role']), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td>
                                <?php if ((int) $adm['is_active'] === 1): ?>
                                    <span style="color:#16803d; font-weight:700;"><i class="fa-solid fa-circle-check"></i> Active</span>
                                <?php else: ?>
                                    <span style="color:#dc2626; font-weight:700;"><i class="fa-solid fa-circle-xmark"></i> Deactivated</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= !empty($adm['last_login_at']) ? htmlspecialchars(date('M j, Y g:i A', strtotime($adm['last_login_at'])), ENT_QUOTES, 'UTF-8') : 'Never logged in' ?>
                            </td>
                            <td>
                                <?php if ($adm['email'] !== $adminActor): ?>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('Are you sure you want to change the status of this administrator?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="form_action" value="toggle_status">
                                        <input type="hidden" name="admin_id" value="<?= (int) $adm['id'] ?>">
                                        <button type="submit" class="admin-table-actions" style="cursor:pointer; border:1px solid var(--adm-line);">
                                            <?= (int) $adm['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span style="color:var(--adm-muted); font-size:12px;">(Your Session)</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <!-- ── Add New Admin Account Form ───────────────────────────────────── -->
        <section class="admin-form" id="new-admin" style="max-width: 720px;">
            <div>
                <span class="admin-kicker"><i class="fa-solid fa-user-plus"></i> Staff Onboarding</span>
                <h2>Create New Staff Account</h2>
                <p>Grant access with specific responsibilities based on company department.</p>
            </div>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="form_action" value="create_admin">

                <div class="admin-form-row">
                    <label>
                        <span>Full Staff Name <strong style="color:#dc2626;">*</strong></span>
                        <input type="text" name="name" required placeholder="e.g. Ramesh Patel">
                    </label>

                    <label>
                        <span>Staff Email Address <strong style="color:#dc2626;">*</strong></span>
                        <input type="email" name="email" required placeholder="ramesh@vaarsa.com">
                    </label>
                </div>

                <div class="admin-form-row">
                    <label>
                        <span>Initial Secure Password <strong style="color:#dc2626;">*</strong></span>
                        <input type="password" name="password" required minlength="8" placeholder="Minimum 8 characters">
                    </label>

                    <label>
                        <span>Assigned Administrative Role <strong style="color:#dc2626;">*</strong></span>
                        <select name="role" required>
                            <option value="order_manager">Order &amp; Inventory Manager (Orders, Stock, Invoices)</option>
                            <option value="catalog_editor">Catalog &amp; Content Editor (Products, Pages CMS, Coupons)</option>
                            <option value="support">Customer Care Specialist (Inquiries, Reviews, Orders view)</option>
                            <option value="super_admin">Super Administrator (Full Unrestricted Access)</option>
                        </select>
                    </label>
                </div>

                <div style="margin-top: 16px;">
                    <button type="submit" class="button btn-complete">
                        <i class="fa-solid fa-check"></i> Create Administrator Account
                    </button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
