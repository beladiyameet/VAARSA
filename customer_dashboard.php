<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/catalog.php';
require_once __DIR__ . '/app/order_fulfillment.php';
require_once __DIR__ . '/app/wishlist.php';
require_once __DIR__ . '/app/addresses.php';
require_once __DIR__ . '/app/reviews.php';

app_session_start();

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if ($userId === false || $userId === null || $userId < 1) {
    redirect(customerLoginUrl('customer_dashboard.php'));
}

$csrfToken = sessionCsrfToken();

// Fetch Customer Profile Info
$userStmt = $conn->prepare('SELECT username, email, email_verified FROM users WHERE id = ?');
$userStmt->bind_param('i', $userId);
$userStmt->execute();
$customer = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

if (!$customer) {
    unset($_SESSION['user_id'], $_SESSION['username']);
    redirect(customerLoginUrl('customer_dashboard.php'));
}

$username = $customer['username'] ?? 'Valued Customer';
$email = $customer['email'] ?? '';
$isEmailVerified = (int) ($customer['email_verified'] ?? 0) === 1;

// Flash messages
$addressMsg = is_string($_SESSION['address_message'] ?? null) ? $_SESSION['address_message'] : '';
$addressErr = is_string($_SESSION['address_error'] ?? null) ? $_SESSION['address_error'] : '';
$reviewSuccess = is_string($_SESSION['review_success'] ?? null) ? $_SESSION['review_success'] : '';
$reviewError = is_string($_SESSION['review_error'] ?? null) ? $_SESSION['review_error'] : '';
unset($_SESSION['address_message'], $_SESSION['address_error'], $_SESSION['review_success'], $_SESSION['review_error']);

// Fetch Order Groups (Recent 5)
$fulfillmentCol = orderFulfillmentSchemaAvailable($conn) ? 'o.fulfillment_status' : 'NULL AS fulfillment_status';
$orderStmt = $conn->prepare(
    "SELECT o.id, o.order_id, o.product_id, o.unified_product_id, o.quantity, o.total_price, o.payment_method, o.payment_status,
            $fulfillmentCol, o.order_date,
            COALESCE(o.product_name_snapshot, s.name, p.name, 'Organic Product') AS product_name,
            COALESCE(o.product_image_snapshot, s.product_img, p.product_img) AS product_image
     FROM orders o
     LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
     LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
     LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
     WHERE o.user_id = ? AND o.customer_deleted_at IS NULL
     ORDER BY o.order_date DESC, o.id DESC"
);
$orderStmt->bind_param('i', $userId);
$orderStmt->execute();
$allOrders = $orderStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$orderStmt->close();

// Group orders
$orderGroups = [];
$totalOrdersCount = 0;
$pendingOrdersCount = 0;

foreach ($allOrders as $order) {
    $groupId = (int) $order['order_id'];
    $groupKey = $groupId > 0 ? 'order:' . $groupId : 'line:' . (int) $order['id'];
    if (!isset($orderGroups[$groupKey])) {
        $orderGroups[$groupKey] = [
            'order_id' => $groupId,
            'lines' => [],
            'order_date' => $order['order_date'],
            'total_amount' => 0.0,
            'payment_method' => $order['payment_method'],
        ];
    }
    $orderGroups[$groupKey]['lines'][] = $order;
    $orderGroups[$groupKey]['total_amount'] += (float) $order['total_price'];
}

$totalOrdersCount = count($orderGroups);

foreach ($orderGroups as &$grp) {
    $statusInfo = orderFulfillmentGroupStatus($grp['lines']);
    $grp['fulfillment_status'] = $statusInfo['status'];
    $grp['fulfillment_consistent'] = $statusInfo['consistent'];
    if (in_array($statusInfo['status'], ['pending', 'processing'], true)) {
        $pendingOrdersCount++;
    }
}
unset($grp);

// Recent orders to display on dashboard (top 3)
$recentOrderGroups = array_slice($orderGroups, 0, 3, true);

// Saved Addresses
$addresses = getUserAddresses($conn, $userId);

// Wishlist count
$wishlistCount = getUserWishlistCount($conn, $userId);

function dashEscape($val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Customer Dashboard | Vaarsa</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400..900;1,400..900&family=Plus+Jakarta+Sans:ital,wght@0,300..800;1,300..800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/comman.css?v=20261021.6">
    <link rel="stylesheet" href="css/app.css?v=20261016.4">
    <link rel="stylesheet" href="css/order.css?v=20261126.1">
    <link rel="stylesheet" href="css/dashboard.css?v=20261026.1">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
</head>
<body class="customer-dashboard-page">
    <?php
    $storeHeaderActive = 'dashboard';
    require __DIR__ . '/app/views/store_header.php';
    ?>

    <main class="dash-container">
        <!-- Hero Welcome Section -->
        <section class="dash-hero">
            <div class="dash-hero__content">
                <span class="dash-eyebrow"><i class="fa-solid fa-leaf"></i> Welcome to your organic sanctuary</span>
                <h1>Hello, <?php echo dashEscape($username); ?></h1>
                <p>Manage your natural orders, saved delivery addresses, and personal account settings in one secure hub.</p>
                <div class="dash-user-meta">
                    <span><i class="fa-regular fa-envelope"></i> <?php echo dashEscape($email); ?></span>
                    <?php if ($isEmailVerified): ?>
                        <span class="badge-verified"><i class="fa-solid fa-circle-check"></i> Verified Account</span>
                    <?php else: ?>
                        <span class="badge-pending"><i class="fa-solid fa-triangle-exclamation"></i> Verification Pending</span>
                        <a href="resend_verification.php" style="color:var(--dash-accent, #c86b27);font-size:12px;font-weight:600;text-decoration:underline;margin-left:6px;"><i class="fa-regular fa-paper-plane"></i> Resend Verification</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="dash-hero__quick-actions">
                <a href="shopping.php" class="dash-btn dash-btn--primary"><i class="fa-solid fa-store"></i> Shop Essentials</a>
                <a href="profile.php" class="dash-btn dash-btn--outline"><i class="fa-regular fa-user"></i> Account Settings</a>
            </div>
        </section>

        <!-- Flash Notices -->
        <?php if ($addressMsg !== ''): ?>
            <div class="dash-alert dash-alert--success" role="status">
                <i class="fa-solid fa-circle-check"></i> <?php echo dashEscape($addressMsg); ?>
            </div>
        <?php endif; ?>
        <?php if ($addressErr !== ''): ?>
            <div class="dash-alert dash-alert--error" role="alert">
                <i class="fa-solid fa-circle-exclamation"></i> <?php echo dashEscape($addressErr); ?>
            </div>
        <?php endif; ?>
        <?php if ($reviewSuccess !== ''): ?>
            <div class="dash-alert dash-alert--success" role="status">
                <i class="fa-solid fa-circle-check"></i> <?php echo dashEscape($reviewSuccess); ?>
            </div>
        <?php endif; ?>
        <?php if ($reviewError !== ''): ?>
            <div class="dash-alert dash-alert--error" role="alert">
                <i class="fa-solid fa-circle-exclamation"></i> <?php echo dashEscape($reviewError); ?>
            </div>
        <?php endif; ?>

        <!-- Key Stats Overview -->
        <section class="dash-stats-grid" aria-label="Account Overview Statistics">
            <div class="dash-stat-card">
                <div class="dash-stat-card__icon"><i class="fa-solid fa-receipt"></i></div>
                <div class="dash-stat-card__data">
                    <strong><?php echo $totalOrdersCount; ?></strong>
                    <span>Total Orders</span>
                </div>
            </div>
            <div class="dash-stat-card">
                <div class="dash-stat-card__icon"><i class="fa-solid fa-truck-fast"></i></div>
                <div class="dash-stat-card__data">
                    <strong><?php echo $pendingOrdersCount; ?></strong>
                    <span>Active Orders</span>
                </div>
            </div>
            <div class="dash-stat-card">
                <div class="dash-stat-card__icon"><i class="fa-regular fa-heart"></i></div>
                <div class="dash-stat-card__data">
                    <strong><?php echo $wishlistCount; ?></strong>
                    <span>Saved Wishlist</span>
                </div>
            </div>
            <div class="dash-stat-card">
                <div class="dash-stat-card__icon"><i class="fa-solid fa-location-dot"></i></div>
                <div class="dash-stat-card__data">
                    <strong><?php echo count($addresses); ?></strong>
                    <span>Delivery Addresses</span>
                </div>
            </div>
        </section>

        <!-- Dashboard Two-Column Grid -->
        <div class="dash-layout">
            <!-- Left / Main: Recent Orders & Visual Tracking Timeline -->
            <section class="dash-main-col">
                <div class="dash-card">
                    <div class="dash-card__header">
                        <div>
                            <span class="dash-card__eyebrow"><i class="fa-solid fa-clock-rotate-left"></i> Fulfillment Journey</span>
                            <h2>Recent Orders & Live Tracking</h2>
                        </div>
                        <?php if ($totalOrdersCount > 0): ?>
                            <a href="my_orders.php" class="dash-link-action">View all <?php echo $totalOrdersCount; ?> orders <i class="fa-solid fa-arrow-right"></i></a>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($recentOrderGroups)): ?>
                        <div class="dash-orders-list">
                            <?php foreach ($recentOrderGroups as $groupKey => $group): ?>
                                <?php
                                $groupId = $group['order_id'];
                                $displayOrderId = $groupId > 0 ? '#' . $groupId : '#' . $group['lines'][0]['id'];
                                $status = $group['fulfillment_status'];
                                $isCancelled = ($status === 'cancelled');
                                $receiptUrl = $groupId > 0 ? 'receipt.php?order_id=' . $groupId : 'receipt.php?order_line_id=' . $group['lines'][0]['id'];
                                ?>
                                <article class="dash-order-item">
                                    <div class="dash-order-item__top">
                                        <div>
                                            <span class="dash-order-id">Order <?php echo $displayOrderId; ?></span>
                                            <span class="dash-order-date"><i class="fa-regular fa-calendar"></i> <?php echo date('M j, Y', strtotime($group['order_date'])); ?></span>
                                        </div>
                                        <div class="dash-order-item__top-right">
                                            <span class="order-status-badge status-<?php echo dashEscape($status); ?>">
                                                <i class="fa-solid fa-<?php echo $isCancelled ? 'ban' : ($status === 'completed' ? 'check-double' : 'spinner'); ?>"></i>
                                                <?php echo ucfirst(dashEscape($status)); ?>
                                            </span>
                                            <strong class="dash-order-price">₹<?php echo number_format($group['total_amount'], 2); ?></strong>
                                        </div>
                                    </div>

                                    <!-- Visual Timeline -->
                                    <div class="order-timeline dash-timeline-compact">
                                        <?php if ($isCancelled): ?>
                                            <div class="dash-cancelled-banner">
                                                <i class="fa-solid fa-circle-xmark"></i> This order was cancelled.
                                            </div>
                                        <?php else: ?>
                                            <?php
                                            $steps = ['pending' => 'Order Placed', 'processing' => 'Processing', 'shipped' => 'Shipped', 'completed' => 'Delivered'];
                                            $stepOrder = ['pending', 'processing', 'shipped', 'completed'];
                                            $currentIdx = array_search($status, $stepOrder, true);
                                            if ($currentIdx === false) { $currentIdx = 0; }
                                            ?>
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
                                        <?php endif; ?>
                                    </div>

                                    <!-- Products in this order -->
                                    <div class="dash-order-products">
                                        <?php foreach ($group['lines'] as $line): ?>
                                            <div class="dash-product-snippet">
                                                <img src="<?php echo dashEscape(catalogDisplayImagePath((string) $line['product_image'])); ?>" alt="<?php echo dashEscape($line['product_name']); ?>">
                                                <div class="dash-product-info">
                                                    <strong><?php echo dashEscape($line['product_name']); ?></strong>
                                                    <span>Qty: <?php echo (int) $line['quantity']; ?> • ₹<?php echo number_format((float) $line['total_price'], 2); ?></span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <!-- Order Actions -->
                                    <div class="dash-order-actions">
                                        <a href="<?php echo $receiptUrl; ?>" class="dash-btn-sm"><i class="fa-solid fa-file-invoice"></i> View Receipt</a>
                                        
                                        <!-- Reorder Button -->
                                        <form method="POST" action="reorder.php" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo dashEscape($csrfToken); ?>">
                                            <?php if ($groupId > 0): ?>
                                                <input type="hidden" name="order_group_id" value="<?php echo (int) $groupId; ?>">
                                            <?php else: ?>
                                                <input type="hidden" name="order_line_id" value="<?php echo (int) $group['lines'][0]['id']; ?>">
                                            <?php endif; ?>
                                            <button type="submit" class="dash-btn-sm dash-btn-sm--reorder"><i class="fa-solid fa-rotate-right"></i> Reorder</button>
                                        </form>

                                        <!-- Cancel Order (if pending) -->
                                        <?php if ($status === 'pending' && ($group['lines'][0]['payment_status'] ?? '') !== 'completed'): ?>
                                            <form method="POST" action="cancel_my_order.php" style="display:inline;" onsubmit="return confirm('Are you sure you want to cancel this order?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo dashEscape($csrfToken); ?>">
                                                <input type="hidden" name="order_line_id" value="<?php echo (int) $group['lines'][0]['id']; ?>">
                                                <button type="submit" class="dash-btn-sm dash-btn-sm--cancel"><i class="fa-solid fa-xmark"></i> Cancel</button>
                                            </form>
                                        <?php endif; ?>

                                        <!-- Review verified products -->
                                        <?php if (reviewSchemaAvailable($conn)): ?>
                                            <?php foreach ($group['lines'] as $gLine): ?>
                                                <?php
                                                $uPid = (int) ($gLine['unified_product_id'] ?? ($gLine['product_id'] ?? 0));
                                                if ($uPid > 0 && canUserReviewProduct($conn, $userId, $uPid)):
                                                ?>
                                                    <button type="button" class="dash-btn-sm js-review-trigger-btn" style="background:#fffbeb; color:#92400e; border:1px solid #fde68a;" onclick="openReviewModal(<?php echo (int) $uPid; ?>, '<?php echo addslashes(dashEscape($gLine['product_name'])); ?>')" data-product-id="<?php echo $uPid; ?>" data-product-name="<?php echo dashEscape($gLine['product_name']); ?>">
                                                        <i class="fa-solid fa-star" style="color:#f59e0b;"></i> Review <?php echo dashEscape($gLine['product_name']); ?>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="dash-empty-state">
                            <i class="fa-solid fa-box-open"></i>
                            <h3>No orders placed yet</h3>
                            <p>Discover our pure organic harvest and start your wholesome lifestyle today.</p>
                            <a href="shopping.php" class="dash-btn dash-btn--primary">Browse Essentials</a>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Right / Side: Saved Address Book & Quick Account Shortcuts -->
            <aside class="dash-side-col">
                <!-- Saved Address Book -->
                <div class="dash-card">
                    <div class="dash-card__header">
                        <div>
                            <span class="dash-card__eyebrow"><i class="fa-solid fa-location-dot"></i> Delivery Preferences</span>
                            <h2>Saved Addresses</h2>
                        </div>
                        <button type="button" class="dash-btn-sm dash-btn-sm--primary" onclick="openAddressModal()">
                            <i class="fa-solid fa-plus"></i> Add New
                        </button>
                    </div>

                    <?php if (!empty($addresses)): ?>
                        <div class="dash-addresses-list">
                            <?php foreach ($addresses as $addr): ?>
                                <div class="dash-address-card <?php echo (int) $addr['is_default'] === 1 ? 'is-default' : ''; ?>">
                                    <div class="dash-address-card__top">
                                        <strong><?php echo dashEscape($addr['recipient_name']); ?></strong>
                                        <?php if ((int) $addr['is_default'] === 1): ?>
                                            <span class="badge-default-addr"><i class="fa-solid fa-star"></i> Default</span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="dash-address-text">
                                        <?php echo dashEscape($addr['address_line1']); ?>
                                        <?php if (!empty($addr['address_line2'])): ?>, <?php echo dashEscape($addr['address_line2']); ?><?php endif; ?><br>
                                        <?php echo dashEscape($addr['city']); ?>, <?php echo dashEscape($addr['state']); ?> - <?php echo dashEscape($addr['postal_code']); ?>
                                    </p>
                                    <p class="dash-address-phone"><i class="fa-solid fa-phone"></i> <?php echo dashEscape($addr['phone']); ?></p>

                                    <div class="dash-address-actions">
                                        <button type="button" class="dash-addr-btn dash-addr-btn--edit js-edit-addr-btn" data-address="<?php echo htmlspecialchars(json_encode($addr, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="fa-regular fa-pen-to-square"></i> Edit
                                        </button>
                                        <?php if ((int) $addr['is_default'] !== 1): ?>
                                            <form method="POST" action="address_action.php" style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?php echo dashEscape($csrfToken); ?>">
                                                <input type="hidden" name="action" value="set_default">
                                                <input type="hidden" name="address_id" value="<?php echo (int) $addr['id']; ?>">
                                                <button type="submit" class="dash-addr-btn"><i class="fa-regular fa-star"></i> Set Default</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" action="address_action.php" style="display:inline;" onsubmit="return confirm('Delete this address?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo dashEscape($csrfToken); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="address_id" value="<?php echo (int) $addr['id']; ?>">
                                            <button type="submit" class="dash-addr-btn dash-addr-btn--delete"><i class="fa-regular fa-trash-can"></i> Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="dash-empty-state dash-empty-state--compact">
                            <i class="fa-solid fa-map-location-dot"></i>
                            <p>No delivery addresses saved yet. Add one to enjoy swift 1-click checkout.</p>
                            <button type="button" class="dash-btn dash-btn--primary" onclick="openAddressModal()">
                                <i class="fa-solid fa-plus"></i> Add Address
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Account Security & Quick Navigation -->
                <div class="dash-card">
                    <div class="dash-card__header">
                        <div>
                            <span class="dash-card__eyebrow"><i class="fa-solid fa-shield-halved"></i> Security & Preferences</span>
                            <h2>Account Shortcuts</h2>
                        </div>
                    </div>
                    <ul class="dash-shortcuts-list">
                        <li>
                            <a href="profile.php">
                                <i class="fa-solid fa-user-pen"></i>
                                <div>
                                    <strong>Edit Profile & Password</strong>
                                    <span>Update username, email, and secure credentials</span>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a href="my_orders.php">
                                <i class="fa-solid fa-clock-rotate-left"></i>
                                <div>
                                    <strong>Complete Order History</strong>
                                    <span>Full archive of all past orders and tax receipts</span>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a href="returns.php">
                                <i class="fa-solid fa-rotate-left"></i>
                                <div>
                                    <strong>Returns &amp; Replacements</strong>
                                    <span>7-day guarantee, replacement dispatch &amp; status tracking</span>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a href="cart.php">
                                <i class="fa-solid fa-basket-shopping"></i>
                                <div>
                                    <strong>Shopping Cart</strong>
                                    <span>View items ready for harvest delivery</span>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a href="logout.php">
                                <i class="fa-solid fa-arrow-right-from-bracket"></i>
                                <div>
                                    <strong>Sign Out Safely</strong>
                                    <span>End current customer browsing session</span>
                                </div>
                            </a>
                        </li>
                    </ul>
                </div>
            </aside>
        </div>
    </main>

    <!-- Add New Address Modal -->
    <div id="address-modal" class="dash-modal" aria-hidden="true" role="dialog" aria-labelledby="modal-addr-title">
        <div class="dash-modal__overlay" onclick="closeAddressModal()"></div>
        <div class="dash-modal__card">
            <button type="button" class="dash-modal__close" onclick="closeAddressModal()" aria-label="Close modal">&times;</button>
            <div class="dash-modal__header">
                <span class="dash-eyebrow"><i class="fa-solid fa-truck-ramp-box"></i> Delivery Preferences</span>
                <h2 id="modal-addr-title">Add Delivery Address</h2>
                <p>Provide your delivery location for accurate doorstep fulfillment.</p>
            </div>
            <form method="POST" action="address_action.php" class="dash-form" id="dash-address-form">
                <input type="hidden" name="csrf_token" value="<?php echo dashEscape($csrfToken); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="address_id" id="addr_modal_id" value="">
                <input type="hidden" name="redirect_to" value="customer_dashboard.php">

                <div class="dash-form-row">
                    <div class="dash-form-group">
                        <label for="recipient_name">Recipient Name *</label>
                        <input type="text" id="recipient_name" name="recipient_name" required maxlength="100" placeholder="e.g. Meet Beladiya">
                    </div>
                    <div class="dash-form-group">
                        <label for="phone">Phone Number (7–15 digits) *</label>
                        <input type="tel" id="phone" name="phone" required pattern="[0-9]{7,15}" minlength="7" maxlength="15" inputmode="numeric" placeholder="e.g. 9876543210">
                    </div>
                </div>

                <div class="dash-form-group">
                    <label for="address_line1">Street Address Line 1 *</label>
                    <input type="text" id="address_line1" name="address_line1" required maxlength="255" placeholder="House / Flat / Street / Landmark">
                </div>

                <div class="dash-form-group">
                    <label for="address_line2">Address Line 2 (Optional)</label>
                    <input type="text" id="address_line2" name="address_line2" maxlength="255" placeholder="Apartment, suite, unit, building">
                </div>

                <div class="dash-form-row dash-form-row--3">
                    <div class="dash-form-group">
                        <label for="city">City *</label>
                        <input type="text" id="city" name="city" required maxlength="100" placeholder="City">
                    </div>
                    <div class="dash-form-group">
                        <label for="state">State *</label>
                        <input type="text" id="state" name="state" required maxlength="100" placeholder="State">
                    </div>
                    <div class="dash-form-group">
                        <label for="postal_code">Postal Code *</label>
                        <input type="text" id="postal_code" name="postal_code" required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" placeholder="6-digit PIN code (e.g. 395006)">
                    </div>
                </div>

                <div class="dash-form-checkbox">
                    <label>
                        <input type="checkbox" name="is_default" value="1" <?php echo empty($addresses) ? 'checked' : ''; ?>>
                        Set as primary delivery address
                    </label>
                </div>

                <div class="dash-modal__actions">
                    <button type="button" class="dash-btn dash-btn--outline" onclick="closeAddressModal()">Cancel</button>
                    <button type="submit" class="dash-btn dash-btn--primary" id="addr-modal-submit-btn"><i class="fa-solid fa-floppy-disk"></i> <span id="addr-submit-label">Save Address</span></button>
                </div>
            </form>
        </div>
    </div>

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
                <input type="hidden" name="csrf_token" value="<?php echo dashEscape($csrfToken); ?>">
                <input type="hidden" name="product_id" id="review-product-id" value="0">
                <input type="hidden" name="return_to" value="customer_dashboard.php">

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
        function openAddressModal(addrData = null) {
            const modal = document.getElementById('address-modal');
            const form = document.getElementById('dash-address-form');
            const idInput = document.getElementById('addr_modal_id');
            const titleEl = document.getElementById('modal-addr-title');
            const labelEl = document.getElementById('addr-submit-label');

            if (addrData) {
                if (titleEl) titleEl.textContent = 'Edit Delivery Address';
                if (labelEl) labelEl.textContent = 'Update Address';
                if (idInput) idInput.value = addrData.id || '';
                if (document.getElementById('recipient_name')) document.getElementById('recipient_name').value = addrData.recipient_name || '';
                if (document.getElementById('phone')) document.getElementById('phone').value = addrData.phone || '';
                if (document.getElementById('address_line1')) document.getElementById('address_line1').value = addrData.address_line1 || '';
                if (document.getElementById('address_line2')) document.getElementById('address_line2').value = addrData.address_line2 || '';
                if (document.getElementById('city')) document.getElementById('city').value = addrData.city || '';
                if (document.getElementById('state')) document.getElementById('state').value = addrData.state || '';
                if (document.getElementById('postal_code')) document.getElementById('postal_code').value = addrData.postal_code || '';
                const defCheckbox = form ? form.querySelector('input[name="is_default"]') : null;
                if (defCheckbox) defCheckbox.checked = parseInt(addrData.is_default) === 1;
            } else {
                if (titleEl) titleEl.textContent = 'Add Delivery Address';
                if (labelEl) labelEl.textContent = 'Save Address';
                if (form) form.reset();
                if (idInput) idInput.value = '';
            }

            if (modal) {
                modal.classList.add('is-open');
                modal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            }
        }
        function closeAddressModal() {
            const modal = document.getElementById('address-modal');
            if (modal) {
                modal.classList.remove('is-open');
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
            }
        }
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
            document.querySelectorAll('.js-edit-addr-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const raw = this.getAttribute('data-address');
                    if (raw) {
                        try {
                            const data = JSON.parse(raw);
                            openAddressModal(data);
                        } catch(e) {
                            console.error('Invalid address data', e);
                        }
                    }
                });
            });
            document.querySelectorAll('.js-review-trigger-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const pid = this.getAttribute('data-product-id');
                    const pname = this.getAttribute('data-product-name');
                    openReviewModal(pid, pname);
                });
            });
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeAddressModal();
                closeReviewModal();
            }
        });
    </script>
</body>
</html>
