<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';

$csrfToken = sessionCsrfToken('admin_csrf_token');
$accountingSchemaAvailable = adminReportingSchemaAvailable($conn);
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!isValidSessionCsrfToken($submittedToken, 'admin_csrf_token')) {
        http_response_code(403);
        exit('Your session expired. Refresh the page and try again.');
    }

    $action = $_POST['action'] ?? '';
    $shopId = filter_input(INPUT_POST, 'shopping_id', FILTER_VALIDATE_INT);

    if ($shopId === false || $shopId === null || $shopId < 1) {
        http_response_code(400);
        exit('Select a valid Shop product.');
    }

    if ($action === 'remove') {
        $statement = $conn->prepare('DELETE FROM catalog_product_map WHERE shopping_id = ?');
        $statement->bind_param('i', $shopId);
        $statement->execute();
        $message = $statement->affected_rows === 1
            ? 'Shop product link removed. Neither product record was deleted.'
            : 'No product link existed for that Shop item.';
        $statement->close();
    } elseif ($action === 'save') {
        $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
        $identityConfirmed = ($_POST['identity_confirmed'] ?? '') === '1';
        if ($productId === false || $productId === null || $productId < 1 || !$identityConfirmed) {
            $error = 'Select a canonical product and confirm that its SKU, package size, and variant were verified.';
        } else {
            $conn->begin_transaction();
            try {
                $productStatement = $conn->prepare(
                    'SELECT id FROM products
                     WHERE id = ? AND is_active = 1 AND display_location IN (\'shopping\', \'both\')
                     FOR UPDATE'
                );
                $productStatement->bind_param('i', $productId);
                $productStatement->execute();
                $productExists = $productStatement->get_result()->num_rows === 1;
                $productStatement->close();
                if (!$productExists) {
                    throw new RuntimeException('The selected canonical product is not available.');
                }

                $shopStatement = $conn->prepare('SELECT id FROM shopping WHERE id = ? FOR UPDATE');
                $shopStatement->bind_param('i', $shopId);
                $shopStatement->execute();
                $shopExists = $shopStatement->get_result()->num_rows === 1;
                $shopStatement->close();
                if (!$shopExists) {
                    throw new RuntimeException('The Shop product no longer exists.');
                }

                $productMap = $conn->prepare('SELECT shopping_id FROM catalog_product_map WHERE product_id = ? FOR UPDATE');
                $productMap->bind_param('i', $productId);
                $productMap->execute();
                $existingMap = $productMap->get_result()->fetch_assoc();
                $productMap->close();
                if ($existingMap !== null && (int) $existingMap['shopping_id'] !== $shopId) {
                    $conn->rollback();
                    $error = 'That canonical product is already associated with another Shop entry. The one-to-one mapping was not changed.';
                } else {
                    $statement = $conn->prepare(
                        'INSERT INTO catalog_product_map (shopping_id, product_id) VALUES (?, ?)
                         ON DUPLICATE KEY UPDATE product_id = VALUES(product_id)'
                    );
                    $statement->bind_param('ii', $shopId, $productId);
                    $statement->execute();
                    $statement->close();
                    $conn->commit();
                    $message = 'Shop product link saved. It remains unavailable for purchase until its identity and approved price are verified.';
                }
            } catch (mysqli_sql_exception $databaseError) {
                $conn->rollback();
                if ((int) $databaseError->getCode() === 1062) {
                    $error = 'That canonical product is already associated with another Shop entry. The one-to-one mapping was not changed.';
                } else {
                    throw $databaseError;
                }
            } catch (RuntimeException $operationError) {
                $conn->rollback();
                $error = $operationError->getMessage();
            }
        }
    } else {
        http_response_code(400);
        exit('Invalid catalog association action.');
    }
}

$shopRows = $conn->query(
    'SELECT s.id, s.name, s.product_img, s.price, m.product_id
     FROM shopping s
     LEFT JOIN catalog_product_map m ON m.shopping_id = s.id
     ORDER BY s.id'
)->fetch_all(MYSQLI_ASSOC);
$products = $conn->query(
    'SELECT id, legacy_table, legacy_id, home_section, display_location, name, product_img, price, is_active
     FROM products
     ORDER BY home_section, name, id'
)->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shop Catalog Associations | Vaarsa Admin</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/app.css?v=20261024.4">
    <link rel="stylesheet" href="../css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
</head>
<body class="admin-page">
    <header class="admin-toolbar" role="banner">
        <a class="admin-brand" href="dashboard.php" aria-label="Vaarsa Admin Dashboard"><img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa"><span>ADMIN DESK</span></a>
        <nav aria-label="Admin navigation">
            <a href="dashboard.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
            <a href="view_orders.php"><i class="fa-solid fa-receipt"></i> Orders</a>
            <a href="inventory_ledger.php"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
            <a href="view_users.php"><i class="fa-solid fa-users"></i> Users</a>
            <a href="content_manager.php"><i class="fa-solid fa-pen-to-square"></i> Edit Pages</a>

            <div class="admin-nav-dropdown">
                <button type="button" class="admin-nav-dropdown-trigger" aria-haspopup="true">
                    <i class="fa-solid fa-sliders"></i> Operations <i class="fa-solid fa-chevron-down" style="font-size:10px; margin-left:2px;"></i>
                </button>
                <div class="admin-nav-dropdown-menu">
                         <a href="reports.php"><i class="fa-solid fa-chart-line"></i> Sales &amp; Profit</a>
                         <a href="coupons.php"><i class="fa-solid fa-ticket"></i> Coupons &amp; Discounts</a>
                         <a href="reviews.php"><i class="fa-solid fa-star"></i> Customer Reviews</a>
                         <a href="system_health.php"><i class="fa-solid fa-server"></i> System Health &amp; Backup</a>
                         <a href="admin_users.php"><i class="fa-solid fa-user-shield"></i> Admin Staff &amp; Roles</a>
                         <a href="email_monitor.php"><i class="fa-solid fa-envelope-open-text"></i> Email Monitor</a>
                         <a href="catalog_links.php" class="is-active"><i class="fa-solid fa-tags"></i> Shop Links</a>
                         <a href="view_contact_messages.php"><i class="fa-solid fa-envelope"></i> Inquiries</a>
                         <a href="audit_logs.php"><i class="fa-solid fa-clock-rotate-left"></i> Audit Logs</a>
                    </div>
            </div>

            <a href="../Home.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Store</a>
            <a href="logout.php" class="admin-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Sign out</a>
        </nav>
    </header>
    <main class="admin-content">
        <div class="admin-page-heading">
            <div><p class="admin-kicker"><i class="fa-solid fa-link"></i> Catalog management</p><h1>Shop product associations</h1>
                <p>This action links a legacy Shop row to its canonical catalog product; it does not merge or delete either product. The link alone does not verify identity or approve a price. A Shop item remains unavailable for purchase until supplier or inventory evidence confirms the matching SKU, exact package quantity, variant/source, and approved price, and its ID is explicitly allowlisted in <code>app/catalog.php</code>.</p>
            </div>
            <div><a href="dashboard.php" class="button"><i class="fa-solid fa-arrow-left"></i> Back to dashboard</a></div>
        </div>
        <?php if ($message !== ''): ?><p role="status"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <div class="admin-table-wrap" role="region" aria-label="Shop catalog associations" tabindex="0">
            <table>
                <thead><tr><th>Shop item</th><th>Canonical product</th><th>Link controls</th></tr></thead>
                <tbody>
                <?php foreach ($shopRows as $shop): ?>
                    <tr>
                        <td>
                            <strong style="font-size: 15px; color: var(--adm-ink); display: block; margin-bottom: 4px;"><?php echo htmlspecialchars($shop['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <span class="admin-chip-link--phone" style="font-size: 11px; padding: 2px 8px; border-radius: 999px;">Shop ID #<?php echo (int) $shop['id']; ?></span>
                            <small style="display: block; color: var(--adm-muted); margin-top: 4px;">Content price: ₹<?php echo number_format((float) $shop['price'], 2); ?> (not used for checkout)</small>
                        </td>
                        <td>
                            <form method="post" id="mapping-<?php echo (int) $shop['id']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="shopping_id" value="<?php echo (int) $shop['id']; ?>">
                                <input type="hidden" name="action" value="save">
                                <label class="store-visually-hidden" for="product-<?php echo (int) $shop['id']; ?>">Canonical product</label>
                                <select id="product-<?php echo (int) $shop['id']; ?>" name="product_id" required>
                                    <option value="">Select verified canonical product...</option>
                                    <?php foreach ($products as $product): ?>
                                        <option value="<?php echo (int) $product['id']; ?>" <?php echo (int) $shop['product_id'] === (int) $product['id'] ? 'selected' : ''; ?> <?php echo ((int) $product['is_active'] === 1 && in_array($product['display_location'], ['shopping', 'both'], true)) ? '' : 'disabled'; ?>>
                                            <?php echo htmlspecialchars($product['name'] . ' · ₹' . $product['price'] . ' · ' . $product['display_location'] . ($product['legacy_table'] === null ? '' : ' · ' . $product['legacy_table'] . ':' . $product['legacy_id']) . ((int) $product['is_active'] === 1 ? '' : ' · archived'), ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <label class="admin-association-confirm"><input type="checkbox" name="identity_confirmed" value="1" required> <span><i class="fa-solid fa-shield-check"></i> I verified the matching SKU, exact package quantity/unit, variant/grade/source, and approved price using supplier or inventory evidence.</span></label>
                            </form>
                        </td>
                        <td>
                            <div class="admin-table-actions">
                                <button type="submit" form="mapping-<?php echo (int) $shop['id']; ?>" class="button"><i class="fa-solid fa-floppy-disk"></i> Save link</button>
                                <?php if ($shop['product_id'] !== null): ?>
                                    <form method="post" style="display:inline; margin:0;" onsubmit="return confirm('Remove only the link between this Shop item and its canonical product? Neither product will be deleted.');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="shopping_id" value="<?php echo (int) $shop['id']; ?>">
                                        <input type="hidden" name="action" value="remove">
                                        <button type="submit" class="button button--danger"><i class="fa-solid fa-link-slash"></i> Remove</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
