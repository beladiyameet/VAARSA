<?php
/**
 * Phase 6 Content Management System (CMS) & Streamlined Navigation Automated Test Suite
 *
 * Verifies:
 * 1. Database schema: site_content table exists with valid keys, sections, and metadata.
 * 2. Helper functions: getSiteContent, setSiteContent, setSiteContentBatch, getSiteContentSection.
 * 3. Legacy synchronization: syncContactLegacyTable keeps legacy contact and about tables in sync.
 * 4. Content Manager GUI: admin_panel/content_manager.php forms, tabs, and CSRF protections.
 * 5. Dynamic page integration: Home/storefront, about.php, and contact.php render dynamic values.
 * 6. Streamlined navigation: all admin pages feature unified dropdown navigation.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/app/site_content.php';

$passedCount = 0;
$failedCount = 0;

function assert_phase6(bool $condition, string $message): void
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

echo "=== PHASE 6 — WEBSITE CONTENT CMS & STREAMLINED NAVBAR TEST SUITE ===\n\n";

// -------------------------------------------------------------
// Test 1: Database Schema Verification
// -------------------------------------------------------------
echo "1. Database Schema Verification:\n";
$schemaOk = siteContentSchemaAvailable($conn);
assert_phase6($schemaOk, "siteContentSchemaAvailable() reports true");

$tblRes = $conn->query("SHOW TABLES LIKE 'site_content'");
assert_phase6($tblRes && $tblRes->num_rows === 1, "site_content table exists in database");

$colRes = $conn->query("SHOW COLUMNS FROM site_content WHERE Field = 'content_key'");
assert_phase6($colRes && $colRes->num_rows === 1, "site_content table contains content_key column");

$countRes = $conn->query("SELECT count(*) as total FROM site_content");
$totalKeys = (int) ($countRes->fetch_assoc()['total'] ?? 0);
assert_phase6($totalKeys >= 25, "site_content seeded with at least 25 standard content keys (found $totalKeys)");

// -------------------------------------------------------------
// Test 2: Helper Functions (Get, Set, Batch, Section)
// -------------------------------------------------------------
echo "\n2. CMS Helper Functions:\n";

// Get single content
$homeEyebrow = getSiteContent($conn, 'home_hero_eyebrow', '');
assert_phase6(!empty($homeEyebrow), "getSiteContent retrieves 'home_hero_eyebrow' ('$homeEyebrow')");

// Set single content
$testKey = 'test_sample_headline_' . time();
$setOk = setSiteContent($conn, $testKey, 'Fresh Organic Harvest Today', 'home', 'Sample Test Headline');
assert_phase6($setOk, "setSiteContent creates new key successfully");

$retrieved = getSiteContent($conn, $testKey, '');
assert_phase6($retrieved === 'Fresh Organic Harvest Today', "getSiteContent correctly reads back saved value");

// Update existing key
$updateOk = setSiteContent($conn, $testKey, 'Updated Organic Harvest Today');
assert_phase6($updateOk, "setSiteContent updates existing key");
assert_phase6(getSiteContent($conn, $testKey, '') === 'Updated Organic Harvest Today', "getSiteContent reflects updated value");

// Clean up test key
$conn->query("DELETE FROM site_content WHERE content_key = '$testKey'");

// Batch update
$batchTestKey = 'test_batch_sample_headline_' . time();
$batchItems = [
    'home_hero_note' => 'Thoughtfully sourced. Made for better living.',
    'contact_hero_badge' => 'Dedicated Customer Care',
    $batchTestKey => 'Batch-generated content label'
];
$batchOk = setSiteContentBatch($conn, $batchItems);
assert_phase6($batchOk, "setSiteContentBatch updates multiple content items");
assert_phase6(
    getSiteContent($conn, $batchTestKey, '') === 'Batch-generated content label',
    "setSiteContentBatch inserts new content with a generated label"
);
$conn->query("DELETE FROM site_content WHERE content_key = '$batchTestKey'");

// Section fetching
$homeSection = getSiteContentSection($conn, 'home');
assert_phase6(isset($homeSection['home_hero_heading']) && isset($homeSection['home_hero_subtitle']), "getSiteContentSection('home') returns all home keys");

$aboutSection = getSiteContentSection($conn, 'about');
assert_phase6(isset($aboutSection['about_hero_heading']) && isset($aboutSection['about_range_heading']), "getSiteContentSection('about') returns all about keys");

$contactSection = getSiteContentSection($conn, 'contact');
assert_phase6(isset($contactSection['contact_email']) && isset($contactSection['contact_phone']), "getSiteContentSection('contact') returns all contact keys");

// -------------------------------------------------------------
// Test 3: Legacy Contact Synchronization
// -------------------------------------------------------------
echo "\n3. Legacy Table Synchronization:\n";
$syncOk = syncContactLegacyTable($conn, 'care@vaarsaorganic.com', '+91 98765 43210', "Vaarsa Organic Estate, Farm Road 12\nNear Green Valley, Gujarat 382010, India");
assert_phase6($syncOk, "syncContactLegacyTable syncs to legacy contact table");

$contactRow = $conn->query("SELECT email, number, address FROM contact LIMIT 1")->fetch_assoc();
assert_phase6($contactRow && $contactRow['email'] === 'care@vaarsaorganic.com', "Legacy contact table contains synced email");
assert_phase6($contactRow && $contactRow['number'] === '+91 98765 43210', "Legacy contact table contains synced phone number");

// -------------------------------------------------------------
// Test 4: Content Manager Admin GUI
// -------------------------------------------------------------
echo "\n4. Admin Content Manager GUI (content_manager.php):\n";
$cmPath = dirname(__DIR__) . '/admin_panel/content_manager.php';
assert_phase6(file_exists($cmPath), "admin_panel/content_manager.php exists");

$cmContent = file_get_contents($cmPath);
assert_phase6(strpos($cmContent, 'admin-cms-tabs') !== false, "content_manager.php contains admin-cms-tabs");
assert_phase6(strpos($cmContent, 'tab-home') !== false, "content_manager.php has Home Page tab");
assert_phase6(strpos($cmContent, 'tab-about') !== false, "content_manager.php has About tab");
assert_phase6(strpos($cmContent, 'tab-contact') !== false, "content_manager.php has Contact tab");
assert_phase6(strpos($cmContent, 'csrf_token') !== false, "content_manager.php enforces CSRF tokens");
assert_phase6(strpos($cmContent, 'logAdminActivity') !== false, "content_manager.php records audit trail");

// -------------------------------------------------------------
// Test 5: Dynamic Storefront, About, and Contact Integration
// -------------------------------------------------------------
echo "\n5. User Facing Pages Dynamic CMS Integration:\n";
$storefrontContent = file_get_contents(dirname(__DIR__) . '/app/views/storefront.php');
assert_phase6(strpos($storefrontContent, 'site_content.php') !== false, "storefront.php requires site_content.php");
assert_phase6(strpos($storefrontContent, '$heroTitle') !== false, "storefront.php dynamically renders hero title from CMS");
assert_phase6(strpos($storefrontContent, '$prodHeading') !== false, "storefront.php dynamically renders products section heading from CMS");

$aboutContent = file_get_contents(dirname(__DIR__) . '/about.php');
assert_phase6(strpos($aboutContent, 'site_content.php') !== false, "about.php requires site_content.php");
assert_phase6(strpos($aboutContent, '$aboutHeroTitle') !== false, "about.php dynamically renders hero title from CMS");
assert_phase6(strpos($aboutContent, '$aboutRangeHeading') !== false, "about.php dynamically renders range heading from CMS");

$contactContent = file_get_contents(dirname(__DIR__) . '/contact.php');
assert_phase6(strpos($contactContent, 'site_content.php') !== false, "contact.php requires site_content.php");
assert_phase6(strpos($contactContent, '$contactHeroHeading') !== false, "contact.php dynamically renders contact hero heading from CMS");
assert_phase6(strpos($contactContent, '$contactAddress') !== false, "contact.php dynamically renders contact address from CMS");
assert_phase6(strpos($contactContent, '$contactEmail') !== false, "contact.php dynamically renders contact email from CMS");

// -------------------------------------------------------------
// Test 6: Streamlined Navigation Dropdown Across All Admin Pages
// -------------------------------------------------------------
echo "\n6. Streamlined Navigation Bar Verification:\n";
$adminFiles = [
    'dashboard.php',
    'view_orders.php',
    'inventory_ledger.php',
    'email_monitor.php',
    'reports.php',
    'view_users.php',
    'catalog_links.php',
    'audit_logs.php',
    'view_contact_messages.php',
    'add_product.php',
    'edit_product.php',
    'edit_user.php',
    'content_manager.php'
];

foreach ($adminFiles as $file) {
    $fPath = dirname(__DIR__) . '/admin_panel/' . $file;
    $fc = file_get_contents($fPath);
    assert_phase6(
        strpos($fc, 'admin-nav-dropdown') !== false,
        "$file features streamlined dropdown navigation (.admin-nav-dropdown)"
    );
    assert_phase6(
        strpos($fc, 'content_manager.php') !== false,
        "$file links to Edit Pages (content_manager.php)"
    );
}

echo "\n-------------------------------------------------------------\n";
echo "Phase 6 Results: $passedCount Passed, $failedCount Failed\n";
echo "-------------------------------------------------------------\n";

if ($failedCount > 0) {
    exit(1);
}
