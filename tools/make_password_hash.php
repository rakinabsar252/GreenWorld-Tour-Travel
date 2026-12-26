<?php
/**
 * Command-line helper: turns a password into the secure hash the database stores, and prints ready-to-paste SQL.
 * It only runs from the command line, never from a browser.
 *
 * Windows + XAMPP (open "Command Prompt" in the project folder):
 *     C:\xampp\php\php.exe tools\make_password_hash.php
 * Linux / macOS:
 *     php tools/make_password_hash.php
 *
 * Then open phpMyAdmin > your database > SQL tab, paste the statement and press Go.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

echo "\nGREENWorld password helper\n--------------------------\n";
echo "1) Reset the password of an existing administrator\n2) Create a NEW administrator\nChoose 1 or 2: ";
$choice = trim((string)fgets(STDIN));
echo "Username: ";
$user = trim((string)fgets(STDIN));
if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $user)) {
    exit("Username must be 3-50 letters, digits, dot, dash or underscore.\n");
}
echo "New password (at least 10 characters, letters and numbers; it is shown while you type): ";
$pw = rtrim((string)fgets(STDIN), "\r\n");
if (strlen($pw) < 10 || strlen($pw) > 72 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/[0-9]/', $pw)) {
    exit("Please use 10-72 characters with at least one letter and one digit.\n");
}
$hash = password_hash($pw, PASSWORD_DEFAULT);          // bcrypt, the same method the website uses

if ($choice === '2') {
    echo "E-mail for this administrator: ";
    $mail = trim((string)fgets(STDIN));
    if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        exit("That e-mail address is not valid.\n");
    }
    echo "Role: type  super_admin  (can delete records) or  manager  (cannot delete): ";
    $role = trim((string)fgets(STDIN));
    if (!in_array($role, ['super_admin', 'manager'], true)) {
        exit("Role must be super_admin or manager.\n");
    }
    $sql = sprintf("INSERT INTO `admins` (`username`,`password`,`email`,`full_name`,`role`) VALUES ('%s', '%s', '%s', '%s', '%s');",
        $user, $hash, addslashes($mail), addslashes($user), $role);
} else {
    $sql = sprintf("UPDATE `admins` SET `password` = '%s', `status` = 'active' WHERE `username` = '%s';", $hash, $user);
    $sql .= "\nDELETE FROM `rate_limits`;   -- also lifts any login lock";
}
echo "\nPaste this into phpMyAdmin > SQL and press Go:\n\n$sql\n\n";
