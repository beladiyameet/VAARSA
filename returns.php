<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/returns.php';
app_session_start();

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$isLoggedIn = ($userId !== false && $userId !== null && $userId > 0);

$csrfToken = sessionCsrfToken();
$preselectedOrderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT);
if ($preselectedOrderId === false || $preselectedOrderId <= 0) {
    $preselectedOrderId = null;
}

$successMsg = is_string($_SESSION['return_success'] ?? null) ? $_SESSION['return_success'] : '';
$errorMsg = is_string($_SESSION['return_error'] ?? null) ? $_SESSION['return_error'] : '';
if ($successMsg === '' && isset($_SESSION['msg']) && is_string($_SESSION['msg'])) {
    if (str_contains($_SESSION['msg'], 'error') || str_contains($_SESSION['msg'], 'failed') || str_contains($_SESSION['msg'], 'expired')) {
        $errorMsg = $_SESSION['msg'];
    } else {
        $successMsg = $_SESSION['msg'];
    }
}
unset($_SESSION['return_success'], $_SESSION['return_error'], $_SESSION['msg']);

$eligibleOrders = [];
$userReturns = [];
if ($isLoggedIn) {
    $eligibleOrders = getEligibleOrdersForUser($conn, (int) $userId);
    $userReturns = getReturnRequestsForUser($conn, (int) $userId);
}

function retEscape($val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Returns &amp; Replacements | Vaarsa — Roots of Trust</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/comman.css?v=20261021.6">
    <link rel="stylesheet" href="css/app.css?v=20261016.4">
    <link rel="stylesheet" href="css/dashboard.css?v=20261026.1">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
    <style>
        :root {
            --ret-forest: #1e3822;
            --ret-forest-deep: #162a18;
            --ret-leaf: #536b44;
            --ret-gold: #bc862f;
            --ret-cream: #faf7ef;
            --ret-border: #e6decb;
        }
        .returns-hero {
            background: linear-gradient(135deg, #162a18 0%, #244129 100%);
            color: #fff;
            padding: 56px 24px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        .returns-hero::after {
            content: "";
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 12px;
            background: radial-gradient(circle, rgba(188,134,47,0.4) 0%, transparent 70%);
        }
        .returns-hero__inner {
            max-width: 820px;
            margin: 0 auto;
        }
        .returns-hero__badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 16px;
            border-radius: 30px;
            background: rgba(188, 134, 47, 0.2);
            border: 1px solid rgba(228, 189, 112, 0.45);
            color: #f7e2a9;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.14em;
            margin-bottom: 16px;
        }
        .returns-hero h1 {
            font-family: Georgia, serif;
            font-size: clamp(30px, 4vw, 44px);
            margin: 0 0 14px;
            color: #fffcf5;
            font-weight: 600;
            line-height: 1.15;
        }
        .returns-hero p {
            font-size: 15.5px;
            color: rgba(255, 255, 255, 0.85);
            line-height: 1.65;
            margin: 0 auto;
            max-width: 680px;
        }
        .returns-wrapper {
            max-width: 1140px;
            margin: -24px auto 60px;
            padding: 0 20px;
            position: relative;
            z-index: 2;
        }
        .steps-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 32px;
        }
        .step-card {
            background: #fff;
            padding: 22px 20px;
            border-radius: 12px;
            border: 1px solid var(--ret-border);
            box-shadow: 0 8px 24px rgba(22, 42, 24, 0.05);
            display: flex;
            align-items: flex-start;
            gap: 14px;
        }
        .step-num {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #eef4ec;
            color: var(--ret-forest);
            font-weight: 800;
            font-size: 13px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            border: 1px solid #c8d8c3;
        }
        .step-card h4 {
            margin: 0 0 4px;
            font-size: 14px;
            color: var(--ret-forest);
            font-weight: 700;
        }
        .step-card p {
            margin: 0;
            font-size: 12.5px;
            color: #555d51;
            line-height: 1.5;
        }
        .returns-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.25fr) minmax(320px, 0.75fr);
            gap: 24px;
            align-items: start;
        }
        @media (max-width: 880px) {
            .returns-grid {
                grid-template-columns: 1fr;
            }
        }
        .ret-card {
            background: #fff;
            border-radius: 14px;
            border: 1px solid var(--ret-border);
            box-shadow: 0 10px 30px rgba(22, 42, 24, 0.05);
            padding: 28px;
            margin-bottom: 24px;
        }
        .ret-card__header {
            margin-bottom: 20px;
            border-bottom: 1px solid #f0eae1;
            padding-bottom: 14px;
        }
        .ret-card__header h2 {
            font-family: Georgia, serif;
            font-size: 22px;
            color: var(--ret-forest);
            margin: 0 0 6px;
        }
        .ret-card__header p {
            font-size: 13px;
            color: #656d5e;
            margin: 0;
        }
        .ret-type-selector {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 18px;
        }
        @media (max-width: 520px) {
            .ret-type-selector {
                grid-template-columns: 1fr;
            }
        }
        .ret-type-option {
            border: 2px solid #e2ddd3;
            border-radius: 10px;
            padding: 14px 16px;
            cursor: pointer;
            transition: all 0.2s ease;
            background: #fffdf9;
            position: relative;
        }
        .ret-type-option:hover {
            border-color: var(--ret-leaf);
        }
        .ret-type-option input[type="radio"] {
            position: absolute;
            top: 14px;
            right: 14px;
            accent-color: var(--ret-forest);
        }
        .ret-type-option.is-selected {
            border-color: var(--ret-forest);
            background: #f4f7f2;
        }
        .ret-type-option__title {
            font-weight: 700;
            font-size: 14px;
            color: var(--ret-forest);
            margin: 0 0 4px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .ret-type-option__desc {
            font-size: 12px;
            color: #666;
            margin: 0;
            line-height: 1.45;
        }
        .ret-form-group {
            margin-bottom: 16px;
        }
        .ret-form-group label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            color: #2b3528;
            margin-bottom: 6px;
        }
        .ret-form-group select,
        .ret-form-group textarea {
            width: 100%;
            padding: 11px 14px;
            border: 1px solid #d5cebf;
            border-radius: 8px;
            font-size: 13.5px;
            background: #fff;
            color: #1a2218;
            box-sizing: border-box;
            font-family: inherit;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .ret-form-group select:focus,
        .ret-form-group textarea:focus {
            outline: none;
            border-color: var(--ret-leaf);
            box-shadow: 0 0 0 3px rgba(83, 107, 68, 0.15);
        }
        .ret-submit-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: 48px;
            background: var(--ret-forest);
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.2s ease, transform 0.18s ease;
        }
        .ret-submit-btn:hover {
            background: #25442a;
            transform: translateY(-1px);
        }
        .ret-badge-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .status-pending { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
        .status-approved { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .status-rejected { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .status-completed { background: #e0e7ff; color: #3730a3; border: 1px solid #c7d2fe; }
        
        .request-item {
            border: 1px solid #e6decb;
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 12px;
            background: #faf8f2;
        }
        .request-item__top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 8px;
        }
        .request-item__title {
            font-weight: 700;
            color: var(--ret-forest);
            font-size: 14px;
        }
        .request-item__desc {
            font-size: 12.5px;
            color: #555;
            margin: 4px 0;
            line-height: 1.45;
        }
        .request-item__admin-note {
            margin-top: 10px;
            padding: 10px 12px;
            border-radius: 6px;
            background: #eef6ed;
            border: 1px solid #cce3ca;
            font-size: 12px;
            color: #1e4620;
        }
        .policy-faq-item {
            margin-bottom: 14px;
            padding-bottom: 14px;
            border-bottom: 1px solid #eee7db;
        }
        .policy-faq-item:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        .policy-faq-item strong {
            display: block;
            font-size: 13.5px;
            color: var(--ret-forest);
            margin-bottom: 4px;
        }
        .policy-faq-item p {
            margin: 0;
            font-size: 12.5px;
            color: #5d6355;
            line-height: 1.5;
        }
    </style>
</head>
<body>
    <?php
    $storeHeaderActive = 'returns';
    require __DIR__ . '/app/views/store_header.php';
    ?>

    <!-- Hero Header -->
    <header class="returns-hero">
        <div class="returns-hero__inner">
            <span class="returns-hero__badge"><i class="fa-solid fa-shield-halved"></i> 100% Roots of Trust Guarantee</span>
            <h1>7-Day Returns &amp; Replacements</h1>
            <p>Every Vaarsa harvest is packaged with honest organic integrity. If an item arrives damaged, broken, incorrect, or below expectations, we guarantee an effortless doorstep replacement or full refund.</p>
        </div>
    </header>

    <main class="returns-wrapper">
        <!-- Notification / Flash Alerts -->
        <?php if ($successMsg !== ''): ?>
            <div class="dash-alert dash-alert--success" style="margin-bottom: 24px;" role="status">
                <i class="fa-solid fa-circle-check"></i> <?php echo retEscape($successMsg); ?>
            </div>
        <?php endif; ?>
        <?php if ($errorMsg !== ''): ?>
            <div class="dash-alert dash-alert--error" style="margin-bottom: 24px;" role="alert">
                <i class="fa-solid fa-triangle-exclamation"></i> <?php echo retEscape($errorMsg); ?>
            </div>
        <?php endif; ?>

        <!-- 4-Step Process Guide -->
        <section class="steps-grid" aria-label="Return Process Steps">
            <div class="step-card">
                <div class="step-num">1</div>
                <div>
                    <h4>Check Order</h4>
                    <p>Delivered within the last 7 days to your doorstep.</p>
                </div>
            </div>
            <div class="step-card">
                <div class="step-num">2</div>
                <div>
                    <h4>Choose Option</h4>
                    <p>Select Fresh Replacement dispatch or Full Refund.</p>
                </div>
            </div>
            <div class="step-card">
                <div class="step-num">3</div>
                <div>
                    <h4>24h Review</h4>
                    <p>Our dedicated organic care team verifies your request.</p>
                </div>
            </div>
            <div class="step-card">
                <div class="step-num">4</div>
                <div>
                    <h4>Doorstep Resolution</h4>
                    <p>Hassle-free pickup and instant replacement dispatch.</p>
                </div>
            </div>
        </section>

        <div class="returns-grid">
            <!-- Left Column: Return & Replacement Request Form -->
            <section class="returns-main">
                <div class="ret-card">
                    <div class="ret-card__header">
                        <h2>File a Return or Replacement</h2>
                        <p>Tell us what happened with your delivered items and our care team will resolve it promptly.</p>
                    </div>

                    <?php if (!$isLoggedIn): ?>
                        <div style="text-align:center; padding:30px 10px;">
                            <div style="width:54px; height:54px; border-radius:50%; background:#eef4ec; color:var(--ret-forest); display:grid; place-items:center; font-size:22px; margin:0 auto 16px;">
                                <i class="fa-solid fa-arrow-right-to-bracket"></i>
                            </div>
                            <h3 style="margin:0 0 8px; font-family:Georgia,serif; font-size:20px; color:var(--ret-forest);">Sign in to request return or replacement</h3>
                            <p style="margin:0 0 20px; font-size:13.5px; color:#666; max-width:420px; margin-inline:auto;">Please sign in to your Vaarsa account so we can locate your delivered orders and assist you instantly.</p>
                            <a href="login.php?return_to=returns.php" class="ret-submit-btn" style="text-decoration:none; display:inline-flex; width:auto; padding:0 28px;">
                                Sign In to Your Account <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>
                    <?php elseif (empty($eligibleOrders)): ?>
                        <div style="text-align:center; padding:30px 10px;">
                            <div style="width:54px; height:54px; border-radius:50%; background:#fef3c7; color:#92400e; display:grid; place-items:center; font-size:22px; margin:0 auto 16px;">
                                <i class="fa-solid fa-box-open"></i>
                            </div>
                            <h3 style="margin:0 0 8px; font-family:Georgia,serif; font-size:20px; color:var(--ret-forest);">No Eligible Delivered Orders Found</h3>
                            <p style="margin:0 0 20px; font-size:13.5px; color:#666; max-width:440px; margin-inline:auto;">Returns and replacements are available for delivered orders within 7 days of delivery. Once your pending orders arrive, they will appear here automatically.</p>
                            <div style="display:flex; justify-content:center; gap:12px; flex-wrap:wrap;">
                                <a href="my_orders.php" class="ret-submit-btn" style="text-decoration:none; display:inline-flex; width:auto; padding:0 22px; background:#4a5944;">
                                    <i class="fa-solid fa-clock-rotate-left"></i> Check Order Status
                                </a>
                                <a href="shopping.php" class="ret-submit-btn" style="text-decoration:none; display:inline-flex; width:auto; padding:0 22px;">
                                    <i class="fa-solid fa-bag-shopping"></i> Explore Shop
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <form method="POST" action="request_return.php">
                            <input type="hidden" name="csrf_token" value="<?php echo retEscape($csrfToken); ?>">
                            <input type="hidden" name="return_to" value="returns.php">

                            <!-- Order Selector -->
                            <div class="ret-form-group">
                                <label for="order_id"><i class="fa-solid fa-receipt"></i> Select Delivered Order *</label>
                                <select name="order_id" id="order_id" required>
                                    <option value="">-- Choose an eligible order --</option>
                                    <?php foreach ($eligibleOrders as $order): ?>
                                        <?php $isSelected = ($preselectedOrderId !== null && (int) $order['order_id'] === $preselectedOrderId); ?>
                                        <option value="<?php echo (int) $order['order_id']; ?>" <?php echo $isSelected ? 'selected' : ''; ?>>
                                            Order #<?php echo (int) $order['order_id']; ?> (<?php echo date('M j, Y', strtotime($order['order_date'])); ?>) — ₹<?php echo number_format($order['total_amount'], 2); ?> — <?php echo retEscape($order['items_summary']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Request Type Radio Selector -->
                            <label style="display:block; font-size:13px; font-weight:700; color:#2b3528; margin-bottom:8px;">
                                <i class="fa-solid fa-sliders"></i> Choose Preferred Resolution *
                            </label>
                            <div class="ret-type-selector">
                                <label class="ret-type-option is-selected" id="opt-replacement">
                                    <input type="radio" name="request_type" value="replacement" checked onchange="updateTypeSelection(this)">
                                    <div class="ret-type-option__title">
                                        <i class="fa-solid fa-arrows-rotate" style="color:var(--ret-gold);"></i> Fresh Replacement
                                    </div>
                                    <p class="ret-type-option__desc">We ship a brand new fresh unit of the item to your delivery address at zero extra cost.</p>
                                </label>
                                <label class="ret-type-option" id="opt-refund">
                                    <input type="radio" name="request_type" value="return_refund" onchange="updateTypeSelection(this)">
                                    <div class="ret-type-option__title">
                                        <i class="fa-solid fa-hand-holding-dollar" style="color:#2563eb;"></i> Return for Full Refund
                                    </div>
                                    <p class="ret-type-option__desc">Our courier collects the package and we initiate a 100% full refund to your account.</p>
                                </label>
                            </div>

                            <!-- Reason Dropdown -->
                            <div class="ret-form-group">
                                <label for="reason"><i class="fa-solid fa-circle-question"></i> Reason for Return or Replacement *</label>
                                <select name="reason" id="reason" required>
                                    <option value="">-- Select primary reason --</option>
                                    <option value="Damaged or broken packaging on arrival">Damaged or broken packaging on arrival</option>
                                    <option value="Incorrect product or variant delivered">Incorrect product or variant delivered</option>
                                    <option value="Seal broken or unsealed container">Seal broken or unsealed container</option>
                                    <option value="Quality or freshness not as expected">Quality or freshness not as expected</option>
                                    <option value="Expired or near expiry date">Expired or near expiry date</option>
                                    <option value="Other customer concern">Other customer concern</option>
                                </select>
                            </div>

                            <!-- Additional Notes -->
                            <div class="ret-form-group">
                                <label for="customer_notes"><i class="fa-solid fa-pen-to-square"></i> Additional Details (Optional)</label>
                                <textarea name="customer_notes" id="customer_notes" rows="3" maxlength="2000" placeholder="Please describe any specifics, e.g. condition of outer box, broken jar lid, or preferred doorstep pickup slot..."></textarea>
                            </div>

                            <button type="submit" class="ret-submit-btn">
                                <span>Submit Request</span> <i class="fa-solid fa-arrow-right"></i>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- Customer Return History Tracker -->
                <?php if ($isLoggedIn && !empty($userReturns)): ?>
                    <div class="ret-card" id="my-returns">
                        <div class="ret-card__header">
                            <h2>Your Return &amp; Replacement History</h2>
                            <p>Live status updates and notes from the Vaarsa support team.</p>
                        </div>
                        <div class="requests-list">
                            <?php foreach ($userReturns as $req): ?>
                                <?php
                                $status = strtolower((string) ($req['status'] ?? 'pending'));
                                $statusClass = 'status-' . $status;
                                $isReplacement = ($req['request_type'] === 'replacement');
                                ?>
                                <article class="request-item" id="ret-<?php echo (int) $req['id']; ?>">
                                    <div class="request-item__top">
                                        <div>
                                            <span class="request-item__title">
                                                Request #RET-<?php echo (int) $req['id']; ?> · Order #<?php echo (int) $req['order_id']; ?>
                                            </span>
                                            <span style="font-size:12px; color:#777; margin-left:6px;">
                                                (<?php echo date('M j, Y', strtotime($req['created_at'])); ?>)
                                            </span>
                                        </div>
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <span style="font-size:12px; font-weight:700; color:var(--ret-forest);">
                                                <?php echo $isReplacement ? '<i class="fa-solid fa-arrows-rotate"></i> Replacement' : '<i class="fa-solid fa-hand-holding-dollar"></i> Return & Refund'; ?>
                                            </span>
                                            <span class="ret-badge-status <?php echo $statusClass; ?>">
                                                <?php echo ucfirst($status); ?>
                                            </span>
                                        </div>
                                    </div>
                                    <p class="request-item__desc">
                                        <strong>Items:</strong> <?php echo retEscape($req['items_summary']); ?><br>
                                        <strong>Reason:</strong> <?php echo retEscape($req['reason']); ?>
                                        <?php if (!empty($req['customer_notes'])): ?>
                                            <br><em>&ldquo;<?php echo retEscape($req['customer_notes']); ?>&rdquo;</em>
                                        <?php endif; ?>
                                    </p>
                                    <?php if (!empty($req['admin_notes'])): ?>
                                        <div class="request-item__admin-note">
                                            <i class="fa-solid fa-headset"></i> <strong>Vaarsa Care Team Update:</strong>
                                            <p style="margin:2px 0 0;"><?php echo retEscape($req['admin_notes']); ?></p>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Right Column: Policy Details & Quick FAQs -->
            <aside class="returns-sidebar">
                <div class="ret-card">
                    <div class="ret-card__header">
                        <h2>Our Return Policy</h2>
                        <p>Clear, customer-first terms built on trust.</p>
                    </div>

                    <div class="policy-faq-item">
                        <strong><i class="fa-solid fa-calendar-check" style="color:var(--ret-gold);"></i> 7-Day Window</strong>
                        <p>Requests must be filed within 7 calendar days of your parcel being delivered by the courier.</p>
                    </div>

                    <div class="policy-faq-item">
                        <strong><i class="fa-solid fa-box" style="color:var(--ret-forest);"></i> Original Packaging</strong>
                        <p>Please keep original bottles, jars, and seal tags in hand for safe verification upon courier pickup.</p>
                    </div>

                    <div class="policy-faq-item">
                        <strong><i class="fa-solid fa-arrows-rotate" style="color:#059669;"></i> Free Doorstep Replacement</strong>
                        <p>If an item arrives damaged or compromised, we dispatch a fresh batch immediately with zero delivery charge.</p>
                    </div>

                    <div class="policy-faq-item">
                        <strong><i class="fa-solid fa-wallet" style="color:#2563eb;"></i> Refund Timeline</strong>
                        <p>Prepaid orders are credited to original payment cards within 3-5 business days. Cash on Delivery refunds are processed via UPI or direct bank transfer.</p>
                    </div>

                    <div style="margin-top:20px; padding-top:16px; border-top:1px solid #f0eae1; text-align:center;">
                        <p style="font-size:12.5px; color:#555; margin-bottom:12px;">Need immediate assistance with a live courier delivery?</p>
                        <a href="contact.php" class="ret-submit-btn" style="background:#fff; color:var(--ret-forest); border:1px solid #c9d5c4; text-decoration:none;">
                            <i class="fa-regular fa-envelope"></i> Contact Customer Support
                        </a>
                    </div>
                </div>
            </aside>
        </div>
    </main>

    <script>
    function updateTypeSelection(radio) {
        document.querySelectorAll('.ret-type-option').forEach(el => el.classList.remove('is-selected'));
        if (radio.checked) {
            radio.closest('.ret-type-option').classList.add('is-selected');
        }
    }
    </script>
</body>
</html>
