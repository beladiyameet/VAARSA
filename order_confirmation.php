<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/catalog.php';
app_session_start();

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
    redirect(customerLoginUrl('my_orders.php'));
}

$user_id = $_SESSION['user_id'];
$order_id = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

if ($order_id === false || $order_id < 1) {
    http_response_code(400);
    exit('Invalid order request.');
}

$sql = "SELECT
            COALESCE(NULLIF(orders.order_id, 0), orders.id) AS order_id,
            orders.id AS order_line_id,
            orders.total_price,
            orders.quantity,
            orders.payment_method,
            orders.payment_status,
            orders.order_date,
            users.username,
            users.email,
            COALESCE(cod.address, 'Standard Customer Address') AS address,
            COALESCE(cod.phone, 'Not provided') AS phone,
            COALESCE(orders.product_name_snapshot, shopping.name, products.name, 'Product no longer available') AS product_name,
            COALESCE(orders.product_image_snapshot, shopping.product_img, products.product_img) AS product_img
        FROM orders
        LEFT JOIN shopping ON orders.product_table = 'shopping' AND orders.product_id = shopping.id
        LEFT JOIN product_legacy_map ON product_legacy_map.old_table = orders.product_table AND product_legacy_map.old_id = orders.product_id
        LEFT JOIN products ON products.id = COALESCE(orders.unified_product_id, product_legacy_map.product_id, IF(orders.product_table = 'products', orders.product_id, NULL))
        JOIN users ON orders.user_id = users.id
        LEFT JOIN cod ON orders.user_id = cod.user_id AND (orders.id = cod.order_id OR orders.order_id = cod.order_id)
        WHERE (orders.id = ? OR orders.order_id = ?) AND orders.user_id = ? AND orders.customer_deleted_at IS NULL
        ORDER BY orders.id ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iii", $order_id, $order_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);
    echo "<div style='font-family:sans-serif;text-align:center;padding:40px;color:#354a2b;'><h2>Order Not Found</h2><p>We couldn't retrieve the details for this order.</p><a href='shopping.php' style='color:#bc862f;font-weight:bold;'>Return to Store</a></div>";
    exit();
}

$order_items = [];
$user_info = null;

while ($row = $result->fetch_assoc()) {
    $order_items[] = $row;
    if ($user_info === null) {
        $user_info = $row;
    }
}
$stmt->close();

$grand_total = 0;
foreach ($order_items as $item) {
    $grand_total += (float)$item['total_price'] * (int)$item['quantity'];
}

$orderData = [
    'order_id' => $user_info['order_id'],
    'username' => $user_info['username'],
    'email' => $user_info['email'],
    'address' => $user_info['address'],
    'phone' => $user_info['phone'],
    'payment_method' => $user_info['payment_method'],
    'payment_status' => $user_info['payment_status'],
    'order_date' => $user_info['order_date'],
    'items' => array_map(static function (array $item): array {
        return [
            'product_name' => $item['product_name'],
            'total_price' => (float)$item['total_price'],
            'quantity' => (int)$item['quantity'],
        ];
    }, $order_items),
];

try {
    $orderDataJson = json_encode(
        $orderData,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
    );
} catch (JsonException $error) {
    error_log('Order confirmation data encoding failed.');
    http_response_code(500);
    exit('Order details could not be displayed. Please try again later.');
}

$paymentStatusClass = match($user_info['payment_status']) {
    'completed' => 'order-status-badge--completed',
    'pending'   => 'order-status-badge--pending',
    'cancelled' => 'order-status-badge--cancelled',
    default     => 'order-status-badge--pending',
};
$paymentStatusLabel = ucfirst(htmlspecialchars($user_info['payment_status'], ENT_QUOTES, 'UTF-8'));
$paymentMethodLabel = match($user_info['payment_method']) {
    'upi' => 'Instant UPI QR Payment',
    'cod' => 'Cash on Delivery (COD)',
    default => htmlspecialchars(ucfirst((string)$user_info['payment_method']), ENT_QUOTES, 'UTF-8'),
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmed #<?= htmlspecialchars((string)$user_info['order_id'], ENT_QUOTES, 'UTF-8'); ?> — Vaarsa</title>
    <meta name="description" content="Your Vaarsa order has been confirmed successfully.">
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/comman.css?v=20261021.6">
    <link rel="stylesheet" href="css/app.css?v=20261025.5">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
    <link rel="stylesheet" href="css/order.css?v=20261026.1">
</head>

<body class="order-confirmation-page">
    <?php
    $storeHeaderActive = '';
    require __DIR__ . '/app/views/store_header.php';
    ?>

    <main class="order-container">
        <!-- ── Hero Success Card ────────────────────────────────────── -->
        <section class="order-hero" aria-labelledby="order-hero-title">
            <div class="order-hero__inner">
                <div class="order-hero__content">
                    <span class="order-hero__badge">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Order #<?= htmlspecialchars((string)$user_info['order_id'], ENT_QUOTES, 'UTF-8'); ?> Confirmed
                    </span>
                    <h1 id="order-hero-title">Thank you, <?= htmlspecialchars($user_info['username'], ENT_QUOTES, 'UTF-8'); ?>! 🎉</h1>
                    <p>
                        Your order has been placed successfully via <strong><?= $paymentMethodLabel; ?></strong>.
                        We're carefully preparing your authentic organic items.
                    </p>
                </div>
                <div class="order-hero__actions">
                    <button type="button" class="btn-primary-gradient js-download-pdf-btn" onclick="handlePdfDownload(event);">
                        <i class="fa-solid fa-file-pdf" aria-hidden="true"></i> Download PDF Invoice
                    </button>
                    <button type="button" class="btn-ghost-outline" onclick="window.print();">
                        <i class="fa-solid fa-print" aria-hidden="true"></i> Print
                    </button>
                </div>
            </div>
        </section>

        <!-- ── Interactive Order Progress Tracker ──────────────────── -->
        <section class="order-timeline-card" aria-label="Order Tracking Timeline">
            <ol class="order-timeline">
                <li class="order-timeline__step is-done">
                    <span class="order-timeline__node"><i class="fa-solid fa-check" aria-hidden="true"></i></span>
                    <span class="order-timeline__label">Order Placed</span>
                </li>
                <li class="order-timeline__step is-done">
                    <span class="order-timeline__node"><i class="fa-solid fa-check" aria-hidden="true"></i></span>
                    <span class="order-timeline__label">Confirmed</span>
                </li>
                <li class="order-timeline__step is-active">
                    <span class="order-timeline__node"><i class="fa-solid fa-box-open" aria-hidden="true"></i></span>
                    <span class="order-timeline__label">Packaging</span>
                </li>
                <li class="order-timeline__step">
                    <span class="order-timeline__node"><i class="fa-solid fa-truck-fast" aria-hidden="true"></i></span>
                    <span class="order-timeline__label">Dispatched</span>
                </li>
                <li class="order-timeline__step">
                    <span class="order-timeline__node"><i class="fa-solid fa-house-chimney" aria-hidden="true"></i></span>
                    <span class="order-timeline__label">Delivered</span>
                </li>
            </ol>
        </section>

        <!-- ── Main Two-Column Content Grid ────────────────────────── -->
        <div class="order-dashboard-grid">
            <!-- Left Column: Ordered Items & Bill Summary -->
            <section class="order-main-col">
                <div class="order-card">
                    <div class="order-card__header">
                        <h2 class="order-card__title">
                            <i class="fa-solid fa-basket-shopping" aria-hidden="true"></i>
                            <span>Items in Your Order</span>
                        </h2>
                        <span class="order-card__badge"><?= count($order_items); ?> <?= count($order_items) === 1 ? 'item' : 'items'; ?></span>
                    </div>

                    <div class="order-card__body">
                        <div class="order-product-list">
                            <?php foreach ($order_items as $item):
                                $item_total = (float)$item['total_price'] * (int)$item['quantity'];
                                $imgSrc = catalogDisplayImagePath((string)($item['product_img'] ?? ''));
                            ?>
                                <article class="order-product-item">
                                    <div class="order-product-item__main">
                                        <img src="<?= htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8'); ?>"
                                             alt="<?= htmlspecialchars((string)$item['product_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                             class="order-product-item__thumb"
                                             loading="lazy">
                                        <div class="order-product-item__details">
                                            <h3 class="order-product-item__name"><?= htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                            <div class="order-product-item__meta">
                                                <span class="order-product-item__qty-pill">Qty: <?= (int)$item['quantity']; ?></span>
                                                <span>₹<?= number_format((float)$item['total_price'], 2); ?> each</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="order-product-item__price">
                                        ₹<?= number_format($item_total, 2); ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>

                        <!-- Pricing Breakdown -->
                        <div class="order-pricing-summary">
                            <div class="order-pricing-row">
                                <span>Items Subtotal</span>
                                <strong>₹<?= number_format($grand_total, 2); ?></strong>
                            </div>
                            <div class="order-pricing-row">
                                <span>Standard Express Delivery</span>
                                <span class="badge-free">FREE</span>
                            </div>
                            <div class="order-pricing-row">
                                <span>Payment Processing</span>
                                <strong>Included</strong>
                            </div>
                            <div class="order-pricing-row order-pricing-row--grand">
                                <span>Grand Total</span>
                                <span class="grand-amount">₹<?= number_format($grand_total, 2); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Right Column: Order Details & Delivery Info -->
            <aside class="order-side-col">
                <!-- Order & Payment Info Card -->
                <div class="order-card">
                    <div class="order-card__header">
                        <h2 class="order-card__title">
                            <i class="fa-solid fa-receipt" aria-hidden="true"></i>
                            <span>Order Summary</span>
                        </h2>
                    </div>
                    <div class="order-card__body">
                        <div class="order-info-list">
                            <div class="order-info-row">
                                <span class="order-info-label"><i class="fa-solid fa-hashtag" aria-hidden="true"></i> Order ID</span>
                                <span class="order-info-value">#<?= htmlspecialchars((string)$user_info['order_id'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="order-info-row">
                                <span class="order-info-label"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> Date & Time</span>
                                <span class="order-info-value"><?= htmlspecialchars(date('d M Y, h:i A', strtotime($user_info['order_date'])), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="order-info-row">
                                <span class="order-info-label"><i class="fa-solid fa-credit-card" aria-hidden="true"></i> Payment Method</span>
                                <span class="order-info-value"><?= $paymentMethodLabel; ?></span>
                            </div>
                            <div class="order-info-row">
                                <span class="order-info-label"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Payment Status</span>
                                <span class="order-info-value">
                                    <span class="order-status-badge <?= $paymentStatusClass; ?>">
                                        <?= $paymentStatusLabel; ?>
                                    </span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Customer & Delivery Address Card -->
                <div class="order-card">
                    <div class="order-card__header">
                        <h2 class="order-card__title">
                            <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                            <span>Shipping & Contact</span>
                        </h2>
                    </div>
                    <div class="order-card__body">
                        <div class="order-info-list">
                            <div class="order-info-row">
                                <span class="order-info-label"><i class="fa-solid fa-user" aria-hidden="true"></i> Recipient</span>
                                <span class="order-info-value"><?= htmlspecialchars($user_info['username'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="order-info-row">
                                <span class="order-info-label"><i class="fa-solid fa-phone" aria-hidden="true"></i> Contact</span>
                                <span class="order-info-value"><?= htmlspecialchars($user_info['phone'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="order-info-row">
                                <span class="order-info-label"><i class="fa-solid fa-envelope" aria-hidden="true"></i> Email</span>
                                <span class="order-info-value"><?= htmlspecialchars($user_info['email'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="order-info-row">
                                <span class="order-info-label"><i class="fa-solid fa-map-pin" aria-hidden="true"></i> Address</span>
                                <span class="order-info-value order-info-value--address"><?= nl2br(htmlspecialchars($user_info['address'], ENT_QUOTES, 'UTF-8')); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Authentic Organic Guarantee Box -->
                <div class="order-perks-box">
                    <div class="order-perk-item">
                        <i class="fa-solid fa-seedling" aria-hidden="true"></i>
                        <span>100% Certified Organic & Pure Ingredients</span>
                    </div>
                    <div class="order-perk-item">
                        <i class="fa-solid fa-box-tissue" aria-hidden="true"></i>
                        <span>Secure, Tamper-Evident Food Grade Packing</span>
                    <div class="order-perk-item">
                        <i class="fa-brands fa-whatsapp" style="color:#25d366;" aria-hidden="true"></i>
                        <?php
                        require_once __DIR__ . '/app/site_content.php';
                        $waSupportNum = preg_replace('/\D/', '', (string) getSiteContent($conn, 'home_whatsapp_number', '919876543210'));
                        $waOrderQuery = "Hi Vaarsa Team, I have an inquiry regarding my order #" . (string)$user_info['order_id'] . ".";
                        $waOrderLink = "https://wa.me/" . $waSupportNum . "?text=" . rawurlencode($waOrderQuery);
                        ?>
                        <span>Need fast help? <a href="<?= htmlspecialchars($waOrderLink, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" style="color:var(--order-green-deep); text-decoration:underline; font-weight:700;">Chat on WhatsApp</a></span>
                    </div>
                </div>
            </aside>
        </div>

        <!-- ── Bottom Action Navigation ────────────────────────────── -->
        <div class="order-bottom-actions">
            <a href="shopping.php" class="btn-secondary-forest">
                <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Continue Shopping
            </a>
            <a href="my_orders.php" class="btn-outline-dark">
                <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> View All Orders
            </a>
            <a href="<?= htmlspecialchars($waOrderLink, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp-forest" title="Chat with Vaarsa Support on WhatsApp">
                <i class="fa-brands fa-whatsapp" aria-hidden="true"></i> WhatsApp Support
            </a>
            <button type="button" class="btn-primary-gradient js-download-pdf-btn" onclick="handlePdfDownload(event);">
                <i class="fa-solid fa-file-pdf" aria-hidden="true"></i> Download PDF Invoice
            </button>
        </div>
    </main>

    <!-- Embedded order data for client PDF generation -->
    <script>
        const orderData = <?= $orderDataJson ?>;
    </script>
    <!-- Local jsPDF (avoids any CSP or CDN issues) -->
    <script src="js/jspdf.umd.min.js"></script>
    <script src="js/download_order_pdf.js"></script>
</body>
</html>
<?php
$conn->close();
?>