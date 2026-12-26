<?php
// Admin login - credentials are stored (hashed) in the `admins` table.
require_once __DIR__ . '/../php/helpers.php';
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/security.php';

if (is_admin_logged_in()) {
    redirect('dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($username === '' || $password === '') {
        $error = 'Please enter username and password.';
    } elseif (($wait = rate_limit_wait($conn, 'admin_login', $username, LOGIN_MAX_PER_ACCOUNT, intdiv(LOGIN_MAX_PER_IP, 2), LOGIN_WINDOW_SECONDS)) > 0) {
        http_response_code(429);
        $error = 'Too many failed attempts. Please try again in ' . wait_text($wait) . '.';
    } else {
        $stmt = $conn->prepare('SELECT admin_id, username, password, email, full_name, role, status FROM admins WHERE username = ?');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $admin = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $hash = $admin['password'] ?? password_hash('dummy-password', PASSWORD_DEFAULT);
        if ($admin && password_verify($password, $hash) && $admin['status'] === 'active') {
            rate_limit_clear($conn, 'admin_login', $username);
            login_session_start();
            $_SESSION['admin_last'] = $_SESSION['admin_since'] = time();
            // true while the well-known demo password is still in use: the dashboard then shows a warning
            $_SESSION['admin_default_pw'] = in_array($password, ['Admin@123', 'Manager@123'], true);
            $_SESSION['admin_id']       = (int)$admin['admin_id'];
            $_SESSION['admin_username'] = $admin['username'];
            $_SESSION['admin_name']     = $admin['full_name'];
            $_SESSION['admin_email']    = $admin['email'];
            $_SESSION['admin_role']     = $admin['role'];

            $up = $conn->prepare('UPDATE admins SET last_login = NOW() WHERE admin_id = ?');
            $up->bind_param('i', $admin['admin_id']);
            $up->execute();
            $up->close();

            redirect('dashboard.php');
        }
        rate_limit_hit($conn, 'admin_login', $username);
        $error = 'Invalid username or password';   // same message for every failure
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - GREENWorld</title>
    <link rel="stylesheet" href="../assets/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #2d6a4f 0%, #40916c 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .admin-login-container {
            width: 100%;
            max-width: 450px;
        }
        
        .admin-login-box {
            background: white;
            padding: 2.5rem;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            text-align: center;
        }
        
        .admin-logo {
            margin-bottom: 2rem;
        }
        
        .admin-logo i {
            font-size: 3.5rem;
            color: #2d6a4f;
            margin-bottom: 1rem;
            background: #e9f5ef;
            width: 80px;
            height: 80px;
            line-height: 80px;
            border-radius: 50%;
            display: inline-block;
        }
        
        .admin-logo h2 {
            color: #2d6a4f;
            margin-bottom: 0.5rem;
        }
        
        .admin-logo p {
            color: #666;
            font-size: 0.9rem;
        }
        
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 1.5rem;
            text-align: center;
            font-size: 0.9rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
            text-align: left;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #333;
            font-size: 0.9rem;
        }
        
        .form-group input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s ease;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #2d6a4f;
            box-shadow: 0 0 0 3px rgba(45, 106, 79, 0.1);
        }
        
        .login-btn {
            width: 100%;
            padding: 14px;
            background: #2d6a4f;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-family: 'Poppins', sans-serif;
        }
        
        .login-btn:hover {
            background: #40916c;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .login-btn i {
            margin-right: 8px;
        }
        
        .back-link {
            display: block;
            text-align: center;
            margin-top: 1.5rem;
            color: #666;
            text-decoration: none;
            font-size: 0.9rem;
            transition: color 0.3s ease;
        }
        
        .back-link:hover {
            color: #2d6a4f;
        }
        
        .back-link i {
            margin-right: 5px;
        }
        
        .demo-credentials {
            margin-top: 1.5rem;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 5px;
            border-left: 4px solid #2d6a4f;
            text-align: left;
        }
        
        .demo-credentials h4 {
            color: #2d6a4f;
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
        }
        
        .demo-credentials p {
            color: #666;
            font-size: 0.85rem;
            margin-bottom: 0.3rem;
        }
        
        @media (max-width: 480px) {
            .admin-login-box {
                padding: 2rem 1.5rem;
            }
            
            .admin-logo i {
                width: 70px;
                height: 70px;
                line-height: 70px;
                font-size: 2.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="admin-login-container">
        <div class="admin-login-box">
            <div class="admin-logo">
                <i class="fas fa-user-shield"></i>
                <h2>GREENWorld Admin</h2>
                <p>Access the administration panel</p>
            </div>
            
            <?php echo flash_render(); ?>
            <?php if ($error): ?>
                <div class="alert-error">
                    <?php echo e($error); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <?php echo csrf_field(); ?>
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Username</label>
                    <input type="text" name="username" required autofocus>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Password</label>
                    <input type="password" name="password" required>
                </div>
                
                <button type="submit" class="login-btn">
                    <i class="fas fa-sign-in-alt"></i> Login to Dashboard
                </button>
            </form>
            
          
            
            <a href="../index.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Back to Main Site
            </a>
        </div>
    </div>
</body>
</html>