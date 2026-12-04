<?php

declare(strict_types=1);

$config = [
    'host' => 'localhost',
    'username' => 'root',
    'password' => '',
];

// Check live DB
$live = new mysqli($config['host'], $config['username'], $config['password'], 'o_product');
$liveDb = (string) $live->query('SELECT DATABASE()')->fetch_row()[0];
$liveHasWishlist = $live->query("SHOW TABLES LIKE 'customer_wishlist'")->num_rows > 0;
$live->close();

// Check staging DB
$staging = new mysqli($config['host'], $config['username'], $config['password'], 'o_product_task4_restore_20261022');
$stagingDb = (string) $staging->query('SELECT DATABASE()')->fetch_row()[0];
$stagingHasWishlist = $staging->query("SHOW TABLES LIKE 'customer_wishlist'")->num_rows > 0;
$staging->close();

echo "Live DB ({$liveDb}) has customer_wishlist: " . ($liveHasWishlist ? "YES (UNEXPECTED!)" : "NO (100% UNTOUCHED)") . PHP_EOL;
echo "Staging DB ({$stagingDb}) has customer_wishlist: " . ($stagingHasWishlist ? "YES (MIGRATION ACTIVE)" : "NO") . PHP_EOL;
