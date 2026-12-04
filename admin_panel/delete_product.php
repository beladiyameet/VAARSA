<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/store_notifications.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
     http_response_code(405);
     exit('Method not allowed.');
}

if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
     http_response_code(403);
     exit('Your session expired. Refresh the page and try again.');
}

$productId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$legacyTable = $_POST['table'] ?? null;
$action = $_POST['action'] ?? 'archive';
if (
     $productId === false ||
     $productId === null ||
     $productId < 1 ||
     !in_array($action, ['archive', 'reactivate', 'delete'], true) ||
     ($legacyTable !== null && (!is_string($legacyTable) || !in_array($legacyTable, ['product', 'product_2'], true)))
) {
     http_response_code(400);
     exit('Invalid product selection.');
}

if ($action === 'delete' && ($_POST['confirm_delete'] ?? '') !== '1') {
     http_response_code(400);
     exit('Confirm permanent deletion in the admin form.');
}

if ($legacyTable !== null) {
     $map = $conn->prepare('SELECT product_id FROM product_legacy_map WHERE old_table = ? AND old_id = ?');
     $map->bind_param('si', $legacyTable, $productId);
     $map->execute();
     $mappedProduct = $map->get_result()->fetch_assoc();
     $map->close();
     $productId = $mappedProduct === null ? 0 : (int) $mappedProduct['product_id'];
}

if ($productId < 1) {
     http_response_code(404);
     exit('Product not found.');
}

if ($action !== 'delete') {
     $activeStatus = $action === 'archive' ? 0 : 1;
     $transactionStarted = false;
     try {
          $conn->begin_transaction();
          $transactionStarted = true;
          $productStatement = $conn->prepare('SELECT id, name, is_active FROM products WHERE id = ? FOR UPDATE');
          $productStatement->bind_param('i', $productId);
          $productStatement->execute();
          $product = $productStatement->get_result()->fetch_assoc();
          $productStatement->close();
          if ($product === null) {
               $conn->rollback();
               http_response_code(404);
               exit('Product not found.');
          }

          if ((int) $product['is_active'] !== $activeStatus) {
               $update = $conn->prepare('UPDATE products SET is_active = ? WHERE id = ?');
               $update->bind_param('ii', $activeStatus, $productId);
               $update->execute();
               $update->close();
               storeNotificationProductStatus(
                    $conn,
                    $activeStatus === 0 ? 'product_archived' : 'product_restored',
                    $productId,
                    (string) $product['name']
               );
               $adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';
               logAdminActivity(
                    $conn,
                    $adminActor,
                    $activeStatus === 0 ? 'product_archived' : 'product_reactivated',
                    'product',
                    $productId,
                    ($activeStatus === 0 ? 'Archived product #' : 'Reactivated product #') . $productId . " '{$product['name']}'"
               );
          }
          $conn->commit();
          $transactionStarted = false;
     } catch (Throwable $exception) {
          if ($transactionStarted) {
               $conn->rollback();
          }
          error_log('Admin product status update failed: ' . get_class($exception));
          $_SESSION['admin_product_flash'] = 'The product status could not be changed. No partial update was committed.';
          header('Location: dashboard.php');
          exit();
     }

     $_SESSION['admin_product_flash'] = $action === 'archive'
          ? 'Product archived. It is unavailable on Home, Shopping, cart, and checkout.'
          : 'Product restored to its saved display location.';
     header('Location: dashboard.php');
     exit();
}

$transactionStarted = false;
try {
     $conn->begin_transaction();
     $transactionStarted = true;

     $productStatement = $conn->prepare('SELECT id, legacy_table, is_active FROM products WHERE id = ? FOR UPDATE');
     $productStatement->bind_param('i', $productId);
     $productStatement->execute();
     $product = $productStatement->get_result()->fetch_assoc();
     $productStatement->close();

     if ($product === null) {
          throw new DomainException('Product not found.');
     }
     if ((int) $product['is_active'] !== 0) {
          throw new DomainException('Archive the product before permanently deleting it.');
     }
     if ($product['legacy_table'] !== null) {
          throw new DomainException('This product is connected to a legacy catalog record; archive it instead.');
     }

     $legacyReference = $conn->prepare('SELECT old_table FROM product_legacy_map WHERE product_id = ? LIMIT 1 FOR UPDATE');
     $legacyReference->bind_param('i', $productId);
     $legacyReference->execute();
     $hasLegacyReference = $legacyReference->get_result()->num_rows > 0;
     $legacyReference->close();
     if ($hasLegacyReference) {
          throw new DomainException('This product is referenced by a legacy catalog mapping; archive it instead.');
     }

     $mappingStatement = $conn->prepare('SELECT shopping_id FROM catalog_product_map WHERE product_id = ? FOR UPDATE');
     $mappingStatement->bind_param('i', $productId);
     $mappingStatement->execute();
     $mapping = $mappingStatement->get_result()->fetch_assoc();
     $mappingStatement->close();
     $shopId = $mapping === null ? 0 : (int) $mapping['shopping_id'];

     $orderReferences = $conn->prepare(
          'SELECT id FROM orders
           WHERE unified_product_id = ?
              OR (product_table = \'products\' AND product_id = ?)
              OR (product_table = \'shopping\' AND product_id = ?)
           LIMIT 1 FOR UPDATE'
     );
     $orderReferences->bind_param('iii', $productId, $productId, $shopId);
     $orderReferences->execute();
     $hasOrderReferences = $orderReferences->get_result()->num_rows > 0;
     $orderReferences->close();
     if ($hasOrderReferences) {
          throw new DomainException('This product has historical order references. Permanent deletion is blocked; archive it instead.');
     }

     if ($mapping !== null) {
          $deleteBenefits = $conn->prepare('DELETE FROM shopping_benefits WHERE id = ?');
          $deleteBenefits->bind_param('i', $shopId);
          $deleteBenefits->execute();
          $deleteBenefits->close();

          $deleteDescriptions = $conn->prepare('DELETE FROM shopping_description WHERE id = ?');
          $deleteDescriptions->bind_param('i', $shopId);
          $deleteDescriptions->execute();
          $deleteDescriptions->close();

          $deleteMapping = $conn->prepare('DELETE FROM catalog_product_map WHERE shopping_id = ? AND product_id = ?');
          $deleteMapping->bind_param('ii', $shopId, $productId);
          $deleteMapping->execute();
          if ($deleteMapping->affected_rows !== 1) {
               throw new DomainException('The Shop association changed during deletion.');
          }
          $deleteMapping->close();

          $deleteShop = $conn->prepare('DELETE FROM shopping WHERE id = ?');
          $deleteShop->bind_param('i', $shopId);
          $deleteShop->execute();
          if ($deleteShop->affected_rows !== 1) {
               throw new DomainException('The Shop record changed during deletion.');
          }
          $deleteShop->close();
     }

     $deleteProduct = $conn->prepare('DELETE FROM products WHERE id = ? AND is_active = 0 AND legacy_table IS NULL');
     $deleteProduct->bind_param('i', $productId);
     $deleteProduct->execute();
     if ($deleteProduct->affected_rows !== 1) {
          throw new DomainException('The product changed during deletion.');
     }
     $deleteProduct->close();

     $adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';
     logAdminActivity(
          $conn,
          $adminActor,
          'product_deleted',
          'product',
          $productId,
          "Permanently deleted product #{$productId}"
     );

     $conn->commit();
     $transactionStarted = false;
     $_SESSION['admin_product_flash'] = 'Product permanently deleted. Its image file was retained; historical records were not changed.';
} catch (DomainException $operationError) {
     if ($transactionStarted) {
          $conn->rollback();
     }
     $_SESSION['admin_product_flash'] = $operationError->getMessage();
} catch (Throwable $exception) {
     if ($transactionStarted) {
          $conn->rollback();
     }
     error_log('Admin product deletion failed: ' . get_class($exception));
     $_SESSION['admin_product_flash'] = 'Permanent deletion failed and was rolled back. The product and related records were not intentionally changed.';
}

header('Location: dashboard.php');
exit();
