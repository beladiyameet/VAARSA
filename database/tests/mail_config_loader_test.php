<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/account_security.php';

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $assertions++;
    echo 'PASS: ' . $message . PHP_EOL;
};

$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vaarsa-mail-config-' . bin2hex(random_bytes(8));
$documentRoot = $testRoot . DIRECTORY_SEPARATOR . 'web';
$privateRoot = $testRoot . DIRECTORY_SEPARATOR . 'private';
if (!mkdir($documentRoot, 0700, true) || !mkdir($privateRoot, 0700, true)) {
    throw new RuntimeException('Unable to create isolated mail configuration test directories.');
}

$settings = [
    'APP_SMTP_HOST' => 'smtp.example.invalid',
    'APP_SMTP_PORT' => '587',
    'APP_SMTP_ENCRYPTION' => 'tls',
    'APP_SMTP_USERNAME' => 'synthetic-user@example.invalid',
    'APP_SMTP_PASSWORD' => 'synthetic-test-password',
    'APP_MAIL_FROM' => 'synthetic-user@example.invalid',
    'APP_BASE_URL' => 'https://accounts.example.invalid',
];
$contents = "<?php\nreturn " . var_export($settings, true) . ";\n";
$webConfig = $documentRoot . DIRECTORY_SEPARATOR . 'mail.php';
$privateConfig = $privateRoot . DIRECTORY_SEPARATOR . 'mail.php';
file_put_contents($webConfig, $contents);
file_put_contents($privateConfig, $contents);

$environmentNames = array_keys($settings);
try {
    foreach ($environmentNames as $name) {
        putenv($name);
    }
    $_SERVER['DOCUMENT_ROOT'] = $documentRoot;
    putenv('APP_PRIVATE_MAIL_CONFIG=' . $webConfig);
    $webRootRejected = false;
    try {
        appAuthMailSettings();
    } catch (RuntimeException $error) {
        $webRootRejected = $error->getMessage() === 'The private mail configuration must be outside the web document root.';
    }
    $assert($webRootRejected, 'private mail configuration inside the document root is rejected');

    putenv('APP_PRIVATE_MAIL_CONFIG=' . $privateConfig);
    $loaded = appAuthMailSettings();
    $assert(
        ($loaded['APP_SMTP_HOST'] ?? null) === $settings['APP_SMTP_HOST'] &&
            ($loaded['APP_SMTP_PORT'] ?? null) === '587' &&
            ($loaded['APP_SMTP_ENCRYPTION'] ?? null) === 'tls',
        'readable private mail file settings load successfully'
    );
    $assert(
        appAuthMailSetting('APP_SMTP_HOST') === $settings['APP_SMTP_HOST'],
        'private file value is used when no non-empty environment override exists'
    );

    putenv('DB_NAME=o_product_task4_restore_20261022');
    putenv('APP_BASE_URL');
    $assert(
        appConfiguredPublicBaseUrl() === null,
        'noncanonical database refuses to reuse the shared private base URL'
    );
    putenv('APP_BASE_URL=https://staging.example.invalid/store');
    $syntheticToken = str_repeat('a', 64);
    $assert(
        appConfiguredPublicBaseUrl() === 'https://staging.example.invalid/store',
        'noncanonical database accepts an explicit deployment base URL'
    );
    $assert(
        appAuthActionUrl('verify_email.php', $syntheticToken) ===
            'https://staging.example.invalid/store/verify_email.php#token=' . $syntheticToken,
        'verification URL uses the explicit staging base and token fragment'
    );
    $assert(
        appAuthActionUrl('reset_password.php', $syntheticToken) ===
            'https://staging.example.invalid/store/reset_password.php#token=' . $syntheticToken,
        'reset URL uses the explicit staging base and token fragment'
    );
    putenv('DB_NAME');
    putenv('APP_BASE_URL=' . $settings['APP_BASE_URL']);

    putenv('APP_SMTP_HOST=environment.example.invalid');
    $assert(
        appAuthMailSetting('APP_SMTP_HOST') === 'environment.example.invalid',
        'non-empty SMTP environment variable overrides the private file'
    );
    putenv('APP_SMTP_HOST=');
    $assert(
        appAuthMailSetting('APP_SMTP_HOST') === $settings['APP_SMTP_HOST'],
        'empty SMTP environment value falls back to private file'
    );

    $safeResponse = appAuthSmtpSafeResponse(
        'Rejected synthetic-user@example.invalid synthetic-test-password ' .
        base64_encode($settings['APP_SMTP_PASSWORD']) . ' ' . str_repeat('a', 64)
    );
    $assert(
        strpos($safeResponse, $settings['APP_SMTP_USERNAME']) === false &&
            strpos($safeResponse, $settings['APP_SMTP_PASSWORD']) === false &&
            strpos($safeResponse, str_repeat('a', 64)) === false,
        'SMTP diagnostic sanitization omits credentials, email address, and token-like strings'
    );
} finally {
    foreach ($environmentNames as $name) {
        putenv($name);
    }
    putenv('DB_NAME');
    putenv('APP_PRIVATE_MAIL_CONFIG');
    unset($_SERVER['DOCUMENT_ROOT']);
    foreach ([$webConfig, $privateConfig] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach ([$documentRoot, $privateRoot, $testRoot] as $directory) {
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}

echo 'PASS: mail configuration loader (' . $assertions . ' assertions).' . PHP_EOL;
