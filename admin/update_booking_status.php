<?php
// admin/update_booking_status.php - change the status of a tour or hotel booking.
// POST + CSRF only. Cancelling a tour booking gives its slots back to the package.
require_once __DIR__ . '/../php/helpers.php';
require_once __DIR__ . '/../php/db.php';
require_admin();

$allowedPages = ['dashboard.php', 'tour_bookings.php', 'hotel_bookings.php'];
$back = in_array($_POST['return'] ?? '', $allowedPages, true) ? $_POST['return'] : 'dashboard.php';
require_post_csrf($back);

$type   = $_POST['type'] ?? '';
$id     = (int)($_POST['id'] ?? 0);
$status = $_POST['status'] ?? '';

if (!in_array($type, ['tour', 'hotel'], true) || $id < 1 || !in_array($status, booking_statuses(), true)) {
    flash('error', 'Invalid request.');
    redirect($back);
}

try {
    $conn->begin_transaction();

    if ($type === 'tour') {
        $stmt = $conn->prepare('SELECT package_id, number_of_travelers, booking_status FROM tour_bookings WHERE booking_id = ? FOR UPDATE');
    } else {
        $stmt = $conn->prepare('SELECT hotel_id, booking_status FROM hotel_bookings WHERE hotel_booking_id = ? FOR UPDATE');
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $b = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$b) {
        $conn->rollback();
        flash('error', 'Booking not found.');
        redirect($back);
    }

    $old = $b['booking_status'];
    if ($type === 'tour' && $old !== $status) {
        $pkg = (int)$b['package_id'];
        $n   = (int)$b['number_of_travelers'];
        if ($status === 'cancelled') {                       // give the seats back
            $u = $conn->prepare('UPDATE packages SET available_slots = available_slots + ? WHERE package_id = ?');
            $u->bind_param('ii', $n, $pkg);
            $u->execute();
            $u->close();
        } elseif ($old === 'cancelled') {                    // re-activating: seats must still be free
            $u = $conn->prepare('UPDATE packages SET available_slots = available_slots - ? WHERE package_id = ? AND available_slots >= ?');
            $u->bind_param('iii', $n, $pkg, $n);
            $u->execute();
            if ($u->affected_rows < 1) {
                $u->close();
                $conn->rollback();
                flash('error', 'Cannot re-activate: not enough free slots left on this package.');
                redirect($back);
            }
            $u->close();
        }
    }

    if ($type === 'tour') {
        $u = $conn->prepare('UPDATE tour_bookings SET booking_status = ? WHERE booking_id = ?');
    } else {
        $u = $conn->prepare('UPDATE hotel_bookings SET booking_status = ? WHERE hotel_booking_id = ?');
    }
    $u->bind_param('si', $status, $id);
    $u->execute();
    $u->close();

    $conn->commit();
    flash('success', 'Booking #' . $id . ' is now ' . ucfirst($status) . '.');
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $ignore) {}
    error_log('[GREENWorld] status update: ' . $ex->getMessage());
    flash('error', 'Could not update the booking. Please try again.');
}
redirect($back);
