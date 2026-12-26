<?php
/**
 * GREENWorld - abuse protection: login/registration throttling and booking limits.
 * Failures are stored in the `rate_limits` table, so the limits survive restarts and work on shared hosting.
 */

/** The visitor's address. X-Forwarded-For is used ONLY when TRUST_PROXY_HEADERS is on (behind a trusted proxy). */
function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (TRUST_PROXY_HEADERS && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $first = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            $ip = $first;
        }
    }
    return substr($ip, 0, 45);
}

/**
 * Seconds the visitor must still wait (0 = allowed) for $action, counting recorded attempts for this
 * identifier (e.g. an e-mail) and for this IP inside the window.
 */
function rate_limit_wait(mysqli $conn, string $action, string $identifier, int $maxPerIdentifier, int $maxPerIp, int $window): int
{
    $identifier = mb_substr(strtolower(trim($identifier)), 0, 190);
    $ip = client_ip();
    $wait = 0;
    foreach ([['identifier', $identifier, $maxPerIdentifier], ['ip', $ip, $maxPerIp]] as [$col, $val, $max]) {
        $stmt = $conn->prepare("SELECT COUNT(*) AS n, TIMESTAMPDIFF(SECOND, MIN(created_at), NOW()) AS age
                                FROM rate_limits WHERE action = ? AND $col = ? AND created_at >= (NOW() - INTERVAL ? SECOND)");
        $stmt->bind_param('ssi', $action, $val, $window);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ((int)$row['n'] >= $max) {
            $wait = max($wait, $window - (int)$row['age']);
        }
    }
    return max(0, $wait);
}

/** Record one attempt (a failed login, a registration...). */
function rate_limit_hit(mysqli $conn, string $action, string $identifier): void
{
    $identifier = mb_substr(strtolower(trim($identifier)), 0, 190);
    $ip = client_ip();
    $stmt = $conn->prepare('INSERT INTO rate_limits (action, identifier, ip) VALUES (?, ?, ?)');
    $stmt->bind_param('sss', $action, $identifier, $ip);
    $stmt->execute();
    $stmt->close();
    if (random_int(1, 50) === 1) {                       // housekeeping: forget anything older than a day
        $conn->query('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY)');
    }
}

/** Forget this identifier's failures (after a successful login). */
function rate_limit_clear(mysqli $conn, string $action, string $identifier): void
{
    $identifier = mb_substr(strtolower(trim($identifier)), 0, 190);
    $stmt = $conn->prepare('DELETE FROM rate_limits WHERE action = ? AND identifier = ?');
    $stmt->bind_param('ss', $action, $identifier);
    $stmt->execute();
    $stmt->close();
}

/** "3 minutes" / "40 seconds" */
function wait_text(int $seconds): string
{
    return $seconds >= 90 ? (int)ceil($seconds / 60) . ' minutes' : max(1, $seconds) . ' seconds';
}

/**
 * Stops one customer from hoarding every slot with pending bookings or hammering the endpoint.
 * Returns an error message, or '' when the booking may go ahead.
 */
function booking_limit_error(mysqli $conn, int $userId): string
{
    $stmt = $conn->prepare("SELECT
        (SELECT COUNT(*) FROM tour_bookings  WHERE user_id = ? AND created_at >= (NOW() - INTERVAL 10 MINUTE))
      + (SELECT COUNT(*) FROM hotel_bookings WHERE user_id = ? AND created_at >= (NOW() - INTERVAL 10 MINUTE)) AS recent,
        (SELECT COUNT(*) FROM tour_bookings  WHERE user_id = ? AND booking_status = 'pending')
      + (SELECT COUNT(*) FROM hotel_bookings WHERE user_id = ? AND booking_status = 'pending') AS pending");
    $stmt->bind_param('iiii', $userId, $userId, $userId, $userId);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ((int)$r['recent'] >= BOOKING_MAX_PER_10MIN) {
        return 'You are making bookings too quickly. Please wait a few minutes and try again.';
    }
    if ((int)$r['pending'] >= BOOKING_MAX_PENDING) {
        return 'You already have ' . BOOKING_MAX_PENDING . ' bookings waiting for confirmation. Please wait until some are confirmed.';
    }
    return '';
}
