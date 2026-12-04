<?php
require_once dirname(__DIR__) . '/app/helpers.php';
app_session_start();

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
     header('Location: dashboard.php');
     exit();
}

include 'includes/db.php';

$error = "";
$csrfToken = sessionCsrfToken('admin_csrf_token');
$allowedAdminReturnPages = [
     'dashboard.php',
     'order_returns.php',
     'view_orders.php',
     'inventory_ledger.php',
     'admin_users.php',
     'reports.php',
];
$returnToCandidate = $_POST['return_to'] ?? $_GET['return_to'] ?? 'dashboard.php';
$returnTo = is_string($returnToCandidate) && in_array($returnToCandidate, $allowedAdminReturnPages, true)
     ? $returnToCandidate
     : 'dashboard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
     $emailInput = $_POST['email'] ?? null;
     $password = $_POST['password'] ?? null;
     if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
          http_response_code(403);
          exit('Your session expired. Refresh the page and try again.');
     }
     $email = is_string($emailInput) ? trim($emailInput) : '';
     $password = is_string($password) ? $password : '';
     $clientIp = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ? $_SERVER['REMOTE_ADDR'] : 'unknown-admin';

     if ($email === '' || strlen($email) > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
          $error = 'Enter a valid email address.';
     } elseif ($password === '' || strlen($password) > 4096) {
          $error = 'Enter a password that is no more than 4096 bytes.';
     } elseif (appAuthRateLimitBlocked($conn, 'admin_login', $email, $clientIp)) {
          http_response_code(429);
          $error = 'Too many sign-in attempts. Please wait before trying again.';
     } else {
          $stmt = $conn->prepare("SELECT id, email, password, role, name, is_active FROM admin WHERE email = ? LIMIT 1");
          $stmt->bind_param("s", $email);
          $stmt->execute();
          $result = $stmt->get_result();
          $admin = $result->num_rows === 1 ? $result->fetch_assoc() : null;
          $stmt->close();

          if ($admin !== null && (int) ($admin['is_active'] ?? 1) === 1 && password_verify($password, $admin['password'])) {
               appAuthRateLimitReset($conn, 'admin_login', $email, $clientIp);
               if (appPasswordNeedsRehash($admin['password'])) {
                    $passwordHash = appPasswordHash($password);
                    $upgrade = $conn->prepare('UPDATE admin SET password = ? WHERE email = ?');
                    $upgrade->bind_param('ss', $passwordHash, $email);
                    $upgrade->execute();
                    $upgrade->close();
               }

               // Record last login timestamp
               $updateLogin = $conn->prepare('UPDATE admin SET last_login_at = NOW() WHERE id = ?');
               $updateLogin->bind_param('i', $admin['id']);
               $updateLogin->execute();
               $updateLogin->close();

               app_regenerate_session_id();
               $_SESSION['admin_logged_in'] = true;
               $_SESSION['admin_id'] = (int) $admin['id'];
               $_SESSION['admin_email'] = $admin['email'];
               $_SESSION['admin_role'] = (string) ($admin['role'] ?? 'super_admin');
               $_SESSION['admin_name'] = (string) ($admin['name'] ?? 'Administrator');
               $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
               header("Location: " . $returnTo);
               exit();
          }
          appAuthRateLimitRecordAttempt($conn, 'admin_login', $email, $clientIp);
          $error = "Invalid email or password.";
     }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <meta name="theme-color" content="#f7f1e3">
     <meta name="description" content="Sign in to your Vaarsa administration dashboard.">
     <title>Admin Sign In | Vaarsa Administration</title>
     <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
     <link rel="preconnect" href="https://fonts.googleapis.com">
     <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
     <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
     <link rel="stylesheet" href="../css/auth.css?v=20261021.1">
     <link rel="stylesheet" href="../css/all.min.css">
     <link rel="stylesheet" href="../css/store-header.css?v=20261024.3">
     <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
</head>

<body class="auth-page auth-page--login">
     <header class="store-header">
          <div class="store-header__inner">
               <a class="store-brand" href="../Home.php" aria-label="Vaarsa home">
                    <img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa — Roots of trust">
                    <span class="store-brand__name">VAARSA <small>Roots of trust</small></span>
               </a>
               <div class="store-header__tools">
                    <button class="store-menu-toggle" type="button" aria-expanded="false" aria-controls="store-navigation" aria-label="Open navigation">
                         <i class="fa-solid fa-bars" aria-hidden="true"></i>
                    </button>
               </div>
               <nav class="store-nav" id="store-navigation" aria-label="Main navigation">
                    <a href="../Home.php" aria-label="Home"><i class="fa-solid fa-house" aria-hidden="true"></i><span class="store-nav__label">Home</span></a>
                    <a href="../shopping.php" aria-label="Shop"><i class="fa-solid fa-store" aria-hidden="true"></i><span class="store-nav__label">Shop</span></a>
                    <a href="../about.php" aria-label="Our story"><i class="fa-solid fa-seedling" aria-hidden="true"></i><span class="store-nav__label">Our story</span></a>
                    <a href="../contact.php" aria-label="Contact"><i class="fa-regular fa-envelope" aria-hidden="true"></i><span class="store-nav__label">Contact</span></a>
                    <a class="store-nav__cart" href="../cart.php" aria-label="Cart"><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i><span class="store-nav__label">Cart</span></a>
                    <span class="store-nav__divider" aria-hidden="true"></span>
                    <a class="is-active" aria-current="page" href="login.php" aria-label="Admin Sign In"><i class="fa-solid fa-lock" aria-hidden="true"></i><span class="store-nav__label">Admin Desk</span></a>
                    <a href="../login.php" aria-label="Customer Sign in"><i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i><span class="store-nav__label">Customer Sign In</span></a>
                    <a href="../register.php" aria-label="Create account"><i class="fa-solid fa-user-plus" aria-hidden="true"></i><span class="store-nav__label">Create account</span></a>
               </nav>
          </div>
     </header>

     <main class="auth-layout admin-login-layout">
          <aside class="auth-story" aria-label="About Vaarsa">
               <a class="auth-brand" href="../Home.php" aria-label="Vaarsa home">
                    <img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa — Roots of trust">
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
                    <a href="../Home.php">Back to the store <span aria-hidden="true">↗</span></a>
               </div>
               <div class="auth-card admin-login-card">
                    <p class="auth-card__eyebrow">Welcome back</p>
                    <h2 id="auth-title">A little goodness awaits.</h2>
                    <p class="auth-card__intro">Sign in to continue to your Vaarsa admin desk.</p>

                    <?php if ($error): ?>
                         <p class="form-message form-message--error" role="alert"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>

                    <form method="POST" action="">
                         <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                         <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8') ?>">
                         <div class="auth-field">
                              <label for="admin-email">Email address</label>
                              <input id="admin-email" type="email" name="email" autocomplete="username" placeholder="name@example.com" required>
                         </div>
                         <div class="auth-field">
                              <label for="admin-password">Password</label>
                              <input id="admin-password" type="password" name="password" autocomplete="current-password" placeholder="Enter your password" required>
                         </div>
                         <button class="auth-submit" type="submit">Sign in <span aria-hidden="true">→</span></button>
                    </form>

                    <p class="auth-switch">Authorized store administrators only.</p>
                    <p class="auth-switch">Customer account? <a href="../login.php">Sign in to customer store</a></p>
               </div>
               <footer class="auth-footer">Vaarsa Store Administration Desk · Protected &amp; Monitored</footer>
          </section>
     </main>
     <script src="../js/store-navigation.js?v=20261021.8" defer></script>
</body>

</html>