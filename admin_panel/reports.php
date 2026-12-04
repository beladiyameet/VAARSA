<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';

$accountingSchemaAvailable = adminReportingSchemaAvailable($conn);
if (!$accountingSchemaAvailable) {
    http_response_code(503);
    exit('Accounting reports are unavailable until the reviewed accounting-reporting migration has been applied.');
}

$adminEmail = $_SESSION['admin_email'] ?? null;
if (!is_string($adminEmail) || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
    http_response_code(403);
    exit('Your administrator session is invalid. Sign in again.');
}

$databaseDates = $conn->query('SELECT CURDATE() AS today, DATE_SUB(CURDATE(), INTERVAL 29 DAY) AS default_start')->fetch_assoc();
$today = (string) $databaseDates['today'];
$requestedFrom = array_key_exists('from', $_GET) ? adminReportingDate($_GET['from']) : (string) $databaseDates['default_start'];
$requestedTo = array_key_exists('to', $_GET) ? adminReportingDate($_GET['to']) : $today;
if ($requestedFrom === null || $requestedTo === null) {
    http_response_code(400);
    exit('Choose valid start and end dates.');
}
$from = $requestedFrom;
$to = $requestedTo;
$startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
$endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
if (!$startDate || !$endDate || $from > $to || $startDate->diff($endDate)->days > 365) {
    http_response_code(400);
    exit('Choose a valid date range no longer than 366 calendar days.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
        http_response_code(403);
        exit('Your session expired. Refresh the page and try again.');
    }

    $postFrom = adminReportingDate($_POST['from'] ?? null);
    $postTo = adminReportingDate($_POST['to'] ?? null);
    $postStart = $postFrom === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $postFrom);
    $postEnd = $postTo === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $postTo);
    if (!$postStart || !$postEnd || $postFrom > $postTo || $postStart->diff($postEnd)->days > 365) {
        http_response_code(400);
        exit('Choose a valid date range no longer than 366 calendar days.');
    }

    $message = '';
    $messageIsError = false;
    try {
        $action = $_POST['action'] ?? '';
        $lineId = filter_var($_POST['order_line_id'] ?? null, FILTER_VALIDATE_INT);
        $entryId = filter_var($_POST['entry_id'] ?? null, FILTER_VALIDATE_INT);
        $amount = adminReportingMoney($_POST['amount'] ?? null);
        $date = adminReportingDate($_POST['event_date'] ?? null);
        $reason = trim(is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '');
        if (strlen($reason) > 500) {
            throw new InvalidArgumentException('Description must be 500 characters or fewer.');
        }

        switch ($action) {
            case 'record_refund':
                if (!$lineId || $lineId < 1 || $amount === null || $date === null || $reason === '') {
                    throw new InvalidArgumentException('Provide an order line, positive refund amount, date, and reason.');
                }
                if ($date > $today) {
                    throw new InvalidArgumentException('A refund date cannot be in the future.');
                }
                adminReportingRecordRefund($conn, $lineId, $amount, $date, $reason, $adminEmail);
                $message = 'Refund entry recorded. Order and payment status were not changed.';
                break;
            case 'reverse_refund':
                if (!$entryId || $entryId < 1 || $amount === null || $date === null || $reason === '') {
                    throw new InvalidArgumentException('Provide the original refund ID, reversal amount, date, and reason.');
                }
                if ($date > $today) {
                    throw new InvalidArgumentException('A refund reversal date cannot be in the future.');
                }
                adminReportingReverseRefund($conn, $entryId, $amount, $date, $reason, $adminEmail);
                $message = 'Refund reversal recorded in the audit ledger.';
                break;
            case 'record_cost':
                $unitCost = adminReportingMoney($_POST['unit_cost'] ?? null, true);
                if (!$lineId || $lineId < 1 || $unitCost === null) {
                    throw new InvalidArgumentException('Provide a completed COD order line and non-negative unit cost.');
                }
                adminReportingRecordCostSnapshot($conn, $lineId, $unitCost, $adminEmail);
                $message = 'Unit cost snapshot recorded.';
                break;
            case 'adjust_cost':
                $delta = adminReportingMoney($_POST['unit_cost_delta'] ?? null, false, true);
                if (!$lineId || $lineId < 1 || $delta === null || $reason === '') {
                    throw new InvalidArgumentException('Provide an order line, non-zero cost adjustment, and reason.');
                }
                adminReportingAdjustCost($conn, $lineId, $delta, $reason, $adminEmail);
                $message = 'Cost adjustment appended to the audit ledger.';
                break;
            case 'record_fee':
                $feeLineId = filter_var($_POST['fee_order_line_id'] ?? '0', FILTER_VALIDATE_INT);
                $feeDescription = trim(is_string($_POST['fee_description'] ?? null) ? $_POST['fee_description'] : '');
                if ($feeLineId === false || $feeLineId < 0 || $amount === null || $date === null || $feeDescription === '' || strlen($feeDescription) > 500) {
                    throw new InvalidArgumentException('Provide a positive fee, date, description, and optional valid order line.');
                }
                if ($date > $today) {
                    throw new InvalidArgumentException('A fee date cannot be in the future.');
                }
                adminReportingRecordFee($conn, $feeLineId === 0 ? null : $feeLineId, $amount, $date, $feeDescription, $adminEmail);
                $message = 'Fee entry recorded.';
                break;
            case 'reverse_fee':
                $feeDescription = trim(is_string($_POST['fee_description'] ?? null) ? $_POST['fee_description'] : '');
                if (!$entryId || $entryId < 1 || $amount === null || $date === null || $feeDescription === '' || strlen($feeDescription) > 500) {
                    throw new InvalidArgumentException('Provide the original fee ID, reversal amount, date, and description.');
                }
                if ($date > $today) {
                    throw new InvalidArgumentException('A fee reversal date cannot be in the future.');
                }
                adminReportingReverseFee($conn, $entryId, $amount, $date, $feeDescription, $adminEmail);
                $message = 'Fee reversal recorded in the audit ledger.';
                break;
            default:
                throw new InvalidArgumentException('Unknown reporting action.');
        }
    } catch (InvalidArgumentException $error) {
        $message = $error->getMessage();
        $messageIsError = true;
    } catch (Throwable $error) {
        error_log('Admin reporting action failed: ' . get_class($error));
        $message = 'The reporting entry could not be saved. No partial change was committed.';
        $messageIsError = true;
    }

    $_SESSION['admin_reporting_message'] = $message;
    $_SESSION['admin_reporting_message_error'] = $messageIsError;
    header('Location: reports.php?from=' . rawurlencode($postFrom) . '&to=' . rawurlencode($postTo));
    exit();
}

$csrfToken = sessionCsrfToken('admin_csrf_token');
$message = is_string($_SESSION['admin_reporting_message'] ?? null) ? $_SESSION['admin_reporting_message'] : '';
$messageIsError = ($_SESSION['admin_reporting_message_error'] ?? false) === true;
unset($_SESSION['admin_reporting_message'], $_SESSION['admin_reporting_message_error']);

$reportType = $_GET['export'] ?? null;
$exportTypes = ['orders', 'collections', 'refunds', 'fees', 'costs'];
if ($reportType !== null) {
    if (!is_string($reportType) || !in_array($reportType, $exportTypes, true)) {
        http_response_code(400);
        exit('Invalid export type.');
    }

    switch ($reportType) {
        case 'orders':
            $statement = $conn->prepare(
                "SELECT o.id, o.user_id, o.order_id, COALESCE(o.product_name_snapshot, p.name, s.name, 'Product no longer available') AS product_name,
                        o.quantity, o.total_price, o.payment_method, o.payment_status, o.fulfillment_status, o.order_date,
                        COALESCE(c.amount, 0) AS recorded_collection
                 FROM orders o
                 LEFT JOIN cod_collection_events c ON c.order_line_id = o.id
                 LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
                 LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
                 LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
                 WHERE o.order_date >= ? AND o.order_date < DATE_ADD(?, INTERVAL 1 DAY)
                 ORDER BY o.order_date, o.id"
            );
            $headers = ['order_line_id', 'user_id', 'order_id', 'product_name', 'quantity', 'unit_price', 'line_total', 'payment_method', 'payment_status', 'fulfillment_status', 'order_date', 'recorded_collection'];
            $statement->bind_param('ss', $from, $to);
            break;
        case 'collections':
            $statement = $conn->prepare(
                'SELECT c.id, c.order_line_id, c.amount, c.collected_at, c.recorded_by, o.order_id, o.user_id
                 FROM cod_collection_events c JOIN orders o ON o.id = c.order_line_id
                 WHERE c.collected_at >= CONCAT(?, \' 00:00:00\') AND c.collected_at < DATE_ADD(?, INTERVAL 1 DAY)
                 ORDER BY c.collected_at, c.id'
            );
            $headers = ['collection_event_id', 'order_line_id', 'order_id', 'user_id', 'amount', 'collected_at', 'recorded_by'];
            $statement->bind_param('ss', $from, $to);
            break;
        case 'refunds':
            $statement = $conn->prepare(
                'SELECT r.id, r.entry_type, r.reverses_entry_id, r.order_line_id, o.order_id, o.user_id, r.amount, r.refunded_at, r.reason, r.recorded_by
                 FROM order_refund_entries r JOIN orders o ON o.id = r.order_line_id
                 WHERE r.refunded_at BETWEEN ? AND ? ORDER BY r.refunded_at, r.id'
            );
            $headers = ['refund_entry_id', 'entry_type', 'reverses_entry_id', 'order_line_id', 'order_id', 'user_id', 'amount', 'refund_date', 'reason', 'recorded_by'];
            $statement->bind_param('ss', $from, $to);
            break;
        case 'fees':
            $statement = $conn->prepare(
                'SELECT f.id, f.entry_type, f.reverses_entry_id, f.order_line_id, f.amount, f.fee_date, f.description, f.recorded_by
                 FROM order_fee_entries f
                 WHERE f.fee_date BETWEEN ? AND ? ORDER BY f.fee_date, f.id'
            );
            $headers = ['fee_entry_id', 'entry_type', 'reverses_entry_id', 'order_line_id', 'amount', 'fee_date', 'description', 'recorded_by'];
            $statement->bind_param('ss', $from, $to);
            break;
        case 'costs':
            $statement = $conn->prepare(
                "SELECT source, entry_id, order_line_id, amount, event_date, recorded_by, reason
                 FROM (
                      SELECT 'snapshot' AS source, s.id AS entry_id, s.order_line_id, s.unit_cost AS amount,
                             DATE(s.recorded_at) AS event_date, s.recorded_by, '' AS reason
                      FROM order_line_cost_snapshots s
                      UNION ALL
                      SELECT 'adjustment', a.id, a.order_line_id, a.unit_cost_delta, DATE(a.recorded_at), a.recorded_by, a.reason
                      FROM order_cost_adjustments a
                 ) AS cost_entries
                 WHERE event_date BETWEEN ? AND ? ORDER BY event_date, entry_id"
            );
            $headers = ['entry_type', 'entry_id', 'order_line_id', 'unit_cost_amount_or_delta', 'recorded_date', 'recorded_by', 'reason'];
            $statement->bind_param('ss', $from, $to);
            break;
    }

    $statement->execute();
    $result = $statement->get_result();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="vaarsa-' . $reportType . '-' . $from . '-to-' . $to . '.csv"');
    $output = fopen('php://output', 'wb');
    if ($output === false) {
        throw new RuntimeException('Unable to open CSV output stream.');
    }
    fputcsv($output, $headers);
    while ($row = $result->fetch_row()) {
        $safeRow = array_map('adminReportingCsvCell', $row);
        fputcsv($output, $safeRow);
    }
    fclose($output);
    $statement->close();
    exit();
}

$orderStatement = $conn->prepare(
    "SELECT COUNT(*) AS line_count,
            COUNT(DISTINCT CASE WHEN order_id > 0 THEN CONCAT('order:', user_id, ':', order_id) ELSE CONCAT('line:', id) END) AS checkout_count,
            COALESCE(SUM(total_price * quantity), 0) AS order_value
     FROM orders WHERE order_date >= ? AND order_date < DATE_ADD(?, INTERVAL 1 DAY)"
);
$orderStatement->bind_param('ss', $from, $to);
$orderStatement->execute();
$orderSummary = $orderStatement->get_result()->fetch_assoc();
$orderStatement->close();

$collectionStatement = $conn->prepare(
    "SELECT COUNT(*) AS event_count, COALESCE(SUM(c.amount), 0) AS collected_value,
            COALESCE(SUM(cs.id IS NULL), 0) AS lines_without_cost,
            COALESCE(SUM(CASE WHEN cs.id IS NULL THEN 0 ELSE (cs.unit_cost + COALESCE(ca.unit_cost_delta, 0)) * o.quantity END), 0) AS cost_of_goods
     FROM cod_collection_events c JOIN orders o ON o.id = c.order_line_id
     LEFT JOIN order_line_cost_snapshots cs ON cs.order_line_id = o.id
     LEFT JOIN (
          SELECT order_line_id, SUM(unit_cost_delta) AS unit_cost_delta
          FROM order_cost_adjustments GROUP BY order_line_id
     ) ca ON ca.order_line_id = o.id
     WHERE c.collected_at >= CONCAT(?, ' 00:00:00') AND c.collected_at < DATE_ADD(?, INTERVAL 1 DAY)"
);
$collectionStatement->bind_param('ss', $from, $to);
$collectionStatement->execute();
$collectionSummary = $collectionStatement->get_result()->fetch_assoc();
$collectionStatement->close();

$refundStatement = $conn->prepare(
    "SELECT COUNT(*) AS entry_count,
            COALESCE(SUM(CASE WHEN entry_type = 'refund' THEN amount ELSE -amount END), 0) AS refund_value
     FROM order_refund_entries WHERE refunded_at BETWEEN ? AND ?"
);
$refundStatement->bind_param('ss', $from, $to);
$refundStatement->execute();
$refundSummary = $refundStatement->get_result()->fetch_assoc();
$refundStatement->close();

$feeStatement = $conn->prepare(
    "SELECT COUNT(*) AS entry_count,
            COALESCE(SUM(CASE WHEN entry_type = 'fee' THEN amount ELSE -amount END), 0) AS fee_value
     FROM order_fee_entries WHERE fee_date BETWEEN ? AND ?"
);
$feeStatement->bind_param('ss', $from, $to);
$feeStatement->execute();
$feeSummary = $feeStatement->get_result()->fetch_assoc();
$feeStatement->close();

$costStatement = $conn->prepare(
    'SELECT COALESCE(SUM(cost_value), 0) AS cost_value FROM (
         SELECT cs.unit_cost * o.quantity AS cost_value
         FROM order_line_cost_snapshots cs JOIN orders o ON o.id = cs.order_line_id
         WHERE cs.recorded_at >= CONCAT(?, \' 00:00:00\') AND cs.recorded_at < DATE_ADD(?, INTERVAL 1 DAY)
         UNION ALL
         SELECT a.unit_cost_delta * o.quantity
         FROM order_cost_adjustments a JOIN orders o ON o.id = a.order_line_id
         WHERE a.recorded_at >= CONCAT(?, \' 00:00:00\') AND a.recorded_at < DATE_ADD(?, INTERVAL 1 DAY)
     ) AS cost_entries'
);
$costStatement->bind_param('ssss', $from, $to, $from, $to);
$costStatement->execute();
$costSummary = $costStatement->get_result()->fetch_assoc();
$costStatement->close();

$recordedCostComplete = (int) $collectionSummary['lines_without_cost'] === 0;
$estimatedContribution = (float) $collectionSummary['collected_value']
    - (float) $refundSummary['refund_value']
    - (float) $feeSummary['fee_value']
    - (float) $collectionSummary['cost_of_goods'];

// --- Subsystem 2: Advanced Sales, Profit & Margin Analytics ---
$grossRevenue = (float) $orderSummary['order_value'];
$checkoutCount = (int) $orderSummary['checkout_count'];
$averageOrderValue = $checkoutCount > 0 ? round($grossRevenue / $checkoutCount, 2) : 0.0;

// Query estimated COGS across all orders in this date range
$cogsStmt = $conn->prepare(
    "SELECT COALESCE(SUM(
        COALESCE(cs.unit_cost, p.unit_cost, s.price * 0.6, o.total_price * 0.6) * o.quantity
    ), 0) AS estimated_cogs
     FROM orders o
     LEFT JOIN order_line_cost_snapshots cs ON cs.order_line_id = o.id
     LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
     LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
     LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
     WHERE o.order_date >= ? AND o.order_date < DATE_ADD(?, INTERVAL 1 DAY)"
);
$cogsStmt->bind_param('ss', $from, $to);
$cogsStmt->execute();
$estimatedCogs = (float) $cogsStmt->get_result()->fetch_assoc()['estimated_cogs'];
$cogsStmt->close();

$grossProfit = max(0.0, $grossRevenue - $estimatedCogs);
$grossMarginPct = $grossRevenue > 0 ? round(($grossProfit / $grossRevenue) * 100, 1) : 0.0;

// Month-over-Month (MoM) Growth
$currMonthRevQuery = $conn->query(
    "SELECT COALESCE(SUM(total_price * quantity), 0) AS rev
     FROM orders 
     WHERE order_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01') 
       AND order_date < DATE_ADD(CURDATE(), INTERVAL 1 DAY)"
);
$currentMonthRev = (float) ($currMonthRevQuery ? $currMonthRevQuery->fetch_assoc()['rev'] : 0.0);

$prevMonthRevQuery = $conn->query(
    "SELECT COALESCE(SUM(total_price * quantity), 0) AS rev
     FROM orders 
     WHERE order_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01')
       AND order_date < DATE_FORMAT(CURDATE(), '%Y-%m-01')"
);
$previousMonthRev = (float) ($prevMonthRevQuery ? $prevMonthRevQuery->fetch_assoc()['rev'] : 0.0);

$momGrowthPct = null;
if ($previousMonthRev > 0) {
    $momGrowthPct = round((($currentMonthRev - $previousMonthRev) / $previousMonthRev) * 100, 1);
}

// Category & Product Performance Breakdown
$productPerfStmt = $conn->prepare(
    "SELECT COALESCE(o.product_name_snapshot, p.name, s.name, 'Organic Product') AS item_name,
            COALESCE(p.home_section, 'product') AS section,
            SUM(o.quantity) AS units_sold,
            SUM(o.total_price * o.quantity) AS total_revenue,
            SUM(COALESCE(cs.unit_cost, p.unit_cost, o.total_price * 0.6) * o.quantity) AS item_cogs
     FROM orders o
     LEFT JOIN order_line_cost_snapshots cs ON cs.order_line_id = o.id
     LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
     LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
     LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
     WHERE o.order_date >= ? AND o.order_date < DATE_ADD(?, INTERVAL 1 DAY)
     GROUP BY item_name, section
     ORDER BY total_revenue DESC
     LIMIT 15"
);
$productPerfStmt->bind_param('ss', $from, $to);
$productPerfStmt->execute();
$productPerformance = $productPerfStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$productPerfStmt->close();

$recentLinesResult = $conn->query(
    "SELECT o.id, o.order_id, COALESCE(o.product_name_snapshot, p.name, s.name, 'Product no longer available') AS product_name,
            o.quantity, o.total_price, o.order_date,
            COALESCE(c.amount, 0) AS collection_amount, cs.unit_cost,
            COALESCE(a.unit_cost_delta, 0) AS cost_delta,
            COALESCE(r.refund_amount, 0) AS refund_amount
     FROM orders o
     LEFT JOIN cod_collection_events c ON c.order_line_id = o.id
     LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
     LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
     LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
     LEFT JOIN order_line_cost_snapshots cs ON cs.order_line_id = o.id
     LEFT JOIN (
          SELECT order_line_id, SUM(unit_cost_delta) AS unit_cost_delta
          FROM order_cost_adjustments GROUP BY order_line_id
     ) a ON a.order_line_id = o.id
     LEFT JOIN (
          SELECT order_line_id, SUM(CASE WHEN entry_type='refund' THEN amount ELSE -amount END) AS refund_amount
          FROM order_refund_entries GROUP BY order_line_id
     ) r ON r.order_line_id = o.id
     WHERE o.payment_method='cod' AND o.payment_status='completed'
     ORDER BY o.order_date DESC, o.id DESC LIMIT 100"
);
$recentLines = $recentLinesResult->fetch_all(MYSQLI_ASSOC);

$formatMoney = static fn($amount): string => '₹' . number_format((float) $amount, 2);
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>Accounting Reports | Vaarsa Admin</title>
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
               <a href="view_users.php"><i class="fa-solid fa-users"></i> Users</a>
               <a href="content_manager.php"><i class="fa-solid fa-pen-to-square"></i> Edit Pages</a>

               <div class="admin-nav-dropdown">
                    <button type="button" class="admin-nav-dropdown-trigger" aria-haspopup="true">
                         <i class="fa-solid fa-sliders"></i> Operations <i class="fa-solid fa-chevron-down" style="font-size:10px; margin-left:2px;"></i>
                    </button>
                    <div class="admin-nav-dropdown-menu">
                         <a href="reports.php" class="is-active"><i class="fa-solid fa-chart-line"></i> Sales &amp; Profit</a>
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
               <div><p class="admin-kicker"><i class="fa-solid fa-chart-pie"></i> Financial reporting</p><h1>Accounting reports</h1><p>Manual event ledgers; entries record admin assertions and do not execute payments or refunds.</p></div>
               <div><a href="dashboard.php" class="button"><i class="fa-solid fa-arrow-left"></i> Dashboard</a></div>
          </div>
          <?php if ($message !== ''): ?>
               <p class="<?= $messageIsError ? 'admin-data-warning' : 'admin-report-success' ?>" role="<?= $messageIsError ? 'alert' : 'status' ?>"><?= $escape($message) ?></p>
          <?php endif; ?>

          <section class="admin-insight-panel" aria-labelledby="period-title">
               <h2 id="period-title">Date range</h2>
               <form method="get" class="admin-report-filter">
                    <label>From <input type="date" name="from" value="<?= $escape($from) ?>" required></label>
                    <label>To <input type="date" name="to" value="<?= $escape($to) ?>" required></label>
                    <button class="button" type="submit"><i class="fa-solid fa-filter"></i> Apply range</button>
                    <a href="export_sales_csv.php?from=<?= $escape($from) ?>&amp;to=<?= $escape($to) ?>" class="button" style="background:#0284c7;"><i class="fa-solid fa-file-csv"></i> Export Sales CSV</a>
               </form>
               <p>Maximum range: 366 days. Orders placed counts checkout groups and all their product lines (including customer-hidden history), regardless of payment status; legacy rows without a checkout group count as separate checkouts. Order value uses order date; collections use collection timestamp; refunds, fees, and cost-ledger entries use their recorded event date. Older completed COD orders have no verified collection timestamp and are not included in collection-event totals.</p>
               <div class="admin-insight-grid">
                    <article class="admin-insight-card"><span>Orders placed</span><strong><?= number_format((int) $orderSummary['checkout_count']) ?></strong><small><?= number_format((int) $orderSummary['line_count']) ?> lines · <?= $formatMoney($orderSummary['order_value']) ?> order value by order date</small><a href="?from=<?= $escape($from) ?>&amp;to=<?= $escape($to) ?>&amp;export=orders"><i class="fa-solid fa-file-arrow-down"></i> Download order summary CSV</a></article>
                    <article class="admin-insight-card"><span>Recorded COD collections</span><strong><?= $formatMoney($collectionSummary['collected_value']) ?></strong><small><?= number_format((int) $collectionSummary['event_count']) ?> line events by collection timestamp</small><a href="?from=<?= $escape($from) ?>&amp;to=<?= $escape($to) ?>&amp;export=collections"><i class="fa-solid fa-file-arrow-down"></i> Download collections CSV</a></article>
                    <article class="admin-insight-card"><span>Recorded net refunds</span><strong><?= $formatMoney($refundSummary['refund_value']) ?></strong><small><?= number_format((int) $refundSummary['entry_count']) ?> entries by refund date</small><a href="?from=<?= $escape($from) ?>&amp;to=<?= $escape($to) ?>&amp;export=refunds"><i class="fa-solid fa-file-arrow-down"></i> Download refunds CSV</a></article>
                    <article class="admin-insight-card"><span>Recorded net fees</span><strong><?= $formatMoney($feeSummary['fee_value']) ?></strong><small><?= number_format((int) $feeSummary['entry_count']) ?> entries by fee date</small><a href="?from=<?= $escape($from) ?>&amp;to=<?= $escape($to) ?>&amp;export=fees"><i class="fa-solid fa-file-arrow-down"></i> Download fees CSV</a></article>
                    <article class="admin-insight-card"><span>Cost ledger entries recorded</span><strong><?= $formatMoney($costSummary['cost_value']) ?></strong><small>Signed cost snapshots and adjustments recorded in this date range; not necessarily costs incurred in this period</small><a href="?from=<?= $escape($from) ?>&amp;to=<?= $escape($to) ?>&amp;export=costs"><i class="fa-solid fa-file-arrow-down"></i> Download cost ledger CSV</a></article>
               </div>
               <div class="admin-data-warning">
                    <?php if ($recordedCostComplete): ?>
                         Estimated contribution after recorded refunds, fees, and product costs: <strong><?= $formatMoney($estimatedContribution) ?></strong>.
                    <?php else: ?>
                         Contribution estimate is incomplete: <?= number_format((int) $collectionSummary['lines_without_cost']) ?> collected order lines in this range have no cost snapshot. Record costs before relying on this estimate.
                    <?php endif; ?>
                    This estimate uses collection-date sales, refund-date refunds, fee-date fees, and the latest recorded unit-cost snapshot plus adjustments for collected lines multiplied by line quantity. It excludes tax, overhead, inventory returns/recovery, and any unrecorded events; it is not audited profit.
               </div>
          </section>

          <!-- Advanced Sales, Profit & Margin Analytics Section -->
           <section class="admin-insight-panel" aria-labelledby="profit-analytics-title" style="margin-top:28px;">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:18px;">
                     <div>
                          <p class="admin-kicker"><i class="fa-solid fa-chart-line"></i> Profitability &amp; Margins</p>
                          <h2 id="profit-analytics-title" style="margin:0;">Sales, COGS &amp; Gross Margin Analysis</h2>
                     </div>
                     <span style="font-size:13px; color:#52525b; background:#f4f4f5; padding:6px 14px; border-radius:20px; font-weight:600;">
                          <i class="fa-solid fa-calendar-days"></i> <?= $escape($from) ?> to <?= $escape($to) ?>
                     </span>
                </div>

                <div class="admin-insight-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
                     <article class="admin-insight-card" style="border-left: 4px solid #162a18;">
                          <span>Gross Sales Revenue</span>
                          <strong style="color:#162a18;"><?= $formatMoney($grossRevenue) ?></strong>
                          <small><?= number_format($checkoutCount) ?> distinct checkouts</small>
                     </article>

                     <article class="admin-insight-card" style="border-left: 4px solid #dc2626;">
                          <span>Cost of Goods Sold (COGS)</span>
                          <strong style="color:#991b1b;"><?= $formatMoney($estimatedCogs) ?></strong>
                          <small>Supplier wholesale product costs</small>
                     </article>

                     <article class="admin-insight-card" style="border-left: 4px solid #15803d;">
                          <span>Estimated Gross Profit</span>
                          <strong style="color:#15803d;"><?= $formatMoney($grossProfit) ?></strong>
                          <small>Gross Sales minus Product Costs</small>
                     </article>

                     <article class="admin-insight-card" style="border-left: 4px solid #bc862f;">
                          <span>Gross Profit Margin</span>
                          <strong style="color:#b45309;"><?= $grossMarginPct ?>%</strong>
                          <small><?= $grossMarginPct >= 35 ? 'Healthy organic margin' : 'Monitor wholesale costs' ?></small>
                     </article>

                     <article class="admin-insight-card" style="border-left: 4px solid #0284c7;">
                          <span>Average Order Value (AOV)</span>
                          <strong style="color:#0369a1;"><?= $formatMoney($averageOrderValue) ?></strong>
                          <small>Revenue per customer checkout</small>
                     </article>

                     <article class="admin-insight-card" style="border-left: 4px solid #7c3aed;">
                          <span>Month-over-Month Growth</span>
                          <?php if ($momGrowthPct !== null): ?>
                               <strong style="color:<?= $momGrowthPct >= 0 ? '#15803d' : '#dc2626' ?>;">
                                    <?= $momGrowthPct >= 0 ? '+' : '' ?><?= $momGrowthPct ?>%
                               </strong>
                               <small>₹<?= number_format($currentMonthRev, 2) ?> this month vs ₹<?= number_format($previousMonthRev, 2) ?> last month</small>
                          <?php else: ?>
                               <strong style="color:#6b7280;">N/A</strong>
                               <small>Insufficient historical data for prior month</small>
                          <?php endif; ?>
                     </article>
                </div>

                <!-- Product Performance Breakdown -->
                <div style="margin-top:24px;">
                     <h3 style="font-family:'Playfair Display',Georgia,serif; font-size:18px; margin-bottom:12px; color:#162a18;">
                          <i class="fa-solid fa-ranking-star" style="color:#bc862f;"></i> Product Sales &amp; Margin Breakdown
                     </h3>
                     <?php if (!empty($productPerformance)): ?>
                          <div class="admin-table-wrap">
                               <table class="admin-table">
                                    <thead>
                                         <tr>
                                              <th>Product Name</th>
                                              <th>Section / Category</th>
                                              <th style="text-align:right;">Units Sold</th>
                                              <th style="text-align:right;">Gross Revenue</th>
                                              <th style="text-align:right;">Est. COGS</th>
                                              <th style="text-align:right;">Gross Profit</th>
                                              <th style="text-align:right;">Profit Margin</th>
                                         </tr>
                                    </thead>
                                    <tbody>
                                         <?php foreach ($productPerformance as $pRow): ?>
                                              <?php
                                              $pRev = (float) $pRow['total_revenue'];
                                              $pCogs = (float) $pRow['item_cogs'];
                                              $pProfit = max(0.0, $pRev - $pCogs);
                                              $pMargin = $pRev > 0 ? round(($pProfit / $pRev) * 100, 1) : 0.0;
                                              ?>
                                              <tr>
                                                   <td><strong><?= $escape($pRow['item_name']) ?></strong></td>
                                                   <td>
                                                        <span style="font-size:12px; padding:3px 8px; border-radius:12px; background:#f4f4f5; font-weight:600;">
                                                             <?= $pRow['section'] === 'product_2' ? 'Sweeteners &amp; Ghee' : 'Pantry Essentials' ?>
                                                        </span>
                                                   </td>
                                                   <td style="text-align:right; font-weight:600;"><?= number_format((int) $pRow['units_sold']) ?></td>
                                                   <td style="text-align:right; font-weight:600;"><?= $formatMoney($pRev) ?></td>
                                                   <td style="text-align:right; color:#71717a;"><?= $formatMoney($pCogs) ?></td>
                                                   <td style="text-align:right; color:#15803d; font-weight:700;"><?= $formatMoney($pProfit) ?></td>
                                                   <td style="text-align:right;">
                                                        <span style="font-weight:700; color:<?= $pMargin >= 40 ? '#15803d' : ($pMargin >= 25 ? '#b45309' : '#dc2626') ?>;">
                                                             <?= $pMargin ?>%
                                                        </span>
                                                   </td>
                                              </tr>
                                         <?php endforeach; ?>
                                    </tbody>
                               </table>
                          </div>
                     <?php else: ?>
                          <p style="color:#71717a; font-style:italic;">No sales records found in this selected date range.</p>
                     <?php endif; ?>
                </div>
           </section>

           <section class="admin-insight-panel" aria-labelledby="entry-title">
               <h2 id="entry-title">Record accounting entries</h2>
               <div class="admin-report-forms">
                    <form method="post">
                         <h3>Record manual refund</h3>
                         <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>"><input type="hidden" name="from" value="<?= $escape($from) ?>"><input type="hidden" name="to" value="<?= $escape($to) ?>"><input type="hidden" name="action" value="record_refund">
                         <label>Order line ID <input type="number" name="order_line_id" min="1" required></label>
                         <label>Refund amount (₹) <input type="number" name="amount" min="0.01" step="0.01" required></label>
                         <label>Refund date <input type="date" name="event_date" value="<?= $escape($today) ?>" required></label>
                         <label>Reason <input type="text" name="reason" maxlength="500" required></label>
                         <button class="button" type="submit">Record refund issued</button>
                         <small>Partial and full entries are allowed up to the unrefunded line total. Does not change order/payment status or issue money.</small>
                    </form>
                    <form method="post">
                         <h3>Snapshot unit cost</h3>
                         <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>"><input type="hidden" name="from" value="<?= $escape($from) ?>"><input type="hidden" name="to" value="<?= $escape($to) ?>"><input type="hidden" name="action" value="record_cost">
                         <label>Completed COD order line ID <input type="number" name="order_line_id" min="1" required></label>
                         <label>Unit cost (₹) <input type="number" name="unit_cost" min="0" step="0.01" required></label>
                         <button class="button" type="submit">Save cost snapshot</button>
                         <small>For completed historical lines without a cost snapshot. New orders capture a known admin-maintained product cost automatically; historic costs are never inferred from selling prices.</small>
                    </form>
                    <form method="post">
                         <h3>Adjust unit cost</h3>
                         <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>"><input type="hidden" name="from" value="<?= $escape($from) ?>"><input type="hidden" name="to" value="<?= $escape($to) ?>"><input type="hidden" name="action" value="adjust_cost">
                         <label>Order line ID <input type="number" name="order_line_id" min="1" required></label>
                         <label>Signed unit-cost adjustment (₹) <input type="number" name="unit_cost_delta" step="0.01" required></label>
                         <label>Reason <input type="text" name="reason" maxlength="500" required></label>
                         <button class="button" type="submit">Append adjustment</button>
                    </form>
                    <form method="post">
                         <h3>Record fee</h3>
                         <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>"><input type="hidden" name="from" value="<?= $escape($from) ?>"><input type="hidden" name="to" value="<?= $escape($to) ?>"><input type="hidden" name="action" value="record_fee">
                         <label>Related order line ID (optional; 0 for general fee) <input type="number" name="fee_order_line_id" min="0" value="0"></label>
                         <label>Fee amount (₹) <input type="number" name="amount" min="0.01" step="0.01" required></label>
                         <label>Fee date <input type="date" name="event_date" value="<?= $escape($today) ?>" required></label>
                         <label>Description <input type="text" name="fee_description" maxlength="500" required></label>
                         <button class="button" type="submit">Record fee</button>
                    </form>
                    <form method="post">
                         <h3>Reverse a refund entry</h3>
                         <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>"><input type="hidden" name="from" value="<?= $escape($from) ?>"><input type="hidden" name="to" value="<?= $escape($to) ?>"><input type="hidden" name="action" value="reverse_refund">
                         <label>Original refund entry ID <input type="number" name="entry_id" min="1" required></label>
                         <label>Reversal amount (₹) <input type="number" name="amount" min="0.01" step="0.01" required></label>
                         <label>Reversal date <input type="date" name="event_date" value="<?= $escape($today) ?>" required></label>
                         <label>Reason <input type="text" name="reason" maxlength="500" required></label>
                         <button class="button" type="submit">Record refund reversal</button>
                    </form>
                    <form method="post">
                         <h3>Reverse a fee entry</h3>
                         <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>"><input type="hidden" name="from" value="<?= $escape($from) ?>"><input type="hidden" name="to" value="<?= $escape($to) ?>"><input type="hidden" name="action" value="reverse_fee">
                         <label>Original fee entry ID <input type="number" name="entry_id" min="1" required></label>
                         <label>Reversal amount (₹) <input type="number" name="amount" min="0.01" step="0.01" required></label>
                         <label>Reversal date <input type="date" name="event_date" value="<?= $escape($today) ?>" required></label>
                         <label>Description <input type="text" name="fee_description" maxlength="500" required></label>
                         <button class="button" type="submit">Record fee reversal</button>
                    </form>
               </div>
          </section>

          <section class="admin-insight-panel" aria-labelledby="lines-title">
               <h2 id="lines-title">Recent completed COD lines (latest 100)</h2>
               <p>Use these line IDs in the forms. Cost snapshots and refund/fee ledger entries are append-only; corrections use reversal or adjustment entries.</p>
               <div class="admin-table-wrap">
                    <table class="admin-top-products">
                         <thead><tr><th>Line ID</th><th>Product</th><th>Order date</th><th>Order line total</th><th>Recorded collection</th><th>Net refunds</th><th>Unit cost snapshot + adjustments</th></tr></thead>
                         <tbody>
                         <?php foreach ($recentLines as $line): ?>
                              <?php $effectiveUnitCost = $line['unit_cost'] === null ? null : (float) $line['unit_cost'] + (float) $line['cost_delta']; ?>
                              <tr>
                                   <td><?= (int) $line['id'] ?></td>
                                   <td><?= $escape($line['product_name']) ?></td>
                                   <td><?= $escape($line['order_date']) ?></td>
                                   <td><?= $formatMoney((float) $line['total_price'] * (int) $line['quantity']) ?></td>
                                   <td><?= $formatMoney($line['collection_amount']) ?></td>
                                   <td><?= $formatMoney($line['refund_amount']) ?></td>
                                   <td><?= $effectiveUnitCost === null ? 'Not recorded' : $formatMoney($effectiveUnitCost) ?></td>
                              </tr>
                         <?php endforeach; ?>
                         </tbody>
                    </table>
               </div>
          </section>
     </main>
</body>
</html>
