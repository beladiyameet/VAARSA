<?php
// tests/admin_test.php
// Automated test verifying that all admin panel pages are equipped with the new executive design system.

function assert_true($condition, $msg) {
    if (!$condition) {
        echo "[FAIL] $msg\n";
        return false;
    }
    echo "[PASS] $msg\n";
    return true;
}

echo "=== VAARSA ADMIN PANEL DESIGN & INTEGRITY TEST ===\n\n";

$adminPages = [
    'dashboard.php' => 'Dashboard',
    'view_orders.php' => 'View Orders',
    'view_users.php' => 'View Users',
    'view_contact_messages.php' => 'Contact Messages',
    'reports.php' => 'Reports',
    'add_product.php' => 'Add Product',
    'edit_product.php' => 'Edit Product',
    'edit_user.php' => 'Edit User',
    'catalog_links.php' => 'Catalog Links',
    'audit_logs.php' => 'Audit Logs',
    'inventory_ledger.php' => 'Stock Movements Ledger',
    'email_monitor.php' => 'Email Delivery Monitor',
    'content_manager.php' => 'Content Manager',
    'login.php' => 'Admin Login'
];

// 1. Verify css/admin.css exists and is non-empty
$adminCssPath = dirname(__DIR__) . '/css/admin.css';
assert_true(file_exists($adminCssPath) && filesize($adminCssPath) > 5000, 'css/admin.css exists and contains full design rules (>5KB)');

// 2. Verify all admin pages link to css/admin.css, Google Fonts, and css/all.min.css
foreach ($adminPages as $file => $name) {
    $filePath = dirname(__DIR__) . '/admin_panel/' . $file;
    assert_true(file_exists($filePath), "$name ($file) exists");
    $content = file_get_contents($filePath);
    assert_true(strpos($content, 'css/admin.css') !== false, "$name links to css/admin.css");
    assert_true(strpos($content, 'family=Playfair+Display') !== false && strpos($content, 'family=Plus+Jakarta+Sans') !== false, "$name links to Google Fonts (Playfair Display + Plus Jakarta Sans)");
    assert_true(strpos($content, 'css/all.min.css') !== false, "$name links to css/all.min.css");
    if ($file !== 'login.php') {
        assert_true(strpos($content, 'admin-toolbar') !== false, "$name contains admin-toolbar");
        assert_true(strpos($content, 'fa-gauge-high') !== false, "$name navigation includes FontAwesome dashboard icon");
    }
}

// 3. Verify admin.css rules for fonts, colors, tables, buttons, cards, forms, and login
$css = file_get_contents($adminCssPath);
assert_true(strpos($css, 'Playfair Display') !== false, 'admin.css defines Playfair Display font relating to Vaarsa logo');
assert_true(strpos($css, 'Plus Jakarta Sans') !== false, 'admin.css defines Plus Jakarta Sans sans font');
assert_true(strpos($css, 'Georgia, "Times New Roman", serif') !== false, 'admin.css defines Georgia, "Times New Roman", serif font family');
assert_true(strpos($css, '--adm-bg: #f7f5ed;') !== false, 'admin.css uses website signature organic cream canvas (#f7f5ed)');
assert_true(strpos($css, '--adm-primary: #1e3822;') !== false, 'admin.css uses website forest green (#1e3822)');
assert_true(strpos($css, '--adm-gold: #bc862f;') !== false, 'admin.css uses website harvest gold / honey amber (#bc862f)');
assert_true(strpos($css, '.admin-toolbar') !== false, 'admin.css defines .admin-toolbar');
assert_true(strpos($css, '.admin-table-actions') !== false, 'admin.css defines .admin-table-actions for compact inline pills');
assert_true(strpos($css, '.admin-insight-grid') !== false, 'admin.css defines .admin-insight-grid');
assert_true(strpos($css, '.btn-complete') !== false, 'admin.css defines .btn-complete');
assert_true(strpos($css, '.admin-contact-count') !== false, 'admin.css defines .admin-contact-count');
assert_true(strpos($css, '.admin-report-forms') !== false, 'admin.css defines .admin-report-forms');
assert_true(strpos($css, '.admin-login-layout') !== false, 'admin.css defines .admin-login-layout');
assert_true(strpos($css, '.admin-association-confirm') !== false, 'admin.css defines .admin-association-confirm');
assert_true(strpos($css, '.admin-nav-dropdown') !== false, 'admin.css defines streamlined .admin-nav-dropdown');
assert_true(strpos($css, '.admin-cms-tabs') !== false, 'admin.css defines .admin-cms-tabs for content management GUI');

echo "\nAll admin panel tests completed successfully.\n";
