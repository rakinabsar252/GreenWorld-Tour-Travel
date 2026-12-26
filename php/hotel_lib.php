<?php
/**
 * Hotel availability logic shared by the listing page, the availability
 * endpoint and the booking endpoint (so all three always agree).
 */

/**
 * Rooms still free for [check_in, check_out): the hotel's room capacity minus
 * rooms held by overlapping pending/confirmed bookings. A stay that starts on
 * the day another one ends does NOT overlap.
 */
function hotel_free_rooms(mysqli $conn, int $hotelId, string $checkIn, string $checkOut): int
{
    $stmt = $conn->prepare("SELECT h.available_rooms - COALESCE((
            SELECT SUM(b.number_of_rooms) FROM hotel_bookings b
            WHERE b.hotel_id = h.hotel_id AND b.booking_status IN ('pending','confirmed')
              AND b.check_in < ? AND b.check_out > ?), 0) AS free_rooms
        FROM hotels h WHERE h.hotel_id = ?");
    $stmt->bind_param('ssi', $checkOut, $checkIn, $hotelId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? max(0, (int)$row['free_rooms']) : 0;
}

/** Validate two Y-m-d strings. Returns [nights, errorMessage]. */
function stay_nights(string $checkIn, string $checkOut): array
{
    $din  = DateTime::createFromFormat('Y-m-d', $checkIn);
    $dout = DateTime::createFromFormat('Y-m-d', $checkOut);
    if (!$din || $din->format('Y-m-d') !== $checkIn || !$dout || $dout->format('Y-m-d') !== $checkOut) {
        return [0, 'Please choose valid check-in and check-out dates.'];
    }
    if ($checkIn < date('Y-m-d')) {
        return [0, 'Check-in date cannot be in the past.'];
    }
    if ($checkOut <= $checkIn) {
        return [0, 'Check-out date must be after check-in date.'];
    }
    $nights = (int)$din->diff($dout)->days;
    if ($nights > 30) {
        return [0, 'The maximum stay is 30 nights.'];
    }
    return [$nights, ''];
}
