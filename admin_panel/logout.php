<?php
require_once __DIR__ . '/includes/auth.php';

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($requestMethod !== 'GET' && $requestMethod !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if ($requestMethod === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
        http_response_code(403);
        exit('Your session expired. Refresh the page and try again.');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
    }

    session_destroy();
    header('Location: login.php');
    exit();
}

$csrfToken = sessionCsrfToken('admin_csrf_token');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign out | Vaarsa Admin</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="../css/app.css?v=20261024.4">
</head>
<body class="admin-page">
    <main class="admin-form">
        <h1>Sign out</h1>
        <p>Confirm that you want to end your administrator session.</p>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit">Sign out</button>
        </form>
        <p><a href="dashboard.php">Return to dashboard</a></p>
    </main>
</body>
</html>
