<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/order_fulfillment.php';
require_once dirname(__DIR__) . '/app/order_payments.php';

$orderIdParam = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
if (!$orderIdParam || $orderIdParam < 1) {
    http_response_code(400);
    exit('Invalid or missing order reference.');
}

// Fetch order group lines
$group = lockOrderFulfillmentGroup($conn, $orderIdParam);
if ($group === null || empty($group)) {
    http_response_code(404);
    exit('Order record not found.');
}

$representative = $group[0];
$groupOrderId = (int) $representative['order_id'] > 0 ? (int) $representative['order_id'] : (int) $representative['id'];
$customerName = (string) ($representative['customer_name'] ?? 'Guest Customer');
$customerId = (int) ($representative['user_id'] ?? 0);
$customerEmail = (string) ($representative['customer_email'] ?? 'Not recorded');
$orderDate = (string) ($representative['order_date'] ?? date('Y-m-d H:i:s'));
$paymentMethod = (string) ($representative['payment_method'] ?? 'cod');
$paymentStatus = (string) ($representative['payment_status'] ?? 'pending');
$deliveryAddress = (string) ($representative['delivery_address'] ?? 'No delivery address recorded');
$deliveryPhone = (string) ($representative['delivery_phone'] ?? 'Not recorded');

// Compute totals
$subtotal = 0.0;
foreach ($group as $line) {
    $subtotal += ((float) $line['total_price']) * ((int) $line['quantity']);
}
$shippingFee = 0.00; // Free organic shipping
$grandTotal = $subtotal + $shippingFee;
$gstIncluded = round($subtotal * 0.05, 2); // 5% GST on organic essentials
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice #INV-<?= $groupOrderId ?> — Vaarsa Organic</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;1,400&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/all.min.css">
    <style>
        :root {
            --font-serif: Georgia, "Times New Roman", serif;
            --color-deep: #162a18;
            --color-primary: #1e3822;
            --color-gold: #bc862f;
            --color-cream: #f7f5ed;
            --color-ink: #293326;
            --color-muted: #66665c;
            --color-line: #e6decb;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-serif);
            color: var(--color-ink);
            background: #f0ebe0;
            padding: 24px 16px;
            font-size: 14px;
            line-height: 1.5;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Screen Toolbar */
        .invoice-toolbar {
            max-width: 820px;
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #ffffff;
            padding: 12px 20px;
            border-radius: 8px;
            border: 1px solid var(--color-line);
            box-shadow: 0 4px 12px rgba(22, 42, 24, 0.06);
        }

        .invoice-toolbar a,
        .invoice-toolbar button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 18px;
            border-radius: 6px;
            font-size: 13.5px;
            font-weight: 700;
            font-family: var(--font-serif);
            text-decoration: none;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .btn-back {
            background: #f7f5ed;
            color: var(--color-primary);
            border: 1px solid var(--color-line);
        }

        .btn-back:hover {
            background: #e6decb;
        }

        .btn-print {
            background: var(--color-primary);
            color: #ffffff;
            border: 1px solid var(--color-deep);
        }

        .btn-print:hover {
            background: var(--color-deep);
        }

        /* Invoice Container */
        .invoice-paper {
            max-width: 820px;
            margin: 0 auto;
            background: #ffffff;
            padding: 44px 48px;
            border-radius: 8px;
            border: 1px solid var(--color-line);
            box-shadow: 0 8px 24px rgba(22, 42, 24, 0.08);
        }

        /* Invoice Header */
        .invoice-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            border-bottom: 2px solid var(--color-line);
            padding-bottom: 24px;
            margin-bottom: 28px;
        }

        .invoice-brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .invoice-brand img {
            width: 58px;
            height: 58px;
            object-fit: contain;
            border-radius: 8px;
            border: 1px solid var(--color-line);
            padding: 3px;
            background: var(--color-cream);
        }

        .invoice-brand h1 {
            font-size: 26px;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: var(--color-deep);
            margin-bottom: 2px;
        }

        .invoice-brand p {
            font-size: 12.5px;
            color: var(--color-gold);
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .invoice-meta {
            text-align: right;
        }

        .invoice-meta h2 {
            font-size: 22px;
            color: var(--color-primary);
            letter-spacing: -0.01em;
            margin-bottom: 6px;
        }

        .invoice-meta p {
            font-size: 13px;
            color: var(--color-muted);
            margin-bottom: 3px;
        }

        /* Customer & Order Grid */
        .invoice-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 32px;
            margin-bottom: 32px;
            background: #fdfbf7;
            padding: 20px 24px;
            border-radius: 8px;
            border: 1px solid var(--color-line);
        }

        .invoice-card h3 {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--color-gold);
            margin-bottom: 8px;
        }

        .invoice-card p {
            font-size: 13.5px;
            color: var(--color-ink);
            margin-bottom: 4px;
        }

        .badge-status {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .badge-paid {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .badge-pending {
            background: #fefce8;
            color: #854d0e;
            border: 1px solid #fde047;
        }

        /* Line Items Table */
        .invoice-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 28px;
        }

        .invoice-table th {
            background: #edf0e4;
            color: #263e27;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            padding: 10px 14px;
            text-align: left;
            border-bottom: 1px solid var(--color-line);
        }

        .invoice-table td {
            padding: 12px 14px;
            border-bottom: 1px solid #f0ebe0;
            font-size: 13.5px;
            vertical-align: middle;
        }

        .invoice-table th:last-child,
        .invoice-table td:last-child {
            text-align: right;
        }

        /* Summary Box */
        .invoice-summary-wrap {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 32px;
        }

        .invoice-summary {
            width: 320px;
        }

        .invoice-summary-row {
            display: flex;
            justify-content: space-between;
            padding: 6px 0;
            font-size: 13.5px;
            color: var(--color-muted);
        }

        .invoice-summary-row strong {
            color: var(--color-ink);
        }

        .invoice-summary-total {
            display: flex;
            justify-content: space-between;
            padding: 12px 0 6px;
            margin-top: 6px;
            border-top: 2px solid var(--color-line);
            font-size: 18px;
            font-weight: 700;
            color: var(--color-deep);
        }

        /* Footer & Guarantee */
        .invoice-footer {
            border-top: 1px solid var(--color-line);
            padding-top: 20px;
            text-align: center;
            font-size: 12px;
            color: var(--color-muted);
            line-height: 1.6;
        }

        .invoice-footer strong {
            color: var(--color-primary);
        }

        /* Print Optimization */
        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
            }

            .invoice-toolbar {
                display: none !important;
            }

            .invoice-paper {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                max-width: 100% !important;
            }

            @page {
                size: A4;
                margin: 15mm;
            }
        }
    </style>
</head>
<body>
    <div class="invoice-toolbar">
        <a href="view_orders.php" class="btn-back"><i class="fa-solid fa-arrow-left"></i> Back to Orders</a>
        <div>
            <span style="font-size:13px; color:var(--color-muted); margin-right:16px;">Tax Invoice for Order #<?= $groupOrderId ?></span>
            <button onclick="window.print()" class="btn-print"><i class="fa-solid fa-print"></i> Print Invoice</button>
        </div>
    </div>

    <div class="invoice-paper">
        <header class="invoice-header">
            <div class="invoice-brand">
                <img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa">
                <div>
                    <h1>VAARSA</h1>
                    <p>Roots of Trust &middot; Pure &amp; Organic</p>
                    <div style="font-size:12px; color:var(--color-muted); margin-top:4px;">
                        Website: vaarsa.store &middot; Email: support@vaarsa.com
                    </div>
                </div>
            </div>
            <div class="invoice-meta">
                <h2>TAX INVOICE</h2>
                <p><strong>Invoice No:</strong> INV-<?= date('Y', strtotime($orderDate)) ?>-<?= str_pad((string) $groupOrderId, 6, '0', STR_PAD_LEFT) ?></p>
                <p><strong>Invoice Date:</strong> <?= date('d M Y') ?></p>
                <p><strong>Order Date:</strong> <?= date('d M Y, h:i A', strtotime($orderDate)) ?></p>
            </div>
        </header>

        <section class="invoice-grid">
            <div class="invoice-card">
                <h3>Billed &amp; Shipped To</h3>
                <p><strong><?= htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8') ?></strong> (Customer #<?= $customerId ?>)</p>
                <p><?= nl2br(htmlspecialchars($deliveryAddress, ENT_QUOTES, 'UTF-8')) ?></p>
                <p><strong>Phone:</strong> <?= htmlspecialchars($deliveryPhone, ENT_QUOTES, 'UTF-8') ?></p>
                <?php if ($customerEmail !== 'Not recorded'): ?>
                    <p><strong>Email:</strong> <?= htmlspecialchars($customerEmail, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>
            <div class="invoice-card">
                <h3>Payment &amp; Fulfillment</h3>
                <p><strong>Order Group ID:</strong> #<?= $groupOrderId ?></p>
                <p>
                    <strong>Payment Method:</strong>
                    <?= match(strtolower((string) $paymentMethod)) {
                        'upi' => 'Instant UPI QR Payment',
                        'cod' => 'Cash on Delivery (COD)',
                        default => htmlspecialchars(ucfirst((string) $paymentMethod), ENT_QUOTES, 'UTF-8'),
                    } ?>
                </p>
                <p>
                    <strong>Payment Status:</strong>
                    <span class="badge-status <?= $paymentStatus === 'completed' ? 'badge-paid' : 'badge-pending' ?>">
                        <?= htmlspecialchars(strtoupper($paymentStatus), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </p>
                <p>
                    <strong>Fulfillment Status:</strong>
                    <?= htmlspecialchars(ucfirst($representative['fulfillment_status'] ?? 'Pending'), ENT_QUOTES, 'UTF-8') ?>
                </p>
            </div>
        </section>

        <table class="invoice-table">
            <thead>
                <tr>
                    <th style="width: 40px;">#</th>
                    <th>Product Item</th>
                    <th style="width: 120px;">Code / SKU</th>
                    <th style="width: 80px; text-align: center;">Qty</th>
                    <th style="width: 100px; text-align: right;">Unit Price</th>
                    <th style="width: 110px;">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($group as $idx => $line): ?>
                    <?php
                    $lineQty = (int) $line['quantity'];
                    $lineUnitPrice = (float) $line['total_price'];
                    $lineSubtotal = $lineUnitPrice * $lineQty;
                    $prodName = $line['product_name_snapshot'] ?: ($line['product_name'] ?? 'Pantry Item');
                    $prodSku = 'VR-' . str_pad((string) ($line['unified_product_id'] ?? $line['product_id']), 4, '0', STR_PAD_LEFT);
                    ?>
                    <tr>
                        <td style="color:var(--color-muted);"><?= $idx + 1 ?></td>
                        <td>
                            <strong><?= htmlspecialchars($prodName, ENT_QUOTES, 'UTF-8') ?></strong>
                            <div style="font-size:11.5px; color:var(--color-muted);">Sourced from certified organic partners</div>
                        </td>
                        <td style="font-size:12px; font-family:monospace;"><?= $prodSku ?></td>
                        <td style="text-align: center; font-weight: 700;"><?= $lineQty ?></td>
                        <td style="text-align: right;">&#8377;<?= number_format($lineUnitPrice, 2) ?></td>
                        <td>&#8377;<?= number_format($lineSubtotal, 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="invoice-summary-wrap">
            <div class="invoice-summary">
                <div class="invoice-summary-row">
                    <span>Items Subtotal:</span>
                    <strong>&#8377;<?= number_format($subtotal, 2) ?></strong>
                </div>
                <div class="invoice-summary-row">
                    <span>Shipping &amp; Packaging:</span>
                    <strong style="color:#166534;">FREE</strong>
                </div>
                <div class="invoice-summary-row">
                    <span>GST (5% Included):</span>
                    <span>&#8377;<?= number_format($gstIncluded, 2) ?></span>
                </div>
                <div class="invoice-summary-total">
                    <span>Grand Total:</span>
                    <span>&#8377;<?= number_format($grandTotal, 2) ?></span>
                </div>
            </div>
        </div>

        <footer class="invoice-footer">
            <p><strong>Thank you for choosing Vaarsa!</strong> &middot; Nourishing homes with organic purity.</p>
            <p>For any inquiries regarding this order, please contact our support team at <strong>support@vaarsa.com</strong></p>
            <p style="margin-top:6px; font-size:11px;">This is a computer-generated tax invoice and requires no physical signature.</p>
        </footer>
    </div>
</body>
</html>
