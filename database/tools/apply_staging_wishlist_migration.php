<?php

declare(strict_types=1);

$requiredDatabase = 'o_product_task4_restore_20261022';
$currentEnvDb = getenv('DB_NAME') ?: '';
if ($currentEnvDb !== $requiredDatabase) {
    fwrite(STDERR, "REFUSED: Migration runner requires DB_NAME={$requiredDatabase}, found '{$currentEnvDb}'." . PHP_EOL);
    exit(1);
}

require_once dirname(__DIR__, 2) . '/config.php';

$activeDatabase = (string) $conn->query('SELECT DATABASE()')->fetch_row()[0];
if ($activeDatabase !== $requiredDatabase) {
    fwrite(STDERR, "REFUSED: Active database is '{$activeDatabase}', expected '{$requiredDatabase}'." . PHP_EOL);
    exit(1);
}

$migrationSqlPath = dirname(__DIR__) . '/migrations/20261025_customer_wishlist_up.sql';
if (!is_file($migrationSqlPath)) {
    fwrite(STDERR, "Missing migration file: {$migrationSqlPath}" . PHP_EOL);
    exit(1);
}

$migrationSql = file_get_contents($migrationSqlPath);
if ($migrationSql === false) {
    fwrite(STDERR, "Failed to read migration file." . PHP_EOL);
    exit(1);
}

// Execute migration
if ($conn->multi_query($migrationSql)) {
    do {
        if ($result = $conn->store_result()) {
            $result->free();
        }
    } while ($conn->more_results() && $conn->next_result());
}

if ($conn->errno) {
    fwrite(STDERR, "Migration error: " . $conn->error . PHP_EOL);
    exit(1);
}

// Verify table existence and structure
$tableCheck = $conn->query("SHOW TABLES LIKE 'customer_wishlist'");
if ($tableCheck->num_rows !== 1) {
    fwrite(STDERR, "Verification failed: customer_wishlist table was not created." . PHP_EOL);
    exit(1);
}

$columns = [];
$colRes = $conn->query("DESCRIBE customer_wishlist");
while ($row = $colRes->fetch_assoc()) {
    $columns[$row['Field']] = $row['Type'];
}

echo "SUCCESS: Applied 20261025_customer_wishlist_up.sql to {$activeDatabase}." . PHP_EOL;
echo "Verified columns: " . json_encode($columns) . PHP_EOL;
