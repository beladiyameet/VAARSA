<?php
require_once __DIR__ . '/config.php';
app_session_start();

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if ($userId === false || $userId === null || $userId < 1) {
    redirect(customerLoginUrl('profile.php'));
}

$csrfToken = sessionCsrfToken();
$errors = [];
$success = isset($_GET['updated'])
    ? (($_GET['updated'] ?? '') === 'email_pending'
        ? 'Your account details were updated. Verify the new email address before signing in again.'
        : 'Your account details have been updated.')
    : '';
$accountDeleteError = $_SESSION['account_delete_error'] ?? '';
unset($_SESSION['account_delete_error']);

$userStatement = $conn->prepare('SELECT username, email, password, email_verified FROM users WHERE id = ?');
$userStatement->bind_param('i', $userId);
$userStatement->execute();
$user = $userStatement->get_result()->fetch_assoc();
$userStatement->close();

if (!$user) {
    unset($_SESSION['user_id'], $_SESSION['username']);
    redirect(customerLoginUrl('profile.php'));
}

$username = $user['username'];
$email = $user['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
    $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
    $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
    $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
    $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Refresh the page and try again.';
    }
    if ($username === '' || strlen($username) > 100) {
        $errors[] = 'Enter a username with no more than 100 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $errors[] = 'Enter a valid email address with no more than 100 characters.';
    }

    if (!$errors) {
        $duplicateStatement = $conn->prepare('SELECT id, username, email FROM users WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1');
        $duplicateStatement->bind_param('ssi', $username, $email, $userId);
        $duplicateStatement->execute();
        $duplicate = $duplicateStatement->get_result()->fetch_assoc();
        $duplicateStatement->close();

        if ($duplicate) {
            if ($duplicate['username'] === $username) {
                $errors[] = 'That username is already in use.';
            }
            if ($duplicate['email'] === $email) {
                $errors[] = 'That email address is already in use.';
            }
        }
    }

    $passwordChangeRequested = $newPassword !== '' || $confirmPassword !== '';
    $emailChangeRequested = $email !== $user['email'];
    $currentPasswordRequired = $emailChangeRequested || $passwordChangeRequested;
    if ($currentPassword !== '' && !$currentPasswordRequired) {
        $currentPasswordRequired = true;
    }
    if (strlen($currentPassword) > 4096) {
        $errors[] = 'Your current password must be no more than 4096 bytes.';
    } elseif ($currentPasswordRequired && ($currentPassword === '' || !password_verify($currentPassword, $user['password']))) {
        $errors[] = 'Enter your current password to change your email or password.';
    }
    if ($passwordChangeRequested) {
        if (strlen($newPassword) < 8) {
            $errors[] = 'Your new password must be at least 8 characters.';
        } elseif (strlen($newPassword) > appPasswordMaxBytes()) {
            $errors[] = 'Your new password exceeds the maximum supported byte length.';
        }
        if ($newPassword !== $confirmPassword) {
            $errors[] = 'The new password and confirmation do not match.';
        }
    }

    if (!$errors) {
        $emailVerificationToken = null;
        $emailVerificationSent = true;
        $conn->begin_transaction();
        try {
            $verificationRequired = $emailChangeRequested ? 0 : (int) $user['email_verified'];
            if ($newPassword !== '') {
                $passwordHash = appPasswordHash($newPassword);
                $updateStatement = $conn->prepare(
                    'UPDATE users SET username = ?, email = ?, password = ?, email_verified = ? WHERE id = ?'
                );
                $updateStatement->bind_param('sssii', $username, $email, $passwordHash, $verificationRequired, $userId);
            } else {
                $updateStatement = $conn->prepare(
                    'UPDATE users SET username = ?, email = ?, email_verified = ? WHERE id = ?'
                );
                $updateStatement->bind_param('ssii', $username, $email, $verificationRequired, $userId);
            }
            $updateStatement->execute();
            $updateStatement->close();
            if ($emailChangeRequested) {
                $emailVerificationToken = appAuthCreateToken($conn, $userId, 'verify_email', 86400);
            }
            $conn->commit();
        } catch (mysqli_sql_exception $error) {
            $conn->rollback();
            if ((int) $error->getCode() === 1062) {
                $errors[] = 'That username or email address is already in use.';
            } else {
                throw $error;
            }
        } catch (Throwable $error) {
            $conn->rollback();
            throw $error;
        }
        if (!$errors && $emailChangeRequested && is_string($emailVerificationToken)) {
            $emailVerificationSent = appAuthSendVerificationEmail($email, $emailVerificationToken);
        }
        if ($errors) {
            $userStatement = $conn->prepare('SELECT username, email, password, email_verified FROM users WHERE id = ?');
            $userStatement->bind_param('i', $userId);
            $userStatement->execute();
            $user = $userStatement->get_result()->fetch_assoc();
            $userStatement->close();
        } else {
            $_SESSION['username'] = $username;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            if ($currentPasswordRequired) {
                app_regenerate_session_id();
            }
            if ($emailChangeRequested) {
                $_SESSION['email_verification_delivery_failed'] = !$emailVerificationSent;
            }
            redirect($emailChangeRequested
                ? 'profile.php?updated=email_pending'
                : 'profile.php?updated=1');
        }
    }
}

$summaryStatement = $conn->prepare(
    "SELECT COUNT(*) AS order_count, COALESCE(SUM(total_price * quantity), 0) AS order_value
     FROM orders WHERE user_id = ? AND customer_deleted_at IS NULL"
);
$summaryStatement->bind_param('i', $userId);
$summaryStatement->execute();
$orderSummary = $summaryStatement->get_result()->fetch_assoc();
$summaryStatement->close();

$ordersStatement = $conn->prepare(
    "SELECT o.id, o.quantity, o.total_price, o.payment_status, o.order_date,
            COALESCE(o.product_name_snapshot, s.name, p.name, 'Product no longer available') AS product_name
     FROM orders o
     LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
     LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
     LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
     WHERE o.user_id = ? AND o.customer_deleted_at IS NULL
     ORDER BY o.order_date DESC, o.id DESC LIMIT 5"
);
$ordersStatement->bind_param('i', $userId);
$ordersStatement->execute();
$recentOrders = $ordersStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$ordersStatement->close();

function profileEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My account | Vaarsa</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/comman.css?v=20261021.6">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/app.css?v=20261022.1">
    <link rel="stylesheet" href="css/my_orders.css?v=20261126.1">
    <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
</head>
<body class="profile-page">
    <?php
    $storeHeaderActive = 'profile';
    require __DIR__ . '/app/views/store_header.php';
    ?>
    <main class="account-page">
        <section class="account-heading">
            <div class="account-identity">
                <span class="account-avatar" aria-hidden="true"><?php echo profileEscape(strtoupper(substr($user['username'], 0, 1))); ?></span>
                <div>
                    <p class="store-eyebrow">Your Vaarsa account</p>
                    <h1>Welcome, <?php echo profileEscape($user['username']); ?></h1>
                    <p><?php echo profileEscape($user['email']); ?></p>
                </div>
            </div>
            <span class="account-member-badge"><i class="fa-solid fa-leaf" aria-hidden="true"></i> Vaarsa member</span>
        </section>

        <div class="account-overview">
            <article><span class="account-overview__icon"><i class="fa-solid fa-box" aria-hidden="true"></i></span><span>Visible orders</span><strong><?php echo (int) $orderSummary['order_count']; ?></strong></article>
            <article><span class="account-overview__icon"><i class="fa-solid fa-indian-rupee-sign" aria-hidden="true"></i></span><span>Order value</span><strong>₹<?php echo number_format((float) $orderSummary['order_value'], 2); ?></strong></article>
        </div>

        <nav class="account-shortcuts" aria-label="Account shortcuts">
            <a href="customer_dashboard.php"><i class="fa-solid fa-gauge-high" aria-hidden="true"></i><span><strong>Customer Dashboard</strong><small>Live tracking & saved addresses</small></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            <a href="my_orders.php"><i class="fa-solid fa-receipt" aria-hidden="true"></i><span><strong>Order history</strong><small>Track or manage your orders</small></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            <a href="shopping.php"><i class="fa-solid fa-store" aria-hidden="true"></i><span><strong>Continue shopping</strong><small>Explore the Vaarsa collection</small></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            <a href="logout.php?switch=1"><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i><span><strong>Switch account</strong><small>Sign in with another account</small></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            <a href="logout.php"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i><span><strong>Sign out</strong><small>Securely end this session</small></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        </nav>

        <section class="account-card" aria-labelledby="profile-title">
            <div class="account-card__heading">
                <div><p class="store-eyebrow">Personal details</p><h2 id="profile-title">Account information</h2><p>Keep your login details current and secure.</p></div>
                <a class="account-switch" href="logout.php?switch=1">Switch account</a>
            </div>
            <?php if ($success !== ''): ?><p class="form-message form-message--success" role="status"><?php echo profileEscape($success); ?></p><?php endif; ?>
            <?php if (isset($_SESSION['email_verification_delivery_failed'])): ?>
                <?php if ($_SESSION['email_verification_delivery_failed']): ?>
                    <p class="form-message form-message--error" role="alert">The new address is saved but the mail server did not accept the verification message. <a href="resend_verification.php">Request another verification email</a>.</p>
                <?php else: ?>
                    <p class="form-message form-message--success" role="status">The mail server accepted a verification link for the new address; inbox delivery is not confirmed.</p>
                <?php endif; unset($_SESSION['email_verification_delivery_failed']); ?>
            <?php endif; ?>
            <?php if ($emailChangeRequested ?? false): ?>
                <?php if ($emailVerificationSent ?? true): ?>
                    <p class="form-message form-message--success" role="status">The mail server accepted a verification link for the new address; inbox delivery is not confirmed.</p>
                <?php else: ?>
                    <p class="form-message form-message--error" role="alert">The new address is saved but the mail server did not accept the verification message. <a href="resend_verification.php">Request another verification email</a>.</p>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($errors): ?>
                <div class="form-message form-message--error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?php echo profileEscape($error); ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>
            <form method="post" class="account-form">
                <input type="hidden" name="csrf_token" value="<?php echo profileEscape($csrfToken); ?>">
                <div class="account-form__grid">
                    <div class="account-form__field">
                        <label for="profile-username">Username</label>
                        <input id="profile-username" name="username" type="text" maxlength="100" value="<?php echo profileEscape($username); ?>" autocomplete="username" required>
                    </div>
                    <div class="account-form__field">
                        <label for="profile-email">Email address</label>
                        <input id="profile-email" name="email" type="email" maxlength="100" value="<?php echo profileEscape($email); ?>" autocomplete="email" required>
                    </div>
                </div>
                <fieldset class="account-password-fields">
                    <legend>Change password <span>Optional</span></legend>
                    <p>Leave the new-password fields blank to keep your current password. Your current password is required to change your email or password; username-only changes do not require it.</p>
                    <div class="account-form__grid">
                        <div class="account-form__field">
                            <label for="current-password">Current password</label>
                            <input id="current-password" name="current_password" type="password" autocomplete="current-password">
                        </div>
                        <div class="account-form__field">
                            <label for="new-password">New password</label>
                            <input id="new-password" name="new_password" type="password" minlength="8" autocomplete="new-password">
                        </div>
                        <div class="account-form__field">
                            <label for="confirm-password">Confirm new password</label>
                            <input id="confirm-password" name="confirm_password" type="password" minlength="8" autocomplete="new-password">
                        </div>
                    </div>
                </fieldset>
                <button class="checkout-btn" type="submit">Save account details</button>
            </form>
            <p class="account-note">Delivery address and phone are collected securely for each order and are not stored as account profile fields.</p>
        </section>

        <section class="account-card" aria-labelledby="delete-account-title">
            <div class="account-card__heading">
                <div><p class="store-eyebrow">Account control</p><h2 id="delete-account-title">Delete account</h2></div>
            </div>
            <?php if (is_string($accountDeleteError) && $accountDeleteError !== ''): ?><p class="form-message form-message--error" role="alert"><?php echo profileEscape($accountDeleteError); ?></p><?php endif; ?>
            <p>Accounts with any order history cannot be deleted, so order and payment records remain available. If your account has no orders, deleting it also signs you out.</p>
            <form method="post" action="delete_account.php" class="account-form" onsubmit="return confirm('Permanently delete this account? This cannot be undone.');">
                <input type="hidden" name="csrf_token" value="<?php echo profileEscape($csrfToken); ?>">
                <div class="account-form__field">
                    <label for="delete-account-password">Current password</label>
                    <input id="delete-account-password" name="current_password" type="password" autocomplete="current-password" required>
                </div>
                <label><input type="checkbox" name="confirm_delete" value="1" required> I understand this permanently deletes my account if I have no order history.</label>
                <button class="checkout-btn" type="submit">Delete account</button>
            </form>
        </section>

        <section class="account-card" aria-labelledby="recent-orders-title">
            <div class="account-card__heading">
                <div><p class="store-eyebrow">Your purchases</p><h2 id="recent-orders-title">Recent orders</h2></div>
                <a class="account-switch" href="my_orders.php">View all orders</a>
            </div>
            <?php if (!$recentOrders): ?>
                <p>You have no visible orders yet. <a href="shopping.php">Explore the shop</a>.</p>
            <?php else: ?>
                <div class="account-orders-wrap">
                    <table class="account-orders">
                        <thead><tr><th>Product</th><th>Placed</th><th>Quantity</th><th>Total</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentOrders as $order): ?>
                            <tr>
                                <td><?php echo profileEscape($order['product_name']); ?></td>
                                <td><?php echo profileEscape(date('M j, Y', strtotime($order['order_date']))); ?></td>
                                <td><?php echo (int) $order['quantity']; ?></td>
                                <td>₹<?php echo number_format((float) $order['total_price'] * (int) $order['quantity'], 2); ?></td>
                                <td><span class="account-order-status account-order-status--<?php echo $order['payment_status'] === 'completed' ? 'completed' : 'pending'; ?>"><?php echo profileEscape(ucfirst($order['payment_status'])); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
