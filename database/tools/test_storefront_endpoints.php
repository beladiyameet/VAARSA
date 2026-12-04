<?php

declare(strict_types=1);

putenv('DB_NAME=o_product_task4_restore_20261022');

// 1. Test HTML rendering
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['search' => 'almond', 'section' => 'product'];
ob_start();
require 'app/views/storefront.php';
$html = ob_get_clean();

echo "HTML Test: Rendered " . strlen($html) . " bytes." . PHP_EOL;
echo "HTML contains 'store-filter-pill': " . (strpos($html, 'store-filter-pill') !== false ? "YES" : "NO") . PHP_EOL;
echo "HTML contains 'product-pagination': " . (strpos($html, 'product-pagination') !== false ? "YES" : "NO") . PHP_EOL;

// 2. Test JSON rendering
$jsonProcess = proc_open(
    'C:\xampp\php\php.exe -r "$_SERVER[\'REQUEST_METHOD\']=\'GET\'; $_GET=[\'format\'=>\'json\', \'search\'=>\'almond\']; require \'app/views/storefront.php\';"',
    [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ],
    $pipes,
    __DIR__ . '/../../'
);

$jsonOutput = stream_get_contents($pipes[1]);
$jsonErr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($jsonProcess);

$data = json_decode($jsonOutput, true);
$isJsonValid = json_last_error() === JSON_ERROR_NONE && ($data['success'] ?? false) === true;
echo "JSON Test: Valid JSON? " . ($isJsonValid ? "YES" : "NO") . PHP_EOL;
if ($isJsonValid) {
    echo "JSON Items count: " . count($data['items']) . ", Total: " . $data['total_items'] . PHP_EOL;
}

// 3. Test Wishlist GET Endpoint
$wishlistGetProcess = proc_open(
    'C:\xampp\php\php.exe -r "$_SERVER[\'REQUEST_METHOD\']=\'GET\'; require \'wishlist_action.php\';"',
    [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ],
    $pipes2,
    __DIR__ . '/../../'
);
$wlOutput = stream_get_contents($pipes2[1]);
fclose($pipes2[1]);
fclose($pipes2[2]);
proc_close($wishlistGetProcess);

$wlData = json_decode($wlOutput, true);
echo "Wishlist GET endpoint: Valid JSON? " . (json_last_error() === JSON_ERROR_NONE ? "YES" : "NO") . PHP_EOL;
echo "Wishlist GET unauthenticated response: " . ($wlData['authenticated'] === false ? "PASS (Guest fallback)" : "FAIL") . PHP_EOL;
