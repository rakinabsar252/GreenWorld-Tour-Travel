<?php
require_once __DIR__ . '/php/helpers.php';
if (is_user_logged_in()) {
    redirect('dashboard.php');   // already logged in
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - GREENWorld</title>
    <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <nav class="navbar">
        <div class="container">
            <a href="index.php" class="logo">GREEN<span>World</span></a>
            <ul class="nav-menu">
                <li><a href="login.php" class="btn-login">Login</a></li>
            </ul>
            <div class="menu-toggle">
                <i class="fas fa-bars"></i>
            </div>
        </div>
    </nav>

    <div class="register-container" style="min-height: 80vh; display: flex; align-items: center; justify-content: center; padding: 100px 20px;">
        <div class="register-box" style="background: white; padding: 2rem; border-radius: 10px; box-shadow: var(--shadow); width: 100%; max-width: 400px;">
            <h2 style="text-align: center; margin-bottom: 2rem; color: var(--primary-color);">Register</h2>
            
            <div id="message" style="display: none; padding: 1rem; border-radius: 5px; margin-bottom: 1rem; text-align: center;"></div>
            
            <form id="registerForm" method="POST">
                <?php echo csrf_field(); ?>
                <div class="form-group">
                    <label>Full Name *</label>
                    <input type="text" name="full_name" id="full_name" required minlength="2" maxlength="100" autocomplete="name">
                </div>
                
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" id="email" required maxlength="150" autocomplete="email">
                </div>
                
                <div class="form-group">
                    <label>Phone *</label>
                    <input type="tel" name="phone" id="phone" required inputmode="tel" autocomplete="tel" pattern="\+?[0-9][0-9\s\-]{6,18}" title="Digits only, e.g. 01712345678 or +8801712345678" maxlength="20">
                </div>
                
                <div class="form-group">
                    <label>Address</label>
                    <input type="text" name="address" id="address" maxlength="255" autocomplete="street-address">
                </div>
                
                <div class="form-group">
                    <label>Password * <small>(min 8 characters, letters and numbers)</small></label>
                    <input type="password" name="password" id="password" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
                
                <div class="form-group">
                    <label>Confirm Password *</label>
                    <input type="password" name="confirm_password" id="confirm_password" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
                
                <button type="submit" class="btn-primary" style="width: 100%;">Register</button>
            </form>
            
            <div style="text-align: center; margin-top: 1.5rem;">
                <p>Already have account? <a href="login.php">Login here</a></p>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            // Validation
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (password !== confirmPassword) {
                showMessage('Passwords do not match!', 'error');
                return;
            }
            
            // Form data
            const formData = new FormData(this);
            
            // Loading
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Registering...';
            submitBtn.disabled = true;
            
            // AJAX request
            fetch('php/user_register.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    setTimeout(() => {
                        window.location.href = 'dashboard.php';
                    }, 2000);
                } else {
                    showMessage(data.message, 'error');
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                }
            })
            .catch(error => {
                showMessage('Registration failed!', 'error');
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