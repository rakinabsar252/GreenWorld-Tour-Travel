<?php
// dashboard.php - the logged-in customer's own account page.
// EVERY query below is filtered by the session's user_id, so a user can
// never see another user's bookings or details.
require_once __DIR__ . '/php/helpers.php';
require_once __DIR__ . '/php/db.php';

$user = require_active_user($conn);       // redirects to login if not logged in / deactivated
$uid  = (int)$user['user_id'];

// ---------------------------------------------------------------------
// Actions: update profile / change password (POST + CSRF)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        flash('error', 'Your session expired. Please try again.');
        redirect('dashboard.php');
    }

    try {
        if (isset($_POST['update_profile'])) {
            $name    = trim($_POST['name'] ?? '');
            $phone   = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $err     = profile_error($name, $phone, $address);

            if ($err !== '') {
                flash('error', $err);
            } else {
                $addr = $address !== '' ? $address : null;
                $stmt = $conn->prepare('UPDATE users SET name = ?, phone = ?, address = ? WHERE user_id = ?');
                $stmt->bind_param('sssi', $name, $phone, $addr, $uid);
                $stmt->execute();
                $stmt->close();
                $_SESSION['user_name'] = $name;
                flash('success', 'Profile updated successfully.');
            }
        } elseif (isset($_POST['change_password'])) {
            $current = $_POST['current_password'] ?? '';
            $new     = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';

            $stmt = $conn->prepare('SELECT password FROM users WHERE user_id = ?');
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $hash = $stmt->get_result()->fetch_assoc()['password'] ?? '';
            $stmt->close();

            if (!password_verify($current, $hash)) {
                flash('error', 'Your current password is incorrect.');
            } elseif (($err = password_error($new)) !== '') {
                flash('error', $err);
            } elseif ($new !== $confirm) {
                flash('error', 'The new passwords do not match.');
            } else {
                $newHash = password_hash($new, PASSWORD_DEFAULT);
                $stmt = $conn->prepare('UPDATE users SET password = ? WHERE user_id = ?');
                $stmt->bind_param('si', $newHash, $uid);
                $stmt->execute();
                $stmt->close();
                session_regenerate_id(true);
                flash('success', 'Password changed successfully.');
            }
        }
    } catch (Throwable $ex) {
        error_log('[GREENWorld] dashboard: ' . $ex->getMessage());
        flash('error', 'Something went wrong. Please try again.');
    }
    redirect('dashboard.php');
}

// ---------------------------------------------------------------------
// Data (own bookings only)
// ---------------------------------------------------------------------
$stmt = $conn->prepare('SELECT b.booking_id, b.number_of_travelers, b.travel_date, b.total_price, b.booking_status, b.created_at,
        p.title, p.destination
    FROM tour_bookings b JOIN packages p ON p.package_id = b.package_id
    WHERE b.user_id = ? ORDER BY b.created_at DESC, b.booking_id DESC');
$stmt->bind_param('i', $uid);
$stmt->execute();
$tourBookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare('SELECT b.hotel_booking_id, b.room_type, b.number_of_rooms, b.check_in, b.check_out, b.nights,
        b.number_of_guests, b.total_price, b.booking_status, b.created_at, h.hotel_name, h.location
    FROM hotel_bookings b JOIN hotels h ON h.hotel_id = b.hotel_id
    WHERE b.user_id = ? ORDER BY b.created_at DESC, b.hotel_booking_id DESC');
$stmt->bind_param('i', $uid);
$stmt->execute();
$hotelBookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Summary numbers (computed from the same rows)
$all     = array_merge($tourBookings, $hotelBookings);
$pending = $confirmed = 0;
$total   = 0.0;                                   // cancelled bookings are not counted
foreach ($all as $b) {
    if ($b['booking_status'] === 'pending')   { $pending++; }
    if ($b['booking_status'] === 'confirmed') { $confirmed++; }
    if ($b['booking_status'] !== 'cancelled') { $total += (float)$b['total_price']; }
}

$pageTitle  = 'My Dashboard';
$activeNav  = 'dashboard';
$extraCss   = ['css/dashboard.css'];
include __DIR__ . '/partials/site_header.php';
?>

<main class="dash-wrap">
    <div class="dash-header">
        <div>
            <h1>Welcome, <?php echo e($user['name']); ?>!</h1>
            <p>Manage your profile and track all your bookings in one place.</p>
        </div>
        <div class="dash-actions">
            <a href="packages.php" class="btn-primary"><i class="fas fa-umbrella-beach"></i> Book a Tour</a>
            <a href="hotels.php" class="btn-secondary"><i class="fas fa-hotel"></i> Book a Hotel</a>
        </div>
    </div>

    <?php echo flash_render(); ?>

    <!-- Summary -->
    <div class="dash-stats">
        <div class="dash-stat">
            <div class="icon" style="background:#e9f5ef;color:#2d6a4f;"><i class="fas fa-suitcase"></i></div>
            <div><h3><?php echo count($tourBookings); ?></h3><p>Tour Bookings</p></div>
        </div>
        <div class="dash-stat">
            <div class="icon" style="background:#fff3cd;color:#856404;"><i class="fas fa-hotel"></i></div>
            <div><h3><?php echo count($hotelBookings); ?></h3><p>Hotel Bookings</p></div>
        </div>
        <div class="dash-stat">
            <div class="icon" style="background:#fff3cd;color:#856404;"><i class="fas fa-hourglass-half"></i></div>
            <div><h3><?php echo $pending; ?></h3><p>Pending</p></div>
        </div>
        <div class="dash-stat">
            <div class="icon" style="background:#d4edda;color:#155724;"><i class="fas fa-check-circle"></i></div>
            <div><h3><?php echo $confirmed; ?></h3><p>Confirmed</p></div>
        </div>
        <div class="dash-stat">
            <div class="icon" style="background:#d1ecf1;color:#0c5460;"><i class="fas fa-money-bill-wave"></i></div>
            <div><h3><?php echo money($total); ?></h3><p>Total Booking Amount</p></div>
        </div>
    </div>

    <!-- Profile / account -->
    <div class="dash-card" id="profile">
        <h2><i class="fas fa-user"></i> My Profile</h2>
        <div class="profile-grid">
            <div>
                <ul class="info-list">
                    <li><span>Full name</span><span><?php echo e($user['name']); ?></span></li>
                    <li><span>Email</span><span><?php echo e($user['email']); ?></span></li>
                    <li><span>Phone</span><span><?php echo e($user['phone']); ?></span></li>
                    <li><span>Address</span><span><?php echo e($user['address'] ?: 'Not provided'); ?></span></li>
                    <li><span>Member since</span><span><?php echo e(date('d M Y', strtotime($user['registration_date']))); ?></span></li>
                    <li><span>Account status</span><span><span class="badge badge-<?php echo e($user['status']); ?>"><?php echo e(ucfirst($user['status'])); ?></span></span></li>
                </ul>
            </div>

            <div>
                <form method="POST" action="dashboard.php" class="dash-form" id="profileForm">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="update_profile" value="1">
                    <div class="form-group">
                        <label>Full name *</label>
                        <input type="text" name="name" required minlength="2" maxlength="100" value="<?php echo e($user['name']); ?>">
                    </div>
                    <div class="form-group">
                        <label>Phone *</label>
                        <input type="tel" name="phone" required value="<?php echo e($user['phone']); ?>">
                    </div>
                    <div class="form-group">
                        <label>Address</label>
                        <input type="text" name="address" maxlength="255" value="<?php echo e($user['address']); ?>">
                    </div>
                    <button type="submit" class="btn-primary"><i class="fas fa-save"></i> Save Profile</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Tour bookings -->
    <div class="dash-card" id="tour-bookings">
        <h2><i class="fas fa-suitcase"></i> My Tour Bookings <small>(<?php echo count($tourBookings); ?>)</small></h2>
        <?php if (!$tourBookings): ?>
            <div class="empty-state">
                <i class="fas fa-suitcase"></i>
                <p>You have no tour bookings yet. <a href="packages.php">Browse tour packages</a></p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="dash-table">
                <thead>
                    <tr><th>Booking</th><th>Package</th><th>Travel Date</th><th>Travelers</th><th>Total</th><th>Status</th><th>Booked On</th></tr>
                </thead>
                <tbody>
                <?php foreach ($tourBookings as $b): ?>
                    <tr>
                        <td>#<?php echo (int)$b['booking_id']; ?></td>
                        <td><strong><?php echo e($b['title']); ?></strong><small><?php echo e($b['destination']); ?></small></td>
                        <td><?php echo e(date('d M Y', strtotime($b['travel_date']))); ?></td>
                        <td><?php echo (int)$b['number_of_travelers']; ?></td>
                        <td class="amount"><?php echo money($b['total_price']); ?></td>
                        <td><span class="badge badge-<?php echo e(status_class($b['booking_status'])); ?>"><?php echo e(ucfirst($b['booking_status'])); ?></span></td>
                        <td><?php echo e(date('d M Y', strtotime($b['created_at']))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Hotel bookings -->
    <div class="dash-card" id="hotel-bookings">
        <h2><i class="fas fa-hotel"></i> My Hotel Bookings <small>(<?php echo count($hotelBookings); ?>)</small></h2>
        <?php if (!$hotelBookings): ?>
            <div class="empty-state">
                <i class="fas fa-hotel"></i>
                <p>You have no hotel bookings yet. <a href="hotels.php">Browse hotels</a></p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="dash-table">
                <thead>
                    <tr><th>Booking</th><th>Hotel</th><th>Check-in</th><th>Check-out</th><th>Rooms / Guests</th><th>Total</th><th>Status</th><th>Booked On</th></tr>
                </thead>
                <tbody>
                <?php foreach ($hotelBookings as $b): ?>
                    <tr>
                        <td>#<?php echo (int)$b['hotel_booking_id']; ?></td>
                        <td><strong><?php echo e($b['hotel_name']); ?></strong><small><?php echo e($b['location']); ?> &middot; <?php echo e($b['room_type']); ?></small></td>
                        <td><?php echo e(date('d M Y', strtotime($b['check_in']))); ?></td>
                        <td><?php echo e(date('d M Y', strtotime($b['check_out']))); ?><small><?php echo (int)$b['nights']; ?> night(s)</small></td>
                        <td><?php echo (int)$b['number_of_rooms']; ?> room(s)<small><?php echo (int)$b['number_of_guests']; ?> guest(s)</small></td>
                        <td class="amount"><?php echo money($b['total_price']); ?></td>
                        <td><span class="badge badge-<?php echo e(status_class($b['booking_status'])); ?>"><?php echo e(ucfirst($b['booking_status'])); ?></span></td>
                        <td><?php echo e(date('d M Y', strtotime($b['created_at']))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Change password -->
    <div class="dash-card" id="security">
        <h2><i class="fas fa-lock"></i> Change Password</h2>
        <form method="POST" action="dashboard.php" class="dash-form" id="passwordForm" style="max-width:460px;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="change_password" value="1">
            <div class="form-group">
                <label>Current password *</label>
                <input type="password" name="current_password" required autocomplete="current-password">
            </div>
            <div class="form-group">
                <label>New password * <small>(min 8 characters, letters and numbers)</small></label>
                <input type="password" name="new_password" required minlength="8" autocomplete="new-password">
            </div>
            <div class="form-group">
                <label>Confirm new password *</label>
                <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
            </div>
            <button type="submit" class="btn-primary"><i class="fas fa-key"></i> Update Password</button>
        </form>
    </div>
</main>

<?php include __DIR__ . '/partials/site_footer.php'; ?>
