<?php

declare(strict_types=1);

if (!function_exists('app_is_trusted_proxy')) {
    function app_is_trusted_proxy(?string $remoteAddr): bool
    {
        if ($remoteAddr === null || $remoteAddr === '') {
            return false;
        }

        $rawConfig = getenv('TRUSTED_PROXIES');
        if (!is_string($rawConfig) || trim($rawConfig) === '') {
            return false;
        }

        // Strict rule: Parse TRUSTED_PROXIES as a list of exact IP addresses.
        // Wildcard '*' is explicitly rejected to prevent trusting arbitrary clients.
        $rawEntries = array_map('trim', explode(',', $rawConfig));
        $validIps = [];
        foreach ($rawEntries as $entry) {
            if ($entry === '*' || $entry === '') {
                continue;
            }
            if (filter_var($entry, FILTER_VALIDATE_IP)) {
                $validIps[] = $entry;
            }
        }

        return in_array($remoteAddr, $validIps, true);
    }
}

if (!function_exists('app_is_https')) {
    function app_is_https(): bool
    {
        // Direct HTTPS indicators (always trusted directly from web server)
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off' && (string) $_SERVER['HTTPS'] !== '0') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443') {
            return true;
        }

        // If explicitly forced by cloud environment (e.g. Render, Railway, AWS ALB)
        // where SSL is terminated at edge load balancer and container only receives HTTP port 80:
        if (getenv('APP_FORCE_HTTPS') === '1') {
            $proto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
            if ($proto === 'https' || (empty($proto) && !empty($_SERVER['HTTP_HOST']))) {
                return true;
            }
        }

        // Forwarded headers are ONLY evaluated if the request arrived from a verified trusted proxy IP
        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
        if (app_is_trusted_proxy($remoteAddr)) {
            $proto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
            if ($proto === 'https') {
                return true;
            }
            $ssl = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? ''));
            if ($ssl === 'on') {
                return true;
            }
            if (isset($_SERVER['HTTP_CF_VISITOR']) && str_contains((string) $_SERVER['HTTP_CF_VISITOR'], '"https"')) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('app_session_start')) {
    function app_session_start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $isHttps = app_is_https();
            $appEnv = strtolower((string) (getenv('APP_ENV') ?: 'development'));
            $isProduction = $appEnv === 'production';
            $forceHttps = $isProduction || (getenv('APP_FORCE_HTTPS') === '1');

            // In production or when forced, prevent session cookies from being issued over plain HTTP
            if ($forceHttps && !$isHttps && PHP_SAPI !== 'cli') {
                $rawHost = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '');
                $safeHost = (is_string($rawHost) && preg_match('/\A[a-zA-Z0-9.\-]+(?::\d{1,5})?\z/', $rawHost) === 1) ? $rawHost : '';

                $rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
                $parsedUri = parse_url($rawUri);
                $safePath = (isset($parsedUri['path']) && $parsedUri['path'] !== '') ? $parsedUri['path'] : '/';
                if ($safePath[0] !== '/') {
                    $safePath = '/' . $safePath;
                }
                $safeQuery = (isset($parsedUri['query']) && $parsedUri['query'] !== '') ? '?' . $parsedUri['query'] : '';
                $redirectUrl = 'https://' . $safeHost . $safePath . $safeQuery;

                if ($safeHost !== '' && !headers_sent()) {
                    http_response_code(301);
                    header('Location: ' . $redirectUrl);
                    exit();
                }

                http_response_code(403);
                exit('Insecure session rejected: HTTPS is required in production.');
            }

            $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
            $tabContext = is_string($requestPath)
                ? preg_match('#\A(.*)/account-tab/([a-f0-9]{64})(?:/|$)#', $requestPath, $tabMatch) === 1
                : false;
            if (
                ini_set('session.use_only_cookies', '1') === false ||
                ini_set('session.use_strict_mode', '1') === false ||
                ini_set('session.cookie_httponly', '1') === false
            ) {
                throw new RuntimeException('Unable to configure secure session handling.');
            }

            $cookie = session_get_cookie_params();
            $secureCookie = $isHttps;
            $cookiePath = $cookie['path'];
            if ($tabContext) {
                $tabToken = $tabMatch[2];
                $tabName = 'VAARSATAB' . strtoupper(substr($tabToken, 0, 24));
                if (!session_name($tabName)) {
                    throw new RuntimeException('Unable to select the isolated account-tab session.');
                }
                $cookiePath = rtrim($tabMatch[1], '/') . '/account-tab/' . $tabToken . '/';
                if ($cookiePath[0] !== '/') {
                    $cookiePath = '/' . $cookiePath;
                }
                header('Referrer-Policy: no-referrer');
                header('Cache-Control: no-store');
            }

            if (!session_set_cookie_params([
                'lifetime' => $cookie['lifetime'],
                'path' => $cookiePath,
                'domain' => $cookie['domain'],
                'secure' => $secureCookie,
                'httponly' => true,
                'samesite' => 'Lax',
            ])) {
                throw new RuntimeException('Unable to configure session cookie settings.');
            }

            if (!session_start()) {
                throw new RuntimeException('Unable to start the application session.');
            }

            app_security_headers();
        }
    }
}

if (!function_exists('app_regenerate_session_id')) {
    function app_regenerate_session_id(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !session_regenerate_id(true)) {
            throw new RuntimeException('Unable to rotate the application session ID.');
        }
    }
}

if (!function_exists('app_security_headers')) {
    function app_security_headers(): void
    {
        if (headers_sent()) {
            return;
        }

        $https = app_is_https();

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https://api.qrserver.com https://quickchart.io; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://fonts.googleapis.com; script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com; connect-src 'self' https://cdnjs.cloudflare.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
        if ($https) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): void
    {
        header('Location: ' . $path);
        exit();
    }
}

if (!function_exists('safeReturnPath')) {
    function safeReturnPath($candidate, string $fallback = 'Home.php'): string
    {
        if (!is_string($candidate) || $candidate === '' || str_contains($candidate, '\\')) {
            return $fallback;
        }

        $parts = parse_url($candidate);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return $fallback;
        }

        $path = $parts['path'] ?? '';
        $allowedPages = [
            'Home.php',
            'shopping.php',
            'about.php',
            'contact.php',
            'cart.php',
            'cod_form.php',
            'customer_dashboard.php',
            'my_orders.php',
            'profile.php',
        ];
        if (!in_array($path, $allowedPages, true)) {
            return $fallback;
        }

        return $path;
    }
}

if (!function_exists('customerLoginUrl')) {
    function customerLoginUrl(string $returnTo = 'Home.php'): string
    {
        return 'login.php?return_to=' . rawurlencode(safeReturnPath($returnTo));
    }
}

if (!function_exists('normalizePhoneNumber')) {
    function normalizePhoneNumber(string $rawPhone): string
    {
        $digits = preg_replace('/\D+/', '', $rawPhone);
        if ($digits === null || $digits === '') {
            return '';
        }
        // Normalize 12-digit Indian number starting with 91 (e.g. 919876543210 -> 9876543210)
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }
        // Normalize 11-digit number starting with 0 (e.g. 09876543210 -> 9876543210)
        elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }
}

if (!function_exists('isValidPhoneNumber')) {
    function isValidPhoneNumber(string $phone): bool
    {
        $digits = normalizePhoneNumber($phone);

        return preg_match('/^[0-9]{7,15}$/', $digits) === 1;
    }
}

if (!function_exists('sessionCsrfToken')) {
    function sessionCsrfToken(string $key = 'csrf_token'): string
    {
        if (
            !isset($_SESSION[$key]) ||
            !is_string($_SESSION[$key]) ||
            preg_match('/\A[a-f0-9]{64}\z/', $_SESSION[$key]) !== 1
        ) {
            $_SESSION[$key] = bin2hex(random_bytes(32));
        }

        return $_SESSION[$key];
    }
}

if (!function_exists('isValidSessionCsrfToken')) {
    function isValidSessionCsrfToken($submittedToken, string $key = 'csrf_token'): bool
    {
        $sessionToken = $_SESSION[$key] ?? null;

        return is_string($submittedToken)
            && preg_match('/\A[a-f0-9]{64}\z/', $submittedToken) === 1
            && is_string($sessionToken)
            && preg_match('/\A[a-f0-9]{64}\z/', $sessionToken) === 1
            && hash_equals($sessionToken, $submittedToken);
    }
}

if (!function_exists('getCartCount')) {
    function getCartCount(): int
    {
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            return 0;
        }

        return array_sum(array_map(
            static function ($item): int {
                return is_array($item) && isset($item['quantity']) ? max(0, (int) $item['quantity']) : 0;
            },
            $_SESSION['cart']
        ));
    }
}

require_once __DIR__ . '/rate_limiter.php';

