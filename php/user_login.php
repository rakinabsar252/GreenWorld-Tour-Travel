<?php
// php/user_login.php - customer login (JSON endpoint)
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}
if (!csrf_valid()) {
    json_out(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.'], 419);
}

$email    = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';
$generic  = 'Invalid login credentials.';   // same text for unknown e-mail / wrong password

if ($email === '' || $password === '') {
    json_out(['success' => false, 'message' => 'Email and password are required.']);
}

try {
    // Brute-force protection: too many wrong passwords for this e-mail (or from this address) -> temporary lock
    $wait = rate_limit_wait($conn, 'user_login', $email, LOGIN_MAX_PER_ACCOUNT, LOGIN_MAX_PER_IP, LOGIN_WINDOW_SECONDS);
    if ($wait > 0) {
        json_out(['success' => false, 'message' => 'Too many failed attempts. Please try again in ' . wait_text($wait) . '.'], 429);
    }

    $stmt = $conn->prepare('SELECT user_id, name, email, password, status FROM users WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Always run password_verify to keep timing similar for unknown users
    $hash  = $user['password'] ?? password_hash('dummy-password', PASSWORD_DEFAULT);
    $valid = password_verify($password, $hash) && $user;

    if (!$valid) {
        rate_limit_hit($conn, 'user_login', $email);        // counted for unknown e-mails too (no account enumeration)
        json_out(['success' => false, 'message' => $generic]);
    }
    if ($user['status'] !== 'active') {
        json_out(['success' => false, 'message' => 'Your account is deactivated. Please contact support.']);
    }

    // Upgrade the hash if PHP's default algorithm/cost has changed
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        $new = password_hash($password, PASSWORD_DEFAULT);
        $up  = $conn->prepare('UPDATE users SET password = ? WHERE user_id = ?');
        $up->bind_param('si', $new, $user['user_id']);
        $up->execute();
        $up->close();
    }

    rate_limit_clear($conn, 'user_login', $email);
    login_session_start();
    $_SESSION['user_last'] = $_SESSION['user_since'] = time();
    $_SESSION['user_id']    = (int)$user['user_id'];
    $_SESSION['user_name']  = $user['name'];
    $_SESSION['user_email'] = $user['email'];

    // Where to go next (only same-site relative paths are allowed)
    $next = $_SESSION['redirect_after_login'] ?? '';
    unset($_SESSION['redirect_after_login']);
    if (!preg_match('#^/[^/\\\\]#', $next)) {
        $next = '';
    }

    json_out(['success' => true, 'message' => 'Login successful!', 'redirect' => $next]);
} catch (Throwable $ex) {
    error_log('[GREENWorld] login: ' . $ex->getMessage());
    json_out(['success' => false, 'message' => 'Login failed. Please try again.'], 500);
}
