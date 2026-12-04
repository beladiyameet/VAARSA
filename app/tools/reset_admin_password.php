<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

require_once dirname(__DIR__) . '/config/app.php';

$email = $argv[1] ?? '';
$password = getenv('ADMIN_RESET_PASSWORD');

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !is_string($password) ||
    strlen($password) < 12 ||
    strlen($password) > appPasswordMaxBytes()
) {
    fwrite(STDERR, "A valid administrator email and a password of at least 12 characters are required.\n");
    exit(1);
}

$statement = $conn->prepare(
    'INSERT INTO admin (email, password) VALUES (?, ?)
     ON DUPLICATE KEY UPDATE password = VALUES(password)'
);
$passwordHash = appPasswordHash($password);
$statement->bind_param('ss', $email, $passwordHash);
$statement->execute();
$changed = $statement->affected_rows;
$statement->close();

if ($changed < 1) {
    fwrite(STDERR, "Administrator account was not created or updated.\n");
    exit(1);
}

fwrite(STDOUT, "Administrator account created or password updated for {$email}.\n");
