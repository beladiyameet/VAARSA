<?php
// tests/phase4_branded_emails_test.php
// Comprehensive verification suite for Phase 4: Branded Email Notifications.

declare(strict_types=1);

if (!defined('APP_AUTH_TEST_MODE')) {
    define('APP_AUTH_TEST_MODE', true);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/account_security.php';
require_once __DIR__ . '/../app/email_templates.php';
require_once __DIR__ . '/../app/store_notifications.php';
require_once __DIR__ . '/../app/order_fulfillment.php';
require_once __DIR__ . '/../app/inventory.php';

putenv('APP_ENV=development');
putenv('APP_BASE_URL=http://localhost/Online%20product%20selling%20system');

$passedCount = 0;
$failedCount = 0;

function assert_phase4(bool $condition, string $message): void
{
    global $passedCount, $failedCount;
    if ($condition) {
        echo " [PASS] $message\n";
        $passedCount++;
    } else {
        echo " [FAIL] $message\n";
        $failedCount++;
    }
}

echo "=== PHASE 4 — BRANDED EMAIL NOTIFICATIONS TEST SUITE ===\n\n";

// -------------------------------------------------------------
// Test 1: Database Schema Verification
// -------------------------------------------------------------
echo "1. Database Schema Verification:\n";

$outboxTableQuery = $conn->query("SHOW TABLES LIKE 'order_event_email_outbox'");
assert_phase4($outboxTableQuery && $outboxTableQuery->num_rows === 1, "order_event_email_outbox table exists");

$htmlBodyCol = $conn->query("SHOW COLUMNS FROM order_event_email_outbox LIKE 'html_body'");
$htmlBodyRow = $htmlBodyCol ? $htmlBodyCol->fetch_assoc() : null;
assert_phase4($htmlBodyRow !== null && stripos($htmlBodyRow['Type'], 'mediumtext') !== false, "html_body column exists as MEDIUMTEXT");

$eventTypeCol = $conn->query("SHOW COLUMNS FROM order_event_email_outbox LIKE 'event_type'");
$eventTypeRow = $eventTypeCol ? $eventTypeCol->fetch_assoc() : null;
assert_phase4($eventTypeRow !== null && stripos($eventTypeRow['Type'], 'order_confirmed') !== false, "event_type enum column includes 'order_confirmed'");

// -------------------------------------------------------------
// Test 2: Branded HTML Master Layout & Design Tokens
// -------------------------------------------------------------
echo "\n2. Branded HTML Master Layout & Design Tokens:\n";

$logoUrl = emailGetPublicLogoUrl();
assert_phase4(filter_var($logoUrl, FILTER_VALIDATE_URL) !== false && str_ends_with($logoUrl, '/img/vaarsa-logo.png'), "emailGetPublicLogoUrl() produces a valid URL referencing vaarsa-logo.png");

$sampleHtml = renderBrandedEmailHtml(
    'Test Email Header',
    'Short preheader preview for email clients',
    '<p>Sample body paragraph with organic goodness.</p>',
    'http://localhost/Online%20product%20selling%20system/my_orders.php',
    'Track Your Order'
);

assert_phase4(str_contains($sampleHtml, '<!DOCTYPE html>'), "renderBrandedEmailHtml outputs valid HTML5 doctype");
assert_phase4(str_contains($sampleHtml, 'Test Email Header'), "Email title is rendered inside HTML header");
assert_phase4(str_contains($sampleHtml, 'Short preheader preview for email clients'), "Preheader text is present for email preview snippet");
assert_phase4(str_contains($sampleHtml, '#1e3822') && str_contains($sampleHtml, '#bc862f') && str_contains($sampleHtml, '#f7f5ed'), "Brand palette hex tokens (#1e3822 forest green, #bc862f harvest gold, #f7f5ed cream) are present");
assert_phase4(str_contains($sampleHtml, 'Playfair Display') && str_contains($sampleHtml, 'Plus Jakarta Sans'), "Brand typography fonts (Playfair Display, Plus Jakarta Sans) are included");
assert_phase4(str_contains($sampleHtml, 'VAARSA') && str_contains($sampleHtml, 'Roots of Trust &middot; Pure &amp; Organic'), "Banner includes resilient brand wordmark and motto (guarantees zero empty space)");
assert_phase4(str_contains($sampleHtml, 'Track Your Order'), "CTA button text is rendered");
assert_phase4(str_contains($sampleHtml, 'Vaarsa &middot; Roots of Trust'), "Branded footer copyright & trust motto is rendered");

// -------------------------------------------------------------
// Test 3: Account Verification Email Template
// -------------------------------------------------------------
echo "\n3. Account Verification Email Template:\n";

$testVerifyUrl = 'http://localhost/Online%20product%20selling%20system/verify_email.php#token=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
$verifyPayload = buildVerificationEmail($testVerifyUrl);

assert_phase4(isset($verifyPayload['subject'], $verifyPayload['text'], $verifyPayload['html']), "buildVerificationEmail returns subject, text, and html keys");
assert_phase4($verifyPayload['subject'] === 'Verify your Vaarsa email address', "Verification email subject matches requirement");
assert_phase4(str_contains($verifyPayload['text'], $testVerifyUrl), "Plain-text fallback contains full verification URL with token fragment");
assert_phase4(str_contains($verifyPayload['html'], 'Verify My Email Address') && str_contains($verifyPayload['html'], $testVerifyUrl), "Branded HTML contains 'Verify My Email Address' CTA link with token fragment");
assert_phase4(str_contains($verifyPayload['html'], 'Click here to verify your Vaarsa email address'), "Branded HTML uses descriptive hyperlinked anchor text instead of raw URL");
assert_phase4(str_contains($verifyPayload['html'], '24 hours'), "Verification expiration period (24 hours) is mentioned");

// -------------------------------------------------------------
// Test 4: Password Reset Email Template
// -------------------------------------------------------------
echo "\n4. Password Reset Email Template:\n";

$testResetUrl = 'http://localhost/Online%20product%20selling%20system/reset_password.php#token=fedcba9876543210fedcba9876543210fedcba9876543210fedcba9876543210';
$resetPayload = buildPasswordResetEmail($testResetUrl);

assert_phase4(isset($resetPayload['subject'], $resetPayload['text'], $resetPayload['html']), "buildPasswordResetEmail returns subject, text, and html keys");
assert_phase4($resetPayload['subject'] === 'Reset your Vaarsa password', "Password reset email subject matches requirement");
assert_phase4(str_contains($resetPayload['text'], $testResetUrl) && str_contains($resetPayload['text'], '30 minutes'), "Plain-text fallback contains reset URL and 30-minute expiry warning");
assert_phase4(str_contains($resetPayload['html'], 'Reset My Password') && str_contains($resetPayload['html'], $testResetUrl), "Branded HTML contains 'Reset My Password' CTA link with token fragment");
assert_phase4(str_contains($resetPayload['html'], 'Click here to choose your new Vaarsa password'), "Branded HTML uses descriptive hyperlinked anchor text instead of raw URL");
assert_phase4(str_contains($resetPayload['html'], '30 minutes'), "Password reset expiration period (30 minutes) is displayed");

// -------------------------------------------------------------
// Test 5: Order Confirmation Email Template
// -------------------------------------------------------------
echo "\n5. Order Confirmation Email Template:\n";

$orderGroupId = 88001;
$orderLines = [
    [
        'product_name' => 'Organic Cold-Pressed Mustard Oil',
        'quantity' => 2,
        'unit_price' => 249.00,
        'total_price' => 249.00,
    ],
    [
        'product_name' => 'Raw Forest Honey (500g)',
        'quantity' => 1,
        'unit_price' => 380.00,
        'total_price' => 380.00,
    ],
];
$deliveryDetails = [
    'recipient_name' => 'Arun Patel',
    'address' => 'Flat 402, Green Meadows, S.G. Highway, Ahmedabad, Gujarat - 380054',
    'phone' => '9876543210',
];
$orderHistoryUrl = 'http://localhost/Online%20product%20selling%20system/my_orders.php';

$orderConfirmPayload = buildOrderConfirmationEmail($orderGroupId, $orderLines, $deliveryDetails, $orderHistoryUrl);

assert_phase4(str_contains($orderConfirmPayload['subject'], "#$orderGroupId"), "Order confirmation subject contains order group ID");
assert_phase4(str_contains($orderConfirmPayload['text'], 'Organic Cold-Pressed Mustard Oil x 2') && str_contains($orderConfirmPayload['text'], 'Raw Forest Honey (500g) x 1'), "Plain-text fallback lists all order items and quantities");
assert_phase4(str_contains($orderConfirmPayload['text'], '878.00'), "Plain-text fallback computes correct grand total (2*249 + 1*380 = 878.00)");
assert_phase4(str_contains($orderConfirmPayload['text'], 'Ahmedabad, Gujarat - 380054'), "Plain-text fallback includes delivery address");

assert_phase4(str_contains($orderConfirmPayload['html'], 'Organic Cold-Pressed Mustard Oil') && str_contains($orderConfirmPayload['html'], 'Raw Forest Honey (500g)'), "HTML email displays itemized table rows");
assert_phase4(str_contains($orderConfirmPayload['html'], '878.00'), "HTML email displays calculated grand total");
assert_phase4(str_contains($orderConfirmPayload['html'], 'Arun Patel') && str_contains($orderConfirmPayload['html'], '9876543210'), "HTML email displays recipient name and phone");
assert_phase4(str_contains($orderConfirmPayload['html'], 'View Order Details'), "HTML email includes 'View Order Details' CTA button");
assert_phase4(str_contains($orderConfirmPayload['html'], 'Click here to view your order history &amp; tracking on Vaarsa'), "HTML email includes descriptive hyperlinked anchor text");

// -------------------------------------------------------------
// Test 6: Order Status Update Email Templates
// -------------------------------------------------------------
echo "\n6. Order Status Update Email Templates:\n";

$statusTypes = [
    'shipped' => 'SHIPPED',
    'delivered' => 'DELIVERED',
    'cancelled' => 'CANCELLED',
    'payment_completed' => 'PAYMENT COMPLETED',
];

foreach ($statusTypes as $status => $expectedBadge) {
    $statusPayload = buildOrderStatusEmail($orderGroupId, $status, $orderHistoryUrl, 'Fulfillment facility dispatch notes');
    assert_phase4(str_contains($statusPayload['subject'], "#$orderGroupId"), "Status '$status' email subject includes order number");
    assert_phase4(str_contains($statusPayload['html'], $expectedBadge), "Status '$status' email renders visual badge '$expectedBadge'");
    assert_phase4(str_contains($statusPayload['html'], 'Fulfillment facility dispatch notes'), "Status '$status' email displays fulfillment note");
    assert_phase4(str_contains($statusPayload['html'], 'View Order Timeline'), "Status '$status' email renders tracking CTA button");
    assert_phase4(str_contains($statusPayload['html'], 'Click here to view your order timeline &amp; fulfillment history'), "Status '$status' email renders descriptive hyperlinked tracking anchor");
}

// -------------------------------------------------------------
// Test 7: Account Security Mailer Integration & Test Transport
// -------------------------------------------------------------
echo "\n7. Account Security Mailer Integration & Test Transport:\n";

$capturedEmails = [];
$GLOBALS['app_auth_test_mail_transport'] = static function (
    string $recipient,
    string $subject,
    string $body,
    ?string $htmlBody = null
) use (&$capturedEmails): bool {
    $capturedEmails[] = [
        'recipient' => $recipient,
        'subject' => $subject,
        'body' => $body,
        'html_body' => $htmlBody,
    ];
    return true;
};

// 7.1 Plain text test
$plainSent = appAuthSendEmail('test.customer@example.invalid', 'Plain Subject', 'Plain body content only');
assert_phase4($plainSent === true, "appAuthSendEmail delivers plain text via test transport");
assert_phase4(count($capturedEmails) === 1 && $capturedEmails[0]['html_body'] === null, "Plain text email arrives with null html_body");

// 7.2 HTML multipart test
$htmlSent = appAuthSendEmail('test.customer@example.invalid', 'HTML Subject', 'Plain text version', '<p>Rich HTML version</p>');
assert_phase4($htmlSent === true, "appAuthSendEmail delivers HTML version via test transport");
assert_phase4(count($capturedEmails) === 2 && $capturedEmails[1]['html_body'] === '<p>Rich HTML version</p>', "HTML email arrives with rich html_body captured");

// 7.3 Verification email wrapper
$capturedEmails = [];
$dummyUserToken = str_repeat('b', 64);
$verifSent = appAuthSendVerificationEmail('verify.me@example.invalid', $dummyUserToken);
assert_phase4($verifSent === true, "appAuthSendVerificationEmail executes successfully");
assert_phase4(
    count($capturedEmails) === 1 &&
    $capturedEmails[0]['subject'] === 'Verify your Vaarsa email address' &&
    str_contains($capturedEmails[0]['body'], 'verify_email.php#token=' . $dummyUserToken) &&
    str_contains((string) $capturedEmails[0]['html_body'], 'Verify My Email Address'),
    "appAuthSendVerificationEmail delivers branded HTML with token fragment"
);

// 7.4 Password reset email wrapper
$capturedEmails = [];
$dummyResetToken = str_repeat('c', 64);
$resetSent = appAuthSendPasswordResetEmail('reset.me@example.invalid', $dummyResetToken);
assert_phase4($resetSent === true, "appAuthSendPasswordResetEmail executes successfully");
assert_phase4(
    count($capturedEmails) === 1 &&
    $capturedEmails[0]['subject'] === 'Reset your Vaarsa password' &&
    str_contains($capturedEmails[0]['body'], 'reset_password.php#token=' . $dummyResetToken) &&
    str_contains((string) $capturedEmails[0]['html_body'], 'Reset My Password'),
    "appAuthSendPasswordResetEmail delivers branded HTML with token fragment"
);

// -------------------------------------------------------------
// Test 8: Order Event Email Outbox Queuing & Delivery
// -------------------------------------------------------------
echo "\n8. Order Event Email Outbox Queuing & Delivery:\n";

// Set up clean test customer and order in database
$testUsername = 'phase4-user-' . bin2hex(random_bytes(6));
$testEmail = $testUsername . '@example.invalid';
$testPasswordHash = password_hash('Phase4SecurePass!1', PASSWORD_DEFAULT);

$conn->query("INSERT INTO users (username, email, password, email_verified) VALUES ('$testUsername', '$testEmail', '$testPasswordHash', 1)");
$testUserId = (int) $conn->insert_id;

// Create test order lines
$testOrderId = random_int(800000000, 899999999);
$conn->query("INSERT INTO orders (id, order_id, user_id, product_id, product_table, unified_product_id, total_price, payment_method, payment_status, fulfillment_status, order_date, quantity, product_name_snapshot, product_image_snapshot)
              VALUES ($testOrderId, $testOrderId, $testUserId, 1, 'products', 1, 299.00, 'cod', 'pending', 'pending', NOW(), 2, 'Organic A2 Desi Cow Ghee', 'ghee.jpg')");

$conn->query("INSERT INTO cod (user_id, order_id, address, phone) VALUES ($testUserId, $testOrderId, '701 Lotus Tower, Surat, Gujarat - 395007', '9123456780')");

// 8.1 Queue order_confirmed email
$confirmKey = storeNotificationQueueOrderEmail($conn, $testUserId, $testOrderId, 'order_confirmed');
assert_phase4($confirmKey !== null && strlen($confirmKey) === 64, "storeNotificationQueueOrderEmail queues 'order_confirmed' event key");

// Verify outbox row contents
$outboxStmt = $conn->prepare("SELECT recipient_email, event_type, subject, body, html_body, delivery_status FROM order_event_email_outbox WHERE event_key = ?");
$outboxStmt->bind_param('s', $confirmKey);
$outboxStmt->execute();
$outboxRow = $outboxStmt->get_result()->fetch_assoc();
$outboxStmt->close();

assert_phase4($outboxRow !== null, "Outbox row exists for order_confirmed");
assert_phase4($outboxRow['recipient_email'] === $testEmail, "Outbox recipient_email matches customer verified email");
assert_phase4($outboxRow['event_type'] === 'order_confirmed', "Outbox event_type is 'order_confirmed'");
assert_phase4(str_contains($outboxRow['subject'], "#$testOrderId"), "Outbox subject contains order ID");
assert_phase4(str_contains($outboxRow['body'], 'Organic A2 Desi Cow Ghee') && str_contains($outboxRow['body'], '598.00'), "Outbox plain text body contains itemized order lines and total");
assert_phase4(
    $outboxRow['html_body'] !== null &&
    str_contains($outboxRow['html_body'], 'Organic A2 Desi Cow Ghee') &&
    str_contains($outboxRow['html_body'], '598.00') &&
    str_contains($outboxRow['html_body'], '#1e3822'),
    "Outbox html_body contains full branded HTML table and colors"
);
assert_phase4($outboxRow['delivery_status'] === 'queued', "Initial delivery_status is 'queued'");

// 8.2 Deliver order_confirmed email via test transport
$capturedEmails = [];
$delivered = storeNotificationDeliverOrderEmail($conn, $confirmKey);
assert_phase4($delivered === true, "storeNotificationDeliverOrderEmail successfully delivers order_confirmed email");
assert_phase4(count($capturedEmails) === 1 && $capturedEmails[0]['recipient'] === $testEmail, "Delivery routed to test recipient");
assert_phase4(str_contains((string) $capturedEmails[0]['html_body'], 'Organic A2 Desi Cow Ghee'), "Delivery passed rich html_body to transport");

// Check post-delivery outbox state
$checkStmt = $conn->prepare("SELECT delivery_status, sent_at, claimed_at FROM order_event_email_outbox WHERE event_key = ?");
$checkStmt->bind_param('s', $confirmKey);
$checkStmt->execute();
$checkRow = $checkStmt->get_result()->fetch_assoc();
$checkStmt->close();
assert_phase4($checkRow['delivery_status'] === 'sent' && $checkRow['sent_at'] !== null && $checkRow['claimed_at'] === null, "Outbox row marked 'sent' with sent_at timestamp recorded");

// 8.3 Deduplication idempotency
$duplicateKey = storeNotificationQueueOrderEmail($conn, $testUserId, $testOrderId, 'order_confirmed');
assert_phase4($duplicateKey === $confirmKey, "Repeated queueing of the same event returns identical event_key without error");
$redelivered = storeNotificationDeliverOrderEmail($conn, $confirmKey);
assert_phase4($redelivered === false, "Already sent email cannot be re-delivered");

// 8.4 Queue and deliver status update email (e.g. 'shipped')
$capturedEmails = [];
$shippedKey = storeNotificationQueueOrderEmail($conn, $testUserId, $testOrderId, 'shipped');
assert_phase4($shippedKey !== null && strlen($shippedKey) === 64, "storeNotificationQueueOrderEmail queues 'shipped' event");
$shippedDelivered = storeNotificationDeliverOrderEmail($conn, $shippedKey);
assert_phase4($shippedDelivered === true, "storeNotificationDeliverOrderEmail delivers 'shipped' status email");
assert_phase4(count($capturedEmails) === 1 && str_contains((string) $capturedEmails[0]['html_body'], 'SHIPPED'), "Shipped email was delivered with branded SHIPPED badge in html_body");

// -------------------------------------------------------------
// Test 9: Transient Delivery Failure & Exponential Retry Handling
// -------------------------------------------------------------
echo "\n9. Transient Delivery Failure & Exponential Retry Handling:\n";

$failCount = 0;
$GLOBALS['app_auth_test_mail_transport'] = static function () use (&$failCount): bool {
    $failCount++;
    return false; // simulate mail server unreachable
};

$failOrderId = random_int(900000000, 999999999);
$conn->query("INSERT INTO orders (id, order_id, user_id, product_id, product_table, unified_product_id, total_price, payment_method, payment_status, fulfillment_status, order_date, quantity, product_name_snapshot, product_image_snapshot)
              VALUES ($failOrderId, $failOrderId, $testUserId, 1, 'products', 1, 150.00, 'cod', 'pending', 'pending', NOW(), 1, 'Organic Turmeric Powder', 'turmeric.jpg')");
$conn->query("INSERT INTO cod (user_id, order_id, address, phone) VALUES ($testUserId, $failOrderId, 'Test Address', '9999999999')");

$failKey = storeNotificationQueueOrderEmail($conn, $testUserId, $failOrderId, 'order_confirmed');
assert_phase4($failKey !== null, "Queue email for transient failure test");

$failedDeliveryResult = storeNotificationDeliverOrderEmail($conn, $failKey);
assert_phase4($failedDeliveryResult === false, "Failed delivery returns false cleanly");

$failStateStmt = $conn->prepare("SELECT delivery_status, attempt_count, next_attempt_at FROM order_event_email_outbox WHERE event_key = ?");
$failStateStmt->bind_param('s', $failKey);
$failStateStmt->execute();
$failState = $failStateStmt->get_result()->fetch_assoc();

assert_phase4($failState['delivery_status'] === 'queued', "Failed delivery preserves 'queued' status for subsequent retry");
assert_phase4((int) $failState['attempt_count'] === 1, "attempt_count incremented to 1");
assert_phase4($failState['next_attempt_at'] !== null, "next_attempt_at timestamp was calculated and scheduled");

$finalAttempt = $conn->prepare(
    "UPDATE order_event_email_outbox
     SET attempt_count = 4, next_attempt_at = UTC_TIMESTAMP()
     WHERE event_key = ?"
);
$finalAttempt->bind_param('s', $failKey);
$finalAttempt->execute();
$finalAttempt->close();

assert_phase4(storeNotificationDeliverOrderEmail($conn, $failKey) === false, "Final failed delivery returns false");
$failStateStmt->execute();
$terminalState = $failStateStmt->get_result()->fetch_assoc();
$failStateStmt->close();

assert_phase4(
    $terminalState['delivery_status'] === 'failed'
    && (int) $terminalState['attempt_count'] === 5,
    "Final failed attempt is recorded in the outbox"
);
assert_phase4(
    storeNotificationDeliverOrderEmail($conn, $failKey) === false && $failCount === 2,
    "Terminally failed email is skipped on subsequent delivery attempts"
);

// Cleanup test records
$conn->query("DELETE FROM order_event_email_outbox WHERE customer_id = $testUserId");
$conn->query("DELETE FROM cod WHERE user_id = $testUserId");
$conn->query("DELETE FROM orders WHERE user_id = $testUserId");
$conn->query("DELETE FROM users WHERE id = $testUserId");

// -------------------------------------------------------------
// Test Summary
// -------------------------------------------------------------
echo "\n======================================================\n";
echo "Phase 4 Test Results: $passedCount PASSED, $failedCount FAILED\n";
echo "======================================================\n";

if ($failedCount > 0) {
    exit(1);
}
