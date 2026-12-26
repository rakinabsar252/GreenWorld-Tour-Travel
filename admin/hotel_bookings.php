<?php
require_once __DIR__ . '/../php/helpers.php';
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/admin_lib.php';
require_admin();

// ---- Filters (all server side, prepared statements) ----
$q        = get_str('q');
$fStatus  = in_array($_GET['status'] ?? '', booking_statuses(), true) ? $_GET['status'] : '';
$fHotel   = max(0, (int)($_GET['hotel_id'] ?? 0));
$dateFrom = get_date('date_from');
$dateTo   = get_date('date_to');

$where = ['1=1']; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . like_escape($q) . '%';
    $cond = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR h.hotel_name LIKE ? OR h.location LIKE ?';
    $types .= 'sssss'; array_push($params, $like, $like, $like, $like, $like);
    if (ctype_digit($q)) { $cond .= ' OR b.hotel_booking_id = ?'; $types .= 'i'; $params[] = (int)$q; }
    $where[] = $cond . ')';
}
if ($fStatus !== '')  { $where[] = 'b.booking_status = ?'; $types .= 's'; $params[] = $fStatus; }
if ($fHotel > 0)      { $where[] = 'b.hotel_id = ?';       $types .= 'i'; $params[] = $fHotel; }
if ($dateFrom !== '') { $where[] = 'b.check_in >= ?';      $types .= 's'; $params[] = $dateFrom; }
if ($dateTo !== '')   { $where[] = 'b.check_in <= ?';      $types .= 's'; $params[] = $dateTo; }
$whereSql = implode(' AND ', $where);
$from = "FROM hotel_bookings b JOIN users u ON u.user_id = b.user_id JOIN hotels h ON h.hotel_id = b.hotel_id WHERE $whereSql";
$cols = "b.hotel_booking_id, b.room_type, b.number_of_rooms, b.check_in, b.check_out, b.nights, b.number_of_guests,
         b.total_price, b.booking_status, b.created_at,
         u.name AS user_name, u.email AS user_email, u.phone AS user_phone, h.hotel_name, h.location AS hotel_location";

// ---- CSV export of EVERY booking matching the filters ----
if (($_GET['export'] ?? '') === 'csv') {
    $rows = db_all($conn, "SELECT $cols $from ORDER BY b.created_at DESC, b.hotel_booking_id DESC", $types, $params);
    send_csv('hotel_bookings_' . date('Y-m-d') . '.csv',
        ['Booking ID', 'Customer', 'Email', 'Phone', 'Hotel', 'Location', 'Room Type', 'Check-in', 'Check-out', 'Nights', 'Rooms', 'Guests', 'Total Price', 'Status', 'Booked On'],
        array_map(fn($r) => [$r['hotel_booking_id'], $r['user_name'], $r['user_email'], $r['user_phone'], $r['hotel_name'], $r['hotel_location'],
            $r['room_type'], $r['check_in'], $r['check_out'], $r['nights'], $r['number_of_rooms'], $r['number_of_guests'],
            $r['total_price'], $r['booking_status'], $r['created_at']], $rows));
}

$perPage = 25;
$total   = (int)db_value($conn, "SELECT COUNT(*) $from", $types, $params);
$revenue = (float)db_value($conn, "SELECT COALESCE(SUM(b.total_price),0) $from AND b.booking_status <> 'cancelled'", $types, $params);
[$page, $pages, $offset] = paginate($total, $perPage);
$bookings = db_all($conn, "SELECT $cols $from ORDER BY b.created_at DESC, b.hotel_booking_id DESC LIMIT $perPage OFFSET $offset", $types, $params);

$hotelList = $conn->query('SELECT hotel_id, hotel_name FROM hotels ORDER BY hotel_name')->fetch_all(MYSQLI_ASSOC);
$exportUrl = '?' . http_build_query(array_merge(array_diff_key($_GET, ['page' => 1]), ['export' => 'csv']));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hotel Bookings - GREENWorld Admin</title>
    <link rel="stylesheet" href="../assets/vendor/fontawesome/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: #f5f7fa;
            color: #333;
        }
        
        .admin-container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar Styles */
        .admin-sidebar {
            width: 250px;
            background: linear-gradient(180deg, #2d6a4f 0%, #1b4332 100%);
            color: white;
            padding-top: 20px;
            position: fixed;
            height: 100vh;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            z-index: 100;
        }
        
        .sidebar-logo {
            padding: 0 20px 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 20px;
            text-align: center;
        }
        
        .sidebar-logo h2 {
            font-size: 1.3rem;
            margin-top: 10px;
            color: white;
        }
        
        .sidebar-logo i {
            font-size: 2rem;
            background: rgba(255,255,255,0.1);
            width: 50px;
            height: 50px;
            line-height: 50px;
            border-radius: 50%;
            display: inline-block;
        }
        
        .admin-nav {
            padding: 0 10px;
        }
        
        .admin-nav a {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            border-radius: 8px;
            margin-bottom: 5px;
            transition: all 0.3s ease;
        }
        
        .admin-nav a:hover {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        
        .admin-nav a.active {
            background: rgba(255,255,255,0.15);
            color: white;
            border-left: 4px solid #ff7e5f;
        }
        
        .admin-nav a i {
            width: 25px;
            font-size: 1.1rem;
            margin-right: 10px;
        }
        
        .nav-divider {
            height: 1px;
            background: rgba(255,255,255,0.1);
            margin: 15px 0;
        }
        
        .user-info {
            padding: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
            margin-top: auto;
            text-align: center;
            position: absolute;
            bottom: 0;
            width: 100%;
            background: rgba(0,0,0,0.1);
        }
        
        .user-info h4 {
            margin-bottom: 5px;
            font-size: 0.95rem;
        }
        
        .user-info p {
            font-size: 0.8rem;
            color: rgba(255,255,255,0.6);
            margin-bottom: 10px;
        }
        
        .logout-btn {
            display: block;
            width: 100%;
            padding: 8px;
            background: rgba(220, 53, 69, 0.2);
            color: #f8d7da;
            border: 1px solid rgba(220, 53, 69, 0.3);
            border-radius: 5px;
            text-align: center;
            text-decoration: none;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }
        
        .logout-btn:hover {
            background: rgba(220, 53, 69, 0.3);
            color: white;
        }
        
        /* Main Content Styles */
        .admin-content {
            flex: 1;
            margin-left: 250px;
            padding: 20px;
            min-height: 100vh;
        }
        
        .admin-header {
            background: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .admin-header h1 {
            color: #2d6a4f;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .admin-header h1 i {
            color: #ff7e5f;
        }
        
        .admin-header p {
            color: #666;
            margin-top: 5px;
            font-size: 0.95rem;
        }
        
        .header-actions {
            display: flex;
            gap: 15px;
        }
        
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .btn-primary {
            background: #2d6a4f;
            color: white;
        }
        
        .btn-primary:hover {
            background: #40916c;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(45, 106, 79, 0.2);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        /* Filters Section */
        .filters {
            background: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .filters h3 {
            color: #2d6a4f;
            margin-bottom: 20px;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .filters h3 i {
            color: #ff7e5f;
        }
        
        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .filter-group {
            margin-bottom: 15px;
        }
        
        .filter-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
            font-size: 0.9rem;
        }
        
        .filter-group select,
        .filter-group input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-family: 'Poppins', sans-serif;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }
        
        .filter-group select:focus,
        .filter-group input:focus {
            outline: none;
            border-color: #2d6a4f;
            box-shadow: 0 0 0 3px rgba(45, 106, 79, 0.1);
        }
        
        .filter-actions {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }
        
        .btn-filter {
            padding: 10px 20px;
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }
        
        .btn-filter:hover {
            background: #2d6a4f;
            color: white;
            border-color: #2d6a4f;
        }
        
        /* Table Container */
        .table-container {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }
        
        th {
            background: #f8f9fa;
            padding: 16px;
            text-align: left;
            font-weight: 600;
            color: #495057;
            border-bottom: 2px solid #dee2e6;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        td {
            padding: 16px;
            border-bottom: 1px solid #dee2e6;
            font-size: 0.9rem;
            vertical-align: top;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            display: inline-block;
            min-width: 80px;
            text-align: center;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .status-confirmed {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-cancelled {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .status-checked-in {
            background: #cce5ff;
            color: #004085;
            border: 1px solid #b8daff;
        }
        
        .status-checked-out {
            background: #e2e3e5;
            color: #383d41;
            border: 1px solid #d6d8db;
        }
        
        .action-buttons {
            display: flex;
            gap: 8px;
        }
        
        .action-btn {
            width: 36px;
            height: 36px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
        }
        
        .btn-view {
            background: #17a2b8;
            color: white;
        }
        
        .btn-view:hover {
            background: #138496;
            transform: translateY(-2px);
        }
        
        .btn-edit {
            background: #ffc107;
            color: #212529;
        }
        
        .btn-edit:hover {
            background: #e0a800;
            transform: translateY(-2px);
        }
        
        .btn-delete {
            background: #dc3545;
            color: white;
        }
        
        .btn-delete:hover {
            background: #c82333;
            transform: translateY(-2px);
        }
        
        .btn-confirm {
            background: #28a745;
            color: white;
        }
        
        .btn-confirm:hover {
            background: #218838;
            transform: translateY(-2px);
        }
        
        /* Customer Info */
        .customer-info {
            line-height: 1.4;
        }
        
        .customer-info strong {
            display: block;
            margin-bottom: 2px;
        }
        
        .customer-info small {
            color: #666;
            font-size: 0.85rem;
        }
        
        /* Hotel Info */
        .hotel-info {
            line-height: 1.4;
        }
        
        .hotel-info small {
            color: #666;
            font-size: 0.85rem;
            display: block;
            margin-top: 2px;
        }
        
        /* Amount Style */
        .amount {
            font-weight: 600;
            color: #2d6a4f;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #dee2e6;
            margin-bottom: 20px;
        }
        
        .empty-state h3 {
            margin-bottom: 10px;
            color: #6c757d;
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-top: 30px;
        }
        
        .page-link {
            padding: 10px 15px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            text-decoration: none;
            color: #2d6a4f;
            border-radius: 6px;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }
        
        .page-link:hover {
            background: #e9ecef;
        }
        
        .page-link.active {
            background: #2d6a4f;
            color: white;
            border-color: #2d6a4f;
        }
        
        /* Mobile Menu Toggle */
        .menu-toggle {
            display: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #2d6a4f;
        }
        
        /* Responsive */
        @media (max-width: 1200px) {
            .filter-row {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 992px) {
            .admin-sidebar {
                width: 220px;
            }
            
            .admin-content {
                margin-left: 220px;
            }
        }
        
        @media (max-width: 768px) {
            .admin-sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
                width: 250px;
            }
            
            .admin-sidebar.active {
                transform: translateX(0);
            }
            
            .admin-content {
                margin-left: 0;
            }
            
            .menu-toggle {
                display: block;
            }
            
            .admin-header {
                flex-direction: column;
                gap: 20px;
                text-align: center;
            }
            
            .header-actions {
                flex-direction: column;
                width: 100%;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
            
            .filter-row {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 576px) {
            .admin-content {
                padding: 15px;
            }
            
            .admin-header,
            .filters,
            .table-container {
                padding: 20px;
            }
            
            th, td {
                padding: 12px 8px;
                font-size: 0.85rem;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 5px;
            }
            
            .action-btn {
                width: 30px;
                height: 30px;
                font-size: 0.8rem;
            }
        }
    </style>
    <link rel="stylesheet" href="../css/admin-extra.css">
</head>
<body>
    <!-- Admin Sidebar -->
    <div class="admin-sidebar" id="sidebar">
        <div class="sidebar-logo">
            <i class="fas fa-user-shield"></i>
            <h2>GREENWorld Admin</h2>
        </div>
        
        <nav class="admin-nav">
            <a href="dashboard.php">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            
            <a href="tour_bookings.php">
                <i class="fas fa-suitcase"></i> Tour Bookings
            </a>
            
            <a href="hotel_bookings.php" class="active">
                <i class="fas fa-hotel"></i> Hotel Bookings
            </a>
            
            <a href="users.php">
                <i class="fas fa-users"></i> Users
            </a>
            
            <a href="packages.php">
                <i class="fas fa-box"></i> Packages
            </a>
            
            <a href="hotels.php">
                <i class="fas fa-building"></i> Hotels
            </a>
            
            <div class="nav-divider"></div>
            
            <a href="#">
                <i class="fas fa-cog"></i> Settings
            </a>
            
            <a href="#">
                <i class="fas fa-chart-bar"></i> Reports
            </a>
        </nav>
        
        <div class="user-info">
            <h4><?php echo htmlspecialchars($_SESSION['admin_name']); ?></h4>
            <p><?php echo htmlspecialchars($_SESSION['admin_email']); ?></p>
            <a href="change_password.php" class="logout-btn" style="margin-bottom:8px;">
                <i class="fas fa-key"></i> Change password
            </a>
            <a href="logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="admin-content">
            <?php echo flash_render(); ?>
        <!-- Header -->
        <div class="admin-header">
            <div>
                <h1><i class="fas fa-hotel"></i> Hotel Bookings Management</h1>
                <p>Manage all hotel bookings and reservations</p>
            </div>
            
            <div class="header-actions">
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
                <a class="btn btn-primary" href="<?php echo e($exportUrl); ?>">
                    <i class="fas fa-download"></i> Export CSV
                </a>
            </div>
        </div>

        <!-- Filters -->
        <form method="GET" action="hotel_bookings.php" class="filters">
            <h3><i class="fas fa-filter"></i> Filter Bookings</h3>
            <div class="filter-row">
                <div class="filter-group">
                    <label>Status</label>
                    <select name="status">
                            <option value="">All Status</option>
                            <?php foreach (booking_statuses() as $st): ?>
                            <option value="<?php echo e($st); ?>" <?php echo $fStatus === $st ? 'selected' : ''; ?>><?php echo e(ucfirst($st)); ?></option>
                            <?php endforeach; ?>
                        </select>
                </div>
                <div class="filter-group">
                    <label>Hotel</label>
                    <select name="hotel_id">
                        <option value="0">All Hotels</option>
                        <?php foreach ($hotelList as $hl): ?>
                        <option value="<?php echo (int)$hl['hotel_id']; ?>" <?php echo $fHotel === (int)$hl['hotel_id'] ? 'selected' : ''; ?>><?php echo e($hl['hotel_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Check-in Date From</label>
                    <input type="date" name="date_from" value="<?php echo e($dateFrom); ?>">
                </div>
                <div class="filter-group">
                    <label>Check-in Date To</label>
                    <input type="date" name="date_to" value="<?php echo e($dateTo); ?>">
                </div>
                <div class="filter-group">
                    <label>Search</label>
                    <input type="text" name="q" maxlength="100" placeholder="Booking ID, name, email, phone, hotel" value="<?php echo e($q); ?>">
                </div>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn-filter"><i class="fas fa-search"></i> Apply Filters</button>
                <a class="btn-filter secondary" href="hotel_bookings.php"><i class="fas fa-redo"></i> Reset</a>
            </div>
        </form>

        <!-- Bookings Table -->
        <div class="table-container">
            <?php if (empty($bookings)): ?>
                <div class="empty-state">
                    <i class="fas fa-hotel"></i>
                    <h3>No Hotel Bookings Found</h3>
                    <p><?php echo ($q !== '' || $fStatus !== '' || $fHotel > 0 || $dateFrom !== '' || $dateTo !== '') ? 'No hotel booking matches your filters.' : 'There are no hotel bookings in the system yet.'; ?></p>
                </div>
            <?php else: ?>
                <table id="bookingsTable">
                    <thead>
                        <tr>
                            <th>Booking ID</th>
                            <th>Customer</th>
                            <th>Hotel</th>
                            <th>Check-in</th>
                            <th>Check-out</th>
                            <th>Nights</th>
                            <th>Rooms</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $booking): ?>
                        <tr>
                            <td>#<?php echo (int)$booking['hotel_booking_id']; ?></td>
                            <td class="customer-info">
                                <strong><?php echo e($booking['user_name']); ?></strong>
                                <small><?php echo e($booking['user_email']); ?></small>
                                <small><?php echo e($booking['user_phone']); ?></small>
                            </td>
                            <td class="hotel-info">
                                <strong><?php echo e($booking['hotel_name']); ?></strong>
                                <small><?php echo e($booking['hotel_location']); ?></small>
                            </td>
                            <td>
                                <?php echo e(date('d M, Y', strtotime($booking['check_in']))); ?><br>
                                <small><?php echo e(date('D', strtotime($booking['check_in']))); ?></small>
                            </td>
                            <td>
                                <?php echo e(date('d M, Y', strtotime($booking['check_out']))); ?><br>
                                <small><?php echo e(date('D', strtotime($booking['check_out']))); ?></small>
                            </td>
                            <td><strong><?php echo (int)$booking['nights']; ?></strong> nights</td>
                            <td>
                                <?php echo (int)$booking['number_of_rooms']; ?> rooms<br>
                                <small><?php echo (int)$booking['number_of_guests']; ?> guests &middot; <?php echo e($booking['room_type']); ?></small>
                            </td>
                            <td class="amount"><?php echo money($booking['total_price']); ?></td>
                            <td>
                                <span class="status-badge status-<?php echo e(status_class($booking['booking_status'])); ?>">
                                    <?php echo e(ucfirst($booking['booking_status'])); ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                $sf_type = 'hotel'; $sf_id = $booking['hotel_booking_id'];
                                $sf_status = $booking['booking_status']; $sf_return = 'hotel_bookings.php';
                                include __DIR__ . '/partials/status_form.php';
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php echo render_pager($page, $pages, $total, $perPage); ?>
                <div class="filter-summary">Matching bookings: <strong><?php echo (int)$total; ?></strong> &nbsp;|&nbsp; Revenue (excl. cancelled): <strong><?php echo money($revenue); ?></strong></div>
                
            <?php endif; ?>
        </div>
    </div>

    <script>
    // Toggle sidebar on mobile
    function toggleSidebar() {
        const s = document.getElementById('sidebar');
        if (s) { s.classList.toggle('active'); }
    }
    document.addEventListener('click', function (event) {
        const sidebar = document.getElementById('sidebar');
        if (sidebar && window.innerWidth <= 768 && !sidebar.contains(event.target) && sidebar.classList.contains('active')
            && !event.target.closest('.menu-toggle')) {
            sidebar.classList.remove('active');
        }
    });
    </script>
</body>
</html>
