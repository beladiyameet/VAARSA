<?php

declare(strict_types=1);

/**
 * Checks whether the customer_addresses table exists in the database.
 */
function addressSchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available === null) {
        $result = $conn->query("SHOW TABLES LIKE 'customer_addresses'");
        $available = $result instanceof mysqli_result && $result->num_rows === 1;
        if ($result instanceof mysqli_result) {
            $result->free();
        }
    }

    return $available;
}

/**
 * Returns all saved addresses for the authenticated user.
 *
 * @return array<int, array<string, mixed>>
 */
function getUserAddresses(mysqli $conn, int $userId): array
{
    if ($userId < 1 || !addressSchemaAvailable($conn)) {
        return [];
    }

    $statement = $conn->prepare(
        'SELECT id, user_id, recipient_name, phone, address_line1, address_line2, city, state, postal_code, is_default, created_at, updated_at
         FROM customer_addresses
         WHERE user_id = ?
         ORDER BY is_default DESC, id DESC'
    );
    if (!$statement) {
        return [];
    }

    $statement->bind_param('i', $userId);
    $statement->execute();
    $result = $statement->get_result();
    $addresses = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $statement->close();

    return $addresses;
}

/**
 * Returns a specific address belonging to the user.
 *
 * @return array<string, mixed>|null
 */
function getUserAddress(mysqli $conn, int $userId, int $addressId): ?array
{
    if ($userId < 1 || $addressId < 1 || !addressSchemaAvailable($conn)) {
        return null;
    }

    $statement = $conn->prepare(
        'SELECT id, user_id, recipient_name, phone, address_line1, address_line2, city, state, postal_code, is_default, created_at, updated_at
         FROM customer_addresses
         WHERE id = ? AND user_id = ?
         LIMIT 1'
    );
    if (!$statement) {
        return null;
    }

    $statement->bind_param('ii', $addressId, $userId);
    $statement->execute();
    $result = $statement->get_result();
    $address = $result && $result->num_rows === 1 ? $result->fetch_assoc() : null;
    $statement->close();

    return $address;
}

/**
 * Returns the default address for the user, or the most recent if none marked default.
 *
 * @return array<string, mixed>|null
 */
function getDefaultUserAddress(mysqli $conn, int $userId): ?array
{
    if ($userId < 1 || !addressSchemaAvailable($conn)) {
        return null;
    }

    $statement = $conn->prepare(
        'SELECT id, user_id, recipient_name, phone, address_line1, address_line2, city, state, postal_code, is_default, created_at, updated_at
         FROM customer_addresses
         WHERE user_id = ?
         ORDER BY is_default DESC, id DESC
         LIMIT 1'
    );
    if (!$statement) {
        return null;
    }

    $statement->bind_param('i', $userId);
    $statement->execute();
    $result = $statement->get_result();
    $address = $result && $result->num_rows === 1 ? $result->fetch_assoc() : null;
    $statement->close();

    return $address;
}

/**
 * Validates address fields.
 *
 * @param array<string, mixed> $data
 * @return array<int, string> Error messages
 */
function validateAddressData(array $data): array
{
    $errors = [];
    $recipientName = trim((string) ($data['recipient_name'] ?? ''));
    $phone = trim((string) ($data['phone'] ?? ''));
    $line1 = trim((string) ($data['address_line1'] ?? ''));
    $city = trim((string) ($data['city'] ?? ''));
    $state = trim((string) ($data['state'] ?? ''));
    $postalCode = trim((string) ($data['postal_code'] ?? ''));

    if ($recipientName === '' || strlen($recipientName) > 100) {
        $errors[] = 'Recipient name is required (max 100 characters).';
    }

    $phoneDigits = preg_replace('/\D+/', '', $phone);
    if ($phoneDigits === null || strlen($phoneDigits) < 7 || strlen($phoneDigits) > 15) {
        $errors[] = 'A valid phone number between 7 and 15 digits is required.';
    }

    if ($line1 === '' || strlen($line1) > 255) {
        $errors[] = 'Address line 1 is required (max 255 characters).';
    }

    if ($city === '' || strlen($city) > 100) {
        $errors[] = 'City is required (max 100 characters).';
    }

    if ($state === '' || strlen($state) > 100) {
        $errors[] = 'State/Province is required (max 100 characters).';
    }

    if ($postalCode === '' || strlen($postalCode) > 20) {
        $errors[] = 'Postal/ZIP code is required (max 20 characters).';
    }

    return $errors;
}

/**
 * Saves (inserts or updates) a customer address with ownership and default status handling.
 *
 * @param array<string, mixed> $data
 * @return int|false Returns address ID on success, or false on failure
 */
function saveUserAddress(mysqli $conn, int $userId, array $data, ?int $addressId = null): int|false
{
    if ($userId < 1 || !addressSchemaAvailable($conn)) {
        return false;
    }

    $recipientName = trim((string) ($data['recipient_name'] ?? ''));
    $phone = preg_replace('/\D+/', '', trim((string) ($data['phone'] ?? ''))) ?? '';
    $line1 = trim((string) ($data['address_line1'] ?? ''));
    $line2 = isset($data['address_line2']) ? trim((string) $data['address_line2']) : null;
    $city = trim((string) ($data['city'] ?? ''));
    $state = trim((string) ($data['state'] ?? ''));
    $postalCode = trim((string) ($data['postal_code'] ?? ''));
    $isDefault = !empty($data['is_default']) ? 1 : 0;

    // Check count of existing addresses
    $existing = getUserAddresses($conn, $userId);
    if (empty($existing)) {
        $isDefault = 1;
    }

    if ($isDefault === 1) {
        $clearStmt = $conn->prepare('UPDATE customer_addresses SET is_default = 0 WHERE user_id = ?');
        if ($clearStmt) {
            $clearStmt->bind_param('i', $userId);
            $clearStmt->execute();
            $clearStmt->close();
        }
    }

    if ($addressId !== null && $addressId > 0) {
        $statement = $conn->prepare(
            'UPDATE customer_addresses
             SET recipient_name = ?, phone = ?, address_line1 = ?, address_line2 = ?, city = ?, state = ?, postal_code = ?, is_default = ?
             WHERE id = ? AND user_id = ?'
        );
        if (!$statement) {
            return false;
        }

        $statement->bind_param('sssssssiii', $recipientName, $phone, $line1, $line2, $city, $state, $postalCode, $isDefault, $addressId, $userId);
        $success = $statement->execute();
        $statement->close();

        return $success ? $addressId : false;
    }

    $statement = $conn->prepare(
        'INSERT INTO customer_addresses (user_id, recipient_name, phone, address_line1, address_line2, city, state, postal_code, is_default)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$statement) {
        return false;
    }

    $statement->bind_param('isssssssi', $userId, $recipientName, $phone, $line1, $line2, $city, $state, $postalCode, $isDefault);
    $success = $statement->execute();
    $insertId = (int) $conn->insert_id;
    $statement->close();

    return $success && $insertId > 0 ? $insertId : false;
}

/**
 * Sets an address as the default delivery address for a user.
 */
function setDefaultAddress(mysqli $conn, int $userId, int $addressId): bool
{
    if ($userId < 1 || $addressId < 1 || !addressSchemaAvailable($conn)) {
        return false;
    }

    // Verify ownership
    $check = getUserAddress($conn, $userId, $addressId);
    if ($check === null) {
        return false;
    }

    $clearStmt = $conn->prepare('UPDATE customer_addresses SET is_default = 0 WHERE user_id = ?');
    if (!$clearStmt) {
        return false;
    }
    $clearStmt->bind_param('i', $userId);
    $clearStmt->execute();
    $clearStmt->close();

    $setStmt = $conn->prepare('UPDATE customer_addresses SET is_default = 1 WHERE id = ? AND user_id = ?');
    if (!$setStmt) {
        return false;
    }
    $setStmt->bind_param('ii', $addressId, $userId);
    $success = $setStmt->execute();
    $setStmt->close();

    return $success;
}

/**
 * Deletes an address belonging to the user.
 */
function deleteUserAddress(mysqli $conn, int $userId, int $addressId): bool
{
    if ($userId < 1 || $addressId < 1 || !addressSchemaAvailable($conn)) {
        return false;
    }

    $target = getUserAddress($conn, $userId, $addressId);
    if ($target === null) {
        return false;
    }

    $wasDefault = (int) ($target['is_default'] ?? 0) === 1;

    $statement = $conn->prepare('DELETE FROM customer_addresses WHERE id = ? AND user_id = ?');
    if (!$statement) {
        return false;
    }
    $statement->bind_param('ii', $addressId, $userId);
    $success = $statement->execute();
    $statement->close();

    if ($success && $wasDefault) {
        // Designate the most recent remaining address as default
        $remaining = getUserAddresses($conn, $userId);
        if (!empty($remaining)) {
            $newDefaultId = (int) $remaining[0]['id'];
            $newDefStmt = $conn->prepare('UPDATE customer_addresses SET is_default = 1 WHERE id = ? AND user_id = ?');
            if ($newDefStmt) {
                $newDefStmt->bind_param('ii', $newDefaultId, $userId);
                $newDefStmt->execute();
                $newDefStmt->close();
            }
        }
    }

    return $success;
}
