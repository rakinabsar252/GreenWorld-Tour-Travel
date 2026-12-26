<?php
/**
 * GREENWorld - installation self-check.
 * Tests everything a new installation needs and says exactly what to fix.
 *
 *  - On your own computer (localhost, APP_ENV still 'development'):  http://localhost/explore_world/install_check.php
 *  - On a live server (or once APP_ENV is 'production'): add   define('INSTALL_CHECK_KEY', 'a-long-random-secret');   to config.local.php, then open
 *                       https://yourdomain.com/install_check.php?key=a-long-random-secret
 *  DELETE THIS FILE when the installation is finished.
 * It never prints passwords. It does not need the database to be working.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/php/error_page.php';

// "From localhost" counts ONLY while the site is still in development mode and no proxy is in between
// (behind a reverse proxy every visitor can look like 127.0.0.1, so on a live site the secret key is always required).
$viaProxy = isset($_SERVER['HTTP_X_FORWARDED_FOR']) || isset($_SERVER['HTTP_X_REAL_IP']) || isset($_SERVER['HTTP_CF_CONNECTING_IP']) || isset($_SERVER['HTTP_FORWARDED']);
$isLocal = APP_ENV !== 'production' && !$viaProxy && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$keyOk   = INSTALL_CHECK_KEY !== '' && hash_equals(INSTALL_CHECK_KEY, (string)($_GET['key'] ?? ''));
if (!$isLocal && !$keyOk) {
    http_response_code(403);
    render_error_page(403);
    exit;
}
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
send_security_headers();

$rows = [];
$add = function (string $status, string $label, string $detail = '', string $fix = '') use (&$rows) {
    $rows[] = compact('status', 'label', 'detail', 'fix');
};
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$bytes = function (string $v): int {
    $v = trim($v); $n = (int)$v; $u = strtolower(substr($v, -1));
    return $u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n));
};

// ---- 1. PHP ---------------------------------------------------------
$add(version_compare(PHP_VERSION, '7.4.0', '>=') ? 'ok' : 'fail', 'PHP version', PHP_VERSION . ' (needs 7.4 or newer; tested on 8.3)',
     'In cPanel open "Select PHP Version" (or "MultiPHP Manager") and choose 8.1 or newer.');
foreach (['mysqli' => 'database access', 'mbstring' => 'text handling', 'fileinfo' => 'safe image uploads', 'json' => 'AJAX responses', 'session' => 'logins'] as $ext => $why) {
    $add(extension_loaded($ext) ? 'ok' : 'fail', "PHP extension: $ext", $why, 'Enable "' . $ext . '" in cPanel > Select PHP Version > Extensions (or in php.ini).');
}
$add(extension_loaded('gd') ? 'ok' : 'warn', 'PHP extension: gd', 'used to re-encode uploaded images (safer). Uploads still work without it, but with less protection.', 'Enable "gd" in your PHP extensions.');

// ---- 2. configuration ----------------------------------------------
$add(APP_ENV === 'production' ? 'ok' : 'warn', 'Environment (APP_ENV)', APP_ENV, 'Before going live add  define(\'APP_ENV\', \'production\');  to config.local.php so visitors never see error details.');
$add(APP_URL !== '' ? 'ok' : (APP_ENV === 'production' ? 'warn' : 'ok'), 'Site address (APP_URL)', APP_URL !== '' ? APP_URL : '(empty = detected automatically)', 'On a live server set  define(\'APP_URL\', \'https://www.yourdomain.com\');  in config.local.php.');
$add(is_file(__DIR__ . '/config.local.php') ? 'ok' : 'warn', 'config.local.php', is_file(__DIR__ . '/config.local.php') ? 'found' : 'not found: the built-in XAMPP defaults are in use (DB user "root", no password)', 'Copy config.local.php.sample to config.local.php and enter your hosting database details.');

// ---- 3. database ----------------------------------------------------
$conn = null;
mysqli_report(MYSQLI_REPORT_OFF);
$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_errno) {
    $add('fail', 'Database connection', 'host ' . DB_HOST . ', database "' . DB_NAME . '", user "' . DB_USER . '": ' . $conn->connect_error,
         'Check DB_HOST, DB_NAME, DB_USER and DB_PASS in config.local.php. On cPanel the database and user names are prefixed (e.g. cpaneluser_explore_world) and the user must be ADDED to the database with all privileges.');
    $conn = null;
} else {
    $conn->set_charset('utf8mb4');
    $add('ok', 'Database connection', 'connected to "' . DB_NAME . '" as "' . DB_USER . '" (server ' . $conn->server_info . ')');
    $need = ['admins', 'users', 'packages', 'hotels', 'tour_bookings', 'hotel_bookings', 'rate_limits'];
    $have = [];
    $r = $conn->query('SHOW TABLES');
    while ($r && ($row = $r->fetch_row())) { $have[] = $row[0]; }
    $missing = array_diff($need, $have);
    $add($missing ? 'fail' : 'ok', 'Database tables', $missing ? 'missing: ' . implode(', ', $missing) : 'all ' . count($need) . ' tables present',
         'Import explore_world_hosting.sql (or explore_world_clean.sql) with phpMyAdmin > Import. Do not use explore_world.sql on shared hosting: it tries to create the database.');
    if (!$missing) {
        $cnt = fn($t) => (int)$conn->query("SELECT COUNT(*) FROM `$t`")->fetch_row()[0];
        $add('ok', 'Data', 'admins ' . $cnt('admins') . ', customers ' . $cnt('users') . ', packages ' . $cnt('packages') . ', hotels ' . $cnt('hotels') . ', tour bookings ' . $cnt('tour_bookings') . ', hotel bookings ' . $cnt('hotel_bookings'));
        $weak = [];
        $a = $conn->query("SELECT username, password FROM admins WHERE status = 'active'");
        while ($a && ($ad = $a->fetch_assoc())) {
            foreach (['Admin@123', 'Manager@123'] as $demo) {
                if (password_verify($demo, $ad['password'])) { $weak[] = $ad['username']; break; }
            }
        }
        $add($weak ? 'warn' : 'ok', 'Administrator passwords', $weak ? 'still the DEMO password for: ' . implode(', ', $weak) : 'no demo passwords in use',
             'Log in to the Admin Panel and use "Change password" in the sidebar. Deactivate or delete admin accounts you do not need.');
    }
}

// ---- 4. folders and limits -----------------------------------------
foreach (['uploads', 'uploads/packages', 'uploads/hotels', 'logs'] as $d) {
    $path = __DIR__ . '/' . $d;
    $add(is_dir($path) && is_writable($path) ? 'ok' : ($d === 'logs' ? 'warn' : 'fail'), "Writable folder: $d/", is_dir($path) ? (is_writable($path) ? 'writable' : 'exists but NOT writable') : 'missing',
         'Set the folder permissions to 755 (or 775) and make sure it belongs to the web-server user. In cPanel File Manager: right-click > Change Permissions.');
}
$upl = $bytes(ini_get('upload_max_filesize')); $post = $bytes(ini_get('post_max_size'));
$add($upl >= 2097152 && $post >= 3145728 ? 'ok' : 'warn', 'Upload limits', 'upload_max_filesize ' . ini_get('upload_max_filesize') . ', post_max_size ' . ini_get('post_max_size') . ' (the site allows images up to 2 MB)',
     'Raise upload_max_filesize to 4M and post_max_size to 8M in cPanel > MultiPHP INI Editor, otherwise larger images are refused.');
$sp = session_save_path() ?: sys_get_temp_dir();
$add(is_writable($sp) ? 'ok' : 'fail', 'Session storage', $sp . (is_writable($sp) ? '' : ' (not writable)'), 'Logins need a writable session folder. Ask your host, or set session.save_path in a .user.ini file.');

// ---- 5. web server and security ------------------------------------
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$add($https ? 'ok' : (APP_ENV === 'production' ? 'warn' : 'ok'), 'HTTPS', $https ? 'this page was opened over HTTPS' : 'this page was opened over plain HTTP', 'Install the free SSL certificate (cPanel > SSL/TLS Status > Run AutoSSL), then uncomment the HTTPS redirect block in .htaccess.');
if (function_exists('apache_get_modules')) {
    $mods = apache_get_modules();
    foreach (['mod_rewrite' => 'friendly 404 page and old-URL redirects', 'mod_headers' => 'security headers for images and CSS'] as $m => $why) {
        $add(in_array($m, $mods, true) ? 'ok' : 'warn', "Apache module: $m", $why, 'Enable it in the web server (XAMPP: httpd.conf > LoadModule). On shared hosting ask the provider.');
    }
} else {
    $add('ok', 'Apache modules', 'cannot be listed from PHP on this server. Test it yourself: open ' . $h(site_path('no-such-page')) . ' - you should see the GREENWorld "Page not found" page.');
}
$add(is_file(__DIR__ . '/.htaccess') ? 'ok' : 'fail', '.htaccess', is_file(__DIR__ . '/.htaccess') ? 'present (blocks the SQL files, config and tests from being downloaded)' : 'MISSING: your SQL files and settings could be downloadable', 'Upload the .htaccess file too (it is hidden in some file managers: enable "show hidden files").');
$add(!is_dir(__DIR__ . '/tests') && !is_dir(__DIR__ . '/docs') ? 'ok' : 'warn', 'Development folders', (is_dir(__DIR__ . '/tests') ? 'tests/ ' : '') . (is_dir(__DIR__ . '/docs') ? 'docs/ ' : '') . 'present (blocked from the web by .htaccess)', 'On a live server you can delete the tests/ and docs/ folders.');
$add('warn', 'This file', 'install_check.php is still on the server', 'DELETE install_check.php when you have finished.');
$add('ok', 'Server time zone', date_default_timezone_get() . ' - now ' . date('d M Y H:i'));

$count = ['ok' => 0, 'warn' => 0, 'fail' => 0];
foreach ($rows as $r) { $count[$r['status']]++; }
$overall = $count['fail'] ? 'fail' : ($count['warn'] ? 'warn' : 'ok');
$say = ['fail' => 'Not ready: fix the red items', 'warn' => 'Works, but read the yellow items before going live', 'ok' => 'Everything looks good'];
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Installation check - <?php echo $h(SITE_NAME); ?></title>
<style>
 body{font-family:Arial,Helvetica,sans-serif;background:#f4f6f5;margin:0;padding:24px;color:#222}
 .wrap{max-width:980px;margin:0 auto} h1{color:#2d6a4f;margin:0 0 4px} p.sub{color:#666;margin:0 0 18px}
 .banner{padding:16px 20px;border-radius:10px;font-weight:bold;margin-bottom:18px;font-size:1.1rem}
 .banner.ok{background:#d4edda;color:#155724}.banner.warn{background:#fff3cd;color:#664d03}.banner.fail{background:#f8d7da;color:#721c24}
 table{width:100%;border-collapse:collapse;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 1px 6px rgba(0,0,0,.08)}
 td,th{padding:11px 14px;text-align:left;vertical-align:top;border-bottom:1px solid #eee;font-size:.92rem} th{background:#2d6a4f;color:#fff}
 .st{font-weight:bold;white-space:nowrap}.st.ok{color:#1b5e20}.st.warn{color:#b26a00}.st.fail{color:#b71c1c}
 .fix{display:block;margin-top:6px;color:#555;font-size:.85rem;background:#f8f9fa;padding:7px 10px;border-radius:6px}
 @media(max-width:700px){td,th{padding:8px;font-size:.85rem}}
</style></head><body><div class="wrap">
<h1><?php echo $h(SITE_NAME); ?> - installation check</h1>
<p class="sub">Runs on this server right now. Passwords are never shown. Delete <code>install_check.php</code> when you are done.</p>
<div class="banner <?php echo $overall; ?>"><?php echo $h($say[$overall]); ?> &nbsp;(<?php echo $count['ok']; ?> ok, <?php echo $count['warn']; ?> to read, <?php echo $count['fail']; ?> to fix)</div>
<table><tr><th>Check</th><th>Result</th><th>Details</th></tr>
<?php foreach ($rows as $r): ?>
<tr><td><?php echo $h($r['label']); ?></td>
    <td class="st <?php echo $h($r['status']); ?>"><?php echo ['ok' => 'OK', 'warn' => 'READ', 'fail' => 'FIX'][$r['status']]; ?></td>
    <td><?php echo $h($r['detail']); ?><?php if ($r['status'] !== 'ok' && $r['fix'] !== ''): ?><span class="fix"><strong>What to do:</strong> <?php echo $h($r['fix']); ?></span><?php endif; ?></td></tr>
<?php endforeach; ?>
</table></div></body></html>
