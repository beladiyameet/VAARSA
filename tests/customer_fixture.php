<?php

declare(strict_types=1);

function createTestCustomer(mysqli $conn): int
{
    $username = 'test-customer-' . bin2hex(random_bytes(8));
    $email = $username . '@example.invalid';
    $passwordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

    $insert = $conn->prepare('INSERT INTO users (username, email, password, email_verified) VALUES (?, ?, ?, 1)');
    $insert->bind_param('sss', $username, $email, $passwordHash);
    $insert->execute();
    $userId = (int) $insert->insert_id;
    $insert->close();

    register_shutdown_function(static function () use ($conn, $userId): void {
        $delete = $conn->prepare('DELETE FROM users WHERE id = ?');
        $delete->bind_param('i', $userId);
        $delete->execute();
        $delete->close();
    });

    return $userId;
}
