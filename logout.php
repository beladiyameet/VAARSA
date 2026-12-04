<?php
require_once __DIR__ . '/app/helpers.php';
app_session_start();

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($requestMethod !== 'GET' && $requestMethod !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if ($requestMethod === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Your session expired. Refresh the page and try again.');
    }

    $switchAccount = isset($_POST['switch']) && $_POST['switch'] === '1';
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'],
        ]);
    }

    session_destroy();
    redirect($switchAccount ? 'login.php?switch=1' : 'Home.php');
}

$switchAccount = isset($_GET['switch']) && $_GET['switch'] === '1';
$csrfToken = sessionCsrfToken();
$currentUsername = isset($_SESSION['username']) && is_string($_SESSION['username']) ? $_SESSION['username'] : null;
$returnTo = safeReturnPath($_GET['return_to'] ?? 'Home.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $switchAccount ? 'Switch account' : 'Sign out'; ?> | Vaarsa</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/comman.css?v=20261021.6">
    <link rel="stylesheet" href="css/app.css?v=20261021.6">
    <style>
        .logout-wrap {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            background:
                radial-gradient(ellipse at 15% 15%, rgba(188, 134, 47, 0.12), transparent 45%),
                radial-gradient(ellipse at 85% 85%, rgba(38, 62, 39, 0.10), transparent 45%),
                var(--app-background, #f7f5ed);
        }
        .logout-card {
            width: min(480px, 100%);
            background: #ffffff;
            border: 1px solid var(--app-line, #e6decb);
            border-radius: 20px;
            box-shadow: 0 20px 50px rgba(44, 48, 31, 0.12);
            padding: clamp(28px, 6vw, 40px);
            text-align: center;
        }
        .logout-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            margin-bottom: 24px;
        }
        .logout-brand img {
            height: 48px;
            width: auto;
            object-fit: contain;
        }
        .logout-icon-wrap {
            width: 72px;
            height: 72px;
            margin: 0 auto 18px;
            border-radius: 50%;
            background: rgba(38, 62, 39, 0.08);
            color: var(--app-green-dark, #263e27);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
        }
        .logout-title {
            font-family: Georgia, "Times New Roman", serif;
            font-size: clamp(24px, 4vw, 30px);
            color: var(--app-ink, #293326);
            margin: 0 0 10px;
            font-weight: 600;
        }
        .logout-user-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #f4efe4;
            border: 1px solid var(--app-line, #e6decb);
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 14px;
            color: var(--app-ink, #293326);
            margin-bottom: 14px;
        }
        .logout-desc {
            color: var(--app-muted, #77776b);
            font-size: 15px;
            line-height: 1.6;
            margin: 0 0 28px;
        }
        .logout-actions {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .logout-btn-submit {
            width: 100%;
            min-height: 48px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: var(--app-green-dark, #263e27);
            color: #ffffff;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s ease, transform 0.15s ease;
        }
        .logout-btn-submit:hover {
            background: #1c3020;
            transform: translateY(-1px);
        }
        .logout-btn-cancel {
            width: 100%;
            min-height: 48px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: transparent;
            color: var(--app-ink, #293326);
            border: 1px solid var(--app-line, #e6decb);
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            text-decoration: none;
            transition: background 0.2s ease, border-color 0.2s ease;
        }
        .logout-btn-cancel:hover {
            background: #f7f5ed;
            border-color: #bc862f;
        }
        @media (min-width: 440px) {
            .logout-actions {
                flex-direction: row-reverse;
            }
            .logout-btn-submit,
            .logout-btn-cancel {
                flex: 1;
            }
        }
    </style>
</head>
<body class="logout-page">
    <div class="logout-wrap">
        <main class="logout-card">
            <a href="Home.php" class="logout-brand" aria-label="Vaarsa Home">
                <img src="img/vaarsa-logo.png?v=2" alt="Vaarsa">
            </a>

            <div class="logout-icon-wrap" aria-hidden="true">
                <i class="fa-solid fa-arrow-right-from-bracket"></i>
            </div>

            <h1 class="logout-title"><?php echo $switchAccount ? 'Switch account' : 'Sign out of Vaarsa'; ?></h1>

            <?php if ($currentUsername !== null): ?>
                <div class="logout-user-pill">
                    <i class="fa-solid fa-circle-user" aria-hidden="true"></i>
                    <span>Signed in as <strong><?php echo htmlspecialchars($currentUsername, ENT_QUOTES, 'UTF-8'); ?></strong></span>
                </div>
            <?php endif; ?>

            <p class="logout-desc">
                <?php echo $switchAccount
                    ? 'Ending your current session will let you sign in with a different Vaarsa account.'
                    : 'Are you sure you want to end your current session? Any items in your cart will remain saved on this device.'; ?>
            </p>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php if ($switchAccount): ?>
                    <input type="hidden" name="switch" value="1">
                <?php endif; ?>

                <div class="logout-actions">
                    <button type="submit" class="logout-btn-submit">
                        <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
                        <span><?php echo $switchAccount ? 'Continue to sign in' : 'Sign out'; ?></span>
                    </button>
                    <a href="<?php echo htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8'); ?>" class="logout-btn-cancel">
                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                        <span>Cancel</span>
                    </a>
                </div>
            </form>
        </main>
    </div>
</body>
</html>
