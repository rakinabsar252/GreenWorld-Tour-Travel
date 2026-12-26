<?php
/**
 * Public site header + navbar (same markup as index.php, session-aware).
 * Set before including:  $pageTitle (string), $activeNav ('home'|'packages'|'hotels'|'guide'|'dashboard'),
 *                        $extraCss (array of extra stylesheet paths, optional)
 */
require_once __DIR__ . '/../php/helpers.php';
$pageTitle = $pageTitle ?? SITE_NAME;
$activeNav = $activeNav ?? '';
$extraCss  = $extraCss ?? [];
$navCls = fn(string $k) => $activeNav === $k ? ' class="active"' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?> - <?php echo e(SITE_NAME); ?></title>
    <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/responsive.css">
    <?php foreach ($extraCss as $css): ?>
    <link rel="stylesheet" href="<?php echo e($css); ?>">
    <?php endforeach; ?>
</head>
<body>
<nav class="navbar">
    <div class="container">
        <a href="index.php" class="logo">GREEN<span>World</span></a>
        <ul class="nav-menu">
            <li><a href="index.php"<?php echo $navCls('home'); ?>>Home</a></li>
            <li><a href="packages.php"<?php echo $navCls('packages'); ?>>Tour Packages</a></li>
            <li><a href="hotels.php"<?php echo $navCls('hotels'); ?>>Hotels</a></li>
            <li><a href="guidelines.php"<?php echo $navCls('guide'); ?>>Travel Guide</a></li>
            <?php if (is_user_logged_in()): ?>
            <li><a href="dashboard.php"<?php echo $navCls('dashboard'); ?>><i class="fas fa-user-circle"></i> My Dashboard</a></li>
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
