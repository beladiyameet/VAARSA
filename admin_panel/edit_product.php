<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';
require_once dirname(__DIR__) . '/app/catalog.php';
require_once dirname(__DIR__) . '/app/store_notifications.php';
require_once dirname(__DIR__) . '/app/inventory.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';

$unitCostAvailable = catalogUnitCostSchemaAvailable($conn);
$inventoryAvailable = inventorySchemaAvailable($conn);
$csrfToken = sessionCsrfToken('admin_csrf_token');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$legacyTable = $_GET['table'] ?? null;
if ($id === false || $id === null || $id < 1 || ($legacyTable !== null && (!is_string($legacyTable) || !in_array($legacyTable, ['product', 'product_2'], true)))) {
     http_response_code(400);
     exit('Invalid product selection.');
}

if ($legacyTable !== null) {
     $idStatement = $conn->prepare('SELECT product_id FROM product_legacy_map WHERE old_table = ? AND old_id = ?');
     $idStatement->bind_param('si', $legacyTable, $id);
     $idStatement->execute();
     $mappedProduct = $idStatement->get_result()->fetch_assoc();
     $idStatement->close();
     $id = $mappedProduct === null ? 0 : (int) $mappedProduct['product_id'];
}

$statement = $conn->prepare(
     'SELECT id, legacy_table, home_section, display_location, product_img, name, price, real_price, ' .
          ($unitCostAvailable ? 'unit_cost, ' : 'NULL AS unit_cost, ') .
          ($inventoryAvailable ? 'stock_quantity, low_stock_threshold' : '50 AS stock_quantity, 10 AS low_stock_threshold') .
          ' FROM products WHERE id = ?'
);
$statement->bind_param('i', $id);
$statement->execute();
$product = $statement->get_result()->fetch_assoc();
$statement->close();

if (!$product) {
     http_response_code(404);
     exit('Product not found.');
}

$shopStatement = $conn->prepare(
     'SELECT s.id, b.li1 AS benefit1, b.li2 AS benefit2, b.li3 AS benefit3, b.li4 AS benefit4, b.li5 AS benefit5,
             d.li1 AS description1, d.li2 AS description2, d.li3 AS description3
      FROM catalog_product_map m
      JOIN shopping s ON s.id = m.shopping_id
      LEFT JOIN shopping_benefits b ON b.id = s.id
      LEFT JOIN shopping_description d ON d.id = s.id
      WHERE m.product_id = ?'
);
$shopStatement->bind_param('i', $id);
$shopStatement->execute();
$shop = $shopStatement->get_result()->fetch_assoc();
$shopStatement->close();

$benefits = [];
for ($index = 1; $index <= 5; $index++) {
     $benefits[] = is_string($shop['benefit' . $index] ?? null) ? $shop['benefit' . $index] : '';
}
$descriptions = [];
for ($index = 1; $index <= 3; $index++) {
     $descriptions[] = is_string($shop['description' . $index] ?? null) ? $shop['description' . $index] : '';
}
$displayLocations = ['home', 'shopping', 'both'];
$homeSections = ['product', 'product_2'];
$error = '';
$formName = (string) ($product['name'] ?? '');
$formDisplayLocation = $product['display_location'];
$formHomeSection = $product['home_section'];
$formPrice = (string) $product['price'];
$formRealPrice = (string) ($product['real_price'] ?? '');
$formUnitCost = (string) ($product['unit_cost'] ?? '');
$formStockQuantity = (string) ($product['stock_quantity'] ?? 50);
$formLowStockThreshold = (string) ($product['low_stock_threshold'] ?? 10);
$formClearBlankDetails = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
     if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
          http_response_code(403);
          exit('Your session expired. Refresh the page and try again.');
     }

     $name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
     $displayLocation = $_POST['display_location'] ?? '';
     $homeSection = $_POST['home_section'] ?? $product['home_section'];
     $priceValue = $_POST['price'] ?? null;
     $price = is_string($priceValue) ? filter_var($priceValue, FILTER_VALIDATE_FLOAT) : false;
     $realPriceValue = $_POST['real_price'] ?? '';
     $realPrice = is_string($realPriceValue) && trim($realPriceValue) !== ''
          ? filter_var($realPriceValue, FILTER_VALIDATE_FLOAT)
          : (is_numeric($product['real_price']) ? (float) $product['real_price'] : $price);
     $unitCostValue = $_POST['unit_cost'] ?? '';
     $unitCost = !$unitCostAvailable
          ? null
          : (is_string($unitCostValue) && trim($unitCostValue) !== ''
               ? adminReportingMoney($unitCostValue, true)
               : (is_string($unitCostValue) ? null : false));
     $stockQuantityValue = $_POST['stock_quantity'] ?? $formStockQuantity;
     $stockQuantity = filter_var($stockQuantityValue, FILTER_VALIDATE_INT);
     $lowStockThresholdValue = $_POST['low_stock_threshold'] ?? $formLowStockThreshold;
     $lowStockThreshold = filter_var($lowStockThresholdValue, FILTER_VALIDATE_INT);
     $clearBlankDetails = ($_POST['clear_blank_shop_details'] ?? '') === '1';
     $formClearBlankDetails = $clearBlankDetails;
     $formName = $name;
     $formDisplayLocation = is_string($displayLocation) ? $displayLocation : '';
     $formHomeSection = is_string($homeSection) ? $homeSection : '';
     $formPrice = is_string($priceValue) ? $priceValue : '';
     $formRealPrice = is_string($realPriceValue) ? $realPriceValue : '';
     $formUnitCost = is_string($unitCostValue) ? $unitCostValue : '';
     $formStockQuantity = is_string($stockQuantityValue) ? $stockQuantityValue : '';
     $formLowStockThreshold = is_string($lowStockThresholdValue) ? $lowStockThresholdValue : '';

     if (!is_string($displayLocation) || !in_array($displayLocation, $displayLocations, true)) {
          $error = 'Select Home only, Shopping only, or Both.';
     } elseif (!is_string($homeSection) || !in_array($homeSection, $homeSections, true)) {
          if ($displayLocation === 'shopping') {
               $homeSection = $product['home_section'];
          } else {
               $error = 'Select a valid Home collection for this product.';
          }
     }

     if ($error === '' && ($name === '' || strlen($name) > 100)) {
          $error = 'Enter a product name with 100 characters or fewer.';
     } elseif (
          $error === '' &&
          ($price === false || $price === null || $price <= 0 || $price >= 100000000)
     ) {
          $error = 'Enter a positive selling price below 100,000,000.';
     } elseif (
          $error === '' &&
          ($realPrice === false || $realPrice === null || $realPrice < 0 || $realPrice >= 100000000)
     ) {
          $error = 'Enter a valid optional comparison price.';
     } elseif ($error === '' && $unitCost === false) {
          $error = 'Enter a non-negative purchase unit cost below 100,000,000, or leave it blank if unknown.';
     } elseif ($error === '' && $inventoryAvailable && ($stockQuantity === false || $stockQuantity < 0 || $lowStockThreshold === false || $lowStockThreshold < 0)) {
          $error = 'Enter a valid non-negative integer for stock quantity and low stock threshold.';
     }

     $parseLines = static function ($postedLines, array $existingLines, int $maximum, int $maxLength, bool $clearBlank, string $label, ?string &$lineError): array {
          if (!is_array($postedLines) || count($postedLines) > $maximum) {
               $lineError = 'Enter no more than ' . $maximum . ' ' . $label . '.';
               return $existingLines;
          }
          $values = [];
          for ($index = 0; $index < $maximum; $index++) {
               if (!array_key_exists($index, $postedLines)) {
                    $value = $existingLines[$index] ?? '';
               } elseif (!is_string($postedLines[$index])) {
                    $lineError = 'Shop details must be plain text.';
                    $value = $existingLines[$index] ?? '';
               } else {
                    $submittedValue = trim($postedLines[$index]);
                    $value = $submittedValue === '' && !$clearBlank
                         ? ($existingLines[$index] ?? '')
                         : $submittedValue;
               }
               if (strlen($value) > $maxLength) {
                    $lineError = 'Keep each ' . rtrim($label, 's') . ' to ' . $maxLength . ' characters or fewer.';
               }
               $values[] = $value;
          }
          return $values;
     };

     $lineError = null;
     $benefits = $parseLines($_POST['benefits'] ?? [], $benefits, 5, 300, $clearBlankDetails, 'benefits', $lineError);
     $descriptions = $parseLines($_POST['descriptions'] ?? [], $descriptions, 3, 500, $clearBlankDetails, 'descriptions', $lineError);
     if ($error === '' && $lineError !== null) {
          $error = $lineError;
     }

     $imagePath = $product['product_img'];
     $newUploadPath = null;
     if ($error === '' && isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
          $temporaryUpload = is_string($_FILES['image']['tmp_name']) ? $_FILES['image']['tmp_name'] : '';
          if (
               $_FILES['image']['error'] !== UPLOAD_ERR_OK ||
               $temporaryUpload === '' ||
               !is_uploaded_file($temporaryUpload)
          ) {
               $error = 'Choose a valid image upload smaller than 5 MB.';
          } else {
               $uploadSize = filesize($temporaryUpload);
               if ($uploadSize === false || $uploadSize > 5 * 1024 * 1024) {
                    $error = 'Choose an image smaller than 5 MB.';
               } else {
                    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryUpload);
                    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                    if (!is_string($mime) || !isset($extensions[$mime])) {
                         $error = 'Upload a JPG, PNG, or WebP image.';
                    } else {
                         $filename = bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
                         $uploadPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . $filename;
                         if (!move_uploaded_file($temporaryUpload, $uploadPath)) {
                              $error = 'The image could not be saved.';
                         } else {
                              $imagePath = 'img/' . $filename;
                              $newUploadPath = $uploadPath;
                         }
                    }
               }
          }
     }

     if ($error === '') {
          $benefitsHtml = implode('', array_map(
               static fn(string $value): string => '<li>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</li>',
               array_values(array_filter($benefits, static fn(string $value): bool => $value !== ''))
          ));
          $descriptionsHtml = implode('', array_map(
               static fn(string $value): string => '<li>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</li>',
               array_values(array_filter($descriptions, static fn(string $value): bool => $value !== ''))
          ));
          $transactionStarted = false;
          try {
               $conn->begin_transaction();
               $transactionStarted = true;

               $lockProduct = $conn->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE');
               $lockProduct->bind_param('i', $id);
               $lockProduct->execute();
               $productStillExists = $lockProduct->get_result()->num_rows === 1;
               $lockProduct->close();
               if (!$productStillExists) {
                    throw new RuntimeException('The selected product no longer exists.');
               }

               if ($inventoryAvailable && $unitCostAvailable) {
                    $update = $conn->prepare(
                         'UPDATE products SET home_section = ?, display_location = ?, name = ?, price = ?, real_price = ?, unit_cost = ?, stock_quantity = ?, low_stock_threshold = ?, product_img = ? WHERE id = ?'
                    );
                    $update->bind_param('sssddsiiis', $homeSection, $displayLocation, $name, $price, $realPrice, $unitCost, $stockQuantity, $lowStockThreshold, $imagePath, $id);
               } elseif ($inventoryAvailable) {
                    $update = $conn->prepare(
                         'UPDATE products SET home_section = ?, display_location = ?, name = ?, price = ?, real_price = ?, stock_quantity = ?, low_stock_threshold = ?, product_img = ? WHERE id = ?'
                    );
                    $update->bind_param('sssddiiisi', $homeSection, $displayLocation, $name, $price, $realPrice, $stockQuantity, $lowStockThreshold, $imagePath, $id);
               } elseif ($unitCostAvailable) {
                    $update = $conn->prepare(
                         'UPDATE products SET home_section = ?, display_location = ?, name = ?, price = ?, real_price = ?, unit_cost = ?, product_img = ? WHERE id = ?'
                    );
                    $update->bind_param('sssddssi', $homeSection, $displayLocation, $name, $price, $realPrice, $unitCost, $imagePath, $id);
               } else {
                    $update = $conn->prepare(
                         'UPDATE products SET home_section = ?, display_location = ?, name = ?, price = ?, real_price = ?, product_img = ? WHERE id = ?'
                    );
                    $update->bind_param('sssddsi', $homeSection, $displayLocation, $name, $price, $realPrice, $imagePath, $id);
               }
               $update->execute();
               $update->close();

               $mapStatement = $conn->prepare('SELECT shopping_id FROM catalog_product_map WHERE product_id = ? FOR UPDATE');
               $mapStatement->bind_param('i', $id);
               $mapStatement->execute();
               $existingMapping = $mapStatement->get_result()->fetch_assoc();
               $mapStatement->close();

               if ($existingMapping !== null) {
                    $shopId = (int) $existingMapping['shopping_id'];
                    $shopUpdate = $conn->prepare(
                         'UPDATE shopping SET name = ?, product_img = ?, benefits = ?, description = ? WHERE id = ?'
                    );
                    $shopUpdate->bind_param('ssssi', $name, $imagePath, $benefitsHtml, $descriptionsHtml, $shopId);
                    $shopUpdate->execute();
                    $shopUpdate->close();
               } elseif ($displayLocation === 'shopping' || $displayLocation === 'both') {
                    $shopInsert = $conn->prepare(
                         'INSERT INTO shopping (name, product_img, price, benefits, description) VALUES (?, ?, ?, ?, ?)'
                    );
                    $shopInsert->bind_param('ssdss', $name, $imagePath, $price, $benefitsHtml, $descriptionsHtml);
                    $shopInsert->execute();
                    $shopId = $conn->insert_id;
                    $shopInsert->close();
               }

               if (isset($shopId)) {
                    $benefitsStatement = $conn->prepare(
                         'INSERT INTO shopping_benefits (id, li1, li2, li3, li4, li5)
                          VALUES (?, ?, ?, ?, ?, ?)
                          ON DUPLICATE KEY UPDATE li1=VALUES(li1), li2=VALUES(li2), li3=VALUES(li3), li4=VALUES(li4), li5=VALUES(li5)'
                    );
                    $benefitsStatement->bind_param('isssss', $shopId, $benefits[0], $benefits[1], $benefits[2], $benefits[3], $benefits[4]);
                    $benefitsStatement->execute();
                    $benefitsStatement->close();

                    $descriptionStatement = $conn->prepare(
                         'INSERT INTO shopping_description (id, li1, li2, li3)
                          VALUES (?, ?, ?, ?)
                          ON DUPLICATE KEY UPDATE li1=VALUES(li1), li2=VALUES(li2), li3=VALUES(li3)'
                    );
                    $descriptionStatement->bind_param('isss', $shopId, $descriptions[0], $descriptions[1], $descriptions[2]);
                    $descriptionStatement->execute();
                    $descriptionStatement->close();

                    if ($existingMapping === null) {
                         $mappingInsert = $conn->prepare('INSERT INTO catalog_product_map (shopping_id, product_id) VALUES (?, ?)');
                         $mappingInsert->bind_param('ii', $shopId, $id);
                         $mappingInsert->execute();
                         $mappingInsert->close();
                    }
               }

               storeNotificationProductStatus($conn, 'product_updated', (int) $id, $name);
               $adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';
               logAdminActivity(
                    $conn,
                    $adminActor,
                    'product_updated',
                    'product',
                    (int) $id,
                    "Updated product #{$id} '{$name}' (Stock: " . ($stockQuantity ?? $formStockQuantity) . ", Low Threshold: " . ($lowStockThreshold ?? $formLowStockThreshold) . ")"
               );
               $conn->commit();
               $transactionStarted = false;
               $_SESSION['admin_product_flash'] = 'Product saved. Existing Shop price values were preserved; new Shop listings remain unavailable for purchase until verified and allowlisted.';
               header('Location: dashboard.php');
               exit();
          } catch (Throwable $exception) {
               if ($transactionStarted) {
                    $conn->rollback();
               }
               error_log('Admin product update failed: ' . get_class($exception));
               if ($newUploadPath !== null && is_file($newUploadPath) && !unlink($newUploadPath)) {
                    error_log('Admin product update could not remove its uploaded image.');
               }
               $error = 'The product could not be saved. No catalog changes were committed.';
          }
     }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>Edit Product | Vaarsa Admin</title>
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
                         <a href="catalog_links.php"><i class="fa-solid fa-tags"></i> Shop Links</a>
                         <a href="view_contact_messages.php"><i class="fa-solid fa-envelope"></i> Inquiries</a>
                         <a href="audit_logs.php"><i class="fa-solid fa-clock-rotate-left"></i> Audit Logs</a>
                    </div>
               </div>

               <a href="../Home.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Store</a>
               <a href="logout.php" class="admin-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Sign out</a>
          </nav>
     </header>
     <main class="admin-content" style="margin-top: 28px;">
     <form class="admin-form" method="post" enctype="multipart/form-data">
          <div>
               <p class="admin-kicker"><i class="fa-solid fa-pen-to-square"></i> Catalog editor</p>
               <h1>Edit product</h1>
               <p style="margin: 0 0 16px; color: var(--adm-muted); font-size: 14px;">Modify catalog specifications, pricing, and associated shopping listing.</p>
          </div>
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
          <?php if ($error !== ''): ?><p class="error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
          <label for="display-location">Display location</label>
          <select id="display-location" name="display_location" required>
               <?php foreach ($displayLocations as $location): ?>
                    <option value="<?php echo htmlspecialchars($location, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $formDisplayLocation === $location ? 'selected' : ''; ?>>
                         <?php echo $location === 'home' ? 'Home page only' : ($location === 'shopping' ? 'Shopping page only' : 'Both Home and Shopping'); ?>
                    </option>
               <?php endforeach; ?>
          </select>
          <label for="home-section">Home collection (used only for Home or Both)</label>
          <select id="home-section" name="home_section">
               <?php foreach ($homeSections as $section): ?>
                    <option value="<?php echo htmlspecialchars($section, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $formHomeSection === $section ? 'selected' : ''; ?>>
                         <?php echo $section === 'product' ? 'Primary favourites' : 'Additional favourites'; ?>
                    </option>
               <?php endforeach; ?>
          </select>
          <label for="name">Name</label>
          <input id="name" type="text" name="name" maxlength="100" value="<?php echo htmlspecialchars($formName, ENT_QUOTES, 'UTF-8'); ?>" required>
          <label for="price">Selling price</label>
          <input id="price" type="number" name="price" min="0.01" step="0.01" value="<?php echo htmlspecialchars($formPrice, ENT_QUOTES, 'UTF-8'); ?>" required>
          <label for="real-price">Original price (optional)</label>
          <input id="real-price" type="number" name="real_price" min="0" step="0.01" value="<?php echo htmlspecialchars($formRealPrice, ENT_QUOTES, 'UTF-8'); ?>">
          <small>Leave unchanged if no comparison price update is needed.</small>
          <?php if ($unitCostAvailable): ?>
               <label for="unit-cost">Purchase cost per unit (₹, optional)</label>
               <input id="unit-cost" type="number" name="unit_cost" min="0" max="99999999.99" step="0.01" value="<?php echo htmlspecialchars($formUnitCost, ENT_QUOTES, 'UTF-8'); ?>">
               <small>Admin-only supplier/purchase cost used for new orders. Leave blank to mark unknown. Updating this value never changes earlier order snapshots.</small>
          <?php else: ?>
               <small>Purchase-cost capture is unavailable until the catalog unit-cost database migration is applied.</small>
          <?php endif; ?>
          <?php if ($inventoryAvailable): ?>
               <label for="stock-quantity">Stock quantity (units available)</label>
               <input id="stock-quantity" type="number" name="stock_quantity" min="0" step="1" value="<?php echo htmlspecialchars($formStockQuantity, ENT_QUOTES, 'UTF-8'); ?>" required>
               <label for="low-stock-threshold">Low-stock alert threshold</label>
               <input id="low-stock-threshold" type="number" name="low_stock_threshold" min="0" step="1" value="<?php echo htmlspecialchars($formLowStockThreshold, ENT_QUOTES, 'UTF-8'); ?>" required>
               <small>An alert appears in the dashboard when available units fall to or below this threshold.</small>
          <?php endif; ?>
          <label>Current image</label>
          <img src="../<?php echo htmlspecialchars($product['product_img'], ENT_QUOTES, 'UTF-8'); ?>" alt="">
          <label for="image">Replace image (JPG, PNG, WebP; max 5 MB)</label>
          <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp">
          <h2>Shopping page details</h2>
          <?php if ($shop !== null): ?>
               <p>This canonical product is linked to Shop ID <?php echo (int) $shop['id']; ?>. Checkout uses the canonical selling price; the existing Shop price is preserved.</p>
          <?php else: ?>
               <p>No Shop association exists. Selecting Shopping only or Both creates one; the listing remains unavailable for purchase until verified and allowlisted.</p>
          <?php endif; ?>
          <p>Benefits and descriptions are optional plain text. Blank input preserves its current value unless “Clear blank Shop detail fields” is selected.</p>
          <?php foreach ($benefits as $index => $benefit): ?>
               <label for="benefit-<?php echo $index + 1; ?>">Benefit <?php echo $index + 1; ?></label>
               <input id="benefit-<?php echo $index + 1; ?>" type="text" name="benefits[]" maxlength="300" value="<?php echo htmlspecialchars($benefit, ENT_QUOTES, 'UTF-8'); ?>">
          <?php endforeach; ?>
          <?php foreach ($descriptions as $index => $description): ?>
               <label for="description-<?php echo $index + 1; ?>">Description <?php echo $index + 1; ?></label>
               <textarea id="description-<?php echo $index + 1; ?>" name="descriptions[]" maxlength="500" rows="3"><?php echo htmlspecialchars($description, ENT_QUOTES, 'UTF-8'); ?></textarea>
          <?php endforeach; ?>
          <label><input type="checkbox" name="clear_blank_shop_details" value="1" <?php echo $formClearBlankDetails ? 'checked' : ''; ?>> Clear blank Shop detail fields</label>
          <div style="display: flex; gap: 14px; align-items: center; margin-top: 14px; flex-wrap: wrap;">
               <button type="submit"><i class="fa-solid fa-floppy-disk"></i> Save changes</button>
               <a href="dashboard.php" class="button" style="background: var(--adm-surface-alt); color: var(--adm-ink) !important; border: 1px solid var(--adm-line);"><i class="fa-solid fa-arrow-left"></i> Back to dashboard</a>
          </div>
     </form>
     </main>
</body>
</html>
