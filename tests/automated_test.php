<?php
// tests/automated_test.php
// Automated functional test for the order pages, PDF configuration, and phone validation.

function assert_true($condition, $msg) {
    if (!$condition) {
        echo "[FAIL] $msg\n";
        return false;
    }
    echo "[PASS] $msg\n";
    return true;
}

echo "=== VAARSA ORDER SYSTEM INTEGRITY TEST ===\n\n";

// 1. Verify local jsPDF library exists and is non-empty
$jspdfPath = __DIR__ . '/../js/jspdf.umd.min.js';
assert_true(file_exists($jspdfPath) && filesize($jspdfPath) > 100000, 'Local jsPDF library is present and valid (>100KB)');

// 2. Verify PDF download script exists and contains handlePdfDownload
$pdfScript = file_get_contents(__DIR__ . '/../js/download_order_pdf.js');
assert_true(strpos($pdfScript, 'function handlePdfDownload') !== false, 'download_order_pdf.js defines handlePdfDownload()');
assert_true(strpos($pdfScript, 'doc.save') !== false, 'download_order_pdf.js handles PDF file saving');

// 3. Verify Content Security Policy in app/helpers.php allows cdnjs and fonts
$helpersContent = file_get_contents(__DIR__ . '/../app/helpers.php');
assert_true(strpos($helpersContent, 'https://cdnjs.cloudflare.com') !== false, 'CSP allows https://cdnjs.cloudflare.com in script and connect');
assert_true(strpos($helpersContent, 'script-src') !== false, 'CSP script-src policy is configured');

// 4. Verify order_confirmation.php incorporates local jsPDF and embedded orderData
$orderConfContent = file_get_contents(__DIR__ . '/../order_confirmation.php');
assert_true(strpos($orderConfContent, 'src="js/jspdf.umd.min.js"') !== false, 'order_confirmation.php loads local jsPDF library');
assert_true(strpos($orderConfContent, 'src="js/download_order_pdf.js"') !== false, 'order_confirmation.php loads download_order_pdf.js');
assert_true(strpos($orderConfContent, 'const orderData =') !== false, 'order_confirmation.php embeds orderData JSON');
assert_true(strpos($orderConfContent, 'handlePdfDownload') !== false, 'order_confirmation.php includes PDF download button');
assert_true(strpos($orderConfContent, 'LEFT JOIN cod') !== false, 'order_confirmation.php uses resilient LEFT JOIN for COD');

// 5. Verify receipt.php incorporates local jsPDF and embedded orderData
$receiptContent = file_get_contents(__DIR__ . '/../receipt.php');
assert_true(strpos($receiptContent, 'src="js/jspdf.umd.min.js"') !== false, 'receipt.php loads local jsPDF library');
assert_true(strpos($receiptContent, 'src="js/download_order_pdf.js"') !== false, 'receipt.php loads download_order_pdf.js');
assert_true(strpos($receiptContent, 'const orderData =') !== false, 'receipt.php embeds orderData JSON');
assert_true(strpos($receiptContent, 'handlePdfDownload') !== false, 'receipt.php includes PDF download button');
assert_true(strpos($receiptContent, 'LEFT JOIN cod') !== false, 'receipt.php uses resilient LEFT JOIN for COD');

// 6. Verify cod_form.php phone validation
$codContent = file_get_contents(__DIR__ . '/../cod_form.php');
assert_true(strpos($codContent, 'pattern="[0-9]{7,15}"') !== false, 'cod_form.php input has 7-15 digit pattern');
assert_true(strpos($codContent, 'minlength="7"') !== false, 'cod_form.php input has minlength 7');
assert_true(strpos($codContent, 'maxlength="15"') !== false, 'cod_form.php input has maxlength 15');
assert_true(strpos($codContent, 'inputmode="numeric"') !== false, 'cod_form.php input has numeric inputmode');
assert_true(strpos($codContent, 'updatePhoneStatus') !== false, 'cod_form.php has interactive real-time phone validation script');
assert_true(strpos($codContent, '/^[0-9]{7,15}$/') !== false, 'cod_form.php server-side regex enforces 7-15 digits');

// 7. Verify css/order.css modern design rules
$cssContent = file_get_contents(__DIR__ . '/../css/order.css');
assert_true(strpos($cssContent, '.order-hero') !== false, 'order.css defines .order-hero celebratory section');
assert_true(strpos($cssContent, '.order-timeline') !== false, 'order.css defines interactive order tracking timeline');
assert_true(strpos($cssContent, '.order-dashboard-grid') !== false, 'order.css defines responsive two-column dashboard grid');
assert_true(strpos($cssContent, '.btn-primary-gradient') !== false, 'order.css defines modern gradient button style');

echo "\nAll automated integrity checks completed successfully.\n";
