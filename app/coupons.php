<?php

declare(strict_types=1);

/**
 * Vaarsa Promotional Discount Coupon Engine
 */

function couponSchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }
    $res = $conn->query("SHOW TABLES LIKE 'coupons'");
    $available = $res && $res->num_rows === 1;
    if ($res) {
        $res->free();
    }
    return $available;
}

/**
 * Retrieve active coupon by promo code.
 */
function getCouponByCode(mysqli $conn, string $code): ?array
{
    if (!couponSchemaAvailable($conn) || trim($code) === '') {
        return null;
    }

    $cleanCode = strtoupper(trim($code));
    $stmt = $conn->prepare("SELECT * FROM coupons WHERE code = ? AND is_active = 1 LIMIT 1");
    $stmt->bind_param("s", $cleanCode);
    $stmt->execute();
    $coupon = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $coupon;
}

/**
 * Validate a promotional coupon code against order subtotal and customer eligibility.
 */
function validateCouponDiscount(mysqli $conn, string $code, float $subtotal, ?int $userId = null): array
{
    if (!couponSchemaAvailable($conn)) {
        return ['valid' => false, 'error' => 'Coupon system is temporarily unavailable.'];
    }

    $cleanCode = strtoupper(trim($code));
    if ($cleanCode === '') {
        return ['valid' => false, 'error' => 'Please enter a coupon code.'];
    }

    $coupon = getCouponByCode($conn, $cleanCode);
    if (!$coupon) {
        return ['valid' => false, 'error' => "Coupon code '$cleanCode' is invalid or has expired."];
    }

    // Check expiration
    if (!empty($coupon['expires_at']) && strtotime($coupon['expires_at']) < time()) {
        return ['valid' => false, 'error' => "Coupon code '$cleanCode' expired on " . date('M j, Y', strtotime($coupon['expires_at'])) . "."];
    }

    // Check minimum order amount
    $minOrder = (float) $coupon['min_order_amount'];
    if ($subtotal < $minOrder) {
        return [
            'valid' => false,
            'error' => "Coupon '$cleanCode' requires a minimum order subtotal of ₹" . number_format($minOrder, 2) . " (Current: ₹" . number_format($subtotal, 2) . ")."
        ];
    }

    // Check global maximum usage limit
    $maxUses = (int) $coupon['max_uses'];
    $usedCount = (int) $coupon['used_count'];
    if ($maxUses > 0 && $usedCount >= $maxUses) {
        return ['valid' => false, 'error' => "Coupon '$cleanCode' has reached its maximum redemption limit."];
    }

    // Check per-user redemption limit if user is authenticated
    if ($userId !== null && $userId > 0) {
        $stmtCheck = $conn->prepare("SELECT id FROM coupon_redemptions WHERE coupon_id = ? AND user_id = ? LIMIT 1");
        $stmtCheck->bind_param("ii", $coupon['id'], $userId);
        $stmtCheck->execute();
        $alreadyUsed = $stmtCheck->get_result()->num_rows > 0;
        $stmtCheck->close();

        if ($alreadyUsed) {
            return ['valid' => false, 'error' => "You have already redeemed coupon '$cleanCode' on a previous order."];
        }
    }

    // Calculate discount amount
    $discount = 0.0;
    $val = (float) $coupon['discount_value'];

    if ($coupon['discount_type'] === 'percentage') {
        $discount = ($subtotal * ($val / 100.0));
        if ($coupon['max_discount_amount'] !== null && (float) $coupon['max_discount_amount'] > 0) {
            $discount = min($discount, (float) $coupon['max_discount_amount']);
        }
    } else {
        // fixed amount
        $discount = min($val, $subtotal);
    }

    $discount = round($discount, 2);
    $finalTotal = max(0.0, round($subtotal - $discount, 2));

    return [
        'valid' => true,
        'coupon_id' => (int) $coupon['id'],
        'code' => $coupon['code'],
        'description' => $coupon['description'],
        'discount_type' => $coupon['discount_type'],
        'discount_value' => $val,
        'discount_amount' => $discount,
        'final_total' => $finalTotal,
        'message' => "Coupon '$cleanCode' applied: You saved ₹" . number_format($discount, 2) . "!"
    ];
}

/**
 * Record coupon redemption in transaction ledger.
 */
function applyCouponToOrder(
    mysqli $conn,
    int $couponId,
    int $userId,
    string $orderRef,
    float $discountAmount,
    float $subtotal
): bool {
    if (!couponSchemaAvailable($conn) || $couponId <= 0) {
        return false;
    }

    $stmtCoupon = $conn->prepare("SELECT code FROM coupons WHERE id = ? LIMIT 1");
    $stmtCoupon->bind_param("i", $couponId);
    $stmtCoupon->execute();
    $coupon = $stmtCoupon->get_result()->fetch_assoc();
    $stmtCoupon->close();

    if (!$coupon) {
        return false;
    }

    $code = (string) $coupon['code'];

    // Insert redemption
    $stmtRedeem = $conn->prepare("
        INSERT INTO coupon_redemptions (coupon_id, coupon_code, user_id, order_reference, discount_amount, order_subtotal, redeemed_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmtRedeem->bind_param("isisdd", $couponId, $code, $userId, $orderRef, $discountAmount, $subtotal);
    $ok = $stmtRedeem->execute();
    $stmtRedeem->close();

    // Increment used count
    if ($ok) {
        $conn->query("UPDATE coupons SET used_count = used_count + 1 WHERE id = $couponId");
    }

    return $ok;
}

/**
 * Query all coupons for admin panel.
 */
function getAllCouponsForAdmin(mysqli $conn): array
{
    if (!couponSchemaAvailable($conn)) {
        return [];
    }

    $res = $conn->query("SELECT * FROM coupons ORDER BY created_at DESC");
    if (!$res) {
        return [];
    }
    $list = $res->fetch_all(MYSQLI_ASSOC);
    $res->free();
    return $list;
}

/**
 * Toggle coupon active status.
 */
function toggleCouponStatus(mysqli $conn, int $couponId): bool
{
    if (!couponSchemaAvailable($conn) || $couponId <= 0) {
        return false;
    }

    $stmt = $conn->prepare("UPDATE coupons SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?");
    $stmt->bind_param("i", $couponId);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}
