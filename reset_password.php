<?php
require_once __DIR__ . '/config.php';
app_session_start();

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$csrfToken = sessionCsrfToken();
$error = '';
$success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your session expired. Refresh this page and reopen the reset link.';
    } else {
        $token = isset($_POST['token']) && is_string($_POST['token']) ? $_POST['token'] : '';
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $confirmation = isset($_POST['password_confirmation']) && is_string($_POST['password_confirmation'])
            ? $_POST['password_confirmation']
            : '';
        if (strlen($password) < 8 || strlen($password) > appPasswordMaxBytes()) {
            $error = 'Choose a password that is at least 8 characters and within the supported byte limit.';
        } elseif ($password !== $confirmation) {
            $error = 'The password and confirmation do not match.';
        } else {
            $passwordHash = appPasswordHash($password);
            $success = appAuthConsumeToken(
                $conn,
                $token,
                'reset_password',
                static function (int $userId) use ($conn, $passwordHash): void {
                    $statement = $conn->prepare(
                        'UPDATE users SET password = ?, email_verified = 1 WHERE id = ?'
                    );
                    $statement->bind_param('si', $passwordHash, $userId);
                    $statement->execute();
                    $updated = $statement->affected_rows === 1;
                    $statement->close();
                    if (!$updated) {
                        throw new RuntimeException('The account password could not be updated.');
                    }
                }
            );
            if ($success) {
                $_SESSION['auth_notice'] = 'Your password was changed. Sign in with the new password.';
                redirect('login.php');
            }
            http_response_code(400);
            $tokenStatus = appAuthTokenFailureStatus($conn, $token, 'reset_password');
            $error = match ($tokenStatus) {
                'expired' => 'This reset link has expired. Request a new password reset email and try again.',
                'used' => 'This reset link has already been used. Request a new password reset email if you still need to change your password.',
                default => 'This reset link is invalid. Check the link or request a new password reset email.',
            };
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Choose a new password | Vaarsa</title>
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
                <h1>Choose a new password</h1>
                <p class="auth-card__intro">Reset links expire after 30 minutes and can only be used once.</p>
                <?php if ($error !== ''): ?><p class="form-message form-message--error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
                <p id="token-status" class="form-message form-message--error" role="alert">Open this page from the reset email in a browser with JavaScript enabled.</p>
                <form method="post" action="reset_password.php">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="token" id="account-token" value="">
                    <div class="auth-field">
                        <label for="password">New password</label>
                        <input id="password" type="password" name="password" minlength="8" maxlength="4096" autocomplete="new-password" required>
                    </div>
                    <div class="auth-field">
                        <label for="password-confirmation">Confirm new password</label>
                        <input id="password-confirmation" type="password" name="password_confirmation" minlength="8" maxlength="4096" autocomplete="new-password" required>
                    </div>
                    <button class="auth-submit" type="submit">Save new password</button>
                </form>
                <p class="auth-switch"><a href="forgot_password.php">Request a new reset link</a></p>
            </div>
        </section>
    </main>
    <script>
        const tokenMatch = location.hash.match(/^#token=([a-f0-9]{64})$/);
        const tokenInput = document.getElementById('account-token');
        const tokenStatus = document.getElementById('token-status');
        if (tokenMatch) {
            tokenInput.value = tokenMatch[1];
            tokenStatus.hidden = true;
        }
        history.replaceState(null, document.title, location.pathname);
    </script>
</body>
</html>
