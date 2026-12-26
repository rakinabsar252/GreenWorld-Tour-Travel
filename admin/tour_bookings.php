<?php
require_once __DIR__ . '/../php/helpers.php';
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/admin_lib.php';
require_admin();

// ---- Filters (all server side, prepared statements) ----
$q         = get_str('q');
$fStatus   = in_array($_GET['status'] ?? '', booking_statuses(), true) ? $_GET['status'] : '';
$fPackage  = max(0, (int)($_GET['package_id'] ?? 0));
$dateFrom  = get_date('date_from');
$dateTo    = get_date('date_to');

$where = ['1=1']; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . like_escape($q) . '%';
    $cond = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR p.title LIKE ? OR p.destination LIKE ?';
    $types .= 'sssss'; array_push($params, $like, $like, $like, $like, $like);
    if (ctype_digit($q)) { $cond .= ' OR b.booking_id = ?'; $types .= 'i'; $params[] = (int)$q; }
    $where[] = $cond . ')';
}
if ($fStatus !== '')  { $where[] = 'b.booking_status = ?'; $types .= 's'; $params[] = $fStatus; }
if ($fPackage > 0)    { $where[] = 'b.package_id = ?';     $types .= 'i'; $params[] = $fPackage; }
if ($dateFrom !== '') { $where[] = 'b.travel_date >= ?';   $types .= 's'; $params[] = $dateFrom; }
if ($dateTo !== '')   { $where[] = 'b.travel_date <= ?';   $types .= 's'; $params[] = $dateTo; }
$whereSql = implode(' AND ', $where);
$from = "FROM tour_bookings b JOIN users u ON u.user_id = b.user_id JOIN packages p ON p.package_id = b.package_id WHERE $whereSql";
$cols = "b.booking_id, b.number_of_travelers, b.travel_date, b.total_price, b.booking_status, b.created_at,
         u.name AS user_name, u.email AS user_email, u.phone AS user_phone, p.title AS package_title, p.destination";

// ---- CSV export of EVERY booking matching the filters ----
if (($_GET['export'] ?? '') === 'csv') {
    $rows = db_all($conn, "SELECT $cols $from ORDER BY b.created_at DESC, b.booking_id DESC", $types, $params);
    send_csv('tour_bookings_' . date('Y-m-d') . '.csv',
        ['Booking ID', 'Customer', 'Email', 'Phone', 'Package', 'Destination', 'Travel Date', 'Travelers', 'Total Price', 'Status', 'Booked On'],
        array_map(fn($r) => [$r['booking_id'], $r['user_name'], $r['user_email'], $r['user_phone'], $r['package_title'], $r['destination'],
            $r['travel_date'], $r['number_of_travelers'], $r['total_price'], $r['booking_status'], $r['created_at']], $rows));
}

$perPage = 25;
$total   = (int)db_value($conn, "SELECT COUNT(*) $from", $types, $params);
$revenue = (float)db_value($conn, "SELECT COALESCE(SUM(b.total_price),0) $from AND b.booking_status <> 'cancelled'", $types, $params);
[$page, $pages, $offset] = paginate($total, $perPage);
$bookings = db_all($conn, "SELECT $cols $from ORDER BY b.created_at DESC, b.booking_id DESC LIMIT $perPage OFFSET $offset", $types, $params);

$packageList = $conn->query('SELECT package_id, title FROM packages ORDER BY title')->fetch_all(MYSQLI_ASSOC);
$exportUrl   = '?' . http_build_query(array_merge(array_diff_key($_GET, ['page' => 1]), ['export' => 'csv']));
$returnPage  = 'tour_bookings.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tour Bookings - GREENWorld Admin</title>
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
        }
        
        .admin-container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar (same as dashboard) */
        .admin-sidebar {
            width: 250px;
            background: linear-gradient(180deg, #2d6a4f 0%, #1b4332 100%);
            color: white;
            padding-top: 20px;
            position: fixed;
            height: 100vh;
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
        }
        
        .admin-nav a {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            border-radius: 8px;
            margin: 0 10px 5px;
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
            margin-right: 10px;
        }
        
        .user-info {
            padding: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
            margin-top: auto;
            text-align: center;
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
        }
        
        /* Main Content */
        .admin-content {
            flex: 1;
            margin-left: 250px;
            padding: 20px;
        }
        
        .admin-header {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .admin-header h1 {
            color: #2d6a4f;
        }
        
        .header-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-primary {
            background: #2d6a4f;
            color: white;
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        /* Filters */
        .filters {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .filter-row {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        
        .filter-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #333;
        }
        
        .filter-group select,
        .filter-group input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-family: 'Poppins', sans-serif;
        }
        
        /* Table */
        .table-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f8f9fa;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #495057;
            border-bottom: 2px solid #dee2e6;
        }
        
        td {
            padding: 15px;
            border-bottom: 1px solid #dee2e6;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-confirmed {
            background: #d4edda;
            color: #155724;
        }
        
        .status-cancelled {
            background: #f8d7da;
            color: #721c24;
        }
        
        .action-buttons {
            display: flex;
            gap: 5px;
        }
        
        .action-btn {
            padding: 5px 10px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
        }
        
        .btn-view {
            background: #17a2b8;
            color: white;
        }
        
        .btn-edit {
            background: #ffc107;
            color: #212529;
        }
        
        .btn-delete {
            background: #dc3545;
            color: white;
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 20px;
        }
        
        .page-link {
            padding: 8px 12px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            text-decoration: none;
            color: #2d6a4f;
            border-radius: 4px;
        }
        
        .page-link.active {
            background: #2d6a4f;
            color: white;
            border-color: #2d6a4f;
        }
        
        @media (max-width: 768px) {
            .admin-sidebar {
                width: 220px;
            }
            
            .admin-content {
                margin-left: 220px;
            }
            
            .filter-row {
                flex-direction: column;
            }
            
            .filter-group {
                min-width: 100%;
            }
        }
        
        @media (max-width: 576px) {
            .admin-sidebar {
                display: none;
            }
            
            .admin-content {
                margin-left: 0;
            }
            
            .admin-header {
                flex-direction: column;
                gap: 15px;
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
        }
    </style>
    <link rel="stylesheet" href="../css/admin-extra.css">
</head>
<body>
    <div class="admin-container">
        <!-- Sidebar -->
        <div class="admin-sidebar">
            <div class="sidebar-logo">
                <i class="fas fa-user-shield"></i>
                <h2>GREENWorld Admin</h2>
            </div>
            
            <nav class="admin-nav">
                <a href="dashboard.php">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                
                <a href="tour_bookings.php" class="active">
                    <i class="fas fa-suitcase"></i> Tour Bookings
                </a>
                
                <a href="hotel_bookings.php">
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
                    <h1><i class="fas fa-suitcase"></i> Tour Bookings Management</h1>
                    <p>Manage all tour bookings and reservations</p>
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

            <!-- Filters (server side) -->
            <form method="GET" action="tour_bookings.php" class="filters">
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
                        <label>Travel date from</label>
                        <input type="date" name="date_from" value="<?php echo e($dateFrom); ?>">
                    </div>
                    <div class="filter-group">
                        <label>to</label>
                        <input type="date" name="date_to" value="<?php echo e($dateTo); ?>">
                    </div>
                    <div class="filter-group">
                        <label>Package</label>
                        <select name="package_id">
                            <option value="0">All Packages</option>
                            <?php foreach ($packageList as $pl): ?>
                            <option value="<?php echo (int)$pl['package_id']; ?>" <?php echo $fPackage === (int)$pl['package_id'] ? 'selected' : ''; ?>><?php echo e($pl['title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Search</label>
                        <input type="text" name="q" maxlength="100" placeholder="Booking ID, name, email, phone, package" value="<?php echo e($q); ?>">
                    </div>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn-filter"><i class="fas fa-search"></i> Apply Filters</button>
                    <a class="btn-filter secondary" href="tour_bookings.php"><i class="fas fa-redo"></i> Reset</a>
                </div>
            </form>

            <!-- Bookings Table -->
            <div class="table-container">
                <table id="bookingsTable">
                    <thead>
                        <tr>
                            <th>Booking ID</th>
                            <th>Customer</th>
                            <th>Package</th>
                            <th>Travel Date</th>
                            <th>Travelers</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Booking Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $booking): ?>
                        <tr>
                            <td>#<?php echo (int)$booking['booking_id']; ?></td>
                            <td>
                                <strong><?php echo e($booking['user_name']); ?></strong><br>
                                <small><?php echo e($booking['user_email']); ?></small><br>
                                <small><?php echo e($booking['user_phone']); ?></small>
                            </td>
                            <td><?php echo e($booking['package_title']); ?><small class="cell-sub"><?php echo e($booking['destination']); ?></small></td>
                            <td><?php echo e(date('d M, Y', strtotime($booking['travel_date']))); ?></td>
                            <td><?php echo (int)$booking['number_of_travelers']; ?> persons</td>
                            <td><?php echo money($booking['total_price']); ?></td>
                            <td>
                                <span class="status-badge status-<?php echo e(status_class($booking['booking_status'])); ?>">
                                    <?php echo e(ucfirst($booking['booking_status'])); ?>
                                </span>
                            </td>
                            <td><?php echo e(date('d M, Y', strtotime($booking['created_at']))); ?></td>
                            <td>
                                <?php
                                $sf_type = 'tour'; $sf_id = $booking['booking_id'];
                                $sf_status = $booking['booking_status']; $sf_return = 'tour_bookings.php';
                                include __DIR__ . '/partials/status_form.php';
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$bookings): ?>
                        <tr><td colspan="9" style="text-align:center;padding:30px;color:#777;">No tour bookings match.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <?php echo render_pager($page, $pages, $total, $perPage); ?>
                <div class="filter-summary">Matching bookings: <strong><?php echo (int)$total; ?></strong> &nbsp;|&nbsp; Revenue (excl. cancelled): <strong><?php echo money($revenue); ?></strong></div>
                
                
            </div>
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
