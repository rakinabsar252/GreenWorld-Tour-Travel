<?php
/**
 * GREENWorld - the ONE database connection used by the whole project.
 * Every page does:   require_once __DIR__ . '/../php/db.php';   (path as needed)
 * and then uses the shared  $conn  (mysqli) object.
 *
 * Settings come from /config.php (never hard-coded here).
 */
require_once __DIR__ . '/../config.php';

/** Stop with a friendly page. The real reason goes to the server error log only. */
function ew_fatal(string $logMessage): void
{
    ew_error_response(503, $logMessage);
}

// Make mysqli throw exceptions (so we can catch them) instead of warnings
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset(DB_CHARSET);
    $conn->query("SET time_zone = '+06:00'"); // keep MySQL time = Asia/Dhaka (matches PHP)
} catch (Throwable $e) {
    ew_fatal('Database connection failed: ' . $e->getMessage());
}
