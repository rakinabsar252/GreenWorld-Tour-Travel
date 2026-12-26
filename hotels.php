<?php
// hotels.php - hotels, loaded from the `hotels` table (nothing hard-coded).
// Search by location, filter by price / room type / rating / facilities, and
// (when dates are given) show only hotels with enough free rooms on those dates.
require_once __DIR__ . '/php/helpers.php';
require_once __DIR__ . '/php/db.php';
require_once __DIR__ . '/php/hotel_lib.php';

// ---- Filters from the query string (all validated) --------------------
$q        = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$checkIn  = trim((string)($_GET['check_in'] ?? ''));
$checkOut = trim((string)($_GET['check_out'] ?? ''));
$guests   = max(1, min(40, (int)($_GET['guests'] ?? 2)));
$minPrice = (isset($_GET['min_price']) && is_numeric($_GET['min_price']) && $_GET['min_price'] >= 0) ? (float)$_GET['min_price'] : null;
$maxPrice = (isset($_GET['max_price']) && is_numeric($_GET['max_price']) && $_GET['max_price'] >= 0) ? (float)$_GET['max_price'] : null;
$roomType = trim((string)($_GET['room_type'] ?? ''));
$minRating = (isset($_GET['min_rating']) && is_numeric($_GET['min_rating'])) ? max(0, min(5, (float)$_GET['min_rating'])) : 0.0;
$allFacilities = ['WiFi', 'Pool', 'Parking', 'Spa', 'Restaurant', 'Gym'];
$facilities = array_values(array_intersect($allFacilities, (array)($_GET['facilities'] ?? [])));
$sorts = [
    'default'    => 'h.hotel_id ASC',
    'price_asc'  => 'h.price_per_night ASC, h.hotel_id ASC',
    'price_desc' => 'h.price_per_night DESC, h.hotel_id ASC',
    'rating'     => 'h.rating DESC, h.hotel_id ASC',
];
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'default';

// Dates: used for availability only when BOTH are present and valid
$nights = 0;
$dateNotice = '';
if ($checkIn !== '' || $checkOut !== '') {
    [$nights, $dateErr] = stay_nights($checkIn, $checkOut);
    if ($dateErr !== '') {
        $dateNotice = $dateErr;
        $nights = 0;
    }
}
$datesValid = $nights > 0;
$roomsNeeded = (int)ceil($guests / 4);

// ---- Query -----------------------------------------------------------
$selTypes = '';
$selParams = [];
if ($datesValid) {
    $freeExpr = "h.available_rooms - COALESCE((SELECT SUM(b.number_of_rooms) FROM hotel_bookings b
                 WHERE b.hotel_id = h.hotel_id AND b.booking_status IN ('pending','confirmed')
                   AND b.check_in < ? AND b.check_out > ?), 0)";
    $selTypes = 'ss';
    $selParams = [$checkOut, $checkIn];
} else {
    $freeExpr = 'h.available_rooms';
}

$where = ["h.status = 'active'"];
$types = '';
$params = [];
if ($q !== '') {
    $where[] = '(h.location LIKE ? OR h.hotel_name LIKE ?)';
    $like = '%' . like_escape($q) . '%';
    $types .= 'ss';
    array_push($params, $like, $like);
}
if ($minPrice !== null) { $where[] = 'h.price_per_night >= ?'; $types .= 'd'; $params[] = $minPrice; }
if ($maxPrice !== null) { $where[] = 'h.price_per_night <= ?'; $types .= 'd'; $params[] = $maxPrice; }
if ($roomType !== '')   { $where[] = 'h.room_type = ?';        $types .= 's'; $params[] = $roomType; }
if ($minRating > 0)     { $where[] = 'h.rating >= ?';          $types .= 'd'; $params[] = $minRating; }
foreach ($facilities as $f) {
    $where[] = 'h.facilities LIKE ?';
    $types .= 's';
    $params[] = '%' . like_escape($f) . '%';
}

$sql = "SELECT h.*, ($freeExpr) AS free_rooms FROM hotels h WHERE " . implode(' AND ', $where);
if ($datesValid) {
    $sql .= ' HAVING free_rooms >= ?';
    $types .= 'i';
    $params[] = $roomsNeeded;
}
$sql .= ' ORDER BY ' . $sorts[$sort];

$stmt = $conn->prepare($sql);
$allTypes = $selTypes . $types;
$allParams = array_merge($selParams, $params);
if ($allParams) {
    $stmt->bind_param($allTypes, ...$allParams);
}
$stmt->execute();
$hotels = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$roomTypes = array_column($conn->query("SELECT DISTINCT room_type FROM hotels WHERE status = 'active' ORDER BY room_type")->fetch_all(MYSQLI_ASSOC), 'room_type');

// ---- Logged-in user (for the booking modal) ---------------------------
$user = null;
if (is_user_logged_in()) {
    $stmt = $conn->prepare("SELECT name, email, phone FROM users WHERE user_id = ? AND status = 'active'");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
}
$autoBook = ($user && isset($_GET['book'])) ? (int)$_GET['book'] : 0;
$today    = date('Y-m-d');
$hasFilters = ($q !== '' || $checkIn !== '' || $checkOut !== '' || $minPrice !== null || $maxPrice !== null
               || $roomType !== '' || $minRating > 0 || $facilities || $sort !== 'default');

$pageTitle = 'Hotels';
$activeNav = 'hotels';
$extraCss  = ['css/hotels-page.css', 'css/listing.css'];
include __DIR__ . '/partials/site_header.php';
?>

<form method="GET" action="hotels.php" id="hotelSearchForm">

<!-- Search -->
<section class="hotel-search">
    <div class="container">
        <h1>Find Your Perfect Stay</h1>
        <p>Discover amazing hotels at unbeatable prices</p>
        <div class="search-container">
            <div class="search-box">
                <div class="search-item">
                    <label for="q"><i class="fas fa-map-marker-alt"></i> Destination</label>
                    <input type="text" id="q" name="q" maxlength="100" placeholder="Where do you want to stay?" value="<?php echo e($q); ?>">
                </div>
                <div class="search-item">
                    <label for="check_in"><i class="fas fa-calendar-alt"></i> Check-in</label>
                    <input type="date" id="check_in" name="check_in" min="<?php echo e($today); ?>" value="<?php echo e($checkIn); ?>">
                </div>
                <div class="search-item">
                    <label for="check_out"><i class="fas fa-calendar-alt"></i> Check-out</label>
                    <input type="date" id="check_out" name="check_out" min="<?php echo e($today); ?>" value="<?php echo e($checkOut); ?>">
                </div>
                <div class="search-item">
                    <label for="guests"><i class="fas fa-user"></i> Guests</label>
                    <select id="guests" name="guests">
                        <?php for ($g = 1; $g <= 8; $g++): ?>
                            <option value="<?php echo $g; ?>" <?php echo $guests === $g ? 'selected' : ''; ?>><?php echo $g; ?> Guest<?php echo $g > 1 ? 's' : ''; ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="search-item search-btn">
                    <button type="submit" class="btn-primary" style="width: 100%;">
                        <i class="fas fa-search"></i> Search Hotels
                    </button>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Filters -->
<section class="hotel-filters">
    <div class="container">
        <div class="filters">
            <div class="filter-group">
                <h4><i class="fas fa-money-bill-wave"></i> Price per night (<?php echo e(CURRENCY); ?>)</h4>
                <input type="number" name="min_price" min="0" step="1" placeholder="Min" value="<?php echo $minPrice !== null ? e($minPrice) : ''; ?>">
                <input type="number" name="max_price" min="0" step="1" placeholder="Max" value="<?php echo $maxPrice !== null ? e($maxPrice) : ''; ?>">
            </div>
            <div class="filter-group">
                <h4><i class="fas fa-bed"></i> Room type &amp; rating</h4>
                <select name="room_type">
                    <option value="">Any room type</option>
                    <?php foreach ($roomTypes as $rt): ?>
                        <option value="<?php echo e($rt); ?>" <?php echo $roomType === $rt ? 'selected' : ''; ?>><?php echo e($rt); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="min_rating">
                    <option value="0">Any rating</option>
                    <?php foreach ([['4.5', '4.5+ stars'], ['4', '4+ stars'], ['3', '3+ stars']] as [$val, $label]): ?>
                        <option value="<?php echo $val; ?>" <?php echo (float)$minRating === (float)$val ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="sort">
                    <option value="default"    <?php echo $sort === 'default'    ? 'selected' : ''; ?>>Sort: Featured</option>
                    <option value="price_asc"  <?php echo $sort === 'price_asc'  ? 'selected' : ''; ?>>Price: low to high</option>
                    <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>Price: high to low</option>
                    <option value="rating"     <?php echo $sort === 'rating'     ? 'selected' : ''; ?>>Top rated</option>
                </select>
            </div>
            <div class="filter-group">
                <h4><i class="fas fa-concierge-bell"></i> Facilities</h4>
                <?php foreach ($allFacilities as $f): ?>
                    <label><input type="checkbox" name="facilities[]" value="<?php echo e($f); ?>" <?php echo in_array($f, $facilities, true) ? 'checked' : ''; ?>>
                        <i class="fas fa-<?php echo e(facility_icon($f)); ?>"></i> <?php echo e($f); ?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn-primary"><i class="fas fa-filter"></i> Apply Filters</button>
            <?php if ($hasFilters): ?><a href="hotels.php" class="btn-secondary"><i class="fas fa-times"></i> Clear all</a><?php endif; ?>
        </div>
    </div>
</section>

</form>

<!-- Listing -->
<section class="hotel-listing">
    <div class="container">
        <h2 class="section-title">Popular Hotels</h2>
        <p class="text-center" style="margin-bottom: 1rem; color: #666;">
            Discover our handpicked selection of premium hotels
        </p>
        <?php if ($dateNotice !== ''): ?>
            <p class="result-count" style="color:#c0392b;"><i class="fas fa-exclamation-circle"></i> <?php echo e($dateNotice); ?> Showing all hotels instead.</p>
        <?php endif; ?>
        <p class="result-count">
            <?php echo count($hotels); ?> hotel<?php echo count($hotels) === 1 ? '' : 's'; ?> found
            <?php if ($datesValid): ?>
                for <?php echo (int)$nights; ?> night<?php echo $nights === 1 ? '' : 's'; ?>
                (<?php echo e(date('d M', strtotime($checkIn))); ?> - <?php echo e(date('d M Y', strtotime($checkOut))); ?>)
                with at least <?php echo $roomsNeeded; ?> free room<?php echo $roomsNeeded === 1 ? '' : 's'; ?>
            <?php endif; ?>
        </p>

        <?php if (!$hotels): ?>
            <div class="no-results">
                <i class="fas fa-hotel"></i>
                <h3>No hotels match your search</h3>
                <p>Try different dates, a wider price range, or fewer filters.</p>
            </div>
        <?php else: ?>
        <div class="hotels-grid" id="hotelsContainer">
            <?php foreach ($hotels as $h):
                $free = max(0, (int)$h['free_rooms']);
                $facilityList = array_filter(array_map('trim', explode(',', (string)$h['facilities'])), 'strlen');
                $freeClass = $free === 0 ? 'none' : ($free <= 3 ? 'low' : 'ok');
                $nextQuery = 'hotels.php?book=' . (int)$h['hotel_id']
                           . ($datesValid ? '&check_in=' . $checkIn . '&check_out=' . $checkOut : '')
                           . '&guests=' . $guests;
            ?>
            <div class="hotel-card" id="hotel-<?php echo (int)$h['hotel_id']; ?>">
                <img src="<?php echo e(image_url($h['image'], 'images/h1.jpg')); ?>" alt="<?php echo e($h['hotel_name']); ?>">
                <div class="hotel-info">
                    <div class="hotel-header">
                        <h3><?php echo e($h['hotel_name']); ?></h3>
                        <div class="rating">
                            <?php echo star_icons((float)$h['rating']); ?>
                            <span><?php echo e(number_format((float)$h['rating'], 1)); ?> (<?php echo (int)$h['reviews_count']; ?>)</span>
                        </div>
                    </div>
                    <p class="location"><i class="fas fa-map-marker-alt"></i> <?php echo e($h['location']); ?></p>
                    <span class="room-tag"><i class="fas fa-bed"></i> <?php echo e($h['room_type']); ?></span>
                    <?php if ($h['description']): ?>
                        <p class="desc" style="color:var(--gray-color);font-size:.88rem;"><?php echo e(mb_strimwidth($h['description'], 0, 100, '...')); ?></p>
                    <?php endif; ?>
                    <?php if ($facilityList): ?>
                    <div class="amenities">
                        <?php foreach ($facilityList as $fac): ?>
                            <span><i class="fas fa-<?php echo e(facility_icon($fac)); ?>"></i> <?php echo e($fac); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <div class="rooms-left slots <?php echo $freeClass; ?>">
                        <i class="fas fa-door-open"></i>
                        <?php echo $free === 0 ? 'Sold out' : $free . ' room' . ($free === 1 ? '' : 's') . ($datesValid ? ' free for your dates' : ' available'); ?>
                    </div>
                    <div class="hotel-footer">
                        <div>
                            <div class="price"><?php echo e(money_compact($h['price_per_night'])); ?> <span>/night</span></div>
                            <?php if ($datesValid): ?>
                                <div class="stay-total"><?php echo e(money_compact((float)$h['price_per_night'] * $nights)); ?> for <?php echo (int)$nights; ?> night<?php echo $nights === 1 ? '' : 's'; ?> (1 room)</div>
                            <?php endif; ?>
                        </div>
                        <?php if ($free === 0): ?>
                            <button class="btn-secondary" disabled><i class="fas fa-ban"></i> Sold Out</button>
                        <?php elseif (!$user): ?>
                            <a class="btn-secondary book-link" href="login.php?next=<?php echo rawurlencode($nextQuery); ?>">
                                <i class="fas fa-calendar-check"></i> Book Now
                            </a>
                        <?php else: ?>
                            <button type="button" class="btn-secondary js-book-hotel"
                                    data-id="<?php echo (int)$h['hotel_id']; ?>"
                                    data-name="<?php echo e($h['hotel_name']); ?>"
                                    data-location="<?php echo e($h['location']); ?>"
                                    data-room-type="<?php echo e($h['room_type']); ?>"
                                    data-price="<?php echo e($h['price_per_night']); ?>"
                                    data-rating="<?php echo e(number_format((float)$h['rating'], 1)); ?>"
                                    data-reviews="<?php echo (int)$h['reviews_count']; ?>"
                                    data-facilities="<?php echo e(implode(',', $facilityList)); ?>">
                                <i class="fas fa-calendar-check"></i> Book Now
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($user): ?>
<!-- Booking modal (filled from the clicked hotel's data-* attributes) -->
<div class="modal" id="hotelModal" data-autobook="<?php echo $autoBook; ?>"
     data-checkin="<?php echo $datesValid ? e($checkIn) : ''; ?>" data-checkout="<?php echo $datesValid ? e($checkOut) : ''; ?>"
     data-guests="<?php echo (int)$guests; ?>" data-today="<?php echo e($today); ?>">
    <div class="modal-content hotel-modal">
        <span class="close-modal" onclick="EW.closeModal('hotelModal')">&times;</span>
        <h2><i class="fas fa-hotel"></i> Book Hotel Room</h2>

        <form id="hotelBookingForm" method="POST" action="php/hotel_booking.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="hotel_id" id="hotelId">

            <div class="booking-as">
                <i class="fas fa-user-circle"></i> Booking as <strong><?php echo e($user['name']); ?></strong>
                (<?php echo e($user['email']); ?>, <?php echo e($user['phone']); ?>)
            </div>

            <div class="hotel-summary">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; margin-bottom: 1rem; gap: 1rem;">
                    <div>
                        <h3 style="margin-bottom: 0.5rem; color: var(--primary-color);" id="modalHotelName"></h3>
                        <p style="margin: 0; color: var(--gray-color);" id="modalHotelLocation"></p>
                    </div>
                    <div class="hotel-rating-modal" id="modalHotelRating"></div>
                </div>
                <div style="background: white; padding: 1rem; border-radius: 8px; margin-top: 1rem;">
                    <p style="margin: 0; display: flex; justify-content: space-between; align-items: center;">
                        <span><strong>Price per night:</strong> <small id="modalRoomType" style="color:var(--gray-color);"></small></span>
                        <span id="modalHotelPrice" style="color: var(--primary-color); font-size: 1.5rem; font-weight: bold;"></span>
                    </p>
                </div>
                <div id="amenitiesDisplay" class="amenities" style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid #eee;"></div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label><i class="fas fa-calendar-check"></i> Check-in Date *</label>
                    <input type="date" name="check_in" id="hotelCheckIn" required>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-calendar-times"></i> Check-out Date *</label>
                    <input type="date" name="check_out" id="hotelCheckOut" required>
                </div>
            </div>
            <div class="avail-note" id="availNote"></div>

            <div class="form-row">
                <div class="form-group">
                    <label><i class="fas fa-bed"></i> Rooms *</label>
                    <select name="rooms" id="hotelRooms" required></select>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-user-friends"></i> Guests *</label>
                    <input type="number" name="guests" id="hotelGuests" min="1" max="4" value="2" required>
                    <span class="field-hint">Up to 4 guests per room</span>
                </div>
            </div>

            <div class="price-calculation hotel-price" style="background: #f8f9fa; padding: 1.5rem; border-radius: 10px; margin: 1.5rem 0; border: 2px dashed var(--primary-color);">
                <h4 style="color: var(--primary-color); margin-bottom: 1rem; text-align: center;">
                    <i class="fas fa-calculator"></i> Price Breakdown
                </h4>
                <div style="display: flex; justify-content: space-between; margin-bottom: 0.3rem;"><span>Price per night:</span><span id="calcPricePerNight"></span></div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 0.3rem;"><span>Number of nights:</span><span id="calcNights">0</span></div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 0.3rem;"><span>Number of rooms:</span><span id="calcRooms">1</span></div>
                <hr style="margin: 1rem 0; border-color: #ddd;">
                <div style="display: flex; justify-content: space-between; font-size: 1.3rem; font-weight: bold; color: var(--primary-color);">
                    <span>Total Amount:</span><span id="calcTotalPrice"></span>
                </div>
            </div>

            <div class="form-group">
                <label>Special Request (Optional)</label>
                <textarea name="special_request" rows="3" maxlength="500" placeholder="e.g. early check-in, non-smoking room..."></textarea>
            </div>

            <button type="submit" class="btn-primary" style="width: 100%; padding: 12px; margin-top: 1rem;" id="hotelSubmit">
                <i class="fas fa-check-circle"></i> Confirm Hotel Booking
            </button>
        </form>

        <div class="booking-result" id="hotelResult" style="display:none;"></div>
    </div>
</div>
<?php endif; ?>

<?php
$extraJs = $user ? ['js/ew-common.js', 'js/hotel-booking.js'] : [];
include __DIR__ . '/partials/site_footer.php';
