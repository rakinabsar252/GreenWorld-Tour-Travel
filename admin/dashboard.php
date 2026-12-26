<?php
require_once __DIR__ . '/../php/helpers.php';
require_once __DIR__ . '/../php/db.php';
require_admin();

/** Single-value helper for COUNT/SUM queries (all numbers come from the database). */
function scalar(mysqli $conn, string $sql)
{
    $row = $conn->query($sql)->fetch_row();
    return $row[0] ?? 0;
}

$stats = [
    'total_users'          => (int)scalar($conn, 'SELECT COUNT(*) FROM users'),
    'total_packages'       => (int)scalar($conn, 'SELECT COUNT(*) FROM packages'),
    'total_hotels'         => (int)scalar($conn, 'SELECT COUNT(*) FROM hotels'),
    'total_bookings'       => (int)scalar($conn, 'SELECT COUNT(*) FROM tour_bookings'),
    'total_hotel_bookings' => (int)scalar($conn, 'SELECT COUNT(*) FROM hotel_bookings'),
];
foreach (['pending', 'confirmed', 'cancelled'] as $st) {
    $stats[$st . '_bookings'] =
          (int)scalar($conn, "SELECT COUNT(*) FROM tour_bookings  WHERE booking_status = '$st'")
        + (int)scalar($conn, "SELECT COUNT(*) FROM hotel_bookings WHERE booking_status = '$st'");
}
// Revenue = every booking that is not cancelled
$stats['total_revenue'] =
      (float)scalar($conn, "SELECT COALESCE(SUM(total_price),0) FROM tour_bookings  WHERE booking_status <> 'cancelled'")
    + (float)scalar($conn, "SELECT COALESCE(SUM(total_price),0) FROM hotel_bookings WHERE booking_status <> 'cancelled'");

$recent_bookings = $conn->query("SELECT b.booking_id, b.travel_date, b.total_price, b.booking_status,
        u.name AS user_name, p.title AS package_title
    FROM tour_bookings b
    JOIN users u ON u.user_id = b.user_id
    JOIN packages p ON p.package_id = b.package_id
    ORDER BY b.created_at DESC, b.booking_id DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);

$recent_hotel_bookings = $conn->query("SELECT b.hotel_booking_id, b.check_in, b.total_price, b.booking_status,
        u.name AS user_name, h.hotel_name
    FROM hotel_bookings b
    JOIN users u ON u.user_id = b.user_id
    JOIN hotels h ON h.hotel_id = b.hotel_id
    ORDER BY b.created_at DESC, b.hotel_booking_id DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);

// Monthly revenue for the chart (last 6 months, cancelled bookings excluded)
$monthly_data = $conn->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, SUM(total_price) AS revenue
    FROM (
        SELECT created_at, total_price FROM tour_bookings  WHERE booking_status <> 'cancelled'
        UNION ALL
        SELECT created_at, total_price FROM hotel_bookings WHERE booking_status <> 'cancelled'
    ) AS all_bookings
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - GREENWorld Admin</title>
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
            overflow-y: auto;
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
        }
        
        .user-info img {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            margin-bottom: 10px;
            background: rgba(255,255,255,0.1);
            padding: 10px;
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
            padding: 20px;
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
        }
        
        .header-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .admin-name {
            text-align: right;
        }
        
        .admin-name h3 {
            font-size: 1rem;
            color: #333;
            margin-bottom: 3px;
        }
        
        .admin-name p {
            font-size: 0.85rem;
            color: #666;
        }
        
        .notification-bell {
            position: relative;
            cursor: pointer;
        }
        
        .notification-bell i {
            font-size: 1.3rem;
            color: #666;
        }
        
        .notification-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #dc3545;
            color: white;
            font-size: 0.7rem;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        /* Statistics Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 20px;
            font-size: 1.5rem;
        }
        
        .stat-info {
            flex: 1;
        }
        
        .stat-info h3 {
            font-size: 2rem;
            color: #2d6a4f;
            margin-bottom: 5px;
        }
        
        .stat-info p {
            color: #666;
            font-size: 0.9rem;
        }
        
        .stat-trend {
            font-size: 0.8rem;
            padding: 3px 8px;
            border-radius: 10px;
            display: inline-block;
            margin-top: 5px;
        }
        
        .trend-up {
            background: #d4edda;
            color: #155724;
        }
        
        .trend-down {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Charts and Tables */
        .content-row {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }
        
        @media (max-width: 1200px) {
            .content-row {
                grid-template-columns: 1fr;
            }
        }
        
        .section-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .section-card h2 {
            color: #2d6a4f;
            margin-bottom: 20px;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .section-card h2 i {
            color: #ff7e5f;
        }
        
        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f8f9fa;
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
            color: #495057;
            border-bottom: 2px solid #dee2e6;
            font-size: 0.9rem;
        }
        
        td {
            padding: 12px 15px;
            border-bottom: 1px solid #dee2e6;
            font-size: 0.9rem;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            display: inline-block;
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
        
        .btn-action {
            padding: 5px 10px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            transition: all 0.3s ease;
        }
        
        .btn-confirm {
            background: #28a745;
            color: white;
        }
        
        .btn-cancel {
            background: #dc3545;
            color: white;
        }
        
        .btn-view {
            background: #17a2b8;
            color: white;
        }
        
        .btn-action:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }
        
        /* Chart Container */
        .chart-container {
            height: 300px;
            margin-top: 20px;
        }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }
        
        .action-btn {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            color: #333;
            display: block;
        }
        
        .action-btn:hover {
            background: #2d6a4f;
            color: white;
            border-color: #2d6a4f;
            transform: translateY(-3px);
        }
        
        .action-btn i {
            font-size: 1.5rem;
            margin-bottom: 10px;
            display: block;
        }
        
        /* Mobile Menu Toggle */
        .menu-toggle {
            display: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #2d6a4f;
        }
        
        /* Responsive */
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
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .admin-header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .header-info {
                justify-content: center;
            }
        }
        
        @media (max-width: 480px) {
            .admin-content {
                padding: 15px;
            }
            
            .stat-card {
                flex-direction: column;
                text-align: center;
            }
            
            .stat-icon {
                margin-right: 0;
                margin-bottom: 15px;
            }
            
            .quick-actions {
                grid-template-columns: 1fr;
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
            <a href="dashboard.php" class="active">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            
            <a href="tour_bookings.php">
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
            
            <div class="nav-divider"></div>
            
            <a href="#">
                <i class="fas fa-cog"></i> Settings
            </a>
            
            <a href="#">
                <i class="fas fa-chart-bar"></i> Reports
            </a>
        </nav>
        
        <div class="user-info">
            <i class="fas fa-user-circle fa-2x"></i>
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
        <?php if (!empty($_SESSION['admin_default_pw'])): ?>
        <div style="background:#fff3cd;color:#664d03;border:1px solid #ffecb5;border-radius:8px;padding:14px 18px;margin:0 0 18px;">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>Security warning:</strong> you are still using the demo password. Anyone who has read the installation notes can log in as you.
            <a href="change_password.php" style="font-weight:600;">Change it now &rarr;</a>
        </div>
        <?php endif; ?>
        <!-- Header -->
        <div class="admin-header">
            <div>
                <h1>Dashboard Overview</h1>
                <p>Welcome back, <?php echo htmlspecialchars($_SESSION['admin_name']); ?>!</p>
            </div>
            
            <div class="header-info">
                <div class="admin-name">
                    <h3><?php echo htmlspecialchars($_SESSION['admin_username']); ?></h3>
                    <p>Administrator</p>
                </div>
                
                <div class="notification-bell" title="Pending bookings">
                    <i class="fas fa-bell"></i>
                    <?php if ($stats['pending_bookings'] > 0): ?><span class="notification-count" title="Pending bookings"><?php echo (int)$stats['pending_bookings']; ?></span><?php endif; ?>
                </div>
                
                <div class="menu-toggle" onclick="toggleSidebar()">
                    <i class="fas fa-bars"></i>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: #d4edda; color: #155724;">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_users']); ?></h3>
                    <p>Total Users</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #e9f5ef; color: #2d6a4f;">
                    <i class="fas fa-box"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_packages']); ?></h3>
                    <p>Tour Packages</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #fff3cd; color: #856404;">
                    <i class="fas fa-building"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_hotels']); ?></h3>
                    <p>Hotels</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #e9f5ef; color: #2d6a4f;">
                    <i class="fas fa-suitcase"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_bookings']); ?></h3>
                    <p>Tour Bookings</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #fff3cd; color: #856404;">
                    <i class="fas fa-hotel"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_hotel_bookings']); ?></h3>
                    <p>Hotel Bookings</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #fff3cd; color: #856404;">
                    <i class="fas fa-hourglass-half"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['pending_bookings']); ?></h3>
                    <p>Pending Bookings</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #d4edda; color: #155724;">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['confirmed_bookings']); ?></h3>
                    <p>Confirmed Bookings</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #f8d7da; color: #721c24;">
                    <i class="fas fa-times-circle"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['cancelled_bookings']); ?></h3>
                    <p>Cancelled Bookings</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #d1ecf1; color: #0c5460;">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo money($stats['total_revenue']); ?></h3>
                    <p>Total Revenue (excl. cancelled)</p>
                </div>
            </div>
        </div>

        <!-- Charts and Recent Activity -->
        <div class="content-row">
            <!-- Revenue Chart -->
            <div class="section-card">
                <h2><i class="fas fa-chart-line"></i> Revenue Overview</h2>
                <div class="chart-container">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="section-card">
                <h2><i class="fas fa-bolt"></i> Quick Actions</h2>
                <div class="quick-actions">
                    <a href="packages.php" class="action-btn">
                        <i class="fas fa-plus-circle"></i>
                        <span>Add Package</span>
                    </a>
                    <a href="hotels.php" class="action-btn">
                        <i class="fas fa-plus-circle"></i>
                        <span>Add Hotel</span>
                    </a>
                    <a href="tour_bookings.php" class="action-btn">
                        <i class="fas fa-suitcase"></i>
                        <span>Tour Bookings</span>
                    </a>
                    <a href="hotel_bookings.php" class="action-btn">
                        <i class="fas fa-hotel"></i>
                        <span>Hotel Bookings</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Recent Bookings -->
        <div class="content-row">
            <!-- Recent Tour Bookings -->
            <div class="section-card">
                <h2><i class="fas fa-clock"></i> Recent Tour Bookings</h2>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Customer</th>
                                <th>Package</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_bookings as $booking): ?>
                            <tr>
                                <td>#<?php echo (int)$booking['booking_id']; ?></td>
                                <td><?php echo e($booking['user_name']); ?></td>
                                <td><?php echo e($booking['package_title']); ?></td>
                                <td><?php echo e(date('M d, Y', strtotime($booking['travel_date']))); ?></td>
                                <td><?php echo money($booking['total_price']); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo e(status_class($booking['booking_status'])); ?>">
                                        <?php echo e(ucfirst($booking['booking_status'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <a class="btn-action btn-view" href="tour_bookings.php" title="Open in Tour Bookings"><i class="fas fa-eye"></i></a>
                                    <?php if ($booking['booking_status'] === 'pending'): ?>
                                    <form method="POST" action="update_booking_status.php" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="type" value="tour">
                                        <input type="hidden" name="id" value="<?php echo (int)$booking['booking_id']; ?>">
                                        <input type="hidden" name="status" value="confirmed">
                                        <input type="hidden" name="return" value="dashboard.php">
                                        <button type="submit" class="btn-action btn-confirm" title="Confirm booking"><i class="fas fa-check"></i></button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (!$recent_bookings): ?>
                            <tr><td colspan="7" style="text-align:center;color:#777;">No tour bookings yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Recent Hotel Bookings -->
            <div class="section-card">
                <h2><i class="fas fa-clock"></i> Recent Hotel Bookings</h2>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Customer</th>
                                <th>Hotel</th>
                                <th>Check-in</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_hotel_bookings as $booking): ?>
                            <tr>
                                <td>#<?php echo (int)$booking['hotel_booking_id']; ?></td>
                                <td><?php echo e($booking['user_name']); ?></td>
                                <td><?php echo e($booking['hotel_name']); ?></td>
                                <td><?php echo e(date('M d, Y', strtotime($booking['check_in']))); ?></td>
                                <td><?php echo money($booking['total_price']); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo e(status_class($booking['booking_status'])); ?>">
                                        <?php echo e(ucfirst($booking['booking_status'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <a class="btn-action btn-view" href="hotel_bookings.php" title="Open in Hotel Bookings"><i class="fas fa-eye"></i></a>
                                    <?php if ($booking['booking_status'] === 'pending'): ?>
                                    <form method="POST" action="update_booking_status.php" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="type" value="hotel">
                                        <input type="hidden" name="id" value="<?php echo (int)$booking['hotel_booking_id']; ?>">
                                        <input type="hidden" name="status" value="confirmed">
                                        <input type="hidden" name="return" value="dashboard.php">
                                        <button type="submit" class="btn-action btn-confirm" title="Confirm booking"><i class="fas fa-check"></i></button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (!$recent_hotel_bookings): ?>
                            <tr><td colspan="7" style="text-align:center;color:#777;">No hotel bookings yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript Libraries -->
    <script src="../assets/vendor/chartjs/chart.min.js"></script>
    
    <script>
    // Toggle Sidebar for Mobile
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('active');
    }

    // Revenue Chart
    const ctx = document.getElementById('revenueChart').getContext('2d');
    const revenueChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode(array_map(fn($d) => date('M Y', strtotime($d['month'] . '-01')), array_reverse($monthly_data))); ?>,
            datasets: [{
                label: 'Revenue (৳)',
                data: <?php echo json_encode(array_map(fn($d) => (float)$d['revenue'], array_reverse($monthly_data))); ?>,
                borderColor: '#2d6a4f',
                backgroundColor: 'rgba(45, 106, 79, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: true
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '৳' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(event) {
        const sidebar = document.getElementById('sidebar');
        const menuToggle = document.querySelector('.menu-toggle');
        
        if (window.innerWidth <= 768 && 
            !sidebar.contains(event.target) && 
            !menuToggle.contains(event.target) && 
            sidebar.classList.contains('active')) {
            sidebar.classList.remove('active');
        }
    });
    </script>
</body>
</html>