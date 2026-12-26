<?php
// Admin logout: remove ONLY the admin identity, rotate the session id.
require_once __DIR__ . '/../php/helpers.php';

foreach (['admin_id', 'admin_username', 'admin_name', 'admin_email', 'admin_role'] as $k) {
    unset($_SESSION[$k]);
}
session_regenerate_id(true);

header('Location: admin_login.php');
exit;
