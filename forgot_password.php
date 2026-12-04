<?php
require_once __DIR__ . '/config.php';
app_session_start();

$csrfToken = sessionCsrfToken();
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $notice = 'Your session expired. Refresh the page and try again.';
    } else {
        $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
        $clientIp = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ? $_SERVER['REMOTE_ADDR'] : 'unknown-client';
        if ($email !== '' && strlen($email) <= 100 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            if (!appAuthRateLimitBlocked($conn, 'password_reset', $email, $clientIp)) {
                $statement = $conn->prepare('SELECT id, email FROM users WHERE email = ? LIMIT 1');
                $statement->bind_param('s', $email);
                $statement->execute();
                $user = $statement->get_result()->fetch_assoc();
                $statement->close();
                if ($user !== null) {
                    $token = appAuthCreateToken($conn, (int) $user['id'], 'reset_password', 1800);
                    appAuthSendPasswordResetEmail((string) $user['email'], $token);
                }
            }
            appAuthRateLimitRecordAttempt($conn, 'password_reset', $email, $clientIp);
        }
        $notice = 'If an account matches that address, we attempted to send reset instructions. For privacy, this page does not reveal whether an account matched; inbox delivery is not confirmed.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot password | Vaarsa</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/auth.css?v=20261021.1">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
</head>
<body class="auth-page">
    <?php
    $storeHeaderActive = 'login';
    require __DIR__ . '/app/views/store_header.php';
    ?>
    <main class="auth-layout auth-layout--single">
        <section class="auth-panel">
            <div class="auth-panel__top">
                <a href="Home.php">Back to the store <span aria-hidden="true">↗</span></a>
            </div>
            <div class="auth-card">
                <a class="auth-card__brand" href="Home.php" aria-label="Vaarsa home">
                    <img src="img/vaarsa-logo.png?v=2" alt="Vaarsa — Roots of trust">
                </a>
                <p class="auth-card__eyebrow">Account recovery</p>
                <h1>Reset your password</h1>
                <p class="auth-card__intro">Enter your account email address. If it matches, we will send a time-limited reset link. If no email arrives, check your spam folder, then try again later or contact the store administrator.</p>
                <?php if ($notice !== ''): ?><p class="form-message form-message--success" role="status"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
                <form method="post" action="forgot_password.php">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="auth-field">
                        <label for="email">Email address</label>
                        <input id="email" type="email" name="email" maxlength="100" autocomplete="email" required>
                    </div>
                    <button class="auth-submit" type="submit">Send reset instructions</button>
                </form>
                <p class="auth-switch"><a href="login.php">Return to sign in</a></p>
            </div>
        </section>
    </main>
</body>
</html>
