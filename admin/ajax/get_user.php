<?php
// admin/ajax/get_user.php - user details + edit form (HTML fragment for the modal).
// Never selects the password column.
require_once __DIR__ . '/../../php/helpers.php';
require_once __DIR__ . '/../../php/db.php';
require_once __DIR__ . '/../../php/admin_lib.php';

if (!is_admin_logged_in()) {
    http_response_code(403);
    exit('Access denied.');
}
$id   = (int)($_GET['id'] ?? 0);
$rows = db_all($conn, 'SELECT user_id, name, email, phone, address, registration_date, status FROM users WHERE user_id = ?', 'i', [$id]);
if (!$rows) {
    http_response_code(404);
    exit('User not found.');
}
$u = $rows[0];

$tours  = db_all($conn, "SELECT b.booking_id, b.travel_date, b.number_of_travelers, b.total_price, b.booking_status, p.title
    FROM tour_bookings b JOIN packages p ON p.package_id = b.package_id
    WHERE b.user_id = ? ORDER BY b.created_at DESC, b.booking_id DESC LIMIT 10", 'i', [$id]);
$hotels = db_all($conn, "SELECT b.hotel_booking_id, b.check_in, b.check_out, b.number_of_rooms, b.total_price, b.booking_status, h.hotel_name
    FROM hotel_bookings b JOIN hotels h ON h.hotel_id = b.hotel_id
    WHERE b.user_id = ? ORDER BY b.created_at DESC, b.hotel_booking_id DESC LIMIT 10", 'i', [$id]);
$tourCount  = (int)db_value($conn, 'SELECT COUNT(*) FROM tour_bookings WHERE user_id = ?', 'i', [$id]);
$hotelCount = (int)db_value($conn, 'SELECT COUNT(*) FROM hotel_bookings WHERE user_id = ?', 'i', [$id]);
$spent = (float)db_value($conn, "SELECT (SELECT COALESCE(SUM(total_price),0) FROM tour_bookings WHERE user_id = ? AND booking_status <> 'cancelled')
    + (SELECT COALESCE(SUM(total_price),0) FROM hotel_bookings WHERE user_id = ? AND booking_status <> 'cancelled')", 'ii', [$id, $id]);
?>
<h2 style="margin-bottom:6px;"><i class="fas fa-user"></i> <?php echo e($u['name']); ?>
    <span class="status-badge status-<?php echo e($u['status']); ?>" style="font-size:.7rem;vertical-align:middle;"><?php echo e(ucfirst($u['status'])); ?></span></h2>

<div class="detail-grid">
    <div><span>User ID</span><span>#<?php echo (int)$u['user_id']; ?></span></div>
    <div><span>Registered</span><span><?php echo e(date('d M Y, H:i', strtotime($u['registration_date']))); ?></span></div>
    <div><span>Email</span><span><?php echo e($u['email']); ?></span></div>
    <div><span>Phone</span><span><?php echo e($u['phone']); ?></span></div>
    <div><span>Address</span><span><?php echo e($u['address'] ?: 'Not provided'); ?></span></div>
    <div><span>Total booked (excl. cancelled)</span><span><?php echo money($spent); ?></span></div>
    <div><span>Tour bookings</span><span><?php echo $tourCount; ?></span></div>
    <div><span>Hotel bookings</span><span><?php echo $hotelCount; ?></span></div>
</div>

<h4>Recent tour bookings</h4>
<?php if (!$tours): ?><p style="color:#888;margin:6px 0 16px;">None.</p><?php else: ?>
<table class="mini-table"><thead><tr><th>ID</th><th>Package</th><th>Travel date</th><th>Travelers</th><th>Total</th><th>Status</th></tr></thead><tbody>
<?php foreach ($tours as $t): ?>
<tr><td>#<?php echo (int)$t['booking_id']; ?></td><td><?php echo e($t['title']); ?></td><td><?php echo e(date('d M Y', strtotime($t['travel_date']))); ?></td>
<td><?php echo (int)$t['number_of_travelers']; ?></td><td><?php echo money($t['total_price']); ?></td>
<td><span class="status-badge status-<?php echo e(status_class($t['booking_status'])); ?>"><?php echo e(ucfirst($t['booking_status'])); ?></span></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?>

<h4>Recent hotel bookings</h4>
<?php if (!$hotels): ?><p style="color:#888;margin:6px 0 16px;">None.</p><?php else: ?>
<table class="mini-table"><thead><tr><th>ID</th><th>Hotel</th><th>Check-in</th><th>Check-out</th><th>Rooms</th><th>Total</th><th>Status</th></tr></thead><tbody>
<?php foreach ($hotels as $h): ?>
<tr><td>#<?php echo (int)$h['hotel_booking_id']; ?></td><td><?php echo e($h['hotel_name']); ?></td><td><?php echo e(date('d M Y', strtotime($h['check_in']))); ?></td>
<td><?php echo e(date('d M Y', strtotime($h['check_out']))); ?></td><td><?php echo (int)$h['number_of_rooms']; ?></td><td><?php echo money($h['total_price']); ?></td>
<td><span class="status-badge status-<?php echo e(status_class($h['booking_status'])); ?>"><?php echo e(ucfirst($h['booking_status'])); ?></span></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?>

<h4 style="margin-top:10px;">Edit user information</h4>
<form method="POST" action="users.php" class="edit-form">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="update_user" value="1">
    <input type="hidden" name="user_id" value="<?php echo (int)$u['user_id']; ?>">
    <div class="row2">
        <div class="fg"><label>Full name *</label><input type="text" name="name" required minlength="2" maxlength="100" value="<?php echo e($u['name']); ?>"></div>
        <div class="fg"><label>Email *</label><input type="email" name="email" required maxlength="150" value="<?php echo e($u['email']); ?>"></div>
        <div class="fg"><label>Phone *</label><input type="tel" name="phone" required value="<?php echo e($u['phone']); ?>"></div>
        <div class="fg"><label>Status</label>
            <select name="status">
                <option value="active"   <?php echo $u['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="inactive" <?php echo $u['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive (cannot log in)</option>
            </select></div>
    </div>
    <div class="fg"><label>Address</label><input type="text" name="address" maxlength="255" value="<?php echo e($u['address']); ?>"></div>
    <p style="font-size:.8rem;color:#888;margin:0 0 12px;"><i class="fas fa-lock"></i> Passwords are never shown or editable here.</p>
    <button type="submit" class="btn btn-primary" style="padding:10px 22px;border:none;border-radius:6px;background:#2d6a4f;color:#fff;cursor:pointer;"><i class="fas fa-save"></i> Save changes</button>
</form>
