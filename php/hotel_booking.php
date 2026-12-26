<?php
// php/hotel_booking.php - create a HOTEL booking (JSON endpoint)
// Nights, availability and the total price are calculated here from the database.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/hotel_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}
if (!is_user_logged_in()) {
    json_out(['success' => false, 'message' => 'Please log in to book a hotel.', 'login_required' => true], 401);
}
if (!csrf_valid()) {
    json_out(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.'], 419);
}

$userId   = (int)$_SESSION['user_id'];
$hotelId  = (int)($_POST['hotel_id'] ?? 0);
$checkIn  = trim($_POST['check_in'] ?? '');
$checkOut = trim($_POST['check_out'] ?? '');
$rooms    = (int)($_POST['rooms'] ?? 0);
$guests   = (int)($_POST['guests'] ?? ($_POST['adults'] ?? 0));
$special  = trim($_POST['special_request'] ?? '');

// ---- Input validation ---------------------------------------------------
if ($hotelId < 1) {
    json_out(['success' => false, 'message' => 'Please select a hotel.']);
}
[$nights, $dateError] = stay_nights($checkIn, $checkOut);
if ($dateError !== '') {
    json_out(['success' => false, 'message' => $dateError]);
}
if ($rooms < 1 || $rooms > 10) {
    json_out(['success' => false, 'message' => 'Number of rooms must be between 1 and 10.']);
}
if ($guests < 1 || $guests > $rooms * 4) {
    json_out(['success' => false, 'message' => 'Please enter a valid number of guests (max 4 per room).']);
}
if (mb_strlen($special) > 500) {
    json_out(['success' => false, 'message' => 'Special request is too long (max 500 characters).']);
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

    $stmt = $conn->prepare('SELECT status FROM users WHERE user_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$u || $u['status'] !== 'active') {
        $conn->rollback();
        json_out(['success' => false, 'message' => 'Your account is not active.'], 403);
    }

    // Lock the hotel row: bookings for the same hotel are processed one at a time
    $stmt = $conn->prepare("SELECT hotel_name, room_type, price_per_night, available_rooms
                            FROM hotels WHERE hotel_id = ? AND status = 'active' FOR UPDATE");
    $stmt->bind_param('i', $hotelId);
    $stmt->execute();
    $hotel = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$hotel) {
        $conn->rollback();
        json_out(['success' => false, 'message' => 'This hotel is not available.']);
    }

    // Duplicate guard (double click / browser retry): same booking in the last 30 seconds
    $stmt = $conn->prepare("SELECT hotel_booking_id FROM hotel_bookings
        WHERE user_id = ? AND hotel_id = ? AND check_in = ? AND check_out = ? AND number_of_rooms = ?
          AND booking_status <> 'cancelled' AND created_at >= (NOW() - INTERVAL 30 SECOND) LIMIT 1");
    $stmt->bind_param('iissi', $userId, $hotelId, $checkIn, $checkOut, $rooms);
    $stmt->execute();
    $dup = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($dup) {
        $conn->rollback();
        json_out(['success' => false, 'message' => 'This booking was just submitted (ID #' . (int)$dup['hotel_booking_id'] . '). Please check My Bookings.']);
    }

    // Rooms still free for these dates (same rule the listing page uses)
    $free = hotel_free_rooms($conn, $hotelId, $checkIn, $checkOut);
    if ($rooms > $free) {
        $conn->rollback();
        json_out(['success' => false, 'message' => $free > 0
            ? "Only $free room(s) are available for those dates."
            : 'Sorry, no rooms are available for those dates.']);
    }

    $price = (float)$hotel['price_per_night'];
    $total = round($price * $nights * $rooms, 2);   // Total = price/night x nights x rooms
    $spec  = $special !== '' ? $special : null;
    $type  = $hotel['room_type'];

    $stmt = $conn->prepare('INSERT INTO hotel_bookings
        (user_id, hotel_id, room_type, number_of_rooms, check_in, check_out, nights, number_of_guests,
         price_per_night, total_price, special_request)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iisissiidds', $userId, $hotelId, $type, $rooms, $checkIn, $checkOut, $nights, $guests,
        $price, $total, $spec);
    $stmt->execute();
    $bookingId = $stmt->insert_id;
    $stmt->close();

    $conn->commit();

    json_out([
        'success'    => true,
        'message'    => 'Hotel booking successful! Your booking ID is #' . $bookingId . '. Status: Pending.',
        'booking_id' => $bookingId,
        'details'    => ['hotel' => $hotel['hotel_name'], 'nights' => $nights, 'rooms' => $rooms, 'total' => $total],
    ]);
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $ignore) {}
    error_log('[GREENWorld] hotel booking: ' . $ex->getMessage());
    json_out(['success' => false, 'message' => 'Booking failed. Please try again.'], 500);
}
