<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/catalog.php';
require_once __DIR__ . '/app/order_fulfillment.php';
require_once __DIR__ . '/app/returns.php';
require_once __DIR__ . '/app/reviews.php';
app_session_start();

if (!isset($_SESSION['user_id'])) {
    $_SESSION['msg'] = 'You must log in to view your orders.';
    redirect(customerLoginUrl('my_orders.php'));
}

$userId = (int) $_SESSION['user_id'];
$csrfToken = sessionCsrfToken();
$reviewSuccess = is_string($_SESSION['review_success'] ?? null) ? $_SESSION['review_success'] : '';
$reviewError = is_string($_SESSION['review_error'] ?? null) ? $_SESSION['review_error'] : '';
unset($_SESSION['review_success'], $_SESSION['review_error']);
$fulfillmentColumn = orderFulfillmentSchemaAvailable($conn)
    ? 'o.fulfillment_status'
    : 'NULL AS fulfillment_status';
$statement = $conn->prepare(
    "SELECT o.id, o.order_id, o.quantity, o.total_price, o.payment_method, o.payment_status,
            $fulfillmentColumn, o.order_date, o.product_id, o.product_table, o.unified_product_id,
            COALESCE(o.product_name_snapshot, s.name, p.name, 'Product no longer available') AS product_name,
            COALESCE(o.product_image_snapshot, s.product_img, p.product_img) AS product_image
     FROM orders o
     LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
     LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
     LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
     WHERE o.user_id = ? AND o.customer_deleted_at IS NULL
     ORDER BY o.order_date DESC, o.id DESC"
);
$statement->bind_param('i', $userId);
$statement->execute();
$orders = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$statement->close();

$orderGroups = [];
foreach ($orders as $order) {
    $groupId = (int) $order['order_id'];
    $groupKey = $groupId > 0 ? 'order:' . $groupId : 'line:' . (int) $order['id'];
    if (!isset($orderGroups[$groupKey])) {
        $orderGroups[$groupKey] = [
            'order_id' => $groupId,
            'lines' => [],
        ];
    }
    $orderGroups[$groupKey]['lines'][] = $order;
}

foreach ($orderGroups as &$orderGroup) {
    $groupStatus = orderFulfillmentGroupStatus($orderGroup['lines']);
    $orderGroup['fulfillment_status'] = $groupStatus['status'];
    $orderGroup['fulfillment_consistent'] = $groupStatus['consistent'];
}
unset($orderGroup);

function orderEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My orders | Vaarsa</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/comman.css?v=20261021.6">
    <link rel="stylesheet" href="css/app.css?v=20261016.4">
    <link rel="stylesheet" href="css/my_orders.css?v=20261126.1">
    <link rel="stylesheet" href="css/dashboard.css?v=20261026.1">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
</head>
<body>
    <?php
    $storeHeaderActive = 'orders';
    require __DIR__ . '/app/views/store_header.php';
    ?>
    <main class="orders-page">
        <div class="orders-page__intro">
            <div class="orders-page__intro-content">
                <a href="customer_dashboard.php" style="color:var(--orders-gold, #bc862f); text-decoration:none; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px; margin-bottom:8px;">
                    <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
                </a>
                <span class="orders-eyebrow"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Order History</span>
                <h1>My Orders</h1>
                <p>Track fulfillment status, view detailed purchase records, and download official tax receipts for your authentic organic purchases.</p>
            </div>
            <?php if ($orders): ?>
                <div class="orders-page__intro-stats">
                    <div class="orders-stat-card">
                        <strong><?php echo count($orderGroups); ?></strong>
                        <span><?php echo count($orderGroups) === 1 ? 'Order' : 'Orders'; ?></span>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
        $orderMessages = [
            'deleted' => 'The order line was removed from your account history. The order and payment records were not deleted.',
            'delete_failed' => 'The order could not be deleted. Please try again.',
            'not_found' => 'That order was not found in your account.',
            'cancelled' => 'The order was cancelled.',
            'cancel_not_allowed' => 'Only an order that is still pending can be cancelled.',
            'cancel_payment_completed' => 'This order has a completed payment and cannot be cancelled automatically. Contact support to discuss refund options.',
            'cancel_failed' => 'The order could not be cancelled. Please try again.',
        ];
        $orderMessage = isset($_GET['msg']) && is_string($_GET['msg']) ? ($orderMessages[$_GET['msg']] ?? '') : '';
        $returnSuccess = is_string($_SESSION['return_success'] ?? null) ? $_SESSION['return_success'] : '';
        $returnError = is_string($_SESSION['return_error'] ?? null) ? $_SESSION['return_error'] : '';
        if ($returnSuccess === '' && isset($_SESSION['msg']) && is_string($_SESSION['msg'])) {
            if (str_contains($_SESSION['msg'], 'error') || str_contains($_SESSION['msg'], 'failed')) {
                $returnError = $_SESSION['msg'];
            } else {
                $returnSuccess = $_SESSION['msg'];
            }
        }
        unset($_SESSION['return_success'], $_SESSION['return_error'], $_SESSION['msg']);
        ?>
        <?php if ($returnSuccess !== ''): ?>
            <div class="dash-alert dash-alert--success" role="alert" style="margin: 0 0 20px;">
                <i class="fa-solid fa-circle-check"></i> <?php echo orderEscape($returnSuccess); ?>
            </div>
        <?php endif; ?>
        <?php if ($returnError !== ''): ?>
            <div class="dash-alert dash-alert--error" role="alert" style="margin: 0 0 20px;">
                <i class="fa-solid fa-circle-exclamation"></i> <?php echo orderEscape($returnError); ?>
            </div>
        <?php endif; ?>
        <?php if ($reviewSuccess !== ''): ?>
            <div class="dash-alert dash-alert--success" role="alert" style="margin: 0 0 20px;">
                <i class="fa-solid fa-circle-check"></i> <?php echo orderEscape($reviewSuccess); ?>
            </div>
        <?php endif; ?>
        <?php if ($reviewError !== ''): ?>
            <div class="dash-alert dash-alert--error" role="alert" style="margin: 0 0 20px;">
                <i class="fa-solid fa-circle-exclamation"></i> <?php echo orderEscape($reviewError); ?>
            </div>
        <?php endif; ?>
        <?php if ($orderMessage !== ''): ?>
            <p class="orders-notice" role="status"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?php echo orderEscape($orderMessage); ?></p>
        <?php endif; ?>
        <?php if (!$orders): ?>
            <div class="orders-empty">
                <div class="orders-empty__icon"><i class="fa-solid fa-basket-shopping" aria-hidden="true"></i></div>
                <h2>No Orders Found</h2>
                <p>You haven't placed any orders yet. Browse our selection of 100% certified organic heritage products.</p>
                <a class="btn" href="shopping.php"><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Explore Shop</a>
            </div>
        <?php else: ?>
            <div class="orders-list">
                <?php foreach ($orderGroups as $groupKey => $orderGroup): ?>
                    <?php
                    $groupLines = $orderGroup['lines'];
                    $groupTotal = array_sum(array_map(
                        static fn(array $line): float => (float) $line['total_price'] * (int) $line['quantity'],
                        $groupLines
                    ));
                    $groupCanBeCancelled = $orderGroup['fulfillment_consistent']
                        && $orderGroup['fulfillment_status'] === 'pending'
                        && count(array_filter(
                            $groupLines,
                            static fn(array $line): bool => $line['payment_status'] === 'completed'
                        )) === 0;

                    $fStatus = $orderGroup['fulfillment_status'];
                    $fLabel = $orderGroup['fulfillment_consistent']
                        ? orderFulfillmentStatusLabel($fStatus)
                        : 'Needs admin review';
                    $fClass = match($fStatus) {
                        'completed', 'delivered' => 'fulfillment-badge--delivered',
                        'shipped' => 'fulfillment-badge--shipped',
                        'processing' => 'fulfillment-badge--processing',
                        'cancelled' => 'fulfillment-badge--cancelled',
                        default => 'fulfillment-badge--pending',
                    };
                    $orderDateStr = !empty($groupLines[0]['order_date']) ? date('M j, Y', strtotime($groupLines[0]['order_date'])) : '';
                    ?>
                    <article class="order-card" data-order-id="<?php echo (int) $groupLines[0]['id']; ?>">
                        <!-- Card Header -->
                        <div class="order-card__header">
                            <div class="order-card__header-left">
                                <h2 class="order-card__num"><?php echo $orderGroup['order_id'] > 0
                                    ? 'Order #' . (int) $orderGroup['order_id']
                                    : 'Order Line #' . (int) $groupLines[0]['id']; ?></h2>
                                <span class="fulfillment-badge <?php echo $fClass; ?>">
                                    <?php echo orderEscape($fLabel); ?>
                                </span>
                                <?php if ($orderDateStr !== ''): ?>
                                    <span class="order-card__date">
                                        <i class="fa-regular fa-calendar" aria-hidden="true"></i> <?php echo orderEscape($orderDateStr); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="order-card__header-right">
                                <div class="order-card__total">₹<?php echo number_format($groupTotal, 2); ?></div>
                            </div>
                        </div>

                        <?php if ($orderGroup['fulfillment_consistent']
                            && $orderGroup['fulfillment_status'] === 'cancelled'
                            && count(array_filter(
                                $groupLines,
                                static fn(array $line): bool => $line['payment_status'] === 'completed'
                            )) > 0): ?>
                            <p class="orders-notice" role="status" style="margin:16px 24px 0;">This order was cancelled after payment completion. Contact support about refund status.</p>
                        <?php endif; ?>

                        <!-- Visual Fulfillment Timeline -->
                        <?php if ($orderGroup['fulfillment_consistent']): ?>
                            <?php if ($fStatus === 'cancelled'): ?>
                                <div style="margin:14px 24px 0; padding:10px 14px; background:#ffebee; border:1px solid #ffcdd2; border-radius:8px; font-size:13px; color:#c62828; font-weight:600;">
                                    <i class="fa-solid fa-ban"></i> This order was cancelled.
                                </div>
                            <?php else: ?>
                                <?php
                                $steps = ['pending' => 'Order Placed', 'processing' => 'Processing', 'shipped' => 'Shipped', 'completed' => 'Delivered'];
                                $stepOrder = ['pending', 'processing', 'shipped', 'completed'];
                                $currentIdx = array_search($fStatus, $stepOrder, true);
                                if ($currentIdx === false) { $currentIdx = 0; }
                                ?>
                                <div class="order-timeline dash-timeline-compact" style="margin:14px 24px 0 !important;">
                                    <div class="order-timeline-steps">
                                        <?php foreach ($stepOrder as $idx => $stepKey): ?>
                                            <?php
                                            $isDone = ($idx <= $currentIdx);
                                            $isCurrent = ($idx === $currentIdx);
                                            ?>
                                            <div class="order-timeline-step <?php echo $isDone ? 'is-complete' : ''; ?> <?php echo $isCurrent ? 'is-active' : ''; ?>">
                                                <div class="step-marker"><i class="fa-solid fa-<?php echo $isDone ? 'check' : 'circle'; ?>"></i></div>
                                                <span class="step-label"><?php echo $steps[$stepKey]; ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <!-- Products List -->
                        <div class="order-card__body">
                            <?php foreach ($groupLines as $order): ?>
                                <div class="order-card__item">
                                    <div class="order-card__item-main">
                                        <?php if (!empty($order['product_image'])): ?>
                                            <img src="<?php echo orderEscape(catalogDisplayImagePath((string) $order['product_image'])); ?>" class="order-card__item-img" alt="<?php echo orderEscape($order['product_name']); ?>">
                                        <?php else: ?>
                                            <div class="order-card__item-img" style="display:flex;align-items:center;justify-content:center;color:#999;"><i class="fa-solid fa-image"></i></div>
                                        <?php endif; ?>
                                        <div class="order-card__item-details">
                                            <h3 class="order-card__item-title"><?php echo orderEscape($order['product_name']); ?></h3>
                                            <div class="order-card__item-meta">
                                                <span class="order-item-pill">Qty: <?php echo (int) $order['quantity']; ?></span>
                                                <span>₹<?php echo number_format((float) $order['total_price'], 2); ?> each</span>
                                                <span>·</span>
                                                <span><?php echo $order['payment_method'] === 'upi' ? 'Instant UPI QR' : 'Cash on Delivery (COD)'; ?> (<?php echo orderEscape(ucfirst(str_replace('_', ' ', $order['payment_status']))); ?>)</span>
                                            </div>
                                            <?php
                                            $canonicalPid = (int) ($order['unified_product_id'] ?? ($order['product_id'] ?? 0));
                                            if (reviewSchemaAvailable($conn) && $canonicalPid > 0):
                                            ?>
                                                <div class="order-card__item-review-wrap" style="margin-top:8px;">
                                                    <?php if (canUserReviewProduct($conn, $userId, $canonicalPid)): ?>
                                                        <button type="button" class="btn-rate-item js-review-trigger-btn"
                                                            onclick="openReviewModal(<?= (int) $canonicalPid; ?>, '<?= addslashes(orderEscape($order['product_name'])); ?>')"
                                                            data-product-id="<?= (int) $canonicalPid; ?>"
                                                            data-product-name="<?= orderEscape($order['product_name']); ?>"
                                                            title="Rate and write a verified review for this harvest">
                                                            <i class="fa-solid fa-star" style="color:#f59e0b;"></i> Rate & Review Harvest
                                                        </button>
                                                    <?php else: ?>
                                                        <?php
                                                        $stmtRev = $conn->prepare("SELECT rating FROM product_reviews WHERE user_id = ? AND product_id = ? LIMIT 1");
                                                        if ($stmtRev) {
                                                            $stmtRev->bind_param("ii", $userId, $canonicalPid);
                                                            $stmtRev->execute();
                                                            $revRes = $stmtRev->get_result()->fetch_assoc();
                                                            $stmtRev->close();
                                                            if ($revRes) {
                                                                $starVal = (int) $revRes['rating'];
                                                                echo '<span class="item-reviewed-pill" title="You rated this harvest ' . $starVal . '/5 stars"><i class="fa-solid fa-circle-check" style="color:#16a34a;"></i> Reviewed (' . $starVal . ' ★)</span>';
                                                            }
                                                        }
                                                        ?>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="order-card__item-price-col">
                                        <div class="order-card__item-line-total">₹<?php echo number_format((float) $order['total_price'] * (int) $order['quantity'], 2); ?></div>
                                        <form class="order-card__delete-form" action="delete_my_order.php" method="POST" onsubmit="return confirm('Hide this order line from your account history? The order record will remain.');">
                                            <input type="hidden" name="csrf_token" value="<?php echo orderEscape($csrfToken); ?>">
                                            <input type="hidden" name="order_id" value="<?php echo (int) $order['id']; ?>">
                                            <button class="btn-hide-line" type="submit" title="Hide this line from account history">
                                                <i class="fa-regular fa-eye-slash" aria-hidden="true"></i> Hide
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Card Footer -->
                        <div class="order-card__footer">
                            <div class="order-card__footer-left">
                                <span><i class="fa-solid fa-truck" aria-hidden="true"></i> Express Courier Delivery</span>
                            </div>
                            <div class="order-card__footer-actions">
                                <form action="reorder.php" method="POST" style="display:inline; margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?php echo orderEscape($csrfToken); ?>">
                                    <input type="hidden" name="order_group_id" value="<?php echo (int) $orderGroup['order_id']; ?>">
                                    <input type="hidden" name="order_line_id" value="<?php echo (int) $groupLines[0]['id']; ?>">
                                    <button type="submit" class="btn-reorder" title="Reorder products from this purchase">
                                        <i class="fa-solid fa-rotate-right" aria-hidden="true"></i> Reorder
                                    </button>
                                </form>
                                <?php if ($orderGroup['order_id'] > 0): ?>
                                    <a href="receipt.php?order_id=<?php echo (int) $orderGroup['order_id']; ?>" class="btn-view-receipt">
                                        <i class="fa-solid fa-file-invoice" aria-hidden="true"></i> View Receipt
                                    </a>
                                <?php endif; ?>
                                <?php
                                $orderIdentifier = (int) $orderGroup['order_id'] > 0 ? (int) $orderGroup['order_id'] : (int) $groupLines[0]['id'];
                                $retCheck = canOrderBeReturned($conn, $userId, $orderIdentifier);
                                ?>
                                <?php if ($retCheck['has_existing']): ?>
                                    <?php $retInfo = $retCheck['existing']; ?>
                                    <a href="returns.php#ret-<?= (int) $retInfo['id'] ?>" class="btn-return-badge" style="display:inline-flex; align-items:center; gap:5px; padding:6px 12px; border-radius:6px; font-size:12px; font-weight:700; background:#fef3c7; color:#92400e; border:1px solid #fde68a; text-decoration:none;" title="Track return or replacement status">
                                        <i class="fa-solid fa-rotate-left"></i> Return <?= htmlspecialchars(ucfirst((string) $retInfo['status']), ENT_QUOTES, 'UTF-8') ?>
                                    </a>
                                <?php elseif ($retCheck['eligible']): ?>
                                    <button type="button" class="btn-return-trigger" onclick="openReturnModal(<?= $orderIdentifier ?>)" style="display:inline-flex; align-items:center; gap:6px; padding:6px 14px; border-radius:6px; font-size:12.5px; font-weight:600; background:#f4f7f2; border:1px solid #c9d8c5; color:#2d4a2b; cursor:pointer;">
                                        <i class="fa-solid fa-rotate-left"></i> Return / Replace
                                    </button>
                                <?php endif; ?>
                                <?php if ($groupCanBeCancelled): ?>
                                    <form class="order-card__cancel-form" action="cancel_my_order.php" method="POST" onsubmit="return confirm('Cancel this entire order? This cannot be undone.');">
                                        <input type="hidden" name="csrf_token" value="<?php echo orderEscape($csrfToken); ?>">
                                        <input type="hidden" name="order_line_id" value="<?php echo (int) $groupLines[0]['id']; ?>">
                                        <button class="order-card__cancel-btn" type="submit">
                                            <i class="fa-solid fa-ban" aria-hidden="true"></i> Cancel Order
                                        </button>
                                    </form>
                                <?php elseif ($orderGroup['fulfillment_consistent']
                                    && $orderGroup['fulfillment_status'] === 'pending'
                                    && !$groupCanBeCancelled): ?>
                                    <span style="font-size:12px;color:var(--orders-muted);">Payment completed; contact support to request cancellation.</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
    <!-- Return / Replacement Modal -->
    <div id="return-modal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.55); z-index:9999; place-items:center; backdrop-filter:blur(4px);">
        <div style="background:#fff; width:min(520px, calc(100vw - 32px)); border-radius:16px; padding:28px 24px; box-shadow:0 24px 60px rgba(0,0,0,0.2); position:relative;">
            <button type="button" onclick="closeReturnModal()" style="position:absolute; top:18px; right:18px; background:none; border:none; font-size:22px; cursor:pointer; color:#777;">&times;</button>
            <div style="margin-bottom:18px;">
                <span style="font-size:11px; font-weight:800; color:#bc862f; text-transform:uppercase; letter-spacing:0.1em;"><i class="fa-solid fa-shield-halved"></i> 7-Day Guarantee</span>
                <h3 style="margin:4px 0 0; font-family:Georgia,serif; font-size:22px; color:#162a18;">Request Return or Replacement</h3>
                <p style="margin:4px 0 0; font-size:13px; color:#666;">We inspect each request with care. Please let us know the issue with your harvest.</p>
            </div>
            <form action="request_return.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo orderEscape($csrfToken); ?>">
                <input type="hidden" name="order_id" id="return-order-id" value="">
                <input type="hidden" name="return_to" value="my_orders.php">
                
                <div style="margin-bottom:14px;">
                    <label style="display:block; font-size:13px; font-weight:600; color:#333; margin-bottom:6px;">Request Type</label>
                    <select name="request_type" required style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13.5px; background:#fff;">
                        <option value="return_refund">Return for Full Refund</option>
                        <option value="replacement">Fresh Replacement Dispatch</option>
                    </select>
                </div>

                <div style="margin-bottom:14px;">
                    <label style="display:block; font-size:13px; font-weight:600; color:#333; margin-bottom:6px;">Reason for Return</label>
                    <select name="reason" required style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13.5px; background:#fff;">
                        <option value="">Select a reason...</option>
                        <option value="Damaged or broken packaging on arrival">Damaged or broken packaging on arrival</option>
                        <option value="Incorrect product or variant delivered">Incorrect product or variant delivered</option>
                        <option value="Seal broken or unsealed container">Seal broken or unsealed container</option>
                        <option value="Quality or freshness not as expected">Quality or freshness not as expected</option>
                        <option value="Other customer concern">Other customer concern</option>
                    </select>
                </div>

                <div style="margin-bottom:20px;">
                    <label style="display:block; font-size:13px; font-weight:600; color:#333; margin-bottom:6px;">Additional Details (Optional)</label>
                    <textarea name="customer_notes" rows="3" placeholder="Describe the condition or specific issue..." style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px; box-sizing:border-box;"></textarea>
                </div>

                <div style="display:flex; justify-content:flex-end; gap:10px;">
                    <button type="button" onclick="closeReturnModal()" style="padding:10px 18px; border:1px solid #cbd5e1; background:#fff; border-radius:8px; font-size:13px; font-weight:600; cursor:pointer;">Cancel</button>
                    <button type="submit" style="padding:10px 20px; background:#162a18; color:#fff; border:none; border-radius:8px; font-size:13px; font-weight:700; cursor:pointer;">Submit Request</button>
                </div>
            </form>
        </div>
    </div>
    <script>
    function openReturnModal(orderId) {
        document.getElementById('return-order-id').value = orderId;
        const modal = document.getElementById('return-modal');
        modal.style.display = 'grid';
    }
    function closeReturnModal() {
        document.getElementById('return-modal').style.display = 'none';
    }
    </script>
    <!-- Review Product Modal -->
    <div id="review-modal" class="dash-modal" aria-hidden="true" role="dialog" aria-labelledby="review-modal-title">
        <div class="dash-modal__overlay" onclick="closeReviewModal()"></div>
        <div class="dash-modal__card" style="max-width:540px;">
            <button type="button" class="dash-modal__close" onclick="closeReviewModal()" aria-label="Close dialog">&times;</button>
            <div class="dash-modal__header">
                <span class="dash-eyebrow"><i class="fa-solid fa-star" style="color:#f59e0b;"></i> Verified Rating</span>
                <h2 id="review-modal-title">Write Product Review</h2>
                <p>Share your honest experience to guide fellow organic harvest enthusiasts.</p>
            </div>
            <form method="POST" action="submit_review.php" class="dash-form">
                <input type="hidden" name="csrf_token" value="<?php echo orderEscape($csrfToken); ?>">
                <input type="hidden" name="product_id" id="review-product-id" value="0">
                <input type="hidden" name="return_to" value="my_orders.php">

                <div class="dash-form-group">
                    <label>Product Name</label>
                    <input type="text" id="review-product-name" readonly style="background:#f4f4f5; font-weight:600; color:#162a18; cursor:default;">
                </div>

                <div class="dash-form-group">
                    <label for="review-rating">Overall Rating *</label>
                    <select name="rating" id="review-rating" required style="font-weight:600; font-size:15px; color:#92400e; background:#fffbeb; border:1px solid #fde68a;">
                        <option value="5">★★★★★ (5/5) Excellent Pure Quality</option>
                        <option value="4">★★★★☆ (4/5) Very Good Quality</option>
                        <option value="3">★★★☆☆ (3/5) Average Experience</option>
                        <option value="2">★★☆☆☆ (2/5) Below Expectations</option>
                        <option value="1">★☆☆☆☆ (1/5) Poor</option>
                    </select>
                </div>

                <div class="dash-form-group">
                    <label for="review-headline">Review Headline *</label>
                    <input type="text" name="headline" id="review-headline" placeholder="e.g., Authentic taste, fresh and pure!" maxlength="150" required>
                </div>

                <div class="dash-form-group">
                    <label for="review-text">Review Details *</label>
                    <textarea name="review_text" id="review-text" rows="4" placeholder="Share your experience with freshness, texture, aroma, or packaging..." minlength="10" maxlength="2000" required></textarea>
                </div>

                <div class="dash-modal__actions">
                    <button type="button" class="dash-btn dash-btn--outline" onclick="closeReviewModal()">Cancel</button>
                    <button type="submit" class="dash-btn dash-btn--primary"><i class="fa-solid fa-paper-plane"></i> Submit Review</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function openReviewModal(productId, productName) {
        document.getElementById('review-product-id').value = productId;
        document.getElementById('review-product-name').value = productName;
        const modal = document.getElementById('review-modal');
        if (modal) {
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        }
    }
    function closeReviewModal() {
        const modal = document.getElementById('review-modal');
        if (modal) {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }
    }
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.js-review-trigger-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const pid = this.getAttribute('data-product-id');
                const pname = this.getAttribute('data-product-name');
                if (pid && pname) {
                    openReviewModal(pid, pname);
                }
            });
        });
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeReturnModal();
            closeReviewModal();
        }
    });
    </script>
</body>
</html>
