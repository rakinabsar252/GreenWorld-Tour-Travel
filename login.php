<?php
require_once __DIR__ . '/php/helpers.php';
if (is_user_logged_in()) {
    redirect('dashboard.php');   // already logged in
}
if (isset($_GET['next']) && ($nextPath = safe_next_path((string)$_GET['next'])) !== '') {
    $_SESSION['redirect_after_login'] = $nextPath;   // come back here after login
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - GREENWorld</title>
    <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <nav class="navbar">
        <div class="container">
            <a href="index.php" class="logo">GREEN<span>World</span></a>
            <ul class="nav-menu">
                <li><a href="register.php" class="btn-login">Register</a></li>
            </ul>
            <div class="menu-toggle">
                <i class="fas fa-bars"></i>
            </div>
        </div>
    </nav>

    <div class="login-container" style="min-height: 80vh; display: flex; align-items: center; justify-content: center; padding: 100px 20px;">
        <div class="login-box" style="background: white; padding: 2rem; border-radius: 10px; box-shadow: var(--shadow); width: 100%; max-width: 400px;">
            <h2 style="text-align: center; margin-bottom: 2rem; color: var(--primary-color);">Login</h2>
            
            <?php echo flash_render(); ?>
            <div id="message" style="display: none; padding: 1rem; border-radius: 5px; margin-bottom: 1rem; text-align: center;"></div>
            
            <form id="loginForm" method="POST">
                <?php echo csrf_field(); ?>
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" required maxlength="150" autocomplete="username">
                </div>
                
                <div class="form-group">
                    <label>Password *</label>
                    <input type="password" name="password" required maxlength="72" autocomplete="current-password">
                </div>
                
                <button type="submit" class="btn-primary" style="width: 100%;">Login</button>
            </form>
            
            <div style="text-align: center; margin-top: 1.5rem;">
                <p>Don't have account? <a href="register.php">Register here</a></p>
              
            </div>
        </div>
    </div>

    <script>
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            // ফর্ম ডাটা
            const formData = new FormData(this);
            
            // লোডিং
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Logging in...';
            submitBtn.disabled = true;
            
            // AJAX রিকোয়েস্ট
            fetch('php/user_login.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    setTimeout(() => {
                        window.location.href = data.redirect || 'dashboard.php';
                    }, 1000);
                } else {
                    showMessage(data.message, 'error');
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                }
            })
            .catch(error => {
                showMessage('Login failed!', 'error');
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
                console.error('Error:', error);
            });
        });
        
        function showMessage(text, type) {
            const messageDiv = document.getElementById('message');
            messageDiv.textContent = text;
            messageDiv.style.display = 'block';
            
            if (type === 'success') {
                messageDiv.style.backgroundColor = '#d4edda';
                messageDiv.style.color = '#155724';
                messageDiv.style.border = '1px solid #c3e6cb';
            } else {
                messageDiv.style.backgroundColor = '#f8d7da';
                messageDiv.style.color = '#721c24';
                messageDiv.style.border = '1px solid #f5c6cb';
            }
        }
    </script>
</body>
</html>