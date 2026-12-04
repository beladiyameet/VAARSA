<?php
require_once __DIR__ . '/app/controllers/server.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f1e3">
    <meta name="description" content="Sign in to your Vaarsa account and discover thoughtfully sourced organic essentials.">
    <title>Sign in | Vaarsa</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/auth.css?v=20261030.1">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
    <style>
        .auth-activation-card {
            position: relative;
            margin: 0 0 24px;
            padding: 20px 22px;
            border: 1px solid rgba(188, 134, 47, .32);
            border-left: 3px solid var(--auth-gold, #bc862f);
            border-radius: 8px;
            background: linear-gradient(145deg, #fffcf5, #f8f3e7);
            box-shadow: 0 8px 24px rgba(38, 62, 39, .06);
            text-align: left;
        }
        .auth-activation-card__header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 10px;
        }
        .auth-activation-card__badge {
            display: inline-flex;
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(188, 134, 47, .35);
            border-radius: 50%;
            background: rgba(228, 189, 112, .2);
            color: var(--auth-forest, #263e27);
            font-size: 15px;
        }
        .auth-activation-card__eyebrow {
            margin: 0;
            color: var(--auth-leaf, #647541);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .15em;
            text-transform: uppercase;
        }
        .auth-activation-card__title {
            margin: 2px 0 0;
            color: var(--auth-forest, #263e27);
            font-family: Georgia, "Times New Roman", serif;
            font-size: 17px;
            font-weight: 600;
            letter-spacing: -.02em;
            line-height: 1.25;
        }
        .auth-activation-card__text {
            margin: 0 0 16px;
            color: #4f5446;
            font-size: 13px;
            line-height: 1.6;
        }
        .auth-activation-card__btn {
            display: flex;
            min-height: 46px;
            align-items: center;
            justify-content: space-between;
            padding: 0 18px;
            border: 1px solid var(--auth-forest, #263e27);
            border-radius: 4px;
            background: linear-gradient(140deg, #263e27, #1c3020);
            color: #fff9e9 !important;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .02em;
            text-decoration: none !important;
            box-shadow: 0 4px 14px rgba(28, 48, 32, .18);
            transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
        }
        .auth-activation-card__btn:hover {
            transform: translateY(-1px);
            background: linear-gradient(140deg, #325034, #243d28);
            box-shadow: 0 6px 20px rgba(28, 48, 32, .25);
            color: #ffffff !important;
        }
        .auth-activation-card__btn:focus-visible {
            outline: 3px solid rgba(188, 134, 47, .5);
            outline-offset: 3px;
        }
        .auth-activation-card__btn i {
            color: var(--auth-gold-light, #e4bd70);
            font-size: 13px;
            transition: transform .18s ease;
        }
        .auth-activation-card__btn:hover i {
            transform: translateX(4px);
        }
    </style>
</head>
<body class="auth-page auth-page--login">
    <?php
    $storeHeaderActive = 'login';
    require __DIR__ . '/app/views/store_header.php';
    ?>
    <main class="auth-layout">
        <aside class="auth-story" aria-label="About Vaarsa">
            <a class="auth-brand" href="Home.php" aria-label="Vaarsa home">
                <img src="img/vaarsa-logo.png?v=2" alt="Vaarsa — Roots of trust">
            </a>
            <p class="auth-overline">Grown with care · Chosen with purpose</p>
            <h1>Goodness that<br>begins at the roots.</h1>
            <p class="auth-story__copy">Bring the honest flavour of the earth to your everyday table. Thoughtfully sourced organic essentials, with care in every choice.</p>
            <div class="auth-principles" aria-label="Our values">
                <div><span>01</span><p><strong>Rooted in nature</strong><br>Simple goodness, close to the soil.</p></div>
                <div><span>02</span><p><strong>Made with care</strong><br>Thoughtful choices for daily living.</p></div>
                <div><span>03</span><p><strong>Built on trust</strong><br>Honesty from our roots to your home.</p></div>
            </div>
            <p class="auth-story__motto">Vaarsa <span>·</span> Roots of trust</p>
        </aside>

        <section class="auth-panel" aria-labelledby="auth-title">
            <div class="auth-panel__top">
                <a href="Home.php">Back to the store <span aria-hidden="true">↗</span></a>
            </div>
            <div class="auth-card">
                <p class="auth-card__eyebrow">Welcome back</p>
                <h2 id="auth-title">A little goodness awaits.</h2>
                <p class="auth-card__intro">Sign in to continue to your Vaarsa account.</p>
                <?php if (!empty($_SESSION['account_deleted_notice'])): ?>
                    <p class="form-message form-message--success" role="status"><?php echo htmlspecialchars($_SESSION['account_deleted_notice'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['account_deleted_notice']); ?></p>
                <?php endif; ?>
                <?php if (!empty($_SESSION['contact_login_notice'])): ?>
                    <p class="form-message form-message--error" role="status"><?php echo htmlspecialchars($_SESSION['contact_login_notice'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['contact_login_notice']); ?></p>
                <?php endif; ?>
                <?php if (!empty($_SESSION['direct_verify_url'])): ?>
                    <div class="auth-activation-card" role="status">
                        <div class="auth-activation-card__header">
                            <span class="auth-activation-card__badge" aria-hidden="true">
                                <i class="fa-solid fa-seedling"></i>
                            </span>
                            <div>
                                <p class="auth-activation-card__eyebrow">Account Created</p>
                                <h3 class="auth-activation-card__title">Activate your account</h3>
                            </div>
                        </div>
                        <p class="auth-activation-card__text">Welcome to Vaarsa! Click below to confirm your details and activate your account immediately:</p>
                        <a href="<?php echo htmlspecialchars($_SESSION['direct_verify_url'], ENT_QUOTES, 'UTF-8'); ?>" class="auth-activation-card__btn">
                            <span>Confirm &amp; Activate Account</span>
                            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </div>
                    <?php unset($_SESSION['direct_verify_url']); ?>
                <?php elseif ($authNotice !== ''): ?>
                    <p class="form-message <?php echo $authVerificationDeliveryFailed ? 'form-message--error' : 'form-message--success'; ?>" role="<?php echo $authVerificationDeliveryFailed ? 'alert' : 'status'; ?>"><?php echo htmlspecialchars($authNotice, ENT_QUOTES, 'UTF-8'); ?></p>
                    <?php if ($authVerificationDeliveryFailed): ?>
                        <p class="auth-switch"><a href="resend_verification.php">Resend the verification email</a> after email delivery is configured.</p>
                    <?php endif; ?>
                <?php endif; ?>

                <form method="post" action="login.php">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php include __DIR__ . '/errors.php'; ?>
                    <div class="auth-field">
                        <label for="username">Username</label>
                        <input id="username" type="text" name="username" autocomplete="username" required>
                    </div>
                    <div class="auth-field">
                        <label for="password">Password</label>
                        <input id="password" type="password" name="password" autocomplete="current-password" required>
                    </div>
                    <button class="auth-submit" type="submit" name="login_user">Sign in <span aria-hidden="true">→</span></button>
                </form>

                <p class="auth-switch"><a href="forgot_password.php">Forgot your password?</a></p>
                <p class="auth-switch"><a href="resend_verification.php">Resend email verification</a></p>
                <p class="auth-switch">Regular tabs share a sign-in. To keep another account separate, <a href="open-account-tab.php?return_to=<?php echo rawurlencode($returnTo); ?>" target="_blank" rel="noopener">open a separate sign-in tab</a>.</p>
                <p class="auth-switch">New to Vaarsa? <a href="register.php?return_to=<?php echo rawurlencode($returnTo); ?>">Create an account</a></p>
            </div>
            <footer class="auth-footer">A thoughtful choice for a more natural everyday.</footer>
        </section>
    </main>
</body>
</html>
