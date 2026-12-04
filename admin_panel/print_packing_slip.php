<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/order_fulfillment.php';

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
$orderDate = (string) ($representative['order_date'] ?? date('Y-m-d H:i:s'));
$paymentMethod = (string) ($representative['payment_method'] ?? 'cod');
$deliveryAddress = (string) ($representative['delivery_address'] ?? 'No delivery address recorded');
$deliveryPhone = (string) ($representative['delivery_phone'] ?? 'Not recorded');
$fulfillmentStatus = (string) ($representative['fulfillment_status'] ?? 'pending');

$totalUnits = 0;
foreach ($group as $line) {
    $totalUnits += (int) $line['quantity'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Packing Slip #PACK-<?= $groupOrderId ?> — Vaarsa Fulfillment</title>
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
            --color-line: #d6cebe;
            --color-ink: #22221b;
            --color-muted: #5e5e54;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-serif);
            color: var(--color-ink);
            background: #ede8dc;
            padding: 24px 16px;
            font-size: 14px;
            line-height: 1.5;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .slip-toolbar {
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

        .slip-toolbar a,
        .slip-toolbar button {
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
        }

        .btn-back {
            background: #f7f5ed;
            color: var(--color-primary);
            border: 1px solid var(--color-line);
        }

        .btn-print {
            background: var(--color-primary);
            color: #ffffff;
            border: 1px solid var(--color-deep);
        }

        .slip-paper {
            max-width: 820px;
            margin: 0 auto;
            background: #ffffff;
            padding: 44px 48px;
            border-radius: 8px;
            border: 1px solid var(--color-line);
            box-shadow: 0 8px 24px rgba(22, 42, 24, 0.08);
        }

        .slip-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            border-bottom: 2px solid #22221b;
            padding-bottom: 20px;
            margin-bottom: 24px;
        }

        .slip-brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .slip-brand img {
            width: 52px;
            height: 52px;
            object-fit: contain;
            border-radius: 6px;
            border: 1px solid var(--color-line);
            padding: 2px;
            background: #f7f5ed;
        }

        .slip-brand h1 {
            font-size: 24px;
            font-weight: 700;
            letter-spacing: 0.03em;
            color: var(--color-deep);
        }

        .slip-brand p {
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--color-gold);
        }

        .slip-meta {
            text-align: right;
        }

        .slip-meta h2 {
            font-size: 20px;
            letter-spacing: 0.04em;
            color: var(--color-deep);
            margin-bottom: 4px;
        }

        .slip-meta p {
            font-size: 13px;
            color: var(--color-muted);
        }

        .slip-grid {
            display: grid;
            grid-template-columns: 3fr 2fr;
            gap: 24px;
            margin-bottom: 28px;
            border: 1px solid var(--color-line);
            background: #faf8f5;
            padding: 18px 22px;
            border-radius: 6px;
        }

        .slip-card h3 {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--color-primary);
            margin-bottom: 6px;
        }

        .slip-card p {
            font-size: 13.5px;
            margin-bottom: 3px;
        }

        .slip-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 28px;
        }

        .slip-table th {
            background: #edf0e4;
            color: #1e3822;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            padding: 10px 12px;
            text-align: left;
            border-top: 1px solid #1e3822;
            border-bottom: 1px solid #1e3822;
        }

        .slip-table td {
            padding: 12px;
            border-bottom: 1px solid #e6decb;
            font-size: 13px;
            vertical-align: middle;
        }

        .checkbox-box {
            display: inline-block;
            width: 18px;
            height: 18px;
            border: 2px solid #55554b;
            border-radius: 3px;
            vertical-align: middle;
        }

        .slip-handling {
            border: 1px dashed var(--color-line);
            background: #fdfbf7;
            padding: 14px 18px;
            border-radius: 6px;
            margin-bottom: 28px;
            font-size: 12.5px;
            color: var(--color-muted);
        }

        .slip-signoff {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 24px;
            border-top: 1px solid #22221b;
            padding-top: 24px;
            margin-top: 36px;
        }

        .signoff-box p {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--color-muted);
            margin-bottom: 32px;
        }

        .signoff-line {
            border-bottom: 1px solid #55554b;
            height: 1px;
        }

        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
            }

            .slip-toolbar {
                display: none !important;
            }

            .slip-paper {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                max-width: 100% !important;
            }

            @page {
                size: A4;
                margin: 12mm;
            }
        }
    </style>
</head>
<body>
    <div class="slip-toolbar">
        <a href="view_orders.php" class="btn-back"><i class="fa-solid fa-arrow-left"></i> Back to Orders</a>
        <div>
            <span style="font-size:13px; color:var(--color-muted); margin-right:16px;">Packing Slip for Order #<?= $groupOrderId ?></span>
            <button onclick="window.print()" class="btn-print"><i class="fa-solid fa-print"></i> Print Packing Slip</button>
        </div>
    </div>

    <div class="slip-paper">
        <header class="slip-header">
            <div class="slip-brand">
                <img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa">
                <div>
                    <h1>VAARSA FULFILLMENT</h1>
                    <p>Warehouse Dispatch &amp; Packing Checklist</p>
                </div>
            </div>
            <div class="slip-meta">
                <h2>PACKING SLIP</h2>
                <p><strong>Slip No:</strong> PACK-<?= str_pad((string) $groupOrderId, 6, '0', STR_PAD_LEFT) ?></p>
                <p><strong>Order No:</strong> #<?= $groupOrderId ?></p>
                <p><strong>Date:</strong> <?= date('d M Y, h:i A', strtotime($orderDate)) ?></p>
            </div>
        </header>

        <section class="slip-grid">
            <div class="slip-card">
                <h3>Ship-To Destination</h3>
                <p><strong><?= htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8') ?></strong> (Customer #<?= $customerId ?>)</p>
                <p><?= nl2br(htmlspecialchars($deliveryAddress, ENT_QUOTES, 'UTF-8')) ?></p>
                <p><strong>Contact Phone:</strong> <?= htmlspecialchars($deliveryPhone, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="slip-card">
                <h3>Order Fulfillment Spec</h3>
                <p><strong>Total Package Units:</strong> <?= $totalUnits ?> items</p>
                <p><strong>Payment Mode:</strong> <?= match(strtolower((string) $paymentMethod)) {
                    'upi' => 'Prepaid / Instant UPI QR (Do Not Collect Cash)',
                    'cod' => 'Cash on Delivery (Collect on Delivery)',
                    default => htmlspecialchars(ucfirst((string) $paymentMethod), ENT_QUOTES, 'UTF-8'),
                } ?></p>
                <p><strong>Current Status:</strong> <?= htmlspecialchars(ucfirst($fulfillmentStatus), ENT_QUOTES, 'UTF-8') ?></p>
                <p><strong>Packaging Standard:</strong> Eco-friendly recycled kraft carton with organic protective padding.</p>
            </div>
        </section>

        <table class="slip-table">
            <thead>
                <tr>
                    <th style="width: 45px; text-align: center;">Pick</th>
                    <th style="width: 50px;">Img</th>
                    <th>Item Description</th>
                    <th style="width: 130px;">Item SKU</th>
                    <th style="width: 90px; text-align: center;">Qty Ordered</th>
                    <th style="width: 65px; text-align: center;">Packed</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($group as $line): ?>
                    <?php
                    $lineQty = (int) $line['quantity'];
                    $prodName = $line['product_name_snapshot'] ?: ($line['product_name'] ?? 'Pantry Item');
                    $prodImg = $line['product_image_snapshot'] ?: ($line['product_image'] ?? '');
                    $prodSku = 'VR-' . str_pad((string) ($line['unified_product_id'] ?? $line['product_id']), 4, '0', STR_PAD_LEFT);
                    ?>
                    <tr>
                        <td style="text-align: center;">
                            <span class="checkbox-box"></span>
                        </td>
                        <td>
                            <?php if (!empty($prodImg)): ?>
                                <img src="../<?= htmlspecialchars($prodImg, ENT_QUOTES, 'UTF-8') ?>" alt="" style="width:36px; height:36px; object-fit:contain; border-radius:4px; border:1px solid #d6cebe; background:#faf8f5;">
                            <?php else: ?>
                                <span style="font-size:10px; color:var(--color-muted);">N/A</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?= htmlspecialchars($prodName, ENT_QUOTES, 'UTF-8') ?></strong>
                            <div style="font-size:11.5px; color:var(--color-muted);">Inspect tamper-evident seal and batch label prior to packing.</div>
                        </td>
                        <td style="font-family:monospace; font-size:12px;"><?= $prodSku ?></td>
                        <td style="text-align: center; font-size: 15px; font-weight: 700;">
                            <?= $lineQty ?>
                        </td>
                        <td style="text-align: center;">
                            <span class="checkbox-box"></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="slip-handling">
            <strong><i class="fa-solid fa-triangle-exclamation"></i> Warehouse Packaging Notes:</strong>
            Organic honey, ghee jars, and glass cold-pressed oils require honeycomb cushioning wraps. Ensure package is sealed with water-activated Vaarsa branded paper tape. Affix COD invoice pouch to the top face of carton.
        </div>

        <footer class="slip-signoff">
            <div class="signoff-box">
                <p>Picked By</p>
                <div class="signoff-line"></div>
            </div>
            <div class="signoff-box">
                <p>Packed &amp; Verified By</p>
                <div class="signoff-line"></div>
            </div>
            <div class="signoff-box">
                <p>Courier Handover Date</p>
                <div class="signoff-line"></div>
            </div>
        </footer>
    </div>
</body>
</html>
