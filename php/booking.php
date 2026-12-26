<?php
// php/booking.php - create a TOUR booking (JSON endpoint)
// The price is ALWAYS calculated here from the database; the browser's
// price / total fields are ignored.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}
if (!is_user_logged_in()) {
    json_out(['success' => false, 'message' => 'Please log in to book a package.', 'login_required' => true], 401);
}
if (!csrf_valid()) {
    json_out(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.'], 419);
}

$userId     = (int)$_SESSION['user_id'];
$packageId  = (int)($_POST['package_id'] ?? 0);
$travelers  = (int)($_POST['travelers'] ?? 0);
$travelDate = trim($_POST['travel_date'] ?? '');
$requirements = trim($_POST['requirements'] ?? '');

// ---- Input validation ---------------------------------------------------
$d = DateTime::createFromFormat('Y-m-d', $travelDate);
if ($packageId < 1) {
    json_out(['success' => false, 'message' => 'Please select a package.']);
}
if ($travelers < 1 || $travelers > 20) {
    json_out(['success' => false, 'message' => 'Number of travelers must be between 1 and 20.']);
}
if (!$d || $d->format('Y-m-d') !== $travelDate) {
    json_out(['success' => false, 'message' => 'Please choose a valid travel date.']);
}
if ($travelDate < date('Y-m-d')) {
    json_out(['success' => false, 'message' => 'Travel date cannot be in the past.']);
}
if (mb_strlen($requirements) > 500) {
    json_out(['success' => false, 'message' => 'Special requirements are too long (max 500 characters).']);
}

try {
    // Abuse protection: no booking sprees, no hoarding of dozens of unconfirmed bookings
    if (($limitError = booking_limit_error($conn, $userId)) !== '') {
        json_out(['success' => false, 'message' => $limitError], 429);
    }

    // READ COMMITTED: after waiting for the row lock below, every read must see what the
    // previous booking just committed (the default snapshot would still show the old numbers).
    $conn->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $conn->begin_transaction();

    // The user must still be active
    $stmt = $conn->prepare('SELECT status FROM users WHERE user_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$u || $u['status'] !== 'active') {
        $conn->rollback();
        json_out(['success' => false, 'message' => 'Your account is not active.'], 403);
    }

    // Lock the package row so two people cannot take the same last slot
    $stmt = $conn->prepare("SELECT title, price, available_slots, start_date, end_date
                            FROM packages WHERE package_id = ? AND status = 'active' FOR UPDATE");
    $stmt->bind_param('i', $packageId);
    $stmt->execute();
    $pkg = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pkg) {
        $conn->rollback();
        json_out(['success' => false, 'message' => 'This package is not available.']);
    }
    if (($pkg['start_date'] && $travelDate < $pkg['start_date']) || ($pkg['end_date'] && $travelDate > $pkg['end_date'])) {
        $conn->rollback();
        json_out(['success' => false, 'message' => 'Please choose a date between '
            . date('d M Y', strtotime($pkg['start_date'])) . ' and ' . date('d M Y', strtotime($pkg['end_date'])) . '.']);
    }
    // Duplicate guard: the identical booking made in the last 30 seconds is almost
    // certainly a double click / browser retry, so refuse it instead of booking twice.
    $stmt = $conn->prepare("SELECT booking_id FROM tour_bookings
        WHERE user_id = ? AND package_id = ? AND travel_date = ? AND number_of_travelers = ?
          AND booking_status <> 'cancelled' AND created_at >= (NOW() - INTERVAL 30 SECOND) LIMIT 1");
    $stmt->bind_param('iisi', $userId, $packageId, $travelDate, $travelers);
    $stmt->execute();
    $dup = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($dup) {
        $conn->rollback();
        json_out(['success' => false, 'message' => 'This booking was just submitted (ID #' . (int)$dup['booking_id'] . '). Please check My Bookings.']);
    }
    if ($travelers > (int)$pkg['available_slots']) {
        $conn->rollback();
        $left = (int)$pkg['available_slots'];
        json_out(['success' => false, 'message' => $left > 0
            ? "Only $left slot(s) left for this package."
            : 'Sorry, this package is fully booked.']);
    }

    $unit  = (float)$pkg['price'];
    $total = round($unit * $travelers, 2);          // Total = price x travelers
    $req   = $requirements !== '' ? $requirements : null;

    $stmt = $conn->prepare('INSERT INTO tour_bookings
        (user_id, package_id, number_of_travelers, travel_date, unit_price, total_price, requirements)
        VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iiisdds', $userId, $packageId, $travelers, $travelDate, $unit, $total, $req);
    $stmt->execute();
    $bookingId = $stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare('UPDATE packages SET available_slots = available_slots - ? WHERE package_id = ?');
    $stmt->bind_param('ii', $travelers, $packageId);
    $stmt->execute();
    $stmt->close();

    $conn->commit();

    json_out([
        'success'    => true,
        'message'    => 'Booking successful! Your booking ID is #' . $bookingId . '. Status: Pending.',
        'booking_id' => $bookingId,
        'details'    => ['package' => $pkg['title'], 'travelers' => $travelers, 'total' => $total, 'date' => $travelDate],
    ]);
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $ignore) {}
    error_log('[GREENWorld] tour booking: ' . $ex->getMessage());
    json_out(['success' => false, 'message' => 'Booking failed. Please try again.'], 500);
}
