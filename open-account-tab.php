<?php

declare(strict_types=1);

require_once __DIR__ . '/app/helpers.php';

$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$basePath = '';
if (
    is_string($requestPath) &&
    preg_match('#\A(.*)/account-tab/[a-f0-9]{64}(?:/|$)#', $requestPath, $matches) === 1
) {
    $basePath = $matches[1];
} else {
    $scriptDirectory = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    $basePath = $scriptDirectory === '/' || $scriptDirectory === '.' ? '' : rtrim($scriptDirectory, '/');
}

$basePath = implode('/', array_map(
    static fn (string $segment): string => rawurlencode(rawurldecode($segment)),
    explode('/', trim($basePath, '/'))
));
$basePath = $basePath === '' ? '' : '/' . $basePath;

$returnTo = safeReturnPath($_GET['return_to'] ?? null);
$tabToken = bin2hex(random_bytes(32));
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header('Location: ' . $basePath . '/account-tab/' . $tabToken . '/login.php?return_to=' . rawurlencode($returnTo));
exit();
