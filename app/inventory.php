<?php

declare(strict_types=1);

/**
 * Vaarsa Inventory Management Module
 * Handles inventory quantity tracking, low-stock threshold monitoring,
 * atomic stock reservation, overselling prevention, and stock restoration.
 */

function inventorySchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }

    $result = $conn->query("SHOW COLUMNS FROM products LIKE 'stock_quantity'");
    $hasStock = $result && $result->num_rows === 1;
    if ($result) {
        $result->free();
    }

    $thresholdResult = $conn->query("SHOW COLUMNS FROM products LIKE 'low_stock_threshold'");
    $hasThreshold = $thresholdResult && $thresholdResult->num_rows === 1;
    if ($thresholdResult) {
        $thresholdResult->free();
    }

    $available = $hasStock && $hasThreshold;
    return $available;
}

/**
 * Check if the stock_movements ledger table exists.
 */
function inventoryMovementSchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }

    $res = $conn->query("SHOW TABLES LIKE 'stock_movements'");
    $available = $res && $res->num_rows === 1;
    if ($res) {
        $res->free();
    }
    return $available;
}

/**
 * Record a discrete inventory movement event into the stock_movements ledger.
 */
function inventoryRecordMovement(
    mysqli $conn,
    int $productId,
    string $movementType,
    int $quantityChange,
    int $resultingStock,
    ?string $referenceId = null,
    string $actor = 'system',
    ?string $notes = null
): bool {
    if ($productId < 1 || !inventoryMovementSchemaAvailable($conn)) {
        return false;
    }

    $validTypes = ['order_reservation', 'order_cancellation', 'manual_adjustment', 'restock', 'correction'];
    if (!in_array($movementType, $validTypes, true)) {
        return false;
    }

    $stmt = $conn->prepare(
        'INSERT INTO stock_movements (product_id, movement_type, quantity_change, resulting_stock, reference_id, actor_username, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('isissss', $productId, $movementType, $quantityChange, $resultingStock, $referenceId, $actor, $notes);
    $success = $stmt->execute();
    $stmt->close();

    return $success;
}

/**
 * Get current stock quantity and low stock threshold for a product.
 *
 * @param mysqli $conn
 * @param int $productId
 * @param bool $forUpdate Lock the row if within an active transaction
 * @return array{id: int, name: string, stock_quantity: int, low_stock_threshold: int, is_active: int}|null
 */
function inventoryGetProductStock(mysqli $conn, int $productId, bool $forUpdate = false): ?array
{
    if ($productId < 1 || !inventorySchemaAvailable($conn)) {
        return null;
    }

    $sql = 'SELECT id, name, stock_quantity, low_stock_threshold, is_active FROM products WHERE id = ?';
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($res === null) {
        return null;
    }

    return [
        'id' => (int) $res['id'],
        'name' => (string) $res['name'],
        'stock_quantity' => (int) $res['stock_quantity'],
        'low_stock_threshold' => (int) $res['low_stock_threshold'],
        'is_active' => (int) $res['is_active'],
    ];
}

/**
 * Atomically reserve stock for an item to prevent overselling.
 * Must be called within a database transaction or standalone.
 * Fails if stock_quantity < requested quantity.
 *
 * @param mysqli $conn
 * @param int $productId
 * @param int $quantity
 * @param string|null $referenceId Optional Order ID or Reference
 * @param string $actor Actor performing reservation (e.g. customer)
 * @return bool True if stock was successfully decremented, False if insufficient stock or product missing
 */
function inventoryReserveStock(mysqli $conn, int $productId, int $quantity, ?string $referenceId = null, string $actor = 'customer'): bool
{
    if ($productId < 1 || $quantity < 1 || !inventorySchemaAvailable($conn)) {
        return false;
    }

    $stmt = $conn->prepare(
        'UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?'
    );
    $stmt->bind_param('iii', $quantity, $productId, $quantity);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 1) {
        $stock = inventoryGetProductStock($conn, $productId);
        $resulting = $stock !== null ? $stock['stock_quantity'] : 0;
        inventoryRecordMovement(
            $conn,
            $productId,
            'order_reservation',
            -$quantity,
            $resulting,
            $referenceId,
            $actor,
            'Reserved for order' . ($referenceId !== null ? " #{$referenceId}" : '')
        );
        return true;
    }

    return false;
}

/**
 * Atomically restore stock for an item (e.g. upon order cancellation or refund).
 *
 * @param mysqli $conn
 * @param int $productId
 * @param int $quantity
 * @param string|null $referenceId Optional Order ID or Reference
 * @param string $actor Actor performing restoration
 * @param string|null $notes Context note
 * @return bool True if updated, False otherwise
 */
function inventoryRestoreStock(
    mysqli $conn,
    int $productId,
    int $quantity,
    ?string $referenceId = null,
    string $actor = 'system',
    ?string $notes = null
): bool {
    if ($productId < 1 || $quantity < 1 || !inventorySchemaAvailable($conn)) {
        return false;
    }

    $stmt = $conn->prepare(
        'UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?'
    );
    $stmt->bind_param('ii', $quantity, $productId);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 1) {
        $stock = inventoryGetProductStock($conn, $productId);
        $resulting = $stock !== null ? $stock['stock_quantity'] : 0;
        inventoryRecordMovement(
            $conn,
            $productId,
            'order_cancellation',
            $quantity,
            $resulting,
            $referenceId,
            $actor,
            $notes ?? ('Restored from order' . ($referenceId !== null ? " #{$referenceId}" : ''))
        );
        return true;
    }

    return false;
}

/**
 * Manually adjust or restock product inventory with full audit ledger tracking.
 */
function inventoryAdjustStockManual(
    mysqli $conn,
    int $productId,
    int $newQuantity,
    string $actor,
    string $reason = 'manual_adjustment',
    ?string $notes = null
): bool {
    if ($productId < 1 || $newQuantity < 0 || !inventorySchemaAvailable($conn)) {
        return false;
    }

    $current = inventoryGetProductStock($conn, $productId, true);
    if ($current === null) {
        return false;
    }

    $diff = $newQuantity - $current['stock_quantity'];
    if ($diff === 0) {
        return true;
    }

    $stmt = $conn->prepare('UPDATE products SET stock_quantity = ? WHERE id = ?');
    $stmt->bind_param('ii', $newQuantity, $productId);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected >= 0) {
        $movementType = $diff > 0 ? 'restock' : 'manual_adjustment';
        $finalNotes = $notes !== null && $notes !== ''
            ? "[{$reason}] {$notes}"
            : "Manual stock adjustment ({$reason}): " . ($diff > 0 ? "+{$diff}" : "{$diff}");
        inventoryRecordMovement(
            $conn,
            $productId,
            $movementType,
            $diff,
            $newQuantity,
            null,
            $actor,
            $finalNotes
        );
        return true;
    }

    return false;
}

/**
 * Query stock movement history with optional product and movement type filters.
 */
function inventoryGetMovements(
    mysqli $conn,
    ?int $productId = null,
    ?string $movementType = null,
    int $limit = 50,
    int $offset = 0
): array {
    if (!inventoryMovementSchemaAvailable($conn)) {
        return [];
    }

    $limit = max(1, min(200, $limit));
    $offset = max(0, $offset);

    $sql = 'SELECT m.id, m.product_id, p.name AS product_name, p.product_img, p.low_stock_threshold,
                   m.movement_type, m.quantity_change, m.resulting_stock, m.reference_id,
                   m.actor_username, m.notes, m.created_at
            FROM stock_movements m
            LEFT JOIN products p ON p.id = m.product_id
            WHERE 1=1';
    $types = '';
    $params = [];

    if ($productId !== null && $productId > 0) {
        $sql .= ' AND m.product_id = ?';
        $types .= 'i';
        $params[] = $productId;
    }
    if ($movementType !== null && $movementType !== '' && $movementType !== 'all') {
        $sql .= ' AND m.movement_type = ?';
        $types .= 's';
        $params[] = $movementType;
    }

    $sql .= ' ORDER BY m.id DESC LIMIT ? OFFSET ?';
    $types .= 'ii';
    $params[] = $limit;
    $params[] = $offset;

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

/**
 * Get aggregate statistics on stock movements.
 */
function inventoryGetMovementStats(mysqli $conn): array
{
    if (!inventoryMovementSchemaAvailable($conn)) {
        return [
            'total_movements' => 0,
            'restock_units' => 0,
            'reserved_units' => 0,
        ];
    }

    $res = $conn->query(
        "SELECT
            COUNT(*) AS total_movements,
            COALESCE(SUM(CASE WHEN quantity_change > 0 THEN quantity_change ELSE 0 END), 0) AS restock_units,
            COALESCE(SUM(CASE WHEN quantity_change < 0 THEN ABS(quantity_change) ELSE 0 END), 0) AS reserved_units
         FROM stock_movements"
    );

    $row = $res->fetch_assoc();
    return [
        'total_movements' => (int) ($row['total_movements'] ?? 0),
        'restock_units' => (int) ($row['restock_units'] ?? 0),
        'reserved_units' => (int) ($row['reserved_units'] ?? 0),
    ];
}

/**
 * Retrieve products that are low in stock (stock_quantity <= low_stock_threshold).
 *
 * @param mysqli $conn
 * @param int $limit
 * @return array<int, array{id: int, name: string, product_img: string, price: float, stock_quantity: int, low_stock_threshold: int, is_active: int}>
 */
function inventoryGetLowStockProducts(mysqli $conn, int $limit = 50): array
{
    if (!inventorySchemaAvailable($conn)) {
        return [];
    }

    $limit = max(1, min(200, $limit));
    $stmt = $conn->prepare(
        'SELECT id, name, product_img, price, stock_quantity, low_stock_threshold, is_active
         FROM products
         WHERE stock_quantity <= low_stock_threshold AND is_active = 1
         ORDER BY stock_quantity ASC, id ASC
         LIMIT ?'
    );
    $stmt->bind_param('i', $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $output = [];
    foreach ($rows as $r) {
        $output[] = [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'product_img' => (string) $r['product_img'],
            'price' => (float) $r['price'],
            'stock_quantity' => (int) $r['stock_quantity'],
            'low_stock_threshold' => (int) $r['low_stock_threshold'],
            'is_active' => (int) $r['is_active'],
        ];
    }

    return $output;
}

/**
 * Get aggregate inventory metrics:
 * - total_units: sum of all stock units across catalog
 * - low_stock_count: active products at or below threshold (but > 0)
 * - out_of_stock_count: active products with 0 stock
 *
 * @param mysqli $conn
 * @return array{total_units: int, low_stock_count: int, out_of_stock_count: int, active_product_count: int}
 */
function inventoryGetStockSummary(mysqli $conn): array
{
    if (!inventorySchemaAvailable($conn)) {
        return [
            'total_units' => 0,
            'low_stock_count' => 0,
            'out_of_stock_count' => 0,
            'active_product_count' => 0,
        ];
    }

    $res = $conn->query(
        "SELECT
            COALESCE(SUM(stock_quantity), 0) AS total_units,
            COALESCE(SUM(CASE WHEN stock_quantity <= low_stock_threshold AND stock_quantity > 0 AND is_active = 1 THEN 1 ELSE 0 END), 0) AS low_stock_count,
            COALESCE(SUM(CASE WHEN stock_quantity <= 0 AND is_active = 1 THEN 1 ELSE 0 END), 0) AS out_of_stock_count,
            COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_product_count
         FROM products"
    );

    $row = $res->fetch_assoc();
    return [
        'total_units' => (int) ($row['total_units'] ?? 0),
        'low_stock_count' => (int) ($row['low_stock_count'] ?? 0),
        'out_of_stock_count' => (int) ($row['out_of_stock_count'] ?? 0),
        'active_product_count' => (int) ($row['active_product_count'] ?? 0),
    ];
}
