<?php
require_once __DIR__ . '/config.php';
app_session_start();

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$csrfToken = sessionCsrfToken();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your session expired. Refresh this page and reopen the email link.';
    } else {
        $token = isset($_POST['token']) && is_string($_POST['token']) ? $_POST['token'] : '';
        $verified = appAuthConsumeToken(
            $conn,
            $token,
            'verify_email',
            static function (int $userId) use ($conn): void {
                $statement = $conn->prepare('UPDATE users SET email_verified = 1 WHERE id = ?');
                $statement->bind_param('i', $userId);
                $statement->execute();
                $statement->close();

                $verifyCheck = $conn->prepare('SELECT id FROM users WHERE id = ? AND email_verified = 1');
                $verifyCheck->bind_param('i', $userId);
                $verifyCheck->execute();
                $isVerified = $verifyCheck->get_result()->num_rows === 1;
                $verifyCheck->close();
                if (!$isVerified) {
                    throw new RuntimeException('The account email could not be verified.');
                }
            }
        );
        if ($verified) {
            $_SESSION['auth_notice'] = 'Your email address is verified. You can now sign in.';
            redirect('login.php');
        }
        http_response_code(400);
        $tokenStatus = appAuthTokenFailureStatus($conn, $token, 'verify_email');
        $error = match ($tokenStatus) {
            'expired' => 'This verification link has expired. Request a new verification email and try again.',
            'used' => 'This verification link has already been used. You can sign in if your email is verified, or request a new link.',
            default => 'This verification link is invalid. Check the link or request a new verification email.',
        };
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify email | Vaarsa</title>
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
                <p class="auth-card__eyebrow">Account security</p>
                <h1>Verify your email</h1>
                <p class="auth-card__intro">Confirm the email address for your Vaarsa account.</p>
                <?php if ($error !== ''): ?><p class="form-message form-message--error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
                <p id="token-status" class="form-message form-message--error" role="alert" <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>hidden<?php endif; ?>>Open this page from the verification email in a browser with JavaScript enabled.</p>
                <form method="post" action="verify_email.php">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="token" id="account-token" value="">
                    <button class="auth-submit" type="submit" id="verify-submit" disabled>Verify email address</button>
                </form>
                <p class="auth-switch"><a href="resend_verification.php">Request a new verification email</a></p>
                <p class="auth-switch"><a href="login.php">Return to sign in</a></p>
            </div>
        </section>
    </main>
    <script>
        const tokenMatch = location.hash.match(/^#token=([a-f0-9]{64})$/);
        const tokenInput = document.getElementById('account-token');
        const tokenStatus = document.getElementById('token-status');
        const submitButton = document.getElementById('verify-submit');
        if (tokenMatch) {
            tokenInput.value = tokenMatch[1];
            tokenStatus.hidden = true;
            submitButton.disabled = false;
        } else if (!tokenStatus.hidden) {
            tokenStatus.textContent = 'No valid verification token was found in this link. Open the latest verification email, or request a new link.';
        }
        history.replaceState(null, document.title, location.pathname);
    </script>
</body>
</html>
