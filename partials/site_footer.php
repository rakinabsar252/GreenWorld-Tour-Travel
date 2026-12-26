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
            <p class="copyright">&copy; <?php echo date('Y'); ?> GREENWorld. All rights reserved.</p>
        </div>
    </footer>
    <script src="js/main.js"></script>
    <?php foreach (($extraJs ?? []) as $js): ?>
    <script src="<?php echo htmlspecialchars($js, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php endforeach; ?>
</body>
</html>
