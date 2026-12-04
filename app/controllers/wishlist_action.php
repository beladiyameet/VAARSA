<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__) . '/wishlist.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) && $_SESSION['user_id'] > 0
        ? $_SESSION['user_id']
        : null;

    if ($userId === null || !wishlistSchemaAvailable($conn)) {
        echo json_encode([
            'success' => true,
            'authenticated' => false,
            'count' => 0,
            'product_ids' => [],
        ]);
        exit();
    }

    $productIds = getUserWishlistProductIds($conn, $userId);
    echo json_encode([
        'success' => true,
        'authenticated' => true,
        'count' => count($productIds),
        'product_ids' => $productIds,
    ]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit();
}

// Parse input (supports JSON or form-encoded POST)
$rawBody = file_get_contents('php://input');
$jsonInput = json_decode($rawBody ?: '[]', true);
$input = is_array($jsonInput) && !empty($jsonInput) ? $jsonInput : $_POST;

$csrfToken = (string) ($input['csrf_token'] ?? '');
if (!validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid or missing CSRF token.']);
    exit();
}

$userId = isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) && $_SESSION['user_id'] > 0
    ? $_SESSION['user_id']
    : null;

$action = (string) ($input['action'] ?? 'toggle');

// If customer is not signed in, respond with authenticated=false so client uses localStorage
if ($userId === null || !wishlistSchemaAvailable($conn)) {
    echo json_encode([
        'success' => true,
        'authenticated' => false,
        'action' => $action,
        'message' => 'Guest mode active. Wishlist stored locally in browser.',
    ]);
    exit();
}

if ($action === 'toggle') {
    $productId = filter_var($input['product_id'] ?? null, FILTER_VALIDATE_INT);
    if ($productId === false || $productId === null || $productId < 1) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid product identifier.']);
        exit();
    }

    $result = toggleWishlistItem($conn, $userId, (int) $productId);
    echo json_encode([
        'success' => $result['success'],
        'authenticated' => true,
        'product_id' => (int) $productId,
        'is_saved' => $result['is_saved'],
        'count' => $result['count'],
    ]);
    exit();
}

if ($action === 'sync') {
    $productIds = $input['product_ids'] ?? [];
    if (!is_array($productIds)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid product list for sync.']);
        exit();
    }

    $synced = syncGuestWishlistToUser($conn, $userId, $productIds);
    $allIds = getUserWishlistProductIds($conn, $userId);

    echo json_encode([
        'success' => true,
        'authenticated' => true,
        'synced_count' => $synced,
        'count' => count($allIds),
        'product_ids' => $allIds,
    ]);
    exit();
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Unknown action.']);
exit();
