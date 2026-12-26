<?php
require_once __DIR__ . '/../php/helpers.php';
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/admin_lib.php';
require_once __DIR__ . '/../php/upload.php';
require_admin();

/** Validate package form input. Returns [data, errorMessage]. */
function read_package_input(): array
{
    $d = [
        'title'           => trim($_POST['title'] ?? ''),
        'destination'     => trim($_POST['destination'] ?? ''),
        'duration'        => trim($_POST['duration'] ?? ''),
        'description'     => trim($_POST['description'] ?? ''),
        'highlights'      => trim($_POST['highlights'] ?? ''),
        'image'           => trim($_POST['image'] ?? ''),
        'price'           => $_POST['price'] ?? '',
        'original_price'  => $_POST['original_price'] ?? '',
        'available_slots' => $_POST['available_slots'] ?? '',
        'start_date'      => trim($_POST['start_date'] ?? ''),
        'end_date'        => trim($_POST['end_date'] ?? ''),
        'status'          => $_POST['status'] ?? 'active',
    ];
    if ($d['title'] === '' || $d['destination'] === '' || $d['duration'] === '') {
        return [$d, 'Title, destination and duration are required.'];
    }
    if (!preg_match('/^[0-9]{1,3}(\\s|$)/', $d['duration'])) {
        return [$d, 'Duration must start with the number of days, e.g. "3 Days 2 Nights".'];
    }
    if (mb_strlen($d['title']) > 150 || mb_strlen($d['destination']) > 150 || mb_strlen($d['duration']) > 50 || mb_strlen($d['highlights']) > 500) {
        return [$d, 'One of the text fields is too long.'];
    }
    if (!is_numeric($d['price']) || (float)$d['price'] <= 0 || (float)$d['price'] > 99999999) {
        return [$d, 'Please enter a valid price greater than 0.'];
    }
    $d['price'] = round((float)$d['price'], 2);
    if ($d['original_price'] === '' || $d['original_price'] === null) {
        $d['original_price'] = null;
    } elseif (!is_numeric($d['original_price']) || (float)$d['original_price'] < 0) {
        return [$d, 'Original price must be a positive number.'];
    } else {
        $d['original_price'] = round((float)$d['original_price'], 2);
    }
    if (!ctype_digit((string)$d['available_slots'])) {
        return [$d, 'Available slots must be a whole number (0 or more).'];
    }
    $d['available_slots'] = (int)$d['available_slots'];
    foreach (['start_date', 'end_date'] as $k) {
        if ($d[$k] === '') { $d[$k] = null; continue; }
        $dt = DateTime::createFromFormat('Y-m-d', $d[$k]);
        if (!$dt || $dt->format('Y-m-d') !== $d[$k]) {
            return [$d, 'Please enter valid dates.'];
        }
    }
    if ($d['start_date'] && $d['end_date'] && $d['end_date'] < $d['start_date']) {
        return [$d, 'The travel window end date must be on or after the start date.'];
    }
    if (!in_array($d['status'], ['active', 'inactive'], true)) {
        return [$d, 'Invalid status.'];
    }
    if ($d['image'] !== '' && (strpos($d['image'], '..') !== false || !preg_match('#^[A-Za-z0-9_\-./() ]+$#', $d['image']))) {
        return [$d, 'Image path contains invalid characters.'];
    }
    $d['image']       = $d['image'] !== '' ? $d['image'] : null;
    $d['description'] = $d['description'] !== '' ? $d['description'] : null;
    $d['highlights']  = $d['highlights'] !== '' ? $d['highlights'] : null;
    return [$d, ''];
}

if (post_too_large()) {
    flash('error', 'The upload is too large for the server. Please use a smaller image (max 2 MB).');
    redirect('packages.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('packages.php');

    try {
        if (isset($_POST['add_package']) || isset($_POST['update_package'])) {
            [$d, $err] = read_package_input();
            if ($err !== '') {
                flash('error', $err);
                redirect('packages.php');
            }
            $isUpdate = isset($_POST['update_package']);
            $id       = (int)($_POST['package_id'] ?? 0);
            $oldImage = $isUpdate ? db_value($conn, 'SELECT image FROM packages WHERE package_id = ?', 'i', [$id]) : null;

            // Optional image upload (wins over the typed path)
            [$uploaded, $upErr] = save_uploaded_image($_FILES['image_file'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'packages');
            if ($upErr !== '') {
                flash('error', $upErr);
                redirect('packages.php');
            }
            if ($uploaded !== null) {
                $d['image'] = $uploaded;
            }

            try {
                if (!$isUpdate) {
                    $stmt = $conn->prepare('INSERT INTO packages
                        (title, destination, description, highlights, image, duration, price, original_price, available_slots, start_date, end_date, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $stmt->bind_param('ssssssddisss', $d['title'], $d['destination'], $d['description'], $d['highlights'],
                        $d['image'], $d['duration'], $d['price'], $d['original_price'], $d['available_slots'],
                        $d['start_date'], $d['end_date'], $d['status']);
                } else {
                    // Lost-update guard: if the admin did not change the slots field (it still equals what the form
                    // showed when it was opened), keep the live value - customers may have booked in the meantime.
                    $keepSlots = (isset($_POST['slots_seen']) && ctype_digit((string)$_POST['slots_seen'])
                                  && (int)$_POST['slots_seen'] === $d['available_slots']) ? 1 : 0;
                    $stmt = $conn->prepare('UPDATE packages SET title=?, destination=?, description=?, highlights=?, image=?, duration=?,
                        price=?, original_price=?, available_slots=IF(? = 1, available_slots, ?), start_date=?, end_date=?, status=? WHERE package_id=?');
                    $stmt->bind_param('ssssssddiisssi', $d['title'], $d['destination'], $d['description'], $d['highlights'],
                        $d['image'], $d['duration'], $d['price'], $d['original_price'], $keepSlots, $d['available_slots'],
                        $d['start_date'], $d['end_date'], $d['status'], $id);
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
            flash('success', $isUpdate ? 'Package updated successfully!' : 'Package added successfully!');
        } elseif (isset($_POST['delete_package'])) {
            require_super_admin('packages.php');
            $id = (int)($_POST['package_id'] ?? 0);
            $n  = (int)db_value($conn, 'SELECT COUNT(*) FROM tour_bookings WHERE package_id = ?', 'i', [$id]);
            if ($n > 0) {
                flash('error', "This package has $n booking(s) and cannot be deleted. Set it to Inactive instead to hide it from the website.");
            } else {
                $oldImage = db_value($conn, 'SELECT image FROM packages WHERE package_id = ?', 'i', [$id]);
                $stmt = $conn->prepare('DELETE FROM packages WHERE package_id = ?');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
                release_uploaded_image($conn, $oldImage);
                flash('success', 'Package deleted successfully!');
            }
        }
    } catch (Throwable $ex) {
        error_log('[GREENWorld] packages admin: ' . $ex->getMessage());
        flash('error', 'Could not save the package. Please check the data and try again.');
    }
    redirect('packages.php');
}

// ---- Search + status filter + pagination (server side, prepared) ----
$q       = get_str('q');
$fStatus = in_array($_GET['status'] ?? '', ['active', 'inactive'], true) ? $_GET['status'] : '';
$where = ['1=1']; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . like_escape($q) . '%';
    $cond = '(p.title LIKE ? OR p.destination LIKE ? OR p.description LIKE ?';
    $types .= 'sss'; array_push($params, $like, $like, $like);
    if (ctype_digit($q)) { $cond .= ' OR p.package_id = ?'; $types .= 'i'; $params[] = (int)$q; }
    $where[] = $cond . ')';
}
if ($fStatus !== '') { $where[] = 'p.status = ?'; $types .= 's'; $params[] = $fStatus; }
$whereSql = implode(' AND ', $where);
$perPage  = 15;
$total    = (int)db_value($conn, "SELECT COUNT(*) FROM packages p WHERE $whereSql", $types, $params);
[$page, $pages, $offset] = paginate($total, $perPage);
$packages = db_all($conn, "SELECT p.* FROM packages p WHERE $whereSql ORDER BY p.created_at DESC, p.package_id DESC LIMIT $perPage OFFSET $offset", $types, $params);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Packages Management - GREENWorld Admin</title>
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
        
        /* Messages */
        .alert {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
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
        
        /* Tabs */
        .tabs {
            display: flex;
            background: white;
            border-radius: 10px;
            margin-bottom: 20px;
            overflow: hidden;
        }
        
        .tab-btn {
            flex: 1;
            padding: 15px;
            background: none;
            border: none;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .tab-btn.active {
            background: #2d6a4f;
            color: white;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Form Styles */
        .form-container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }
        
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-family: 'Poppins', sans-serif;
            font-size: 0.95rem;
        }
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }
        
        .btn-primary {
            background: #2d6a4f;
            color: white;
        }
        
        .btn-primary:hover {
            background: #40916c;
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        /* Table Styles */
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
        
        .package-image {
            width: 80px;
            height: 60px;
            object-fit: cover;
            border-radius: 5px;
        }
        
        .action-buttons {
            display: flex;
            gap: 5px;
        }
        
        .action-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-edit {
            background: #ffc107;
            color: #212529;
        }
        
        .btn-delete {
            background: #dc3545;
            color: white;
        }
        
        /* Price display */
        .current-price {
            font-weight: bold;
            color: #2d6a4f;
        }
        
        .original-price {
            text-decoration: line-through;
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Status badges */
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            max-width: 800px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .modal-header h3 {
            color: #2d6a4f;
        }
        
        .close-modal {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #666;
        }
        
        @media (max-width: 768px) {
            .admin-sidebar {
                width: 220px;
            }
            
            .admin-content {
                margin-left: 220px;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .admin-header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
        }
        
        @media (max-width: 576px) {
            .admin-sidebar {
                display: none;
            }
            
            .admin-content {
                margin-left: 0;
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
                
                <a href="packages.php" class="active">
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
            <!-- Header -->
            <div class="admin-header">
                <div>
                    <h1><i class="fas fa-box"></i> Tour Packages Management</h1>
                    <p>Add, edit and manage tour packages</p>
                </div>
                
                <div>
                    <a href="dashboard.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Dashboard
                    </a>
                </div>
            </div>

            <!-- Messages -->
            <?php echo flash_render(); ?>

            <!-- Tabs -->
            <div class="tabs">
                <button class="tab-btn active" onclick="showTab('packages-list')">
                    <i class="fas fa-list"></i> All Packages
                </button>
                <button class="tab-btn" onclick="showTab('add-package')">
                    <i class="fas fa-plus"></i> Add New Package
                </button>
            </div>

            <!-- Packages List Tab -->
            <div id="packages-list" class="tab-content active">
                <form method="GET" action="packages.php" class="search-bar">
                    <div class="sb-field sb-grow"><label>Search packages</label>
                        <input type="text" name="q" maxlength="100" placeholder="Title, destination, description or package ID" value="<?php echo e($q); ?>"></div>
                    <div class="sb-field"><label>Status</label>
                        <select name="status">
                            <option value="">All</option>
                            <option value="active" <?php echo $fStatus === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $fStatus === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select></div>
                    <button type="submit"><i class="fas fa-search"></i> Search</button>
                    <?php if ($q !== '' || $fStatus !== ''): ?><a class="sb-link secondary" href="packages.php"><i class="fas fa-times"></i> Clear</a><?php endif; ?>
                </form>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Image</th>
                                <th>Package</th>
                                <th>Destination</th>
                                <th>Duration</th>
                                <th>Price</th>
                                <th>Slots</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$packages): ?>
                            <tr><td colspan="9" style="text-align:center;padding:30px;color:#777;">No packages found. Change your search or use "Add New Package".</td></tr>
                            <?php endif; ?>
                            <?php foreach ($packages as $package): ?>
                            <tr>
                                <td>#<?php echo (int)$package['package_id']; ?></td>
                                <td>
                                    <img src="../<?php echo e(image_url($package['image'])); ?>"
                                         alt="<?php echo e($package['title']); ?>" class="package-image">
                                </td>
                                <td>
                                    <strong><?php echo e($package['title']); ?></strong>
                                </td>
                                <td><?php echo e($package['destination']); ?></td>
                                <td><?php echo e($package['duration']); ?></td>
                                <td>
                                    <span class="current-price"><?php echo money($package['price']); ?></span>
                                    <?php if ($package['original_price']): ?>
                                        <br><span class="original-price"><?php echo money($package['original_price']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo (int)$package['available_slots']; ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo e($package['status']); ?>">
                                        <?php echo e(ucfirst($package['status'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button type="button" class="action-btn btn-edit" onclick="editPackage(<?php echo (int)$package['package_id']; ?>)">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
<?php if (is_super_admin()): ?>
                                        <button type="button" class="action-btn btn-delete"
                                                onclick="deletePackage(<?php echo (int)$package['package_id']; ?>, <?php echo e(json_encode($package['title'])); ?>)">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php echo render_pager($page, $pages, $total, $perPage); ?>
                </div>
            </div>

            <!-- Add Package Tab -->
            <div id="add-package" class="tab-content">
                <div class="form-container">
                    <?php $pkg = null; include __DIR__ . '/partials/package_form.php'; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Package Modal -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Edit Package</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <div id="editFormContainer">
                <!-- Edit form will be loaded here via AJAX -->
            </div>
        </div>
    </div>

    <script>
    // Tab functionality
    function showTab(tabId) {
        // Hide all tabs
        document.querySelectorAll('.tab-content').forEach(tab => {
            tab.classList.remove('active');
        });
        
        // Remove active class from all buttons
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.classList.remove('active');
        });
        
        // Show selected tab
        document.getElementById(tabId).classList.add('active');
        
        // Activate clicked button
        event.target.classList.add('active');
    }
    
    // Modal functions
    function openModal() {
        document.getElementById('editModal').style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
    
    function closeModal() {
        document.getElementById('editModal').style.display = 'none';
        document.body.style.overflow = 'auto';
    }
    
    // Close modal when clicking outside
    document.getElementById('editModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeModal();
        }
    });
    
    // Edit package
    function editPackage(id) {
        // Load edit form via AJAX
        fetch('ajax/get_package.php?id=' + id)
            .then(response => response.text())
            .then(html => {
                document.getElementById('editFormContainer').innerHTML = html;
                openModal();
            })
            .catch(error => {
                alert('Error loading package details');
                console.error('Error:', error);
            });
    }
    
    // Delete package (POST + CSRF)
    function deletePackage(id, title) {
        if (!confirm('Delete "' + title + '"? This cannot be undone. (Packages with bookings cannot be deleted.)')) return;
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = 'packages.php';
        [['csrf_token', <?php echo json_encode(csrf_token()); ?>], ['delete_package', '1'], ['package_id', id]].forEach(function (p) {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = p[0]; i.value = p[1];
            f.appendChild(i);
        });
        document.body.appendChild(f);
        f.submit();
    }
    </script>
</body>
</html>
