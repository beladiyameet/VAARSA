<?php
// app/email_templates.php
// Centralized branded HTML & Plain-text email template builder for Vaarsa.
// Implements Phase 4: Branded Email Notifications.

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * Returns the public absolute logo URL for email embedding.
 */
function emailGetPublicLogoUrl(): string
{
    $baseUrl = getenv('APP_BASE_URL') ?: (getenv('APP_URL') ?: 'http://localhost/Online%20product%20selling%20system');
    return rtrim($baseUrl, '/') . '/img/vaarsa-logo.png';
}

/**
 * Master responsive HTML layout wrapper for all Vaarsa branded emails.
 */
function renderBrandedEmailHtml(
    string $title,
    string $preheader,
    string $contentHtml,
    ?string $callToActionUrl = null,
    ?string $callToActionText = null
): string {
    $logoUrl = emailGetPublicLogoUrl();
    $escapedTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $escapedPreheader = htmlspecialchars($preheader, ENT_QUOTES, 'UTF-8');

    $ctaButtonHtml = '';
    if ($callToActionUrl !== null && $callToActionText !== null) {
        $escapedCtaUrl = htmlspecialchars($callToActionUrl, ENT_QUOTES, 'UTF-8');
        $escapedCtaText = htmlspecialchars($callToActionText, ENT_QUOTES, 'UTF-8');
        $ctaButtonHtml = <<<HTML
        <table border="0" cellpadding="0" cellspacing="0" role="presentation" style="margin: 28px 0 16px;">
            <tr>
                <td align="center" style="border-radius: 6px; background-color: #1e3822;">
                    <a href="{$escapedCtaUrl}" target="_blank" style="font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, Arial, sans-serif; font-size: 14px; font-weight: 700; color: #ffffff; text-decoration: none; padding: 14px 28px; border-radius: 6px; display: inline-block; letter-spacing: 0.02em;">
                        {$escapedCtaText} &rarr;
                    </a>
                </td>
            </tr>
        </table>
HTML;
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$escapedTitle}</title>
    <!--[if mso]>
    <style type="text/css">
        body, table, td, h1, h2, p, a { font-family: Arial, sans-serif !important; }
    </style>
    <![endif]-->
</head>
<body style="margin: 0; padding: 0; background-color: #f7f5ed; color: #293326; -webkit-font-smoothing: antialiased; word-break: break-word;">
    <!-- Hidden preheader for email clients -->
    <div style="display: none; max-height: 0px; overflow: hidden; opacity: 0; font-size: 1px; line-height: 1px; color: #f7f5ed;">
        {$escapedPreheader}
    </div>

    <table border="0" cellpadding="0" cellspacing="0" width="100%" role="presentation" style="background-color: #f7f5ed; padding: 30px 15px;">
        <tr>
            <td align="center">
                <!-- Main Container -->
                <table border="0" cellpadding="0" cellspacing="0" width="100%" role="presentation" style="max-width: 600px; background-color: #ffffff; border: 1px solid #e6decb; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 18px rgba(30, 56, 34, 0.06);">
                    <!-- Brand Banner Header -->
                    <tr>
                        <td align="center" style="background: linear-gradient(180deg, #162a18 0%, #1e3822 100%); padding: 28px 20px 22px; border-bottom: 3px solid #bc862f; text-align: center;">
                            <table border="0" cellpadding="0" cellspacing="0" role="presentation" style="margin: 0 auto; text-align: center;">
                                <tr>
                                    <td align="center">
                                        <!-- Primary Brand Logo Image -->
                                        <img src="{$logoUrl}" alt="VAARSA" width="130" style="display: block; max-width: 130px; height: auto; margin: 0 auto 6px; border: 0; outline: none; text-decoration: none; font-family: 'Playfair Display', Georgia, serif; font-size: 26px; font-weight: 700; color: #f7eed8; text-align: center;">
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding-top: 2px;">
                                        <!-- Typographic Brand Wordmark (Always visible, guarantees ZERO empty space) -->
                                        <div style="font-family: 'Playfair Display', Georgia, 'Times New Roman', serif; font-size: 24px; font-weight: 700; color: #f7eed8; letter-spacing: 0.14em; text-transform: uppercase; margin: 0; line-height: 1.2;">
                                            VAARSA
                                        </div>
                                        <div style="font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, Arial, sans-serif; font-size: 11px; font-weight: 600; color: #bc862f; letter-spacing: 0.22em; text-transform: uppercase; margin-top: 5px;">
                                            &mdash; Roots of Trust &middot; Pure &amp; Organic &mdash;
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Email Body Content -->
                    <tr>
                        <td style="padding: 36px 36px 28px; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; font-size: 15px; line-height: 1.6; color: #293326;">
                            {$contentHtml}
                            {$ctaButtonHtml}
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #faf8f2; border-top: 1px solid #f0ebe0; padding: 24px 36px; text-align: center; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, Arial, sans-serif; font-size: 12px; line-height: 1.6; color: #77776b;">
                            <p style="margin: 0 0 6px; font-weight: 700; color: #1e3822; font-size: 13px;">
                                Vaarsa &middot; Roots of Trust
                            </p>
                            <p style="margin: 0 0 8px;">
                                Carefully grown. Thoughtfully sourced. Bringing pure organic goodness to your table.
                            </p>
                            <p style="margin: 0; font-size: 11px; color: #9da094;">
                                This is an automated notification from Vaarsa. If you have questions, please reach out to our store helpdesk.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
}

/**
 * Builds the verification email payload (subject, plain text, branded HTML).
 */
function buildVerificationEmail(string $actionUrl): array
{
    $subject = 'Verify your Vaarsa email address';
    $preheader = 'Verify your email address to complete your Vaarsa account setup.';

    $text = "Welcome to Vaarsa!\n\n"
        . "Please verify your email address to complete your registration by visiting the link below (valid for 24 hours):\n\n"
        . "{$actionUrl}\n\n"
        . "If you did not create a Vaarsa account, you can safely ignore this message.\n\n"
        . "Vaarsa · Roots of trust";

    $escapedActionUrl = htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8');

    $contentHtml = <<<HTML
    <h1 style="font-family: 'Playfair Display', Georgia, serif; font-size: 24px; font-weight: 700; color: #1e3822; margin: 0 0 12px; letter-spacing: -0.01em;">
        Welcome to Vaarsa
    </h1>
    <p style="margin: 0 0 18px; font-size: 15px; color: #293326;">
        Thank you for joining our community of wholesome organic living. Please confirm your email address by clicking the button below within the next 24 hours:
    </p>
    <p style="margin: 22px 0 0; font-size: 13.5px; color: #5c6356; line-height: 1.6;">
        Button not opening? You can also directly:<br>
        <a href="{$escapedActionUrl}" target="_blank" style="color: #1e3822; font-weight: 700; text-decoration: underline;">
            Click here to verify your Vaarsa email address &rarr;
        </a>
    </p>
    <p style="margin: 16px 0 0; font-size: 12px; color: #9da094;">
        If you did not create this account, no further action is required and you can safely disregard this message.
    </p>
HTML;

    $html = renderBrandedEmailHtml($subject, $preheader, $contentHtml, $actionUrl, 'Verify My Email Address');

    return [
        'subject' => $subject,
        'text' => $text,
        'html' => $html,
    ];
}

/**
 * Builds the password reset email payload.
 */
function buildPasswordResetEmail(string $actionUrl): array
{
    $subject = 'Reset your Vaarsa password';
    $preheader = 'Choose a new password for your Vaarsa account within 30 minutes.';

    $text = "Password Reset Request\n\n"
        . "Use this link to choose a new password for your Vaarsa account within 30 minutes:\n\n"
        . "{$actionUrl}\n\n"
        . "If you did not request a password reset, you can safely ignore this message. Your password will remain unchanged.\n\n"
        . "Vaarsa · Roots of trust";

    $escapedActionUrl = htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8');

    $contentHtml = <<<HTML
    <h1 style="font-family: 'Playfair Display', Georgia, serif; font-size: 24px; font-weight: 700; color: #1e3822; margin: 0 0 12px; letter-spacing: -0.01em;">
        Reset Your Password
    </h1>
    <p style="margin: 0 0 16px; font-size: 15px; color: #293326;">
        We received a request to reset the password for your Vaarsa account. Click the button below to choose a new, secure password within the next 30 minutes:
    </p>
    <p style="margin: 22px 0 0; font-size: 13.5px; color: #5c6356; line-height: 1.6;">
        Button not opening? You can also directly:<br>
        <a href="{$escapedActionUrl}" target="_blank" style="color: #1e3822; font-weight: 700; text-decoration: underline;">
            Click here to choose your new Vaarsa password &rarr;
        </a>
    </p>
    <p style="margin: 16px 0 0; font-size: 12px; color: #9da094;">
        If you did not request this change, please ignore this email. Your current password remains safe and active.
    </p>
HTML;

    $html = renderBrandedEmailHtml($subject, $preheader, $contentHtml, $actionUrl, 'Reset My Password');

    return [
        'subject' => $subject,
        'text' => $text,
        'html' => $html,
    ];
}

/**
 * Builds the order confirmation email payload with itemized order details.
 */
function buildOrderConfirmationEmail(
    int $orderGroupId,
    array $orderLines,
    array $deliveryDetails,
    string $orderHistoryUrl
): array {
    $subject = "Order Confirmation #{$orderGroupId} — Vaarsa";
    $preheader = "Thank you for your order #{$orderGroupId}. We are preparing your organic pantry essentials.";

    $recipientName = htmlspecialchars((string) ($deliveryDetails['recipient_name'] ?? 'Valued Customer'), ENT_QUOTES, 'UTF-8');
    $address = htmlspecialchars((string) ($deliveryDetails['address'] ?? ''), ENT_QUOTES, 'UTF-8');
    $phone = htmlspecialchars((string) ($deliveryDetails['phone'] ?? ''), ENT_QUOTES, 'UTF-8');

    // Build plain-text items list & table HTML
    $textItems = "";
    $itemsTableRows = "";
    $grandTotal = 0.0;

    foreach ($orderLines as $item) {
        $pName = (string) ($item['product_name'] ?? 'Product');
        $qty = (int) ($item['quantity'] ?? 1);
        $unitPrice = (float) ($item['total_price'] ?? ($item['unit_price'] ?? 0.0));
        $lineTotal = $unitPrice * $qty;
        $grandTotal += $lineTotal;

        $textItems .= "- {$pName} x {$qty} @ ₹" . number_format($unitPrice, 2) . " = ₹" . number_format($lineTotal, 2) . "\n";

        $escapedPName = htmlspecialchars($pName, ENT_QUOTES, 'UTF-8');
        $formattedUnitPrice = number_format($unitPrice, 2);
        $formattedLineTotal = number_format($lineTotal, 2);

        $itemsTableRows .= <<<HTML
        <tr>
            <td style="padding: 10px 12px; border-bottom: 1px solid #f0ebe0; color: #293326; font-size: 14px;">
                <strong>{$escapedPName}</strong>
            </td>
            <td align="center" style="padding: 10px 12px; border-bottom: 1px solid #f0ebe0; color: #77776b; font-size: 14px;">
                {$qty}
            </td>
            <td align="right" style="padding: 10px 12px; border-bottom: 1px solid #f0ebe0; color: #293326; font-size: 14px; font-weight: 600;">
                &#8377;{$formattedLineTotal}
            </td>
        </tr>
HTML;
    }

    $formattedGrandTotal = number_format($grandTotal, 2);

    $text = "Order Confirmation #{$orderGroupId}\n\n"
        . "Dear {$recipientName},\n\n"
        . "Thank you for your order with Vaarsa! We have received your order and are carefully preparing your items.\n\n"
        . "ORDER DETAILS:\n"
        . $textItems . "\n"
        . "Total Amount: ₹{$formattedGrandTotal} (Cash on Delivery)\n\n"
        . "DELIVERY ADDRESS:\n"
        . "{$address}\n"
        . "Phone: {$phone}\n\n"
        . "View your order status anytime:\n{$orderHistoryUrl}\n\n"
        . "Vaarsa · Roots of trust";

    $escapedOrderHistoryUrl = htmlspecialchars($orderHistoryUrl, ENT_QUOTES, 'UTF-8');

    $contentHtml = <<<HTML
    <h1 style="font-family: 'Playfair Display', Georgia, serif; font-size: 24px; font-weight: 700; color: #1e3822; margin: 0 0 10px; letter-spacing: -0.01em;">
        Thank You for Your Order!
    </h1>
    <p style="margin: 0 0 20px; font-size: 15px; color: #293326;">
        Hello <strong>{$recipientName}</strong>, we have received your order <strong>#{$orderGroupId}</strong> and our team is preparing your organic pantry essentials.
    </p>

    <!-- Order Items Table -->
    <table border="0" cellpadding="0" cellspacing="0" width="100%" role="presentation" style="border: 1px solid #e6decb; border-radius: 8px; overflow: hidden; margin-bottom: 24px;">
        <thead>
            <tr style="background-color: #edf0e4;">
                <th align="left" style="padding: 10px 12px; font-size: 12px; font-weight: 700; color: #1e3822; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid #e6decb;">Product</th>
                <th align="center" style="padding: 10px 12px; font-size: 12px; font-weight: 700; color: #1e3822; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid #e6decb;">Qty</th>
                <th align="right" style="padding: 10px 12px; font-size: 12px; font-weight: 700; color: #1e3822; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid #e6decb;">Total</th>
            </tr>
        </thead>
        <tbody>
            {$itemsTableRows}
            <tr style="background-color: #faf8f2;">
                <td colspan="2" style="padding: 12px; font-weight: 700; color: #1e3822; font-size: 14px;">Total (Cash on Delivery):</td>
                <td align="right" style="padding: 12px; font-weight: 700; color: #1e3822; font-size: 16px;">&#8377;{$formattedGrandTotal}</td>
            </tr>
        </tbody>
    </table>

    <!-- Shipping Box -->
    <table border="0" cellpadding="0" cellspacing="0" width="100%" role="presentation" style="background-color: #fdfbf7; border: 1px solid #e6decb; border-radius: 8px; padding: 16px; margin-bottom: 16px;">
        <tr>
            <td style="font-size: 13.5px; line-height: 1.5; color: #293326;">
                <strong style="color: #1e3822; font-size: 14px; display: block; margin-bottom: 4px;">Delivery Address</strong>
                {$address}<br>
                <strong>Phone:</strong> {$phone}
            </td>
        </tr>
    </table>

    <p style="margin: 22px 0 0; font-size: 13.5px; color: #5c6356; line-height: 1.6;">
        Want to check live fulfillment progress or download your receipt?<br>
        <a href="{$escapedOrderHistoryUrl}" target="_blank" style="color: #1e3822; font-weight: 700; text-decoration: underline;">
            Click here to view your order history &amp; tracking on Vaarsa &rarr;
        </a>
    </p>
HTML;

    $html = renderBrandedEmailHtml($subject, $preheader, $contentHtml, $orderHistoryUrl, 'View Order Details');

    return [
        'subject' => $subject,
        'text' => $text,
        'html' => $html,
    ];
}

/**
 * Builds the order status update email payload (shipped, delivered, cancelled).
 */
function buildOrderStatusEmail(
    int $orderGroupId,
    string $status,
    string $orderHistoryUrl,
    ?string $trackingNotes = null
): array {
    $statusTitles = [
        'shipped' => ['Your order has been shipped!', 'is on its way to you.', '#1e3822'],
        'delivered' => ['Your order has been delivered!', 'has been delivered successfully.', '#15803d'],
        'cancelled' => ['Your order has been cancelled', 'has been cancelled.', '#b91c1c'],
        'payment_completed' => ['Payment Confirmed', 'COD payment has been recorded.', '#1e3822'],
    ];

    $info = $statusTitles[$status] ?? ['Order Status Update', 'status has been updated.', '#1e3822'];
    [$title, $description, $badgeColor] = $info;

    $subject = "Order #{$orderGroupId}: " . $title;
    $preheader = "Your Vaarsa order #{$orderGroupId} {$description}";

    $statusLabel = strtoupper(str_replace('_', ' ', $status));

    $text = "Order Update #{$orderGroupId}\n\n"
        . "Your order #{$orderGroupId} {$description}\n\n";

    if ($trackingNotes !== null && $trackingNotes !== '') {
        $text .= "Notes: {$trackingNotes}\n\n";
    }

    $text .= "Track your order history:\n{$orderHistoryUrl}\n\n"
        . "Vaarsa · Roots of trust";

    $notesHtml = '';
    if ($trackingNotes !== null && $trackingNotes !== '') {
        $escapedNotes = htmlspecialchars($trackingNotes, ENT_QUOTES, 'UTF-8');
        $notesHtml = <<<HTML
        <p style="margin: 14px 0 0; padding: 12px 14px; background-color: #faf8f2; border: 1px solid #e6decb; border-radius: 6px; font-size: 13.5px; color: #293326;">
            <strong>Fulfillment Note:</strong> {$escapedNotes}
        </p>
HTML;
    }

    $escapedOrderHistoryUrl = htmlspecialchars($orderHistoryUrl, ENT_QUOTES, 'UTF-8');

    $contentHtml = <<<HTML
    <div style="margin-bottom: 16px;">
        <span style="display: inline-block; padding: 4px 12px; background-color: {$badgeColor}; color: #ffffff; font-size: 11px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; border-radius: 4px;">
            {$statusLabel}
        </span>
    </div>
    <h1 style="font-family: 'Playfair Display', Georgia, serif; font-size: 24px; font-weight: 700; color: #1e3822; margin: 0 0 10px; letter-spacing: -0.01em;">
        {$title}
    </h1>
    <p style="margin: 0 0 16px; font-size: 15px; color: #293326;">
        Your order <strong>#{$orderGroupId}</strong> {$description}
    </p>
    {$notesHtml}
    <p style="margin: 22px 0 0; font-size: 13.5px; color: #5c6356; line-height: 1.6;">
        Track full milestone updates on our store portal:<br>
        <a href="{$escapedOrderHistoryUrl}" target="_blank" style="color: #1e3822; font-weight: 700; text-decoration: underline;">
            Click here to view your order timeline &amp; fulfillment history &rarr;
        </a>
    </p>
HTML;

    $html = renderBrandedEmailHtml($subject, $preheader, $contentHtml, $orderHistoryUrl, 'View Order Timeline');

    return [
        'subject' => $subject,
        'text' => $text,
        'html' => $html,
    ];
}
