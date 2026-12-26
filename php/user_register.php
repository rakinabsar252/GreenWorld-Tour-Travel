<?php
// php/user_register.php - create a customer account (JSON endpoint)
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}
if (!csrf_valid()) {
    json_out(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.'], 419);
}

$name     = trim($_POST['full_name'] ?? ($_POST['name'] ?? ''));
$email    = strtolower(trim($_POST['email'] ?? ''));
$phone    = trim($_POST['phone'] ?? '');
$address  = trim($_POST['address'] ?? '');
$password = $_POST['password'] ?? '';
$confirm  = $_POST['confirm_password'] ?? '';

// ---- Validation -------------------------------------------------------
if ($name === '' || $email === '' || $phone === '' || $password === '') {
    json_out(['success' => false, 'message' => 'Please fill in all required fields.']);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    json_out(['success' => false, 'message' => 'Please enter a valid email address.']);
}
if (($err = profile_error($name, $phone, $address)) !== '') {
    json_out(['success' => false, 'message' => $err]);
}
if (($err = password_error($password)) !== '') {
    json_out(['success' => false, 'message' => $err]);
}
if ($password !== $confirm) {
    json_out(['success' => false, 'message' => 'Passwords do not match.']);
}

try {
    // Spam protection: only successful sign-ups count (typos never lock anyone out)
    $wait = rate_limit_wait($conn, 'register', client_ip(), REGISTER_MAX_PER_IP, REGISTER_MAX_PER_IP, 3600);
    if ($wait > 0) {
        json_out(['success' => false, 'message' => 'Too many accounts were created from your network. Please try again in ' . wait_text($wait) . '.'], 429);
    }

    // Duplicate e-mail check (the UNIQUE key is the final safety net below)
    $stmt = $conn->prepare('SELECT user_id FROM users WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        json_out(['success' => false, 'message' => 'This email is already registered. Please log in.']);
    }
    $stmt->close();

    $hash   = password_hash($password, PASSWORD_DEFAULT);
    $addr   = $address !== '' ? $address : null;
    $stmt   = $conn->prepare('INSERT INTO users (name, email, password, phone, address) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('sssss', $name, $email, $hash, $phone, $addr);
    $stmt->execute();
    $userId = $stmt->insert_id;
    $stmt->close();

    rate_limit_hit($conn, 'register', client_ip());

    // Auto-login after registration
    login_session_start();
    $_SESSION['user_last'] = $_SESSION['user_since'] = time();
    $_SESSION['user_id']    = $userId;
    $_SESSION['user_name']  = $name;
    $_SESSION['user_email'] = $email;

    json_out(['success' => true, 'message' => 'Registration successful!']);
} catch (mysqli_sql_exception $ex) {
    if ($ex->getCode() === 1062) { // duplicate key (race condition)
        json_out(['success' => false, 'message' => 'This email is already registered. Please log in.']);
    }
    error_log('[GREENWorld] register: ' . $ex->getMessage());
    json_out(['success' => false, 'message' => 'Registration failed. Please try again.'], 500);
}
