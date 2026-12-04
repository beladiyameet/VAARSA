<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/addresses.php';

app_session_start();

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

function addressRespond(bool $success, string $message, array $extra = [], int $httpStatus = 200, string $redirect = 'customer_dashboard.php'): void
{
    global $isAjax;
    if ($isAjax) {
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
        exit();
    }

    if ($success) {
        $_SESSION['address_message'] = $message;
    } else {
        $_SESSION['address_error'] = $message;
    }
    header("Location: $redirect");
    exit();
}

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] < 1) {
    addressRespond(false, 'You must be logged in to manage addresses.', [], 401, customerLoginUrl('customer_dashboard.php'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    addressRespond(false, 'Method not allowed.', [], 405);
}

if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
    addressRespond(false, 'Your session expired. Refresh the page and try again.', [], 403);
}

$userId = (int) $_SESSION['user_id'];
$action = trim((string) ($_POST['action'] ?? ''));
$redirectUrl = !empty($_POST['redirect_to']) ? (string) $_POST['redirect_to'] : 'customer_dashboard.php';
if (!in_array($redirectUrl, ['customer_dashboard.php', 'profile.php', 'cod_form.php'], true)) {
    $redirectUrl = 'customer_dashboard.php';
}

switch ($action) {
    case 'save':
    case 'add':
        $addressId = filter_input(INPUT_POST, 'address_id', FILTER_VALIDATE_INT);
        $data = [
            'recipient_name' => trim((string) ($_POST['recipient_name'] ?? '')),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'address_line1' => trim((string) ($_POST['address_line1'] ?? '')),
            'address_line2' => trim((string) ($_POST['address_line2'] ?? '')),
            'city' => trim((string) ($_POST['city'] ?? '')),
            'state' => trim((string) ($_POST['state'] ?? '')),
            'postal_code' => trim((string) ($_POST['postal_code'] ?? '')),
            'is_default' => !empty($_POST['is_default']),
        ];

        $errors = validateAddressData($data);
        if (!empty($errors)) {
            addressRespond(false, implode(' ', $errors), ['errors' => $errors], 400, $redirectUrl);
        }

        $savedId = saveUserAddress($conn, $userId, $data, $addressId > 0 ? (int) $addressId : null);
        if ($savedId === false) {
            addressRespond(false, 'Unable to save address. Please try again.', [], 500, $redirectUrl);
        }

        $msg = ($addressId > 0) ? 'Delivery address updated successfully.' : 'New delivery address added successfully.';
        addressRespond(true, $msg, ['address_id' => $savedId], 200, $redirectUrl);
        break;

    case 'set_default':
        $addressId = filter_input(INPUT_POST, 'address_id', FILTER_VALIDATE_INT);
        if ($addressId === false || $addressId === null || $addressId < 1) {
            addressRespond(false, 'Invalid address identifier.', [], 400, $redirectUrl);
        }

        $success = setDefaultAddress($conn, $userId, (int) $addressId);
        if (!$success) {
            addressRespond(false, 'Unable to set default address.', [], 400, $redirectUrl);
        }

        addressRespond(true, 'Default delivery address updated.', ['address_id' => $addressId], 200, $redirectUrl);
        break;

    case 'delete':
        $addressId = filter_input(INPUT_POST, 'address_id', FILTER_VALIDATE_INT);
        if ($addressId === false || $addressId === null || $addressId < 1) {
            addressRespond(false, 'Invalid address identifier.', [], 400, $redirectUrl);
        }

        $success = deleteUserAddress($conn, $userId, (int) $addressId);
        if (!$success) {
            addressRespond(false, 'Unable to delete address.', [], 400, $redirectUrl);
        }

        addressRespond(true, 'Delivery address deleted successfully.', ['address_id' => $addressId], 200, $redirectUrl);
        break;

    default:
        addressRespond(false, 'Invalid action specified.', [], 400, $redirectUrl);
        break;
}
