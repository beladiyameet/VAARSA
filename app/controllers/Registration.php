<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';
app_session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
     http_response_code(405);
     exit('Method not allowed.');
}

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id']) || $_SESSION['user_id'] < 1) {
     $_SESSION['contact_login_notice'] = 'Please sign in before contacting us.';
     redirect(customerLoginUrl('contact.php'));
}
$customerStatement = $conn->prepare('SELECT id FROM users WHERE id = ?');
$customerStatement->bind_param('i', $_SESSION['user_id']);
$customerStatement->execute();
$customerExists = $customerStatement->get_result()->num_rows === 1;
$customerStatement->close();
if (!$customerExists) {
     unset($_SESSION['user_id'], $_SESSION['username']);
     $_SESSION['contact_login_notice'] = 'Please sign in before contacting us.';
     redirect(customerLoginUrl('contact.php'));
}

if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
     http_response_code(403);
     exit('Your session expired. Refresh the page and try again.');
}

$submittedNonce = $_POST['contact_form_nonce'] ?? null;
$sessionNonce = $_SESSION['contact_form_nonce'] ?? null;
if (
     !is_string($submittedNonce) ||
     preg_match('/\A[a-f0-9]{64}\z/', $submittedNonce) !== 1 ||
     !is_string($sessionNonce) ||
     !hash_equals($sessionNonce, $submittedNonce)
) {
     http_response_code(403);
     exit('This contact form has already been submitted or expired. Refresh the page and try again.');
}
unset($_SESSION['contact_form_nonce']);

$name = isset($_POST['yourname']) && is_string($_POST['yourname']) ? trim($_POST['yourname']) : '';
$phone = isset($_POST['number']) && is_string($_POST['number']) ? trim($_POST['number']) : '';
$email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
$message = isset($_POST['message']) && is_string($_POST['message']) ? trim($_POST['message']) : '';
$phoneDigits = preg_replace('/\D+/', '', $phone);

$contactRateIdentifier = $email !== '' ? $email : ('user_' . ($_SESSION['user_id'] ?? 'guest'));
if (rateLimiterIsBlocked($conn, 'customer_contact', $contactRateIdentifier)) {
     http_response_code(429);
     $_SESSION['contact_error'] = 'Too many contact inquiries submitted. Please wait 15 minutes before sending another message.';
     redirect('contact.php');
}

if (
     $name === '' ||
     strlen($name) > 255 ||
     !preg_match('/^\+?[0-9\s().-]{7,20}$/', $phone) ||
     !is_string($phoneDigits) ||
     strlen($phoneDigits) < 7 ||
     strlen($phoneDigits) > 15 ||
     !filter_var($email, FILTER_VALIDATE_EMAIL) ||
     strlen($email) > 50 ||
     $message === '' ||
     strlen($message) > 100
) {
     rateLimiterHit($conn, 'customer_contact', $contactRateIdentifier);
     $_SESSION['contact_error'] = 'Please check your name, phone number, email, and message (maximum 100 characters).';
     redirect('contact.php');
}

try {
     $statement = $conn->prepare('INSERT INTO contact_form (name, mobile_number, email, message) VALUES (?, ?, ?, ?)');
     $statement->bind_param('ssss', $name, $phone, $email, $message);
     $statement->execute();
     $contactId = $statement->insert_id;
     $statement->close();
     rateLimiterHit($conn, 'customer_contact', $contactRateIdentifier);

     $_SESSION['contact_submission_summary'] = [
         'id' => $contactId,
         'name' => $name,
         'email' => $email,
         'phone' => $phone,
         'message' => $message,
         'submitted_at' => date('d M Y, h:i A')
     ];
} catch (mysqli_sql_exception $databaseError) {
     rateLimiterHit($conn, 'customer_contact', $contactRateIdentifier);
     error_log('Contact form submission failed: ' . $databaseError->getCode());
     $_SESSION['contact_error'] = 'Your message could not be sent right now. Please try again later.';
     redirect('contact.php');
}

$_SESSION['contact_success'] = 'Thanks for contacting us! Your inquiry was sent successfully.';
redirect('contact.php');
