<?php

declare(strict_types=1);

require_once __DIR__ . '/site_content.php';

/**
 * Check if the site_content table is available for shipping configuration.
 */
function shippingSchemaAvailable(mysqli $conn): bool
{
    $res = $conn->query("SHOW TABLES LIKE 'site_content'");
    return $res instanceof mysqli_result && $res->num_rows === 1;
}

/**
 * Retrieve shipping settings from site_content.
 */
function getShippingSettings(mysqli $conn): array
{
    $enabledVal = getSiteContent($conn, 'shipping_enabled', '1');
    $thresholdVal = getSiteContent($conn, 'shipping_free_threshold', '499.00');
    $feeVal = getSiteContent($conn, 'shipping_standard_fee', '49.00');

    $enabled = $enabledVal === '1' || strtolower($enabledVal) === 'true';
    $threshold = is_numeric($thresholdVal) ? max(0.0, (float) $thresholdVal) : 499.00;
    $fee = is_numeric($feeVal) ? max(0.0, (float) $feeVal) : 49.00;

    return [
        'enabled' => $enabled,
        'free_threshold' => $threshold,
        'standard_fee' => $fee,
    ];
}

/**
 * Calculate the shipping fee and free-shipping progress for a given subtotal.
 */
function calculateShippingFee(mysqli $conn, float $subtotal): array
{
    $settings = getShippingSettings($conn);
    $subtotal = max(0.0, $subtotal);

    if (!$settings['enabled'] || $subtotal <= 0.0) {
        return [
            'fee' => 0.0,
            'is_free' => true,
            'threshold' => $settings['free_threshold'],
            'amount_needed' => 0.0,
            'progress_percentage' => 100,
        ];
    }

    $threshold = $settings['free_threshold'];
    if ($subtotal >= $threshold) {
        return [
            'fee' => 0.0,
            'is_free' => true,
            'threshold' => $threshold,
            'amount_needed' => 0.0,
            'progress_percentage' => 100,
        ];
    }

    $amountNeeded = max(0.0, $threshold - $subtotal);
    $progress = $threshold > 0 ? (int) min(100, round(($subtotal / $threshold) * 100)) : 100;

    return [
        'fee' => $settings['standard_fee'],
        'is_free' => false,
        'threshold' => $threshold,
        'amount_needed' => $amountNeeded,
        'progress_percentage' => $progress,
    ];
}
