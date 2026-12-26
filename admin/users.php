<?php
require_once __DIR__ . '/../php/helpers.php';
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/admin_lib.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('users.php');
    $id = (int)($_POST['user_id'] ?? 0);

    try {
        if (isset($_POST['update_user'])) {
            // ---- Edit user information (never the password) ----
            $name    = trim($_POST['name'] ?? '');
            $email   = strtolower(trim($_POST['email'] ?? ''));
            $phone   = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $status  = $_POST['status'] ?? '';
            if ($id < 1 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                flash('error', 'Please enter a valid email address.');
            } elseif (($err = profile_error($name, $phone, $address)) !== '') {
                flash('error', $err);
            } elseif (!in_array($status, ['active', 'inactive'], true)) {
                flash('error', 'Invalid status.');
            } else {
                $addr = $address !== '' ? $address : null;
                $stmt = $conn->prepare('UPDATE users SET name = ?, email = ?, phone = ?, address = ?, status = ? WHERE user_id = ?');
                $stmt->bind_param('sssssi', $name, $email, $phone, $addr, $status, $id);
                $stmt->execute();
                $stmt->close();
                flash('success', 'User updated successfully.');
            }
        } elseif (($action = $_POST['action'] ?? '') === 'activate' || $action === 'deactivate') {
            $new  = $action === 'activate' ? 'active' : 'inactive';
            $stmt = $conn->prepare('UPDATE users SET status = ? WHERE user_id = ?');
            $stmt->bind_param('si', $new, $id);
            $stmt->execute();
            $stmt->close();
            flash('success', 'User ' . ($new === 'active' ? 'activated' : 'deactivated') . ' successfully.');
        } elseif ($action === 'delete') {
            require_super_admin('users.php');
            $n = (int)db_value($conn, 'SELECT (SELECT COUNT(*) FROM tour_bookings WHERE user_id = ?)
                                             + (SELECT COUNT(*) FROM hotel_bookings WHERE user_id = ?)', 'ii', [$id, $id]);
            if ($n > 0) {
                flash('error', "This user has $n booking(s) and cannot be deleted. Deactivate the account instead.");
            } else {
                $stmt = $conn->prepare('DELETE FROM users WHERE user_id = ?');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
                flash('success', 'User deleted successfully.');
            }
        } else {
            flash('error', 'Invalid request.');
        }
    } catch (mysqli_sql_exception $ex) {
        if ($ex->getCode() === 1062) {
            flash('error', 'That email address is already used by another account.');
        } else {
            error_log('[GREENWorld] users admin: ' . $ex->getMessage());
            flash('error', 'Action failed. Please try again.');
        }
    }
    $back = 'users.php' . (!empty($_POST['return_qs']) && preg_match('/^[A-Za-z0-9_=&%.\-+]*$/', $_POST['return_qs']) ? '?' . $_POST['return_qs'] : '');
    redirect($back);
}

// ---- Search + status filter + pagination (server side, prepared) ----
$q       = get_str('q');
$fStatus = in_array($_GET['status'] ?? '', ['active', 'inactive'], true) ? $_GET['status'] : '';
$where = ['1=1']; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . like_escape($q) . '%';
    $cond = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.address LIKE ?';
    $types .= 'ssss'; array_push($params, $like, $like, $like, $like);
    if (ctype_digit($q)) { $cond .= ' OR u.user_id = ?'; $types .= 'i'; $params[] = (int)$q; }
    $where[] = $cond . ')';
}
if ($fStatus !== '') { $where[] = 'u.status = ?'; $types .= 's'; $params[] = $fStatus; }
$whereSql = implode(' AND ', $where);

$perPage = 20;
$total   = (int)db_value($conn, "SELECT COUNT(*) FROM users u WHERE $whereSql", $types, $params);
[$page, $pages, $offset] = paginate($total, $perPage);

// Passwords are never selected.
$users = db_all($conn, "SELECT u.user_id, u.name, u.email, u.phone, u.address, u.registration_date, u.status,
        (SELECT COUNT(*) FROM tour_bookings t WHERE t.user_id = u.user_id)  AS tour_count,
        (SELECT COUNT(*) FROM hotel_bookings h WHERE h.user_id = u.user_id) AS hotel_count
    FROM users u WHERE $whereSql ORDER BY u.registration_date DESC, u.user_id DESC LIMIT $perPage OFFSET $offset", $types, $params);
$returnQs = http_build_query(array_filter(['q' => $q, 'status' => $fStatus, 'page' => $page > 1 ? $page : null]));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users - GREENWorld Admin</title>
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
        
        /* Message */
        .message {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
        }
        
        /* Users Table */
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
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #2d6a4f;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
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
        
        /* No Users Message */
        .no-users {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        
        .no-users i {
            font-size: 3rem;
            margin-bottom: 20px;
            color: #dee2e6;
        }
        
        /* Modal for adding/editing users */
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
        }
        
        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
        }
        
        .form-group input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-family: 'Poppins', sans-serif;
        }
        
        @media (max-width: 768px) {
            .admin-sidebar {
                width: 220px;
            }
            
            .admin-content {
                margin-left: 220px;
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
                
                <a href="users.php" class="active">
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
            <!-- Header -->
            <div class="admin-header">
                <div>
                    <h1><i class="fas fa-users"></i> Users Management</h1>
                    <p>Manage all registered users</p>
                </div>
                
                <div class="header-actions">
                    <a href="dashboard.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Dashboard
                    </a>
                    
                </div>
            </div>

            <?php echo flash_render(); ?>

            <!-- Users Table -->
            <form method="GET" action="users.php" class="search-bar">
                <div class="sb-field sb-grow"><label>Search users</label>
                    <input type="text" name="q" maxlength="100" placeholder="Name, email, phone, address or user ID" value="<?php echo e($q); ?>"></div>
                <div class="sb-field"><label>Status</label>
                    <select name="status">
                        <option value="">All</option>
                        <option value="active" <?php echo $fStatus === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $fStatus === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select></div>
                <button type="submit"><i class="fas fa-search"></i> Search</button>
                <?php if ($q !== '' || $fStatus !== ''): ?><a class="sb-link secondary" href="users.php"><i class="fas fa-times"></i> Clear</a><?php endif; ?>
            </form>

            <div class="table-container">
                <?php if (empty($users)): ?>
                <div class="no-users">
                    <i class="fas fa-user-slash"></i>
                    <h3>No Users Found</h3>
                    <p><?php echo ($q !== '' || $fStatus !== '') ? 'No users match your search.' : 'No users have registered yet.'; ?></p>
        
                </div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>User</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Bookings</th>
                            <th>Registered</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td>#<?php echo (int)$user['user_id']; ?></td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div class="user-avatar"><?php echo e(strtoupper(mb_substr($user['name'], 0, 1))); ?></div>
                                    <div>
                                        <strong><?php echo e($user['name']); ?></strong>
                                        <?php if ($user['address']): ?><small class="cell-sub"><?php echo e($user['address']); ?></small><?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo e($user['email']); ?></td>
                            <td><?php echo e($user['phone']); ?></td>
                            <td><?php echo (int)$user['tour_count']; ?> tours<small class="cell-sub"><?php echo (int)$user['hotel_count']; ?> hotels</small></td>
                            <td><?php echo e(date('d M, Y', strtotime($user['registration_date']))); ?></td>
                            <td><span class="status-badge status-<?php echo e($user['status']); ?>"><?php echo e(ucfirst($user['status'])); ?></span></td>
                            <td>
                                <div class="action-buttons">
                                    <button type="button" class="action-btn btn-view" title="View details / edit"
                                            onclick="viewUser(<?php echo (int)$user['user_id']; ?>)"><i class="fas fa-eye"></i></button>
                                    <form method="POST" action="users.php" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="return_qs" value="<?php echo e($returnQs); ?>">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$user['user_id']; ?>">
                                        <input type="hidden" name="action" value="<?php echo $user['status'] === 'active' ? 'deactivate' : 'activate'; ?>">
                                        <button type="submit" class="action-btn <?php echo $user['status'] === 'active' ? 'btn-warning' : 'btn-success'; ?>"
                                                title="<?php echo $user['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>">
                                            <i class="fas fa-<?php echo $user['status'] === 'active' ? 'user-slash' : 'user-check'; ?>"></i>
                                        </button>
                                    </form>
<?php if (is_super_admin()): ?>
                                    <button type="button" class="action-btn btn-delete" title="Delete"
                                            onclick="deleteUser(<?php echo (int)$user['user_id']; ?>, <?php echo e(json_encode($user['name'])); ?>)">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php echo render_pager($page, $pages, $total, $perPage); ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

   

    <div class="adm-modal" id="userModal"><div class="adm-modal-box">
        <button class="adm-modal-close" onclick="closeUserModal()" aria-label="Close">&times;</button>
        <div id="userModalBody">Loading...</div>
    </div></div>

    <script>
    // Open the details / edit modal (HTML comes from ajax/get_user.php, already escaped by the server)
    function viewUser(id) {
        const m = document.getElementById('userModal'), body = document.getElementById('userModalBody');
        body.textContent = 'Loading...';
        m.classList.add('open');
        fetch('ajax/get_user.php?id=' + encodeURIComponent(id), { credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) { throw new Error('x'); } return r.text(); })
            .then(function (html) { body.innerHTML = html; })
            .catch(function () { body.textContent = 'Could not load this user.'; });
    }
    function closeUserModal() { document.getElementById('userModal').classList.remove('open'); }
    document.getElementById('userModal').addEventListener('click', function (e) { if (e.target === this) { closeUserModal(); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeUserModal(); } });

    // Delete user (POST + CSRF). Super admins only; users with bookings are refused by the server.
    function deleteUser(id, name) {
        if (!confirm('Delete user "' + name + '"? This cannot be undone. (Users with bookings cannot be deleted - deactivate them instead.)')) return;
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = 'users.php';
        [['csrf_token', <?php echo json_encode(csrf_token()); ?>], ['action', 'delete'], ['user_id', id]].forEach(function (p) {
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
