<?php
// php/hotel_availability.php - live availability + price for the booking modal (JSON, read-only)
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/hotel_lib.php';

$hotelId  = (int)($_GET['hotel_id'] ?? 0);
$checkIn  = trim($_GET['check_in'] ?? '');
$checkOut = trim($_GET['check_out'] ?? '');

[$nights, $err] = stay_nights($checkIn, $checkOut);
if ($err !== '') {
    json_out(['success' => false, 'message' => $err]);
}

$stmt = $conn->prepare("SELECT price_per_night FROM hotels WHERE hotel_id = ? AND status = 'active'");
$stmt->bind_param('i', $hotelId);
$stmt->execute();
$hotel = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$hotel) {
    json_out(['success' => false, 'message' => 'This hotel is not available.']);
}

$free = hotel_free_rooms($conn, $hotelId, $checkIn, $checkOut);
json_out([
    'success'         => true,
    'nights'          => $nights,
    'free_rooms'      => $free,
    'price_per_night' => (float)$hotel['price_per_night'],
]);
