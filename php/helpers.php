<?php
/**
 * GREENWorld - shared helpers (include on every page BEFORE any output).
 *   require_once __DIR__ . '/../php/helpers.php';   // adjust path
 *
 * Provides: secure session start, output escaping, CSRF protection,
 * flash messages, login guards for users and admins, JSON responses.
 */
require_once __DIR__ . '/../config.php';

// ---------------------------------------------------------------------
// Session (httponly + SameSite cookies, strict mode)
// ---------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('GREENWORLDSESSID');
    session_start();
}

// ---------------------------------------------------------------------
// Security headers (sent on every page and every JSON endpoint)
// ---------------------------------------------------------------------
// (send_security_headers() is defined in config.php so error pages can use it too)
send_security_headers();

// ---------------------------------------------------------------------
// Session lifetime: idle and absolute time limits (admin stricter than customers)
// ---------------------------------------------------------------------
(function () {
    $now = time();
    foreach ([['admin', ADMIN_IDLE_SECONDS, ADMIN_MAX_SECONDS, ['admin_id', 'admin_username', 'admin_name', 'admin_email', 'admin_role', 'admin_default_pw']],
              ['user',  USER_IDLE_SECONDS,  USER_MAX_SECONDS,  ['user_id', 'user_name', 'user_email']]] as [$who, $idle, $max, $keys]) {
        if (empty($_SESSION[$who . '_id'])) {
            continue;
        }
        $last  = $_SESSION[$who . '_last']  ?? $now;
        $since = $_SESSION[$who . '_since'] ?? $now;
        if ($now - $last > $idle || $now - $since > $max) {
            foreach ($keys as $k) { unset($_SESSION[$k]); }
            unset($_SESSION[$who . '_last'], $_SESSION[$who . '_since']);
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Your session expired for your security. Please log in again.'];
        } else {
            $_SESSION[$who . '_last']  = $now;
            $_SESSION[$who . '_since'] = $since;
        }
    }
})();

// ---------------------------------------------------------------------
// Output / formatting
// ---------------------------------------------------------------------
/** Escape for HTML output (XSS protection). */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Money with the currency sign and 2 decimals, e.g. "৳1,234.00" */
function money($amount, int $decimals = 2): string
{
    return CURRENCY . number_format((float)$amount, $decimals);
}

/** Whitelisted booking statuses (single source of truth). */
function booking_statuses(): array
{
    return ['pending', 'confirmed', 'cancelled', 'completed'];
}

/** Safe CSS-class/status text: only allows known statuses. */
function status_class(string $status): string
{
    return in_array($status, booking_statuses(), true) ? $status : 'pending';
}

/** Public URL of a stored image path; falls back to a placeholder. */
function image_url(?string $path, string $fallback = 'images/i1.jpg'): string
{
    $path = trim((string)$path);
    if ($path === '' || strpos($path, '..') !== false || preg_match('#^(https?:)?//#i', $path)) {
        $path = $fallback;
    }
    return $path;
}

// ---------------------------------------------------------------------
// Redirect / JSON
// ---------------------------------------------------------------------
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------------------------------------------------------------------
// CSRF protection (every state-changing POST must carry the token)
// ---------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && $sent !== '' && hash_equals($_SESSION['csrf_token'] ?? '', $sent);
}

// ---------------------------------------------------------------------
// Flash messages (shown once after a redirect)
// ---------------------------------------------------------------------
function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_render(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $ok = ($f['type'] === 'success');
    $style = $ok
        ? 'background:#d4edda;color:#155724;border:1px solid #c3e6cb;'
        : 'background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;';
    return '<div class="flash-message" style="' . $style . 'padding:12px 16px;border-radius:8px;margin:0 0 18px;">'
         . '<i class="fas fa-' . ($ok ? 'check-circle' : 'exclamation-circle') . '"></i> '
         . e($f['message']) . '</div>';
}

// ---------------------------------------------------------------------
// Authentication guards
//   Users and admins are completely separate identities:
//   user  -> $_SESSION['user_id']     admin -> $_SESSION['admin_id']
// ---------------------------------------------------------------------
function is_user_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function is_admin_logged_in(): bool
{
    return !empty($_SESSION['admin_id']);
}

/** Redirect to the login page when no user is logged in. */
function require_user(): void
{
    if (!is_user_logged_in()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect(site_path('login.php'));
    }
}

/** Redirect to the admin login when no admin is logged in. */
function require_admin(): void
{
    if (!is_admin_logged_in()) {
        redirect(site_path('admin/admin_login.php'));
    }
}

/** Only POST requests with a valid CSRF token may continue (admin actions). */
function require_post_csrf(string $backUrl): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
        flash('error', 'Your session expired. Please try again.');
        redirect($backUrl);
    }
}

/** Log in a user/admin safely (new session id prevents session fixation). */
function login_session_start(): void
{
    session_regenerate_id(true);
}

// ---------------------------------------------------------------------
// Shared validation (used by registration AND the profile page)
// ---------------------------------------------------------------------
/** Returns an error message, or '' when name/phone/address are valid. */
function profile_error(string $name, string $phone, string $address): string
{
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        return 'Name must be 2-100 characters.';
    }
    if (!preg_match('/^\+?[0-9][0-9\s\-]{6,18}$/', $phone)) {
        return 'Please enter a valid phone number.';
    }
    if (mb_strlen($address) > 255) {
        return 'Address is too long (max 255 characters).';
    }
    return '';
}

/** Returns an error message, or '' when the password is strong enough. */
function password_error(string $password): string
{
    if (strlen($password) > 72) {
        return 'Password must be at most 72 characters.';
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must be at least 8 characters and contain a letter and a number.';
    }
    return '';
}

// ---------------------------------------------------------------------
// Logged-in customer (always re-checked against the database)
// ---------------------------------------------------------------------
/**
 * Returns the logged-in user's row. If the account was deleted or
 * deactivated after login, the user is logged out immediately.
 */
function require_active_user(mysqli $conn): array
{
    require_user();
    $stmt = $conn->prepare('SELECT user_id, name, email, phone, address, registration_date, status FROM users WHERE user_id = ?');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user || $user['status'] !== 'active') {
        foreach (['user_id', 'user_name', 'user_email'] as $k) {
            unset($_SESSION[$k]);
        }
        session_regenerate_id(true);
        redirect(site_path('login.php'));
    }
    return $user;
}

// ---------------------------------------------------------------------
// Display helpers for the public listing pages
// ---------------------------------------------------------------------
/** Whole amounts without decimals ("৳1,234"), others with two ("৳1,234.50"). */
function money_compact($amount): string
{
    $amount = (float)$amount;
    return CURRENCY . number_format($amount, floor($amount) == $amount ? 0 : 2);
}

/** Font Awesome star icons for a 0-5 rating (full / half / empty). */
function star_icons(float $rating): string
{
    $html = '';
    for ($i = 1; $i <= 5; $i++) {
        if ($rating >= $i - 0.25)      { $html .= '<i class="fas fa-star"></i>'; }
        elseif ($rating >= $i - 0.75)  { $html .= '<i class="fas fa-star-half-alt"></i>'; }
        else                           { $html .= '<i class="far fa-star"></i>'; }
    }
    return $html;
}

/** Icon class for a hotel facility name. */
function facility_icon(string $name): string
{
    $n = strtolower($name);
    foreach (['wifi' => 'wifi', 'pool' => 'swimming-pool', 'restaurant' => 'utensils', 'parking' => 'parking',
              'spa' => 'spa', 'gym' => 'dumbbell', 'garden' => 'leaf', 'beach' => 'umbrella-beach',
              'breakfast' => 'coffee', 'air' => 'snowflake'] as $key => $icon) {
        if (strpos($n, $key) !== false) {
            return $icon;
        }
    }
    return 'check';
}

/** Escape LIKE wildcards so user text is searched literally. */
function like_escape(string $s): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
}

/**
 * Turn a "?next=" value into a safe absolute path for redirecting after login.
 * Only our own public pages are allowed (prevents open-redirect attacks).
 */
function safe_next_path(string $next): string
{
    if (!preg_match('#^(packages|hotels|dashboard)\.php(\?[A-Za-z0-9_=&.%\-]*)?$#', $next)) {
        return '';
    }
    return site_path($next);
}
