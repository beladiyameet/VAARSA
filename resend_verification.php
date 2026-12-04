<?php
require_once __DIR__ . '/config.php';
app_session_start();

$csrfToken = sessionCsrfToken();
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $resendOutcome = 'invalid_request';
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $notice = 'Your session expired. Refresh the page and try again.';
        $resendOutcome = 'csrf_rejected';
    } else {
        $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
        $clientIp = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ? $_SERVER['REMOTE_ADDR'] : 'unknown-client';
        if ($email !== '' && strlen($email) <= 100 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            if (appAuthRateLimitBlocked($conn, 'verify_email', $email, $clientIp)) {
                $resendOutcome = 'rate_limited';
            } else {
                $statement = $conn->prepare('SELECT id, email, email_verified FROM users WHERE email = ? LIMIT 1');
                $statement->bind_param('s', $email);
                $statement->execute();
                $user = $statement->get_result()->fetch_assoc();
                $statement->close();
                if ($user === null) {
                    $resendOutcome = 'account_not_found';
                } elseif ((int) $user['email_verified'] === 1) {
                    $resendOutcome = 'account_already_verified';
                } else {
                    $transactionStarted = false;
                    try {
                        $conn->begin_transaction();
                        $transactionStarted = true;
                        $token = appAuthCreateToken($conn, (int) $user['id'], 'verify_email', 86400);
                        if (appAuthSendVerificationEmail((string) $user['email'], $token)) {
                            $conn->commit();
                            $resendOutcome = 'smtp_accepted';
                        } else {
                            $conn->rollback();
                            $resendOutcome = 'smtp_rejected';
                        }
                        $transactionStarted = false;
                    } catch (Throwable $error) {
                        if ($transactionStarted) {
                            $conn->rollback();
                        }
                        error_log('Verification resend outcome: token_transaction_failed.');
                        throw $error;
                    }
                }
            }
        } else {
            $resendOutcome = 'invalid_request';
        }
        if ($email !== '' && strlen($email) <= 100 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            appAuthRateLimitRecordAttempt($conn, 'verify_email', $email, $clientIp);
        }
        $notice = 'If the account needs verification, we attempted to send a link. For privacy, this page does not reveal whether an account matched; inbox delivery is not confirmed.';
    }
    error_log('Verification resend outcome: ' . $resendOutcome . '.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Resend email verification | Vaarsa</title>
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
                <h1>Resend verification</h1>
                <p class="auth-card__intro">Enter your account email address to request a new verification link. If no email arrives, check your spam folder, then try again later or contact the store administrator.</p>
                <?php if ($notice !== ''): ?><p class="form-message form-message--success" role="status"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
                <form method="post" action="resend_verification.php">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="auth-field">
                        <label for="email">Email address</label>
                        <input id="email" type="email" name="email" maxlength="100" autocomplete="email" required>
                    </div>
                    <button class="auth-submit" type="submit">Send verification link</button>
                </form>
                <p class="auth-switch"><a href="login.php">Return to sign in</a></p>
            </div>
        </section>
    </main>
</body>
</html>
