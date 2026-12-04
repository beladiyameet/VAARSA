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

// Only Super Admins can access system health and database dumps
adminRequirePermission('system_health', 'dashboard.php');

$adminActor = adminCurrentEmail();
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// ── Rate Limit Emergency Reset Action ───────────────────────────────────────
if ($action === 'clear_rate_limits' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
        http_response_code(403);
        exit('Security token expired. Please refresh and try again.');
    }

    $clearedScope = isset($_POST['scope']) && is_string($_POST['scope']) && $_POST['scope'] !== '' ? trim($_POST['scope']) : null;
    $count = rateLimiterClearAll($conn, $clearedScope);
    logAdminActivity($conn, $adminActor, 'rate_limits_cleared', 'system', null, "Cleared $count rate limit records" . ($clearedScope ? " for scope $clearedScope" : " across all scopes"));
    $_SESSION['flash_success'] = "Successfully cleared {$count} rate limit record(s).";
    header("Location: system_health.php");
    exit();
}

// ── 1-Click Database Backup Action ──────────────────────────────────────────
if ($action === 'download_backup') {
    if (!isValidSessionCsrfToken($_GET['csrf_token'] ?? null, 'admin_csrf_token')) {
        http_response_code(403);
        exit('Security token expired. Please refresh and try again.');
    }

    if (rateLimiterIsBlocked($conn, 'admin_backup', $adminActor)) {
        http_response_code(429);
        exit('Rate limit exceeded for database backup exports. Maximum 5 exports per 15 minutes. Please wait before exporting again.');
    }
    rateLimiterHit($conn, 'admin_backup', $adminActor);

    $backupTimestamp = date('Y-m-d_His');
    $filename = 'vaarsa_backup_' . $backupTimestamp . '.sql';

    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "-- ========================================================\n";
    echo "-- VAARSA ORGANIC STORE — COMPLETE DATABASE BACKUP\n";
    echo "-- Generated At: " . date('Y-m-d H:i:s') . "\n";
    echo "-- Database: o_product\n";
    echo "-- Exported by Super Admin: " . htmlspecialchars($adminActor, ENT_QUOTES, 'UTF-8') . "\n";
    echo "-- Server: " . $conn->server_info . "\n";
    echo "-- ========================================================\n\n";
    echo "SET FOREIGN_KEY_CHECKS = 0;\n";
    echo "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n";
    echo "SET NAMES utf8mb4;\n\n";

    $tablesResult = $conn->query("SHOW TABLES");
    if ($tablesResult) {
        while ($tRow = $tablesResult->fetch_row()) {
            $tableName = $tRow[0];

            // Table structure
            echo "-- --------------------------------------------------------\n";
            echo "-- Table structure for `$tableName`\n";
            echo "-- --------------------------------------------------------\n";
            echo "DROP TABLE IF EXISTS `$tableName`;\n";

            $createTableRes = $conn->query("SHOW CREATE TABLE `$tableName`");
            if ($createTableRes) {
                $createRow = $createTableRes->fetch_row();
                echo $createRow[1] . ";\n\n";
                $createTableRes->free();
            }

            // Table data
            $rowsRes = $conn->query("SELECT * FROM `$tableName`");
            if ($rowsRes && $rowsRes->num_rows > 0) {
                echo "-- Dumping data for `$tableName` (" . $rowsRes->num_rows . " rows)\n";
                while ($dataRow = $rowsRes->fetch_assoc()) {
                    $cols = array_map(function ($c) {
                        return "`" . $c . "`";
                    }, array_keys($dataRow));

                    $values = array_map(function ($val) use ($conn) {
                        if ($val === null) {
                            return "NULL";
                        }
                        return "'" . $conn->real_escape_string((string) $val) . "'";
                    }, array_values($dataRow));

                    echo "INSERT INTO `$tableName` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $values) . ");\n";
                }
                echo "\n";
                $rowsRes->free();
            }
        }
        $tablesResult->free();
    }

    echo "SET FOREIGN_KEY_CHECKS = 1;\n";
    echo "-- ==================== BACKUP COMPLETE ====================\n";

    logAdminActivity($conn, $adminActor, 'database_backup_exported', 'system', null, "Exported complete SQL database backup ($filename)");
    exit();
}

// ── Diagnostics Information ────────────────────────────────────────────────
$csrfToken = sessionCsrfToken('admin_csrf_token');

// Disk Storage Metrics
$diskTotal = disk_total_space(__DIR__);
$diskFree = disk_free_space(__DIR__);
$diskUsed = $diskTotal - $diskFree;
$diskUsedPct = $diskTotal > 0 ? round(($diskUsed / $diskTotal) * 100, 1) : 0;

function formatBytes(float $bytes): string {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    for ($i = 0; $bytes >= 1024 && $i < 4; $i++) $bytes /= 1024;
    return round($bytes, 2) . ' ' . $units[$i];
}

// Database Size Calculation
$dbSizeRes = $conn->query("
    SELECT 
        SUM(data_length + index_length) AS total_bytes,
        COUNT(*) AS total_tables,
        SUM(table_rows) AS total_rows
    FROM information_schema.TABLES 
    WHERE table_schema = 'o_product'
");
$dbMetrics = $dbSizeRes ? $dbSizeRes->fetch_assoc() : ['total_bytes' => 0, 'total_tables' => 0, 'total_rows' => 0];

// Directory Permissions Check
$criticalDirs = [
    'img/' => dirname(__DIR__) . '/img',
    'css/' => dirname(__DIR__) . '/css',
    'app/' => dirname(__DIR__) . '/app',
    'database/' => dirname(__DIR__) . '/database'
];

$dirChecks = [];
foreach ($criticalDirs as $label => $path) {
    $exists = file_exists($path);
    $writable = $exists && is_writable($path);
    $dirChecks[] = [
        'label' => $label,
        'path' => $path,
        'exists' => $exists,
        'writable' => $writable
    ];
}

// Error Log Inspection
$logFile = ini_get('error_log');
$recentLogs = [];
if ($logFile && file_exists($logFile) && is_readable($logFile)) {
    $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines) {
        $recentLogs = array_slice($lines, -35);
    }
}

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$activeThrottles = rateLimiterGetActiveStatus($conn, 30);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Health &amp; Database Backup — Vaarsa Admin</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/app.css?v=20261024.4">
    <link rel="stylesheet" href="../css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
    <style>
        .system-meter-track {
            height: 10px;
            background: #e2ddd0;
            border-radius: 6px;
            overflow: hidden;
            margin: 8px 0;
        }
        .system-meter-fill {
            height: 100%;
            background: linear-gradient(90deg, #16803d, #bc862f);
            border-radius: 6px;
            transition: width 0.3s ease;
        }
        .system-meter-fill.warning {
            background: #dc2626;
        }
        .log-terminal {
            background: #111a13;
            color: #d1e7dd;
            font-family: Consolas, "Courier New", monospace;
            font-size: 12.5px;
            line-height: 1.5;
            padding: 16px;
            border-radius: 8px;
            border: 1px solid rgba(188, 134, 47, 0.3);
            max-height: 280px;
            overflow-y: auto;
            white-space: pre-wrap;
            word-break: break-all;
        }
        .perm-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11.5px;
            font-weight: 700;
        }
        .perm-badge.ok {
            background: rgba(22, 128, 61, 0.15);
            color: #166534;
            border: 1px solid rgba(22, 128, 61, 0.3);
        }
        .perm-badge.err {
            background: rgba(220, 38, 38, 0.15);
            color: #991b1b;
            border: 1px solid rgba(220, 38, 38, 0.3);
        }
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
                         <a href="system_health.php" class="is-active"><i class="fa-solid fa-server"></i> System Health &amp; Backup</a>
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

    <main class="admin-content" role="main">
        <div class="admin-page-heading">
            <div>
                <span class="admin-kicker"><i class="fa-solid fa-server"></i> Server Administration</span>
                <h1>System Health &amp; Database Backup</h1>
                <p>Monitor server diagnostics, disk storage, database performance metrics, and export 1-click SQL backups.</p>
            </div>
            <div>
                <a href="system_health.php?action=download_backup&csrf_token=<?= urlencode($csrfToken) ?>" class="button btn-complete">
                    <i class="fa-solid fa-database"></i> 1-Click SQL Backup Download
                </a>
            </div>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="admin-alert admin-alert--success" style="margin-bottom: 20px; padding: 14px 18px; border-radius: 8px; background: #dcfce7; border: 1px solid #86efac; color: #166534; font-weight: 600;">
                <i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="admin-alert admin-alert--danger" style="margin-bottom: 20px; padding: 14px 18px; border-radius: 8px; background: #fee2e2; border: 1px solid #fca5a5; color: #991b1b; font-weight: 600;">
                <i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <!-- ── Metrics Overview Grid ────────────────────────────────────────── -->
        <section class="admin-insight-grid" aria-label="System diagnostic cards">
            <article class="admin-insight-card">
                <span>Server Platform</span>
                <strong><?= htmlspecialchars(PHP_OS_FAMILY, ENT_QUOTES, 'UTF-8') ?></strong>
                <small>PHP <?= htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') ?> · MySQL <?= htmlspecialchars($conn->server_info, ENT_QUOTES, 'UTF-8') ?></small>
            </article>

            <article class="admin-insight-card">
                <span>Database Tables &amp; Size</span>
                <strong><?= number_format((int) $dbMetrics['total_tables']) ?> Tables</strong>
                <small><?= formatBytes((float) $dbMetrics['total_bytes']) ?> total storage · <?= number_format((int) $dbMetrics['total_rows']) ?> records</small>
            </article>

            <article class="admin-insight-card">
                <span>Primary Disk Space</span>
                <strong><?= $diskUsedPct ?>% Used</strong>
                <div class="system-meter-track">
                    <div class="system-meter-fill <?= $diskUsedPct > 85 ? 'warning' : '' ?>" style="width: <?= min(100, $diskUsedPct) ?>%;"></div>
                </div>
                <small><?= formatBytes($diskFree) ?> available of <?= formatBytes($diskTotal) ?></small>
            </article>

            <article class="admin-insight-card">
                <span>PHP Environment</span>
                <strong><?= ini_get('memory_limit') ?: '128M' ?></strong>
                <small>Max upload: <?= ini_get('upload_max_filesize') ?: '2M' ?> · Post limit: <?= ini_get('post_max_size') ?: '8M' ?></small>
            </article>
        </section>

        <!-- ── Directory Permissions & Error Logs ───────────────────────────── -->
        <div class="admin-insight-panels" style="margin-top: 24px;">
            <section class="admin-insight-panel">
                <h3>Directory Access Permissions</h3>
                <p>Verifies write access for persistent file operations, image uploads, and security tokens.</p>
                
                <table class="admin-table" style="margin-top: 12px;">
                    <thead>
                        <tr>
                            <th>Directory</th>
                            <th>Path</th>
                            <th>Writable Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dirChecks as $d): ?>
                            <tr>
                                <td><strong><i class="fa-regular fa-folder-open"></i> <?= htmlspecialchars($d['label'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td><code><?= htmlspecialchars($d['path'], ENT_QUOTES, 'UTF-8') ?></code></td>
                                <td>
                                    <?php if ($d['writable']): ?>
                                        <span class="perm-badge ok"><i class="fa-solid fa-check"></i> Writable</span>
                                    <?php else: ?>
                                        <span class="perm-badge err"><i class="fa-solid fa-triangle-exclamation"></i> Read-only</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section class="admin-insight-panel">
                <h3>Recent System &amp; PHP Error Logs</h3>
                <p>Preview of the most recent server diagnostic events.</p>

                <?php if (!empty($recentLogs)): ?>
                    <div class="log-terminal" role="region" aria-label="PHP Error Log">
                        <?php foreach ($recentLogs as $log): ?>
                            <div><?= htmlspecialchars($log, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="log-terminal" style="color: #86efac;">
                        <i class="fa-solid fa-circle-check"></i> System logs clean. No recent PHP fatal errors or warnings recorded.
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <!-- ── Rate Limiting & Threat Protection Panel ──────────────────────── -->
        <section class="admin-insight-panel" style="margin-top: 24px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
                <div>
                    <h3 style="margin: 0; font-family: Georgia, 'Times New Roman', serif;"><i class="fa-solid fa-shield-halved"></i> Rate Limiting &amp; Threat Protection</h3>
                    <p style="margin: 4px 0 0; color: #556b2f; font-size: 13.5px;">Active brute-force and spam mitigation across both customer and administrative endpoints.</p>
                </div>
                <form method="POST" action="system_health.php" onsubmit="return confirm('Are you sure you want to clear all active rate limit records? This will unblock any currently throttled IP addresses.');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="clear_rate_limits">
                    <button type="submit" class="button btn-cancel" style="padding: 8px 14px; font-size: 12.5px;">
                        <i class="fa-solid fa-unlock-keyhole"></i> Clear All Rate Limit Locks
                    </button>
                </form>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 20px;">
                <div style="background: #faf8f2; border: 1px solid #e2ddd0; border-radius: 8px; padding: 14px;">
                    <strong style="color: #162a18; font-size: 13px; display: block; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                        <i class="fa-solid fa-user-shield"></i> User-Side Rate Limits
                    </strong>
                    <ul style="margin: 0; padding-left: 18px; font-size: 12.5px; color: #4b5563; line-height: 1.6;">
                        <li><strong>Sign In (<code>customer_login</code>):</strong> 5 attempts / 15m (IP: 50)</li>
                        <li><strong>Registration (<code>customer_register</code>):</strong> 5 attempts / 15m (IP: 15)</li>
                        <li><strong>Contact Us (<code>customer_contact</code>):</strong> 5 inquiries / 15m (IP: 15)</li>
                        <li><strong>Checkout (<code>customer_order</code>):</strong> 10 orders / 15m (IP: 25)</li>
                        <li><strong>Coupons (<code>customer_coupon</code>):</strong> 10 attempts / 15m (IP: 30)</li>
                        <li><strong>Reviews (<code>customer_review</code>):</strong> 5 reviews / 15m (IP: 15)</li>
                    </ul>
                </div>

                <div style="background: #faf8f2; border: 1px solid #e2ddd0; border-radius: 8px; padding: 14px;">
                    <strong style="color: #162a18; font-size: 13px; display: block; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                        <i class="fa-solid fa-lock"></i> Admin-Side Rate Limits
                    </strong>
                    <ul style="margin: 0; padding-left: 18px; font-size: 12.5px; color: #4b5563; line-height: 1.6;">
                        <li><strong>Admin Sign In (<code>admin_login</code>):</strong> 5 attempts / 15m (IP: 25)</li>
                        <li><strong>Backup SQL Download (<code>admin_backup</code>):</strong> 5 exports / 15m (IP: 10)</li>
                        <li><strong>Staff Account Creation (<code>admin_create_staff</code>):</strong> 10 creations / 15m (IP: 20)</li>
                        <li><strong>Coupon Creation (<code>admin_create_coupon</code>):</strong> 15 creations / 15m (IP: 30)</li>
                        <li><strong>Email Resend (<code>admin_resend_email</code>):</strong> 20 resends / 15m (IP: 50)</li>
                    </ul>
                </div>
            </div>

            <h4 style="font-size: 13.5px; margin: 0 0 10px; color: #162a18; font-family: Georgia, 'Times New Roman', serif;">
                <i class="fa-solid fa-table-list"></i> Active Rolling Window Records (Last 60 Minutes)
            </h4>

            <?php if (!empty($activeThrottles)): ?>
                <div class="admin-table-container">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Scope</th>
                                <th>Bucket Hash Preview</th>
                                <th>Attempts Recorded</th>
                                <th>Window Started</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activeThrottles as $throttle): ?>
                                <tr>
                                    <td><code><?= htmlspecialchars($throttle['scope'], ENT_QUOTES, 'UTF-8') ?></code></td>
                                    <td><code style="font-size: 11px;"><?= htmlspecialchars(substr($throttle['bucket_hash'], 0, 16), ENT_QUOTES, 'UTF-8') ?>...</code></td>
                                    <td>
                                        <span class="perm-badge <?= (int) $throttle['attempts'] >= 5 ? 'err' : 'ok' ?>">
                                            <?= (int) $throttle['attempts'] ?> hit(s)
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($throttle['window_started_at'], ENT_QUOTES, 'UTF-8') ?> UTC</td>
                                    <td>
                                        <form method="POST" action="system_health.php" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="clear_rate_limits">
                                            <input type="hidden" name="scope" value="<?= htmlspecialchars($throttle['scope'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="button btn-cancel" style="padding: 3px 8px; font-size: 11px;">
                                                Clear Scope
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div style="background: rgba(22, 128, 61, 0.08); border: 1px solid rgba(22, 128, 61, 0.2); border-radius: 6px; padding: 12px 16px; color: #166534; font-size: 13px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-shield-check" style="font-size: 16px;"></i> All rate limit buckets healthy. No active throttling or blocked clients in the rolling window.
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
