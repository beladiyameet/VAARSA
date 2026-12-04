<?php
require_once __DIR__ . '/app/controllers/server.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f1e3">
    <meta name="description" content="Create a Vaarsa account and bring thoughtfully sourced organic essentials to your home.">
    <title>Create an account | Vaarsa</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/auth.css?v=20261021.1">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
</head>
<body class="auth-page auth-page--register">
    <?php
    $storeHeaderActive = 'register';
    require __DIR__ . '/app/views/store_header.php';
    ?>
    <main class="auth-layout">
        <aside class="auth-story" aria-label="About Vaarsa">
            <a class="auth-brand" href="Home.php" aria-label="Vaarsa home">
                <img src="img/vaarsa-logo.png?v=2" alt="Vaarsa — Roots of trust">
            </a>
            <p class="auth-overline">A more natural everyday starts here</p>
            <h1>Make room for<br>something genuine.</h1>
            <p class="auth-story__copy">Create your account and discover organic essentials selected with the land, the maker, and your table in mind.</p>
            <div class="auth-quote">
                <span aria-hidden="true">“</span>
                <p>Good things grow from good roots.</p>
                <small>THE VAARSA PROMISE</small>
            </div>
            <p class="auth-story__motto">Vaarsa <span>·</span> Roots of trust</p>
        </aside>

        <section class="auth-panel" aria-labelledby="auth-title">
            <div class="auth-panel__top">
                <a href="Home.php">Back to the store <span aria-hidden="true">↗</span></a>
            </div>
            <div class="auth-card">
                <p class="auth-card__eyebrow">Join our table</p>
                <h2 id="auth-title">Your roots with Vaarsa.</h2>
                <p class="auth-card__intro">Create an account for thoughtful finds and easy order tracking.</p>
                <?php if ($authNotice !== ''): ?>
                    <p class="form-message form-message--success" role="status"><?php echo htmlspecialchars($authNotice, ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="auth-switch"><a href="resend_verification.php">Request another verification email</a></p>
                <?php endif; ?>
                <p class="auth-switch">Regular tabs share a sign-in. To keep another account separate, <a href="open-account-tab.php?return_to=<?php echo rawurlencode($returnTo); ?>" target="_blank" rel="noopener">open a separate sign-in tab</a>.</p>

                <form method="post" action="register.php">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php include __DIR__ . '/errors.php'; ?>
                    <div class="auth-field">
                        <label for="username">Username</label>
                        <input id="username" type="text" name="username" value="<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>" autocomplete="username" maxlength="100" required>
                    </div>
                    <div class="auth-field">
                        <label for="email">Email address</label>
                        <input id="email" type="email" name="email" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" autocomplete="email" maxlength="100" pattern="[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}" title="Please enter a valid email address (e.g. name@example.com)" required>
                    </div>
                    <div class="auth-field">
                        <label for="password_1">Password</label>
                        <input id="password_1" type="password" name="password_1" autocomplete="new-password" minlength="8" required>
                        <small>Use at least 8 characters.</small>
                    </div>
                    <div class="auth-field">
                        <label for="password_2">Confirm password</label>
                        <input id="password_2" type="password" name="password_2" autocomplete="new-password" minlength="8" required>
                    </div>
                    <button class="auth-submit" type="submit" name="reg_user">Create account <span aria-hidden="true">→</span></button>
                </form>

                <p class="auth-switch">Already have an account? <a href="login.php?return_to=<?php echo rawurlencode($returnTo); ?>">Sign in</a></p>
            </div>
            <footer class="auth-footer">A thoughtful choice for a more natural everyday.</footer>
        </section>
    </main>
</body>
</html>
