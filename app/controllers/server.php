<?php
if (file_exists(__DIR__ . '/../helpers.php')) {
    require_once __DIR__ . '/../helpers.php';
} elseif (file_exists(__DIR__ . '/app/helpers.php')) {
    require_once __DIR__ . '/app/helpers.php';
} else {
    require_once dirname(__DIR__) . '/helpers.php';
}
app_session_start();

if (file_exists(__DIR__ . '/../config/app.php')) {
    require_once __DIR__ . '/../config/app.php';
} elseif (file_exists(__DIR__ . '/app/config/app.php')) {
    require_once __DIR__ . '/app/config/app.php';
} else {
    require_once dirname(__DIR__) . '/config/app.php';
}
$db = getDatabaseConnection();
$conn = $db;
$csrfToken = sessionCsrfToken();
$returnTo = safeReturnPath($_POST['return_to'] ?? $_GET['return_to'] ?? null);
$authNotice = is_string($_SESSION['auth_notice'] ?? null) ? $_SESSION['auth_notice'] : '';
$authVerificationDeliveryFailed = !empty($_SESSION['auth_verification_delivery_failed']);
unset($_SESSION['auth_notice']);
unset($_SESSION['auth_verification_delivery_failed']);

$username = "";
$email = "";
$errors = array();

if (isset($_POST['reg_user'])) {
  if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
    $errors[] = 'Your session expired. Refresh the page and try again.';
  }

  $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
  $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
  $password_1 = isset($_POST['password_1']) && is_string($_POST['password_1']) ? $_POST['password_1'] : '';
  $password_2 = isset($_POST['password_2']) && is_string($_POST['password_2']) ? $_POST['password_2'] : '';
  $clientIp = rateLimiterClientIp();

  $regRateIdentifier = $email !== '' ? $email : $username;
  if (rateLimiterIsBlocked($db, 'customer_register', $regRateIdentifier, $clientIp)) {
    http_response_code(429);
    $errors[] = 'Too many registration attempts. Please wait 15 minutes before creating an account.';
  }

  if (empty($username))
    array_push($errors, "Username is required");
  if (strlen($username) > 100)
    array_push($errors, "Username must be 100 characters or fewer");
  if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)
    array_push($errors, "Enter a valid email address");
  if (empty($password_1))
    array_push($errors, "Password is required");
  elseif (strlen($password_1) < 8)
    array_push($errors, "Password must be at least 8 characters");
  elseif (strlen($password_1) > appPasswordMaxBytes())
    array_push($errors, "Password exceeds the maximum supported byte length");
  if ($password_1 !== $password_2)
    array_push($errors, "Passwords do not match");

  if (!empty($errors)) {
    rateLimiterHit($db, 'customer_register', $regRateIdentifier, $clientIp);
  }

  if (empty($errors)) {
    $stmt = $db->prepare("SELECT username, email FROM users WHERE username=? OR email=? LIMIT 1");
    $stmt->bind_param("ss", $username, $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($user = $result->fetch_assoc()) {
      if ($user['username'] === $username)
        array_push($errors, "Username already exists");
      if ($user['email'] === $email)
        array_push($errors, "Email already exists");
    }
    $stmt->close();
  }

  if (empty($errors)) {
    $hashed_password = appPasswordHash($password_1);
    $db->begin_transaction();
    try {
      $stmt = $db->prepare("INSERT INTO users (username, email, password, email_verified) VALUES (?, ?, ?, 0)");
      $stmt->bind_param("sss", $username, $email, $hashed_password);
      $stmt->execute();
      $user_id = $stmt->insert_id;
      $stmt->close();

      $verificationToken = appAuthCreateToken($db, (int) $user_id, 'verify_email', 86400);
      $db->commit();

      $emailSent = false;
      try {
        $emailSent = (bool) @appAuthSendVerificationEmail($email, $verificationToken);
      } catch (Throwable $mailEx) {
        error_log('SMTP delivery note: ' . $mailEx->getMessage());
      }

      rateLimiterReset($db, 'customer_register', $regRateIdentifier, $clientIp);
      app_regenerate_session_id();
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

      // Without email verification, do not grant an active customer session
      if ($emailSent) {
        $_SESSION['auth_notice'] = "Account created! A verification link has been sent to $email. Please verify your email before signing in.";
      } else {
        $_SESSION['auth_notice'] = "Account created! Please verify your email address before signing in.";
        $_SESSION['auth_verification_delivery_failed'] = true;
        $_SESSION['direct_verify_url'] = 'verify_email.php#token=' . rawurlencode($verificationToken);
      }

      $loginUrl = 'login.php' . ($returnTo !== 'Home.php' && $returnTo !== '' ? '?return_to=' . rawurlencode($returnTo) : '');
      redirect($loginUrl);
    } catch (Throwable $error) {
      $db->rollback();
      if ($error instanceof mysqli_sql_exception && (int) $error->getCode() === 1062) {
        $errors[] = 'That username or email address is already in use.';
      } else {
        throw $error;
      }
    }
  }
}

if (isset($_POST['login_user'])) {
  if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
    $errors[] = 'Your session expired. Refresh the page and try again.';
  }

  $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
  $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
  $clientIp = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ? $_SERVER['REMOTE_ADDR'] : 'unknown-client';

  if (empty($username))
    array_push($errors, "Username is required");
  elseif (strlen($username) > 100)
    array_push($errors, "Username must be 100 characters or fewer");
  if (empty($password))
    array_push($errors, "Password is required");
  elseif (strlen($password) > 4096)
    array_push($errors, "Password must be 4096 bytes or fewer");

  if (empty($errors)) {
    if (appAuthRateLimitBlocked($db, 'customer_login', $username, $clientIp)) {
      http_response_code(429);
      $errors[] = 'Too many sign-in attempts. Please wait before trying again.';
    }
  }

  if (empty($errors)) {
    $stmt = $db->prepare("SELECT id, username, password, email, email_verified FROM users WHERE username=? OR email=? LIMIT 1");
    $stmt->bind_param("ss", $username, $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if (($user = $result->fetch_assoc()) && password_verify($password, $user['password'])) {
      // Enforce email verification check: unverified users cannot log in
      if ((int) ($user['email_verified'] ?? 0) !== 1) {
        $stmt->close();
        appAuthRateLimitRecordAttempt($db, 'customer_login', $username, $clientIp);
        $errors[] = "Please verify your email address before signing in. Check your inbox or click 'Resend email verification' below.";
      } else {
        appAuthRateLimitReset($db, 'customer_login', $username, $clientIp);

        $stmt->close();
        if (appPasswordNeedsRehash($user['password'])) {
          $passwordHash = appPasswordHash($password);
          $upgrade = $db->prepare('UPDATE users SET password = ? WHERE id = ?');
          $userId = (int) $user['id'];
          $upgrade->bind_param('si', $passwordHash, $userId);
          $upgrade->execute();
          $upgrade->close();
        }
        app_regenerate_session_id();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['success'] = "You are now logged in";
        redirect($returnTo);
      }
    } else {
      $stmt->close();
      appAuthRateLimitRecordAttempt($db, 'customer_login', $username, $clientIp);
      array_push($errors, "Invalid username or password.");
    }
  }
}
?>