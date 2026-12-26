<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GREENWorld - Your Travel Companion</title>
    <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/responsive.css">
</head>
<body>
    <!-- Navigation -->
 <!-- index.html -->

<?php
require_once __DIR__ . '/php/helpers.php';
require_once __DIR__ . '/php/db.php';

// Featured = the first three active packages that still have free slots
$featured = $conn->query("SELECT package_id, title, destination, duration, price, original_price, image
    FROM packages WHERE status = 'active' AND available_slots > 0
    AND (end_date IS NULL OR end_date >= CURDATE())
    ORDER BY package_id ASC LIMIT 3")->fetch_all(MYSQLI_ASSOC);
?>
<nav class="navbar">
    <div class="container">
        <a href="index.php" class="logo">GREEN<span>World</span></a>
        <ul class="nav-menu">
            <li><a href="index.php" class="active">Home</a></li>
            <li><a href="packages.php">Tour Packages</a></li>
            <li><a href="hotels.php">Hotels</a></li>
            <li><a href="guidelines.php">Travel Guide</a></li>
        
                         
            <?php if (is_user_logged_in()): ?>
            <li><a href="dashboard.php"><i class="fas fa-user-circle"></i> My Dashboard</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            <?php else: ?>
            <li><a href="login.php"><i class="fas fa-sign-in-alt"></i> Login</a></li>
            <li><a href="register.php"><i class="fas fa-user-plus"></i> Register</a></li>
            <?php endif; ?>
</ul>
        <div class="menu-toggle">
            <i class="fas fa-bars"></i>
        </div>
    </div>
</nav>

    <!-- Hero Section -->
    <section class="hero">
        <div class="hero-content">
            <h1>Discover Amazing Places</h1>
            <p>Book unforgettable tours and hotels with best prices</p>
            <a href="packages.php" class="btn-primary">Explore Tours</a>
        </div>
    </section>

    <!-- Featured Packages -->
    <section class="featured-packages">
        <div class="container">
            <h2 class="section-title">Featured Tour Packages</h2>
            <div class="packages-grid">
                <?php foreach ($featured as $p): ?>
                <div class="package-card-index">
                    <img src="<?php echo e(image_url($p['image'], 'images/i1.jpg')); ?>" alt="<?php echo e($p['title']); ?>">
                    <div class="package-info">
                        <h3><?php echo e($p['title']); ?></h3>
                        <p><i class="fas fa-clock"></i> <?php echo e($p['duration']); ?></p>
                        <p><i class="fas fa-map-marker-alt"></i> <?php echo e($p['destination']); ?></p>
                        <div class="price"><?php echo e(money_compact($p['price'])); ?>
                            <?php if ($p['original_price'] && (float)$p['original_price'] > (float)$p['price']): ?>
                                <span><?php echo e(money_compact($p['original_price'])); ?></span>
                            <?php endif; ?>
                        </div>
                        <a href="packages.php#package-<?php echo (int)$p['package_id']; ?>" class="btn-secondary">View Details</a>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (!$featured): ?>
                <p class="text-center" style="grid-column:1/-1;color:#666;">New packages are coming soon.</p>
                <?php endif; ?>
            </div>
            <div class="text-center" style="margin-top: 2rem;">
                <a href="packages.php" class="btn-primary">View All Packages</a>
            </div>
        </div>
    </section>

    <!-- Features -->
    <section class="features">
        <div class="container">
            <div class="feature-box">
                <i class="fas fa-shield-alt"></i>
                <h3>Safe & Secure</h3>
                <p>Your security is our priority</p>
            </div>
            <div class="feature-box">
                <i class="fas fa-headset"></i>
                <h3>24/7 Support</h3>
                <p>We're always here to help</p>
            </div>
            <div class="feature-box">
                <i class="fas fa-tags"></i>
                <h3>Best Price</h3>
                <p>Guaranteed best prices</p>
            </div>
            <div class="feature-box">
                <i class="fas fa-user-check"></i>
                <h3>Easy Booking</h3>
                <p>Simple and fast booking</p>
            </div>
        </div>
    </section>

    <!-- Testimonials -->
    <section class="testimonials">
        <div class="container">
            <h2 class="section-title">What Travelers Say</h2>
            <div class="testimonial-grid">
                <div class="testimonial-card">
                    <p>"Amazing experience! The tour was well organized and the guides were very knowledgeable."</p>
                    <div class="testimonial-author">
                        <h4>Tanpia Tasnim</h4>
                        <p>Cox's Bazar Tour</p>
                    </div>
                </div>
                <div class="testimonial-card">
                    <p>"The Sundarbans tour was unforgettable. Great guides and wonderful wildlife experience!"</p>
                    <div class="testimonial-author">
                        <h4>Rahim Ahmed</h4>
                        <p>Sundarbans Adventure</p>
                    </div>
                </div>
                <div class="testimonial-card">
                    <p>"Hotel booking was seamless and the accommodation was very comfortable."</p>
                    <div class="testimonial-author">
                        <h4>Fatima Begum</h4>
                        <p>Sylhet Trip</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3>GREENWorld</h3>
                    <p>Your trusted travel partner</p>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-facebook"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
                <div class="footer-section">
                    <h4>Quick Links</h4>
                    <a href="index.php">Home</a>
                    <a href="packages.php">Packages</a>
                    <a href="hotels.php">Hotels</a>
                    <a href="guidelines.php">Travel Guide</a>
                </div>
                <div class="footer-section">
                    <h4>Contact Info</h4>
                    <p><i class="fas fa-phone"></i> +880 1860-298107</p>
                    <p><i class="fas fa-envelope"></i> info@greenworld.com</p>
                    <p><i class="fas fa-map-marker-alt"></i> Dhaka, Bangladesh</p>
                </div>
            </div>
            <p class="copyright">© <?php echo date('Y'); ?> GREENWorld. All rights reserved.</p>
        </div>
    </footer>

  

    <script src="js/main.js"></script>


     

</body>
</html>