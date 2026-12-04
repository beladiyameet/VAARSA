<?php

declare(strict_types=1);

const VERIFIED_SHOPPING_PRODUCT_IDS = [1, 2, 3, 4, 5, 6, 7];

function catalogDisplayLocationIncludes(string $displayLocation, string $section): bool
{
    if (!in_array($displayLocation, ['home', 'shopping', 'both'], true)) {
        return false;
    }

    return $displayLocation === 'both' || $displayLocation === $section;
}

function catalogDisplayImagePath(string $imagePath): string
{
    $imagePath = str_replace('\\', '/', trim($imagePath));
    $projectRoot = realpath(APP_ROOT);
    $resolvedPath = $projectRoot === false
        ? false
        : realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imagePath));
    $rootPrefix = $projectRoot === false ? '' : rtrim($projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    if (
        $imagePath === '' ||
        $resolvedPath === false ||
        $rootPrefix === '' ||
        !str_starts_with(strtolower($resolvedPath), strtolower($rootPrefix))
    ) {
        return 'img/vaarsa-logo.png';
    }

    return $imagePath;
}

function catalogUnitCostSchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available === null) {
        $result = $conn->query("SHOW COLUMNS FROM products LIKE 'unit_cost'");
        $available = $result->num_rows === 1;
        $result->free();
    }

    return $available;
}

function catalogProduct(mysqli $conn, string $source, int $sourceId, bool $lock = false): ?array
{
    if ($sourceId < 1) {
        return null;
    }

    $unitCostColumn = catalogUnitCostSchemaAvailable($conn);
    if ($source === 'products') {
        $statement = $conn->prepare(
            'SELECT id, product_img, name, price, real_price, ' . ($unitCostColumn ? 'unit_cost' : 'NULL AS unit_cost') . ', home_section, display_location
             FROM products WHERE id = ? AND is_active = 1 AND display_location IN (\'home\', \'both\')' . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->bind_param('i', $sourceId);
    } elseif ($source === 'product' || $source === 'product_2') {
        $statement = $conn->prepare(
            'SELECT p.id, p.product_img, p.name, p.price, p.real_price, ' . ($unitCostColumn ? 'p.unit_cost' : 'NULL AS unit_cost') . ', p.home_section, p.display_location
             FROM product_legacy_map m
             JOIN products p ON p.id = m.product_id
             WHERE m.old_table = ? AND m.old_id = ? AND p.is_active = 1
               AND p.display_location IN (\'home\', \'both\')' . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->bind_param('si', $source, $sourceId);
    } elseif ($source === 'shopping') {
        if (!in_array($sourceId, VERIFIED_SHOPPING_PRODUCT_IDS, true)) {
            return null;
        }

        $statement = $conn->prepare(
            'SELECT p.id, p.product_img, p.name, p.price, p.real_price, ' . ($unitCostColumn ? 'p.unit_cost' : 'NULL AS unit_cost') . ', p.home_section, p.display_location,
                    s.id AS shop_id, s.name AS shop_name, s.product_img AS shop_image
             FROM catalog_product_map m
             JOIN shopping s ON s.id = m.shopping_id
             JOIN products p ON p.id = m.product_id
             WHERE s.id = ? AND p.is_active = 1
               AND p.display_location IN (\'shopping\', \'both\')' . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->bind_param('i', $sourceId);
    } else {
        return null;
    }

    $statement->execute();
    $product = $statement->get_result()->fetch_assoc() ?: null;
    $statement->close();

    if ($product === null) {
        return null;
    }
    $displaySection = $source === 'shopping' ? 'shopping' : 'home';
    if (!catalogDisplayLocationIncludes((string) ($product['display_location'] ?? ''), $displaySection)) {
        return null;
    }
    if (
        !isset($product['price']) ||
        !is_numeric($product['price']) ||
        (float) $product['price'] <= 0 ||
        !is_string($product['name']) ||
        trim($product['name']) === '' ||
        !is_string($product['product_img']) ||
        trim($product['product_img']) === '' ||
        ($source === 'shopping' && (
            !is_string($product['shop_name']) ||
            trim($product['shop_name']) === '' ||
            !is_string($product['shop_image']) ||
            trim($product['shop_image']) === ''
        ))
    ) {
        return null;
    }

    $product['id'] = (int) $product['id'];
    $product['table'] = 'products';
    $product['display_source'] = $source === 'shopping' ? 'shopping' : 'products';
    $product['display_source_id'] = $source === 'shopping' ? (int) $product['shop_id'] : $product['id'];
    $product['display_name'] = $source === 'shopping' ? $product['shop_name'] : $product['name'];
    $product['display_image'] = catalogDisplayImagePath($source === 'shopping' ? $product['shop_image'] : $product['product_img']);

    return $product;
}

function catalogRecordOrderCostSnapshot(mysqli $conn, int $orderLineId, ?string $unitCost): void
{
    if ($unitCost === null) {
        return;
    }
    if ($orderLineId < 1 || preg_match('/\A(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?\z/', $unitCost) !== 1) {
        throw new RuntimeException('The catalog unit cost is invalid.');
    }
    if ((int) $conn->query('SELECT @@in_transaction')->fetch_row()[0] !== 1) {
        throw new RuntimeException('Order cost snapshots must be recorded in the checkout transaction.');
    }

    $recordedBy = 'system:checkout';
    $statement = $conn->prepare(
        'INSERT INTO order_line_cost_snapshots (order_line_id, unit_cost, recorded_by) VALUES (?, ?, ?)'
    );
    $statement->bind_param('iss', $orderLineId, $unitCost, $recordedBy);
    $statement->execute();
    $statement->close();
}

function catalogCartItem(mysqli $conn, array $item, bool $lock = false): ?array
{
    $source = (string) ($item['table'] ?? ($item['product_table'] ?? ''));
    $sourceId = filter_var($item['id'] ?? ($item['product_id'] ?? null), FILTER_VALIDATE_INT);
    if ($source === '' || $sourceId === false || $sourceId === null || $sourceId < 1) {
        return null;
    }

    if ($source === 'products' && ($item['display_source'] ?? '') === 'shopping') {
        $shopId = filter_var($item['display_source_id'] ?? null, FILTER_VALIDATE_INT);
        $shopProduct = $shopId !== false && $shopId !== null
            ? catalogProduct($conn, 'shopping', (int) $shopId, $lock)
            : null;
        if ($shopProduct === null || $shopProduct['id'] !== (int) $sourceId) {
            return null;
        }
        return $shopProduct;
    }

    return catalogProduct($conn, $source, (int) $sourceId, $lock);
}

function normalizeCatalogCart(mysqli $conn, array $cart): array
{
    $normalized = [];
    foreach ($cart as $item) {
        if (!is_array($item)) {
            $normalized[] = ['catalog_available' => false, 'quantity' => 0];
            continue;
        }

        $product = catalogCartItem($conn, $item);
        if ($product === null) {
            $item['catalog_available'] = false;
            $normalized[] = $item;
            continue;
        }

        $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
        $item['id'] = $product['id'];
        $item['table'] = 'products';
        $item['name'] = $product['display_name'];
        $item['product_img'] = $product['display_image'];
        $item['price'] = $product['price'];
        $item['real_price'] = $product['real_price'];
        $item['display_source'] = $product['display_source'];
        $item['display_source_id'] = $product['display_source_id'];
        $item['catalog_available'] = $quantity !== false && $quantity !== null && $quantity > 0 && $quantity <= 100;

        if ($item['catalog_available']) {
            $key = implode(':', [
                (int) $item['id'],
                (string) $item['display_source'],
                (int) $item['display_source_id'],
            ]);
            foreach ($normalized as $existingIndex => $existingItem) {
                if (
                    ($existingItem['catalog_key'] ?? '') === $key &&
                    ($existingItem['catalog_available'] ?? false) &&
                    (int) $existingItem['quantity'] + (int) $item['quantity'] <= 100
                ) {
                    $normalized[$existingIndex]['quantity'] += (int) $item['quantity'];
                    continue 2;
                }
            }
            $item['catalog_key'] = $key;
        }
        $normalized[] = $item;
    }

    return $normalized;
}
