<?php
// packages.php - tour packages, loaded from the `packages` table (nothing hard-coded).
// Search / filter / sort are GET parameters handled with prepared statements.
require_once __DIR__ . '/php/helpers.php';
require_once __DIR__ . '/php/db.php';

// ---- Filters from the query string (all validated) --------------------
$q        = trim((string)($_GET['q'] ?? ''));
$q        = mb_substr($q, 0, 100);
$minPrice = (isset($_GET['min_price']) && is_numeric($_GET['min_price']) && $_GET['min_price'] >= 0) ? (float)$_GET['min_price'] : null;
$maxPrice = (isset($_GET['max_price']) && is_numeric($_GET['max_price']) && $_GET['max_price'] >= 0) ? (float)$_GET['max_price'] : null;
$durations = ['short' => [1, 2], 'medium' => [3, 4], 'long' => [5, 365]];
$duration  = isset($durations[$_GET['duration'] ?? '']) ? $_GET['duration'] : '';
$sorts     = [
    'default'    => 'p.package_id ASC',
    'price_asc'  => 'p.price ASC, p.package_id ASC',
    'price_desc' => 'p.price DESC, p.package_id ASC',
    'duration'   => 'days ASC, p.package_id ASC',
];
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'default';

$where  = ["p.status = 'active'"];
$types  = '';
$params = [];
if ($q !== '') {
    $where[] = '(p.destination LIKE ? OR p.title LIKE ?)';
    $like = '%' . like_escape($q) . '%';
    $types .= 'ss';
    array_push($params, $like, $like);
}
if ($minPrice !== null) { $where[] = 'p.price >= ?'; $types .= 'd'; $params[] = $minPrice; }
if ($maxPrice !== null) { $where[] = 'p.price <= ?'; $types .= 'd'; $params[] = $maxPrice; }
if ($duration !== '') {
    $where[] = 'CAST(SUBSTRING_INDEX(p.duration, \' \', 1) AS UNSIGNED) BETWEEN ? AND ?';
    $types .= 'ii';
    array_push($params, $durations[$duration][0], $durations[$duration][1]);
}

$sql = "SELECT p.*, CAST(SUBSTRING_INDEX(p.duration, ' ', 1) AS UNSIGNED) AS days
        FROM packages p WHERE " . implode(' AND ', $where) . " ORDER BY " . $sorts[$sort];
$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$packages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---- Logged-in user (for the booking modal) ---------------------------
$user = null;
if (is_user_logged_in()) {
    $stmt = $conn->prepare("SELECT name, email, phone FROM users WHERE user_id = ? AND status = 'active'");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
}

$today        = date('Y-m-d');
$autoBook     = ($user && isset($_GET['book'])) ? (int)$_GET['book'] : 0;
$hasFilters   = ($q !== '' || $minPrice !== null || $maxPrice !== null || $duration !== '' || $sort !== 'default');

$pageTitle = 'Tour Packages';
$activeNav = 'packages';
$extraCss  = ['css/listing.css'];
include __DIR__ . '/partials/site_header.php';
?>

<section class="page-header">
    <div class="container">
        <h1>Tour Packages</h1>
        <p>Choose from our best selling packages</p>
    </div>
</section>

<section class="filter-section">
    <div class="container">
        <form method="GET" action="packages.php" class="filter-form" id="filterForm">
            <div class="ff ff-search">
                <label for="q">Destination / package</label>
                <input type="text" id="q" name="q" maxlength="100" placeholder="Type a destination" value="<?php echo e($q); ?>">
            </div>
            <div class="ff">
                <label for="min_price">Min price (<?php echo e(CURRENCY); ?>)</label>
                <input type="number" id="min_price" name="min_price" min="0" step="1" value="<?php echo $minPrice !== null ? e($minPrice) : ''; ?>">
            </div>
            <div class="ff">
                <label for="max_price">Max price (<?php echo e(CURRENCY); ?>)</label>
                <input type="number" id="max_price" name="max_price" min="0" step="1" value="<?php echo $maxPrice !== null ? e($maxPrice) : ''; ?>">
            </div>
            <div class="ff">
                <label for="duration">Duration</label>
                <select id="duration" name="duration">
                    <option value="">Any duration</option>
                    <option value="short"  <?php echo $duration === 'short'  ? 'selected' : ''; ?>>1-2 days</option>
                    <option value="medium" <?php echo $duration === 'medium' ? 'selected' : ''; ?>>3-4 days</option>
                    <option value="long"   <?php echo $duration === 'long'   ? 'selected' : ''; ?>>5+ days</option>
                </select>
            </div>
            <div class="ff">
                <label for="sort">Sort by</label>
                <select id="sort" name="sort">
                    <option value="default"    <?php echo $sort === 'default'    ? 'selected' : ''; ?>>Featured</option>
                    <option value="price_asc"  <?php echo $sort === 'price_asc'  ? 'selected' : ''; ?>>Price: low to high</option>
                    <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>Price: high to low</option>
                    <option value="duration"   <?php echo $sort === 'duration'   ? 'selected' : ''; ?>>Shortest first</option>
                </select>
            </div>
            <button type="submit" class="btn-primary"><i class="fas fa-search"></i> Search</button>
            <?php if ($hasFilters): ?>
                <a href="packages.php" class="btn-secondary"><i class="fas fa-times"></i> Clear</a>
            <?php endif; ?>
        </form>
    </div>
</section>

<section class="all-packages">
    <div class="container">
        <p class="result-count"><?php echo count($packages); ?> package<?php echo count($packages) === 1 ? '' : 's'; ?> found</p>

        <?php if (!$packages): ?>
            <div class="no-results">
                <i class="fas fa-search"></i>
                <h3>No packages match your search</h3>
                <p>Try a different destination or widen the price range.</p>
            </div>
        <?php else: ?>
        <div class="packages-container" id="packagesContainer">
            <?php foreach ($packages as $p):
                $slots     = (int)$p['available_slots'];
                $closed    = $p['end_date'] !== null && $p['end_date'] < $today;
                $bookable  = $slots > 0 && !$closed;
                $minDate   = ($p['start_date'] && $p['start_date'] > $today) ? $p['start_date'] : $today;
                $slotClass = $slots === 0 ? 'none' : ($slots <= 5 ? 'low' : 'ok');
                $slotText  = $slots === 0 ? 'Sold out' : ($slots <= 5 ? "Only $slots slot" . ($slots === 1 ? '' : 's') . ' left!' : "$slots slots available");
            ?>
            <div class="package-card" id="package-<?php echo (int)$p['package_id']; ?>">
                <img src="<?php echo e(image_url($p['image'], 'images/i1.jpg')); ?>" alt="<?php echo e($p['title']); ?>">
                <div class="package-info">
                    <h3><?php echo e($p['title']); ?></h3>
                    <p><i class="fas fa-clock"></i> <?php echo e($p['duration']); ?></p>
                    <p><i class="fas fa-map-marker-alt"></i> <?php echo e($p['destination']); ?></p>
                    <?php if ($p['description']): ?>
                        <p class="desc"><?php echo e(mb_strimwidth($p['description'], 0, 120, '...')); ?></p>
                    <?php endif; ?>
                    <div class="price"> <?php echo e(money_compact($p['price'])); ?>
                        <?php if ($p['original_price'] && (float)$p['original_price'] > (float)$p['price']): ?>
                            <span class="original-price"><?php echo e(money_compact($p['original_price'])); ?></span>
                        <?php endif; ?>
                        <small style="font-size:.75rem;color:var(--gray-color);">/ person</small>
                    </div>
                    <div class="slots <?php echo $closed ? 'none' : $slotClass; ?>"><i class="fas fa-users"></i> <?php echo $closed ? 'Booking closed' : e($slotText); ?></div>
                    <?php if ($p['start_date'] && $p['end_date']): ?>
                        <div class="window"><i class="fas fa-calendar-alt"></i> Travel: <?php echo e(date('d M Y', strtotime($p['start_date']))); ?> - <?php echo e(date('d M Y', strtotime($p['end_date']))); ?></div>
                    <?php endif; ?>

                    <?php if (!$bookable): ?>
                        <button class="btn-secondary" disabled><i class="fas fa-ban"></i> <?php echo $closed ? 'Closed' : 'Sold Out'; ?></button>
                    <?php elseif (!$user): ?>
                        <a class="btn-secondary book-link" href="login.php?next=<?php echo rawurlencode('packages.php?book=' . (int)$p['package_id']); ?>">
                            <i class="fas fa-calendar-check"></i> Book Now
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn-secondary js-book-package"
                                data-id="<?php echo (int)$p['package_id']; ?>"
                                data-title="<?php echo e($p['title']); ?>"
                                data-duration="<?php echo e($p['duration']); ?>"
                                data-price="<?php echo e($p['price']); ?>"
                                data-original="<?php echo e($p['original_price']); ?>"
                                data-slots="<?php echo $slots; ?>"
                                data-min-date="<?php echo e($minDate); ?>"
                                data-max-date="<?php echo e($p['end_date']); ?>">
                            <i class="fas fa-calendar-check"></i> Book Now
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($user): ?>
<!-- Booking modal (filled from the clicked package's data-* attributes) -->
<div class="modal" id="bookingModal" data-autobook="<?php echo $autoBook; ?>">
    <div class="modal-content">
        <span class="close-modal" onclick="EW.closeModal('bookingModal')">&times;</span>
        <h2>Book Your Tour</h2>

        <form id="packageBookingForm" method="POST" action="php/booking.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="package_id" id="packageId">

            <div class="booking-as">
                <i class="fas fa-user-circle"></i> Booking as <strong><?php echo e($user['name']); ?></strong>
                (<?php echo e($user['email']); ?>, <?php echo e($user['phone']); ?>)
            </div>

            <div class="package-summary" style="background: var(--light-gray); padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                <h3 style="margin-bottom: 0.5rem; color: var(--primary-color);" id="modalPackageName"></h3>
                <p style="margin-bottom: 0.5rem;">
                    <strong>Package Price:</strong>
                    <span id="modalPackagePrice" style="color: var(--primary-color); font-size: 1.2rem; font-weight: bold;"></span>
                    <span id="modalOriginalPrice" style="text-decoration: line-through; color: var(--gray-color); margin-left: 0.5rem;"></span>
                </p>
                <p style="margin: 0; color: var(--gray-color);">
                    <i class="fas fa-info-circle"></i> Price is per person &middot; <span id="modalDuration"></span>
                </p>
            </div>

            <div class="form-group">
                <label>Travel Date *</label>
                <input type="date" name="travel_date" id="travelDate" required>
                <span class="field-hint" id="dateHint"></span>
            </div>

            <div class="form-group">
                <label>Number of Travelers *</label>
                <input type="number" name="travelers" id="travelers" min="1" max="20" value="1" required>
                <span class="field-hint" id="slotsHint"></span>
            </div>

            <div class="price-calculation" style="background: #f8f9fa; padding: 1rem; border-radius: 8px; margin: 1rem 0;">
                <h4 style="color: var(--primary-color); margin-bottom: 0.5rem;">Price Calculation</h4>
                <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                    <span>Price per person:</span><span id="displayPricePerPerson"></span>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                    <span>Number of travelers:</span><span id="displayTravelers">1</span>
                </div>
                <hr style="margin: 0.5rem 0; border-color: #ddd;">
                <div style="display: flex; justify-content: space-between; font-size: 1.2rem; font-weight: bold; color: var(--primary-color);">
                    <span>Total Price:</span><span id="displayTotalPrice"></span>
                </div>
            </div>

            <div class="form-group">
                <label>Special Requirements (Optional)</label>
                <textarea name="requirements" rows="3" maxlength="500" placeholder="Any special requirements or notes..."></textarea>
            </div>

            <button type="submit" class="btn-primary" style="width: 100%; padding: 12px;">
                <i class="fas fa-check-circle"></i> Confirm Booking
            </button>
        </form>

        <div class="booking-result" id="bookingResult" style="display:none;"></div>
    </div>
</div>
<?php endif; ?>

<?php
$extraJs = $user ? ['js/ew-common.js', 'js/package-booking.js'] : [];
include __DIR__ . '/partials/site_footer.php';
