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
$formNonceKey = 'admin_add_product_nonce';
if (!isset($_SESSION[$formNonceKey]) || !is_string($_SESSION[$formNonceKey]) || preg_match('/\A[a-f0-9]{64}\z/', $_SESSION[$formNonceKey]) !== 1) {
     $_SESSION[$formNonceKey] = bin2hex(random_bytes(32));
}
$formNonce = $_SESSION[$formNonceKey];
$message = '';
$error = '';
$homeSections = ['product', 'product_2'];
$displayLocations = ['home', 'shopping', 'both'];
$benefits = [];
$descriptions = [];
$lineInputInvalid = false;

$postedBenefits = $_POST['benefits'] ?? [];
if (!is_array($postedBenefits) || count($postedBenefits) > 5) {
     $lineInputInvalid = true;
     $postedBenefits = [];
}
$postedDescriptions = $_POST['descriptions'] ?? [];
if (!is_array($postedDescriptions) || count($postedDescriptions) > 3) {
     $lineInputInvalid = true;
     $postedDescriptions = [];
}
for ($index = 0; $index < 5; $index++) {
     $value = $postedBenefits[$index] ?? '';
     if (!is_string($value)) {
          $lineInputInvalid = true;
          $value = '';
     }
     $benefits[] = trim($value);
}
for ($index = 0; $index < 3; $index++) {
     $value = $postedDescriptions[$index] ?? '';
     if (!is_string($value)) {
          $lineInputInvalid = true;
          $value = '';
     }
     $descriptions[] = trim($value);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
     $submittedToken = $_POST['csrf_token'] ?? null;
     if (!isValidSessionCsrfToken($submittedToken, 'admin_csrf_token')) {
          http_response_code(403);
          exit('Your session expired. Refresh the page and try again.');
     }
     $submittedNonce = $_POST['form_nonce'] ?? null;
     if (
          !is_string($submittedNonce) ||
          !is_string($_SESSION[$formNonceKey] ?? null) ||
          !hash_equals($_SESSION[$formNonceKey], $submittedNonce)
     ) {
          http_response_code(409);
          exit('This add-product form was already submitted or has expired. Refresh and try again.');
     }
     unset($_SESSION[$formNonceKey]);

     $name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
     $homeSection = $_POST['home_section'] ?? '';
     $displayLocation = $_POST['display_location'] ?? '';
     $priceValue = $_POST['price'] ?? null;
     $price = is_string($priceValue) ? filter_var($priceValue, FILTER_VALIDATE_FLOAT) : false;
     $realPriceValue = $_POST['real_price'] ?? '';
     $realPrice = is_string($realPriceValue) && trim($realPriceValue) !== ''
          ? filter_var($realPriceValue, FILTER_VALIDATE_FLOAT)
          : $price;
     $unitCostValue = $_POST['unit_cost'] ?? '';
     $unitCost = !$unitCostAvailable
          ? null
          : (is_string($unitCostValue) && trim($unitCostValue) !== ''
               ? adminReportingMoney($unitCostValue, true)
               : (is_string($unitCostValue) ? null : false));
     $stockQuantityValue = $_POST['stock_quantity'] ?? '50';
     $stockQuantity = filter_var($stockQuantityValue, FILTER_VALIDATE_INT);
     $lowStockThresholdValue = $_POST['low_stock_threshold'] ?? '10';
     $lowStockThreshold = filter_var($lowStockThresholdValue, FILTER_VALIDATE_INT);
     $imagePath = '';
     $newUploadPath = null;

     if (!is_string($displayLocation) || !in_array($displayLocation, $displayLocations, true)) {
          $error = 'Select Home only, Shopping only, or Both.';
     }
     if ($error === '' && (!is_string($homeSection) || !in_array($homeSection, $homeSections, true))) {
          if ($displayLocation === 'shopping') {
               $homeSection = 'product';
          } else {
               $error = 'Select a valid Home collection for this product.';
          }
     }
     if ($error === '' && (
          $name === '' ||
          strlen($name) > 100 ||
          $price === false ||
          $price === null ||
          $price <= 0 ||
          $price >= 100000000 ||
          $realPrice === false ||
          $realPrice === null ||
          $realPrice < 0 ||
          $realPrice >= 100000000
     )) {
          $error = 'Enter a product name (up to 100 characters), a positive selling price, and a valid optional comparison price.';
     }
     if ($error === '' && $unitCost === false) {
          $error = 'Enter a non-negative purchase unit cost below 100,000,000, or leave it blank if unknown.';
     }
     if ($error === '' && $inventoryAvailable && ($stockQuantity === false || $stockQuantity < 0 || $lowStockThreshold === false || $lowStockThreshold < 0)) {
          $error = 'Enter a valid non-negative integer for stock quantity and low stock threshold.';
     }
     if ($error === '' && $lineInputInvalid) {
          $error = 'Enter up to five benefits and three descriptions as plain text.';
     }
     if (
          $error === '' &&
          (
               count(array_filter($benefits, static fn(string $value): bool => strlen($value) > 300)) > 0 ||
               count(array_filter($descriptions, static fn(string $value): bool => strlen($value) > 500)) > 0
          )
     ) {
          $error = 'Keep each benefit to 300 characters and each description to 500 characters or fewer.';
     }
     if ($error === '') {
          if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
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
          } else {
               $manualPath = isset($_POST['image_path']) && is_string($_POST['image_path']) ? trim($_POST['image_path']) : '';
               $imageDirectory = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'img');
               $absolutePath = $manualPath === ''
                    ? false
                    : realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $manualPath));
               $imageDirectoryPrefix = $imageDirectory === false ? '' : rtrim($imageDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
               if (
                    !preg_match('#^img/[A-Za-z0-9_.-]+$#', $manualPath) ||
                    $absolutePath === false ||
                    $imageDirectoryPrefix === '' ||
                    !str_starts_with(strtolower($absolutePath), strtolower($imageDirectoryPrefix)) ||
                    !is_file($absolutePath)
               ) {
                    $error = 'Choose an image file or enter a valid existing path inside img/.';
               } else {
                    $imagePath = $manualPath;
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

               if ($inventoryAvailable && $unitCostAvailable) {
                    $productStatement = $conn->prepare(
                         'INSERT INTO products (home_section, display_location, product_img, name, price, real_price, unit_cost, stock_quantity, low_stock_threshold) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $productStatement->bind_param('ssssddsii', $homeSection, $displayLocation, $imagePath, $name, $price, $realPrice, $unitCost, $stockQuantity, $lowStockThreshold);
               } elseif ($inventoryAvailable) {
                    $productStatement = $conn->prepare(
                         'INSERT INTO products (home_section, display_location, product_img, name, price, real_price, stock_quantity, low_stock_threshold) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $productStatement->bind_param('ssssddii', $homeSection, $displayLocation, $imagePath, $name, $price, $realPrice, $stockQuantity, $lowStockThreshold);
               } elseif ($unitCostAvailable) {
                    $productStatement = $conn->prepare(
                         'INSERT INTO products (home_section, display_location, product_img, name, price, real_price, unit_cost) VALUES (?, ?, ?, ?, ?, ?, ?)'
                    );
                    $productStatement->bind_param('ssssdds', $homeSection, $displayLocation, $imagePath, $name, $price, $realPrice, $unitCost);
               } else {
                    $productStatement = $conn->prepare(
                         'INSERT INTO products (home_section, display_location, product_img, name, price, real_price) VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $productStatement->bind_param('ssssdd', $homeSection, $displayLocation, $imagePath, $name, $price, $realPrice);
               }
               $productStatement->execute();
               $productId = $conn->insert_id;
               $productStatement->close();

               if ($displayLocation === 'shopping' || $displayLocation === 'both') {
                    $shopStatement = $conn->prepare(
                         'INSERT INTO shopping (name, product_img, price, benefits, description) VALUES (?, ?, ?, ?, ?)'
                    );
                    $shopStatement->bind_param('ssdss', $name, $imagePath, $price, $benefitsHtml, $descriptionsHtml);
                    $shopStatement->execute();
                    $shopId = $conn->insert_id;
                    $shopStatement->close();

                    $benefitsStatement = $conn->prepare(
                         'INSERT INTO shopping_benefits (id, li1, li2, li3, li4, li5) VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $benefitsStatement->bind_param(
                         'isssss',
                         $shopId,
                         $benefits[0],
                         $benefits[1],
                         $benefits[2],
                         $benefits[3],
                         $benefits[4]
                    );
                    $benefitsStatement->execute();
                    $benefitsStatement->close();

                    $descriptionStatement = $conn->prepare(
                         'INSERT INTO shopping_description (id, li1, li2, li3) VALUES (?, ?, ?, ?)'
                    );
                    $descriptionStatement->bind_param(
                         'isss',
                         $shopId,
                         $descriptions[0],
                         $descriptions[1],
                         $descriptions[2]
                    );
                    $descriptionStatement->execute();
                    $descriptionStatement->close();

                    $mappingStatement = $conn->prepare(
                         'INSERT INTO catalog_product_map (shopping_id, product_id) VALUES (?, ?)'
                    );
                    $mappingStatement->bind_param('ii', $shopId, $productId);
                    $mappingStatement->execute();
                    $mappingStatement->close();
               }

               storeNotificationProductStatus($conn, 'product_added', (int) $productId, $name);
               $adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';
               logAdminActivity(
                    $conn,
                    $adminActor,
                    'product_created',
                    'product',
                    (int) $productId,
                    "Created product '{$name}' with initial stock " . ($stockQuantity ?? 50)
               );
               $conn->commit();
               $transactionStarted = false;
               $_SESSION['admin_product_flash'] = 'Product added successfully. New Shop associations remain unavailable for purchase until they are explicitly verified and allowlisted.';
               header('Location: dashboard.php');
               exit();
          } catch (Throwable $exception) {
               if ($transactionStarted) {
                    $conn->rollback();
               }
               error_log('Admin product synchronization failed: ' . get_class($exception));
               if ($newUploadPath !== null && is_file($newUploadPath) && !unlink($newUploadPath)) {
                    error_log('Admin product synchronization could not remove its uploaded image.');
               }
               $error = 'The product could not be saved. No catalog changes were committed; check that the catalog database tables are available.';
          }
     }
}
if (!isset($_SESSION[$formNonceKey])) {
     $_SESSION[$formNonceKey] = bin2hex(random_bytes(32));
}
$formNonce = $_SESSION[$formNonceKey];
?>
<!DOCTYPE html>
<html lang="en">
<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>Add Product | Vaarsa Admin</title>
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
               <p class="admin-kicker"><i class="fa-solid fa-plus"></i> Catalog creation</p>
               <h1>Add product</h1>
               <p style="margin: 0 0 16px; color: var(--adm-muted); font-size: 14px;">Fill in product information to create a new catalog listing.</p>
          </div>
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
          <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars($formNonce, ENT_QUOTES, 'UTF-8'); ?>">
          <?php if ($error !== ''): ?><p class="error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
          <label for="display-location">Display location</label>
          <select id="display-location" name="display_location" required>
               <option value="">Select where this product appears</option>
               <?php foreach ($displayLocations as $location): ?>
                    <option value="<?php echo htmlspecialchars($location, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (($_POST['display_location'] ?? '') === $location) ? 'selected' : ''; ?>>
                         <?php echo $location === 'home' ? 'Home page only' : ($location === 'shopping' ? 'Shopping page only' : 'Both Home and Shopping'); ?>
                    </option>
               <?php endforeach; ?>
          </select>
          <label for="home-section">Home collection (used only for Home or Both)</label>
          <select id="home-section" name="home_section">
               <?php foreach ($homeSections as $option): ?>
                    <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (($_POST['home_section'] ?? 'product') === $option) ? 'selected' : ''; ?>>
                         <?php echo $option === 'product' ? 'Primary favourites' : 'Additional favourites'; ?>
                    </option>
               <?php endforeach; ?>
          </select>
          <label for="name">Product name</label>
          <input id="name" type="text" name="name" maxlength="100" value="<?php echo htmlspecialchars(is_string($_POST['name'] ?? null) ? $_POST['name'] : '', ENT_QUOTES, 'UTF-8'); ?>" required>
          <label for="image">Product image (required: upload an image or enter an existing image path)</label>
          <small>Accepted uploads: JPG, PNG, or WebP; max 5 MB.</small>
          <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp">
          <label for="image-path">Or existing image path inside img/</label>
          <input id="image-path" type="text" name="image_path" placeholder="img/product.jpg" value="<?php echo htmlspecialchars(is_string($_POST['image_path'] ?? null) ? $_POST['image_path'] : '', ENT_QUOTES, 'UTF-8'); ?>">
          <label for="price">Price</label>
          <input id="price" type="number" name="price" min="0.01" step="0.01" value="<?php echo htmlspecialchars(is_string($_POST['price'] ?? null) ? $_POST['price'] : '', ENT_QUOTES, 'UTF-8'); ?>" required>
          <label for="real-price">Original price</label>
          <input id="real-price" type="number" name="real_price" min="0" step="0.01" value="<?php echo htmlspecialchars(is_string($_POST['real_price'] ?? null) ? $_POST['real_price'] : '', ENT_QUOTES, 'UTF-8'); ?>">
          <small>Leave blank to use the selling price; no comparison price will be invented.</small>
          <?php if ($unitCostAvailable): ?>
               <label for="unit-cost">Purchase cost per unit (₹, optional)</label>
               <input id="unit-cost" type="number" name="unit_cost" min="0" max="99999999.99" step="0.01" value="<?php echo htmlspecialchars(is_string($_POST['unit_cost'] ?? null) ? $_POST['unit_cost'] : '', ENT_QUOTES, 'UTF-8'); ?>">
               <small>Admin-only supplier/purchase cost. Leave blank if unknown; it is never shown to customers or inferred from a selling price.</small>
          <?php else: ?>
               <small>Purchase-cost capture is unavailable until the catalog unit-cost database migration is applied.</small>
          <?php endif; ?>
          <?php if ($inventoryAvailable): ?>
               <label for="stock-quantity">Stock quantity (units available)</label>
               <input id="stock-quantity" type="number" name="stock_quantity" min="0" step="1" value="<?php echo htmlspecialchars(is_string($_POST['stock_quantity'] ?? null) ? $_POST['stock_quantity'] : '50', ENT_QUOTES, 'UTF-8'); ?>" required>
               <label for="low-stock-threshold">Low-stock alert threshold</label>
               <input id="low-stock-threshold" type="number" name="low_stock_threshold" min="0" step="1" value="<?php echo htmlspecialchars(is_string($_POST['low_stock_threshold'] ?? null) ? $_POST['low_stock_threshold'] : '10', ENT_QUOTES, 'UTF-8'); ?>" required>
               <small>An alert appears in the dashboard when units fall to or below this threshold.</small>
          <?php endif; ?>
          <h2>Shop page details</h2>
          <p>Optional plain-text details. Blank fields are omitted from the Shop page. New Shop listings remain unavailable for purchase until the association and price are explicitly verified and allowlisted.</p>
          <?php foreach ($benefits as $index => $benefit): ?>
               <label for="benefit-<?php echo $index + 1; ?>">Benefit <?php echo $index + 1; ?></label>
               <input id="benefit-<?php echo $index + 1; ?>" type="text" name="benefits[]" maxlength="300" value="<?php echo htmlspecialchars($benefit, ENT_QUOTES, 'UTF-8'); ?>">
          <?php endforeach; ?>
          <?php foreach ($descriptions as $index => $description): ?>
               <label for="description-<?php echo $index + 1; ?>">Description <?php echo $index + 1; ?></label>
               <textarea id="description-<?php echo $index + 1; ?>" name="descriptions[]" maxlength="500" rows="3"><?php echo htmlspecialchars($description, ENT_QUOTES, 'UTF-8'); ?></textarea>
          <?php endforeach; ?>
          <div style="display: flex; gap: 14px; align-items: center; margin-top: 14px; flex-wrap: wrap;">
               <button type="submit"><i class="fa-solid fa-floppy-disk"></i> Add product</button>
               <a href="dashboard.php" class="button" style="background: var(--adm-surface-alt); color: var(--adm-ink) !important; border: 1px solid var(--adm-line);"><i class="fa-solid fa-arrow-left"></i> Back to dashboard</a>
          </div>
     </form>
     </main>
</body>
</html>
