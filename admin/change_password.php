<?php
// admin/change_password.php - an administrator changes their OWN password.
require_once __DIR__ . '/../php/helpers.php';
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/security.php';
require_admin();

$adminId = (int)$_SESSION['admin_id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif (($wait = rate_limit_wait($conn, 'admin_pw', (string)$adminId, 5, 5, 900)) > 0) {
        http_response_code(429);
        $error = 'Too many wrong attempts. Please try again in ' . wait_text($wait) . '.';
    } else {
        $stmt = $conn->prepare('SELECT password, username FROM admins WHERE admin_id = ?');
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($current, $row['password'])) {
            rate_limit_hit($conn, 'admin_pw', (string)$adminId);
            $error = 'Your current password is incorrect.';
        } elseif (strlen($new) < 10) {
            $error = 'Administrator passwords must be at least 10 characters long.';
        } elseif (($pwErr = password_error($new)) !== '') {
            $error = $pwErr;
        } elseif (strcasecmp($new, $row['username']) === 0 || in_array($new, ['Admin@123', 'Manager@123'], true)) {
            $error = 'Please choose a password that is not the username or a well-known demo password.';
        } elseif ($new !== $confirm) {
            $error = 'The new passwords do not match.';
        } elseif (hash_equals($current, $new)) {
            $error = 'The new password must be different from the current one.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('UPDATE admins SET password = ? WHERE admin_id = ?');
            $stmt->bind_param('si', $hash, $adminId);
            $stmt->execute();
            $stmt->close();
            rate_limit_clear($conn, 'admin_pw', (string)$adminId);
            session_regenerate_id(true);
            $_SESSION['admin_default_pw'] = false;
            flash('success', 'Your password was changed successfully.');
            redirect('dashboard.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - GREENWorld Admin</title>
    <link rel="stylesheet" href="../assets/vendor/fontawesome/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Poppins', sans-serif; background: linear-gradient(135deg, #2d6a4f, #1b4332); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: #fff; width: 100%; max-width: 440px; border-radius: 14px; padding: 34px 30px; box-shadow: 0 15px 40px rgba(0,0,0,.25); }
        h1 { color: #2d6a4f; font-size: 1.5rem; margin-bottom: 6px; }
        p.sub { color: #777; font-size: .9rem; margin-bottom: 22px; }
        label { display: block; font-size: .85rem; font-weight: 600; color: #444; margin: 14px 0 6px; }
        input { width: 100%; padding: 12px 14px; border: 1px solid #ddd; border-radius: 8px; font-size: 1rem; font-family: inherit; }
        input:focus { outline: none; border-color: #2d6a4f; box-shadow: 0 0 0 3px rgba(45,106,79,.15); }
        small { color: #888; font-size: .78rem; }
        button { width: 100%; margin-top: 22px; padding: 13px; background: #2d6a4f; color: #fff; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; font-family: inherit; }
        a.back { display: block; text-align: center; margin-top: 16px; color: #2d6a4f; text-decoration: none; font-size: .9rem; }
        .error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; padding: 11px 14px; border-radius: 8px; margin-bottom: 8px; font-size: .9rem; }
    </style>
</head>
<body>
    <div class="card">
        <h1><i class="fas fa-key"></i> Change password</h1>
        <p class="sub">Signed in as <strong><?php echo e($_SESSION['admin_username']); ?></strong></p>
        <?php if (!empty($_SESSION['admin_default_pw'])): ?>
            <div class="error" style="background:#fff3cd;color:#664d03;border-color:#ffecb5;"><i class="fas fa-exclamation-triangle"></i> You are using the demo password. Please choose your own.</div>
        <?php endif; ?>
        <?php if ($error !== ''): ?><div class="error"><i class="fas fa-exclamation-circle"></i> <?php echo e($error); ?></div><?php endif; ?>
        <form method="POST" action="change_password.php" autocomplete="off">
            <?php echo csrf_field(); ?>
            <label for="current_password">Current password</label>
            <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
            <label for="new_password">New password <small>(at least 10 characters, with letters and numbers)</small></label>
            <input type="password" id="new_password" name="new_password" required minlength="10" maxlength="72" autocomplete="new-password">
            <label for="confirm_password">Confirm new password</label>
            <input type="password" id="confirm_password" name="confirm_password" required minlength="10" maxlength="72" autocomplete="new-password">
            <button type="submit"><i class="fas fa-save"></i> Update password</button>
        </form>
        <a class="back" href="dashboard.php">&larr; Back to dashboard</a>
    </div>
</body>
</html>
