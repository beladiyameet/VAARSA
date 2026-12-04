<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';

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
if (!$startDate || !$endDate || $from > $to || $startDate->diff($endDate)->days > 366) {
    http_response_code(400);
    exit('Choose a valid date range no longer than 366 calendar days.');
}

$statusFilter = isset($_GET['payment_status']) && in_array($_GET['payment_status'], ['completed', 'pending'], true)
    ? $_GET['payment_status']
    : 'all';

$sql = "SELECT
            o.id AS order_line_id,
            COALESCE(o.order_id, o.id) AS order_group_id,
            o.order_date,
            o.user_id,
            u.username AS customer_username,
            u.email AS customer_email,
            o.unified_product_id,
            COALESCE(o.product_name_snapshot, p.name, 'Product no longer available') AS product_name,
            o.quantity,
            o.total_price AS unit_price,
            (o.total_price * o.quantity) AS line_total,
            o.payment_method,
            o.payment_status,
            COALESCE(o.fulfillment_status, 'not_recorded') AS fulfillment_status,
            c.address AS delivery_address,
            c.phone AS contact_phone
        FROM orders o
        LEFT JOIN users u ON u.id = o.user_id
        LEFT JOIN products p ON p.id = o.unified_product_id
        LEFT JOIN cod c ON c.order_id = o.id
        WHERE DATE(o.order_date) >= ? AND DATE(o.order_date) <= ?";

$params = [$from, $to];
$types = 'ss';

if ($statusFilter !== 'all') {
    $sql .= " AND o.payment_status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

$sql .= " ORDER BY o.order_date DESC, o.id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$filename = 'vaarsa_sales_report_' . $from . '_to_' . $to . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');
if ($output === false) {
    exit('Could not open output stream.');
}

// UTF-8 BOM for Microsoft Excel compatibility
fwrite($output, "\xEF\xBB\xBF");

// Header row
fputcsv($output, [
    'Order Line ID',
    'Order Group ID',
    'Order Date',
    'Customer ID',
    'Customer Username',
    'Customer Email',
    'Product ID',
    'Product Name',
    'Quantity',
    'Unit Price (INR)',
    'Line Total (INR)',
    'Payment Method',
    'Payment Status',
    'Fulfillment Status',
    'Delivery Address',
    'Contact Phone',
]);

while ($row = $result->fetch_assoc()) {
    fputcsv($output, [
        (int) $row['order_line_id'],
        (int) $row['order_group_id'],
        (string) $row['order_date'],
        (int) $row['user_id'],
        (string) ($row['customer_username'] ?? 'Guest/Unknown'),
        (string) ($row['customer_email'] ?? '—'),
        $row['unified_product_id'] !== null ? (int) $row['unified_product_id'] : '—',
        (string) $row['product_name'],
        (int) $row['quantity'],
        number_format((float) $row['unit_price'], 2, '.', ''),
        number_format((float) $row['line_total'], 2, '.', ''),
        strtoupper((string) $row['payment_method']),
        ucfirst((string) $row['payment_status']),
        ucfirst((string) $row['fulfillment_status']),
        (string) ($row['delivery_address'] ?? '—'),
        (string) ($row['contact_phone'] ?? '—'),
    ]);
}

fclose($output);
$stmt->close();
exit();
