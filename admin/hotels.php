<?php
require_once __DIR__ . '/../php/helpers.php';
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/admin_lib.php';
require_once __DIR__ . '/../php/upload.php';
require_admin();

/** Validate hotel form input. Returns [data, errorMessage]. */
function read_hotel_input(): array
{
    $d = [
        'hotel_name'      => trim($_POST['hotel_name'] ?? ''),
        'location'        => trim($_POST['location'] ?? ''),
        'description'     => trim($_POST['description'] ?? ''),
        'room_type'       => trim($_POST['room_type'] ?? ''),
        'price_per_night' => $_POST['price_per_night'] ?? '',
        'available_rooms' => $_POST['available_rooms'] ?? '',
        'rating'          => $_POST['rating'] ?? '0',
        'reviews_count'   => $_POST['reviews_count'] ?? '0',
        'facilities'      => trim($_POST['facilities'] ?? ''),
        'image'           => trim($_POST['image'] ?? ''),
        'status'          => $_POST['status'] ?? 'active',
    ];
    if ($d['hotel_name'] === '' || $d['location'] === '' || $d['room_type'] === '') {
        return [$d, 'Hotel name, location and room type are required.'];
    }
    if (mb_strlen($d['hotel_name']) > 150 || mb_strlen($d['location']) > 150 || mb_strlen($d['room_type']) > 50 || mb_strlen($d['facilities']) > 500) {
        return [$d, 'One of the text fields is too long.'];
    }
    if (!is_numeric($d['price_per_night']) || (float)$d['price_per_night'] <= 0 || (float)$d['price_per_night'] > 99999999) {
        return [$d, 'Please enter a valid price per night greater than 0.'];
    }
    $d['price_per_night'] = round((float)$d['price_per_night'], 2);
    if (!ctype_digit((string)$d['available_rooms'])) {
        return [$d, 'Available rooms must be a whole number (0 or more).'];
    }
    $d['available_rooms'] = (int)$d['available_rooms'];
    if (!is_numeric($d['rating']) || (float)$d['rating'] < 0 || (float)$d['rating'] > 5) {
        return [$d, 'Rating must be between 0 and 5.'];
    }
    $d['rating'] = round((float)$d['rating'], 1);
    if (!ctype_digit((string)$d['reviews_count'])) {
        return [$d, 'Reviews count must be a whole number.'];
    }
    $d['reviews_count'] = (int)$d['reviews_count'];
    if (!in_array($d['status'], ['active', 'inactive'], true)) {
        return [$d, 'Invalid status.'];
    }
    if ($d['image'] !== '' && (strpos($d['image'], '..') !== false || !preg_match('#^[A-Za-z0-9_\-./() ]+$#', $d['image']))) {
        return [$d, 'Image path contains invalid characters.'];
    }
    $d['image']       = $d['image'] !== '' ? $d['image'] : null;
    $d['description'] = $d['description'] !== '' ? $d['description'] : null;
    $d['facilities']  = $d['facilities'] !== '' ? $d['facilities'] : null;
    return [$d, ''];
}

if (post_too_large()) {
    flash('error', 'The upload is too large for the server. Please use a smaller image (max 2 MB).');
    redirect('hotels.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('hotels.php');

    try {
        if (isset($_POST['add_hotel']) || isset($_POST['update_hotel'])) {
            [$d, $err] = read_hotel_input();
            if ($err !== '') {
                flash('error', $err);
                redirect('hotels.php');
            }
            $isUpdate = isset($_POST['update_hotel']);
            $id       = (int)($_POST['hotel_id'] ?? 0);
            $oldImage = $isUpdate ? db_value($conn, 'SELECT image FROM hotels WHERE hotel_id = ?', 'i', [$id]) : null;

            // Optional image upload (wins over the typed path)
            [$uploaded, $upErr] = save_uploaded_image($_FILES['image_file'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'hotels');
            if ($upErr !== '') {
                flash('error', $upErr);
                redirect($isUpdate ? 'hotels.php?action=edit&id=' . $id : 'hotels.php');
            }
            if ($uploaded !== null) {
                $d['image'] = $uploaded;
            }

            try {
                if (!$isUpdate) {
                    $stmt = $conn->prepare('INSERT INTO hotels
                        (hotel_name, location, description, image, room_type, price_per_night, available_rooms, facilities, rating, reviews_count, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $stmt->bind_param('sssssdisdis', $d['hotel_name'], $d['location'], $d['description'], $d['image'],
                        $d['room_type'], $d['price_per_night'], $d['available_rooms'], $d['facilities'],
                        $d['rating'], $d['reviews_count'], $d['status']);
                } else {
                    $stmt = $conn->prepare('UPDATE hotels SET hotel_name=?, location=?, description=?, image=?, room_type=?,
                        price_per_night=?, available_rooms=?, facilities=?, rating=?, reviews_count=?, status=? WHERE hotel_id=?');
                    $stmt->bind_param('sssssdisdisi', $d['hotel_name'], $d['location'], $d['description'], $d['image'],
                        $d['room_type'], $d['price_per_night'], $d['available_rooms'], $d['facilities'],
                        $d['rating'], $d['reviews_count'], $d['status'], $id);
                }
                $stmt->execute();
                $stmt->close();
            } catch (Throwable $dbEx) {
                if ($uploaded !== null) { delete_uploaded_image($uploaded); }   // no orphan file
                throw $dbEx;
            }
            if ($isUpdate && $oldImage && $oldImage !== $d['image']) {
                release_uploaded_image($conn, $oldImage);                       // replaced image is cleaned up
            }
            flash('success', $isUpdate ? 'Hotel updated successfully!' : 'Hotel added successfully!');
        } elseif (isset($_POST['delete_hotel'])) {
            require_super_admin('hotels.php');
            $id = (int)($_POST['hotel_id'] ?? 0);
            $n  = (int)db_value($conn, 'SELECT COUNT(*) FROM hotel_bookings WHERE hotel_id = ?', 'i', [$id]);
            if ($n > 0) {
                flash('error', "This hotel has $n booking(s) and cannot be deleted. Set it to Inactive instead to hide it from the website.");
            } else {
                $oldImage = db_value($conn, 'SELECT image FROM hotels WHERE hotel_id = ?', 'i', [$id]);
                $stmt = $conn->prepare('DELETE FROM hotels WHERE hotel_id = ?');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
                release_uploaded_image($conn, $oldImage);
                flash('success', 'Hotel deleted successfully!');
            }
        }
    } catch (Throwable $ex) {
        error_log('[GREENWorld] hotels admin: ' . $ex->getMessage());
        flash('error', 'Could not save the hotel. Please check the data and try again.');
    }
    redirect('hotels.php');
}

// ---- Search + status filter + pagination (server side, prepared) ----
$q       = get_str('q');
$fStatus = in_array($_GET['status'] ?? '', ['active', 'inactive'], true) ? $_GET['status'] : '';
$where = ['1=1']; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . like_escape($q) . '%';
    $cond = '(h.hotel_name LIKE ? OR h.location LIKE ? OR h.room_type LIKE ? OR h.facilities LIKE ?';
    $types .= 'ssss'; array_push($params, $like, $like, $like, $like);
    if (ctype_digit($q)) { $cond .= ' OR h.hotel_id = ?'; $types .= 'i'; $params[] = (int)$q; }
    $where[] = $cond . ')';
}
if ($fStatus !== '') { $where[] = 'h.status = ?'; $types .= 's'; $params[] = $fStatus; }
$whereSql = implode(' AND ', $where);
$perPage  = 12;
$total    = (int)db_value($conn, "SELECT COUNT(*) FROM hotels h WHERE $whereSql", $types, $params);
[$page, $pages, $offset] = paginate($total, $perPage);
$hotels = db_all($conn, "SELECT h.* FROM hotels h WHERE $whereSql ORDER BY h.created_at DESC, h.hotel_id DESC LIMIT $perPage OFFSET $offset", $types, $params);

// Single hotel for the edit form (read-only GET, prepared statement)
$edit_hotel = null;
if (($_GET['action'] ?? '') === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $conn->prepare('SELECT * FROM hotels WHERE hotel_id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $edit_hotel = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hotels Management - GREENWorld Admin</title>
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
        
        /* Sidebar */
        .admin-sidebar {
            width: 250px;
            background: linear-gradient(180deg, #2d6a4f 0%, #1b4332 100%);
            color: white;
            padding-top: 20px;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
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
        
        .admin-name h3 {
            font-size: 1rem;
            color: #333;
            margin-bottom: 3px;
        }
        
        .admin-name p {
            font-size: 0.85rem;
            color: #666;
        }
        
        /* Messages */
        .alert {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .close-btn {
            background: none;
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            color: inherit;
        }
        
        /* Hotel Form */
        .hotel-form-container {
            background: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .form-title {
            color: #2d6a4f;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #eee;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-title i {
            color: #ff7e5f;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
            font-size: 0.95rem;
        }
        
        .form-group label i {
            color: #2d6a4f;
            margin-right: 8px;
            width: 20px;
        }
        
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-family: 'Poppins', sans-serif;
            font-size: 0.95rem;
            transition: all 0.3s ease;
        }
        
        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #2d6a4f;
            box-shadow: 0 0 0 3px rgba(45, 106, 79, 0.1);
        }
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 10px;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 5px;
            font-family: 'Poppins', sans-serif;
            font-size: 0.95rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-primary {
            background: #2d6a4f;
            color: white;
        }
        
        .btn-primary:hover {
            background: #40916c;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        /* Hotels List */
        .hotels-list {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .list-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #eee;
        }
        
        .list-header h2 {
            color: #2d6a4f;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .list-header h2 i {
            color: #ff7e5f;
        }
        
        .hotel-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        
        @media (max-width: 768px) {
            .hotel-cards {
                grid-template-columns: 1fr;
            }
        }
        
        .hotel-card {
            border: 1px solid #eee;
            border-radius: 10px;
            overflow: hidden;
            transition: all 0.3s ease;
        }
        
        .hotel-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        
        .hotel-image {
            height: 200px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        
        .hotel-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .hotel-image .no-image {
            color: #999;
            font-size: 3rem;
        }
        
        .hotel-info {
            padding: 20px;
        }
        
        .hotel-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .hotel-header h3 {
            color: #2d6a4f;
            font-size: 1.2rem;
            margin: 0;
        }
        
        .hotel-rating {
            display: flex;
            align-items: center;
            gap: 5px;
            background: #fff3cd;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.85rem;
        }
        
        .hotel-rating i {
            color: #ffc107;
        }
        
        .hotel-location {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .hotel-location i {
            color: #2d6a4f;
        }
        
        .hotel-price {
            font-size: 1.5rem;
            font-weight: 700;
            color: #2d6a4f;
            margin-bottom: 15px;
        }
        
        .hotel-amenities {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-bottom: 15px;
        }
        
        .amenity-tag {
            background: #e9f5ef;
            color: #2d6a4f;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
        }
        
        .hotel-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }
        
        .action-btn {
            flex: 1;
            padding: 8px;
            border: none;
            border-radius: 5px;
            font-size: 0.85rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            transition: all 0.3s ease;
        }
        
        .btn-edit {
            background: #ffc107;
            color: #212529;
        }
        
        .btn-delete {
            background: #dc3545;
            color: white;
        }
        
        .action-btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
        }
        
        /* No Hotels Message */
        .no-hotels {
            text-align: center;
            padding: 50px 20px;
            color: #666;
        }
        
        .no-hotels i {
            font-size: 3rem;
            color: #ddd;
            margin-bottom: 20px;
            display: block;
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
            
            .list-header {
                flex-direction: column;
                gap: 15px;
                align-items: stretch;
            }
            
            .list-header .btn {
                width: 100%;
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
                
                <a href="hotels.php" class="active">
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
            <!-- Header -->
            <div class="admin-header">
                <div>
                    <h1><i class="fas fa-building"></i> Hotels Management</h1>
                    <p>Manage hotel listings and information</p>
                </div>
                
                <div class="header-info">
                    <div class="admin-name">
                        <h3><?php echo htmlspecialchars($_SESSION['admin_username']); ?></h3>
                        <p>Administrator</p>
                    </div>
                    
                    <a href="dashboard.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Dashboard
                    </a>
                </div>
            </div>

            <!-- Messages -->
            <?php echo flash_render(); ?>

            <!-- Hotel Form -->
            <div class="hotel-form-container">
                <h2 class="form-title">
                    <i class="fas fa-<?php echo $edit_hotel ? 'edit' : 'plus-circle'; ?>"></i>
                    <?php echo $edit_hotel ? 'Edit Hotel' : 'Add New Hotel'; ?>
                </h2>
                
                <form method="POST" action="hotels.php" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <?php $h = $edit_hotel ?? []; ?>
                    <?php if ($edit_hotel): ?>
                        <input type="hidden" name="hotel_id" value="<?php echo (int)$edit_hotel['hotel_id']; ?>">
                        <input type="hidden" name="update_hotel" value="1">
                    <?php else: ?>
                        <input type="hidden" name="add_hotel" value="1">
                    <?php endif; ?>

                    <div class="form-grid">
                        <div class="form-group">
                            <label><i class="fas fa-hotel"></i> Hotel Name *</label>
                            <input type="text" name="hotel_name" required maxlength="150"
                                   value="<?php echo e($h['hotel_name'] ?? ''); ?>" placeholder="Enter hotel name">
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-map-marker-alt"></i> Location *</label>
                            <input type="text" name="location" required maxlength="150"
                                   value="<?php echo e($h['location'] ?? ''); ?>" placeholder="Enter hotel location">
                        </div>

                        <div class="form-group full-width">
                            <label><i class="fas fa-align-left"></i> Description</label>
                            <textarea name="description" placeholder="Enter hotel description"><?php echo e($h['description'] ?? ''); ?></textarea>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-bed"></i> Room Type *</label>
                            <input type="text" name="room_type" required maxlength="50"
                                   value="<?php echo e($h['room_type'] ?? 'Standard'); ?>" placeholder="Standard, Deluxe, Suite...">
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-money-bill-wave"></i> Price per Night (৳) *</label>
                            <input type="number" name="price_per_night" step="0.01" min="0.01" required
                                   value="<?php echo e($h['price_per_night'] ?? ''); ?>" placeholder="0.00">
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-door-open"></i> Available Rooms *</label>
                            <input type="number" name="available_rooms" step="1" min="0" required
                                   value="<?php echo e($h['available_rooms'] ?? '10'); ?>">
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-star"></i> Rating (0-5)</label>
                            <input type="number" name="rating" step="0.1" min="0" max="5"
                                   value="<?php echo e($h['rating'] ?? '4.0'); ?>">
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-comments"></i> Reviews Count</label>
                            <input type="number" name="reviews_count" step="1" min="0"
                                   value="<?php echo e($h['reviews_count'] ?? '0'); ?>">
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-concierge-bell"></i> Facilities</label>
                            <input type="text" name="facilities" maxlength="500"
                                   value="<?php echo e($h['facilities'] ?? 'WiFi,Pool,Restaurant,Parking'); ?>"
                                   placeholder="WiFi,Pool,Restaurant,Parking">
                            <small style="color: #666; font-size: 0.85rem;">Separate with commas</small>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-image"></i> Hotel Image <small>(JPG, PNG or WebP, max 2 MB)</small></label>
                            <?php if ($edit_hotel && !empty($edit_hotel['image'])): ?>
                                <div class="current-image"><img src="../<?php echo e(image_url($edit_hotel['image'], 'images/h1.jpg')); ?>" alt=""> <span>Current image - upload a new file to replace it.</span></div>
                            <?php endif; ?>
                            <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp">
                            <input type="text" name="image" maxlength="255" style="margin-top:8px;"
                                   value="<?php echo e($h['image'] ?? ''); ?>" placeholder="or an existing path, e.g., images/h1.jpg">
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-toggle-on"></i> Status</label>
                            <select name="status">
                                <option value="active"   <?php echo ($h['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active (visible to users)</option>
                                <option value="inactive" <?php echo ($h['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive (hidden)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-<?php echo $edit_hotel ? 'save' : 'plus'; ?>"></i>
                            <?php echo $edit_hotel ? 'Update Hotel' : 'Add Hotel'; ?>
                        </button>
                        <?php if ($edit_hotel): ?>
                            <a href="hotels.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel Edit
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Hotels List -->
            <div class="hotels-list">
                <div class="list-header">
                    <h2><i class="fas fa-list"></i> All Hotels (<?php echo (int)$total; ?>)</h2>
                    
                    <?php if ($edit_hotel): ?>
                        <a href="hotels.php" class="btn btn-secondary">
                            <i class="fas fa-eye"></i> View All Hotels
                        </a>
                    <?php else: ?>
                        <button class="btn btn-primary" onclick="document.getElementById('addHotelForm').scrollIntoView()">
                            <i class="fas fa-plus"></i> Add New Hotel
                        </button>
                    <?php endif; ?>
                </div>
                <form method="GET" action="hotels.php" class="search-bar" style="margin-top:14px;">
                    <div class="sb-field sb-grow"><label>Search hotels</label>
                        <input type="text" name="q" maxlength="100" placeholder="Name, location, room type, facility or hotel ID" value="<?php echo e($q); ?>"></div>
                    <div class="sb-field"><label>Status</label>
                        <select name="status">
                            <option value="">All</option>
                            <option value="active" <?php echo $fStatus === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $fStatus === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select></div>
                    <button type="submit"><i class="fas fa-search"></i> Search</button>
                    <?php if ($q !== '' || $fStatus !== ''): ?><a class="sb-link secondary" href="hotels.php"><i class="fas fa-times"></i> Clear</a><?php endif; ?>
                </form>
                
                <?php if (empty($hotels)): ?>
                    <div class="no-hotels">
                        <i class="fas fa-hotel"></i>
                        <h3>No Hotels Found</h3>
                        <p><?php echo ($q !== '' || $fStatus !== '') ? 'No hotel matches your search.' : 'Add your first hotel to get started!'; ?></p>
                    </div>
                <?php else: ?>
                    <div class="hotel-cards">
                        <?php foreach ($hotels as $hotel): ?>
                            <div class="hotel-card">
                                <div class="hotel-image">
                                    <img src="../<?php echo e(image_url($hotel['image'], 'images/h1.jpg')); ?>"
                                         alt="<?php echo e($hotel['hotel_name']); ?>">
                                </div>
                                <div class="hotel-info">
                                    <div class="hotel-header">
                                        <h3><?php echo e($hotel['hotel_name']); ?></h3>
                                        <div class="hotel-rating">
                                            <i class="fas fa-star"></i>
                                            <span><?php echo e($hotel['rating']); ?></span>
                                        </div>
                                    </div>
                                    <div class="hotel-location">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <?php echo e($hotel['location']); ?>
                                    </div>
                                    <div class="hotel-price">
                                        <?php echo money($hotel['price_per_night']); ?> <small>/night</small>
                                        &middot; <small><?php echo e($hotel['room_type']); ?> &middot; <?php echo (int)$hotel['available_rooms']; ?> rooms</small>
                                        <span class="status-badge status-<?php echo e($hotel['status']); ?>" style="margin-left:6px;"><?php echo e(ucfirst($hotel['status'])); ?></span>
                                    </div>
                                    <?php if (!empty($hotel['facilities'])): ?>
                                        <div class="hotel-amenities">
                                            <?php foreach (explode(',', $hotel['facilities']) as $amenity):
                                                if (trim($amenity) !== ''): ?>
                                                    <span class="amenity-tag"><?php echo e(trim($amenity)); ?></span>
                                                <?php endif;
                                            endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="hotel-actions">
                                        <a href="hotels.php?action=edit&id=<?php echo (int)$hotel['hotel_id']; ?>"
                                           class="action-btn btn-edit">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <?php if (is_super_admin()): ?><button type="button" onclick="confirmDelete(<?php echo (int)$hotel['hotel_id']; ?>, <?php echo e(json_encode($hotel['hotel_name'])); ?>)"
                                                class="action-btn btn-delete">
                                            <i class="fas fa-trash"></i> Delete
                                        </button><?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php echo render_pager($page, $pages, $total, $perPage); ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
    // Confirm delete (POST + CSRF; hotels with bookings are refused by the server)
    function confirmDelete(id, name) {
        if (!confirm('Delete "' + name + '"? This cannot be undone. (Hotels with bookings cannot be deleted.)')) return;
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = 'hotels.php';
        [['csrf_token', <?php echo json_encode(csrf_token()); ?>], ['delete_hotel', '1'], ['hotel_id', id]].forEach(function (p) {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = p[0]; i.value = p[1];
            f.appendChild(i);
        });
        document.body.appendChild(f);
        f.submit();
    }
    // Scroll to form
    function scrollToForm() {
        document.querySelector('.hotel-form-container').scrollIntoView({ 
            behavior: 'smooth' 
        });
    }
    
    // Auto-scroll to form if editing
    <?php if ($edit_hotel): ?>
        window.onload = function() {
            document.querySelector('.hotel-form-container').scrollIntoView({ 
                behavior: 'smooth' 
            });
        };
    <?php endif; ?>
    
    // Form validation
    document.querySelector('form').addEventListener('submit', function(e) {
        const price = this.querySelector('input[name="price_per_night"]').value;
        const rating = this.querySelector('input[name="rating"]').value;
        
        if (price <= 0) {
            e.preventDefault();
            alert('Price must be greater than 0');
            return;
        }
        
        if (rating < 0 || rating > 5) {
            e.preventDefault();
            alert('Rating must be between 0 and 5');
            return;
        }
    });
    </script>
</body>
</html>