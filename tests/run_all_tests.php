<?php
// tests/run_all_tests.php
declare(strict_types=1);

$tests = [
    'tests/rate_limiter_test.php',
    'tests/admin_test.php',
    'tests/phase8_shipping_returns_support_test.php',
    'tests/phase7_governance_reviews_coupons_test.php',
    'tests/phase6_content_cms_test.php',
    'tests/phase5_operational_utilities_test.php',
    'tests/phase4_branded_emails_test.php',
    'tests/phase3_admin_inventory_test.php',
    'tests/phase2_customer_dashboard_test.php',
    'tests/phase1_smart_shopping_test.php',
    'tests/phase6_secure_checkout_test.php',
    'tests/phase10_e2e_lifecycle_test.php',
    'tests/automated_test.php',
    'tests/deployment_security_test.php'
];

$phpExe = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : (file_exists('C:\\xampp\\php\\php.exe') ? 'C:\\xampp\\php\\php.exe' : 'php');
$allPassed = true;

echo "========================================================\n";
echo "        RUNNING COMPREHENSIVE VAARSA TEST SUITE         \n";
echo "========================================================\n\n";

foreach ($tests as $index => $testFile) {
    echo "--------------------------------------------------------\n";
    echo "Suite " . ($index + 1) . "/" . count($tests) . ": $testFile\n";
    echo "--------------------------------------------------------\n";
    $cmd = escapeshellcmd($phpExe) . ' ' . escapeshellarg(dirname(__DIR__) . '/' . $testFile);
    passthru($cmd, $exitCode);
    if ($exitCode !== 0) {
        echo "\n[FAIL] Test suite failed: $testFile (exit code: $exitCode)\n";
        $allPassed = false;
        break;
    }
    echo "\n";
}

if (!$allPassed) {
    echo "\nTEST SUITE RUN FAILED!\n";
    exit(1);
}

echo "========================================================\n";
echo ">>> SUCCESS: ALL " . count($tests) . " TEST SUITES PASSED (100% PASS RATE) <<<\n";
echo "========================================================\n";
exit(0);
