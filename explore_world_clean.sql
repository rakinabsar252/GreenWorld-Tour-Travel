-- =====================================================================
--  GREENWorld - Travel & Tourism Management System
--  Database schema, CLEAN (no demo data) - for going live
--  Engine: MySQL 5.7+/8.x or MariaDB 10.3+ (XAMPP compatible)
--
--  GOING LIVE (cPanel etc.):
--    1. Create an EMPTY database + user in your control panel.
--    2. phpMyAdmin > click YOUR database > Import > choose this file.
--    3. Open /admin/admin_login.php, log in as   admin / Admin@123   and CHANGE THE PASSWORD AT ONCE
--       (sidebar > Change password). Then add your own packages and hotels in the Admin Panel.
--  Contains: the tables and one administrator. No customers, packages, hotels or bookings.
-- ======================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- (No DROP TABLE statements on purpose: importing this file a second time fails instead of erasing real data.)

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- admins : separate login for the Admin Panel (never mixed with users)
-- ---------------------------------------------------------------------
CREATE TABLE `admins` (
  `admin_id`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`   VARCHAR(50)  NOT NULL,
  `password`   VARCHAR(255) NOT NULL COMMENT 'password_hash() output',
  `email`      VARCHAR(150) NOT NULL,
  `full_name`  VARCHAR(100) NOT NULL DEFAULT 'Administrator',
  `role`       ENUM('super_admin','manager') NOT NULL DEFAULT 'manager',
  `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `last_login` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`admin_id`),
  UNIQUE KEY `uq_admins_username` (`username`),
  UNIQUE KEY `uq_admins_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- users : website customers
-- ---------------------------------------------------------------------
CREATE TABLE `users` (
  `user_id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`              VARCHAR(100) NOT NULL,
  `email`             VARCHAR(150) NOT NULL,
  `password`          VARCHAR(255) NOT NULL COMMENT 'password_hash() output',
  `phone`             VARCHAR(20)  NOT NULL,
  `address`           VARCHAR(255) NULL DEFAULT NULL,
  `registration_date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status`            ENUM('active','inactive') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_status` (`status`),
  KEY `idx_users_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- packages : tour packages (managed by admin, shown on the user site)
--   available_slots  = seats still open (reduced when a booking is made,
--                      restored when a booking is cancelled)
--   start_date/end_date = window in which travel dates can be chosen
-- ---------------------------------------------------------------------
CREATE TABLE `packages` (
  `package_id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`           VARCHAR(150) NOT NULL,
  `destination`     VARCHAR(150) NOT NULL,
  `description`     TEXT NULL,
  `highlights`      VARCHAR(500) NULL DEFAULT NULL COMMENT 'comma separated list',
  `image`           VARCHAR(255) NULL DEFAULT NULL COMMENT 'relative path, e.g. uploads/packages/x.jpg',
  `duration`        VARCHAR(50)  NOT NULL COMMENT 'e.g. 3 Days 2 Nights',
  `price`           DECIMAL(10,2) NOT NULL COMMENT 'price per traveler',
  `original_price`  DECIMAL(10,2) NULL DEFAULT NULL COMMENT 'optional struck-through price',
  `available_slots` INT UNSIGNED NOT NULL DEFAULT 0,
  `start_date`      DATE NULL DEFAULT NULL,
  `end_date`        DATE NULL DEFAULT NULL,
  `status`          ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`package_id`),
  KEY `idx_packages_status` (`status`),
  KEY `idx_packages_destination` (`destination`),
  KEY `idx_packages_price` (`price`),
  CONSTRAINT `chk_packages_price` CHECK (`price` >= 0),
  CONSTRAINT `chk_packages_dates` CHECK (`end_date` IS NULL OR `start_date` IS NULL OR `end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- hotels
--   available_rooms = total rooms of this type the hotel can offer.
--   Date-based availability is computed from overlapping bookings.
-- ---------------------------------------------------------------------
CREATE TABLE `hotels` (
  `hotel_id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `hotel_name`      VARCHAR(150) NOT NULL,
  `location`        VARCHAR(150) NOT NULL,
  `description`     TEXT NULL,
  `image`           VARCHAR(255) NULL DEFAULT NULL COMMENT 'relative path, e.g. uploads/hotels/x.jpg',
  `room_type`       VARCHAR(50)  NOT NULL DEFAULT 'Standard',
  `price_per_night` DECIMAL(10,2) NOT NULL,
  `available_rooms` INT UNSIGNED NOT NULL DEFAULT 0,
  `facilities`      VARCHAR(500) NULL DEFAULT NULL COMMENT 'comma separated list',
  `rating`          DECIMAL(2,1) NOT NULL DEFAULT 0.0,
  `reviews_count`   INT UNSIGNED NOT NULL DEFAULT 0,
  `status`          ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`hotel_id`),
  KEY `idx_hotels_status` (`status`),
  KEY `idx_hotels_location` (`location`),
  KEY `idx_hotels_price` (`price_per_night`),
  KEY `idx_hotels_room_type` (`room_type`),
  CONSTRAINT `chk_hotels_price` CHECK (`price_per_night` >= 0),
  CONSTRAINT `chk_hotels_rating` CHECK (`rating` >= 0 AND `rating` <= 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- tour_bookings
--   ON DELETE RESTRICT on both keys: a user or package that has bookings
--   cannot be deleted by accident (deactivate it instead).
--   total_price is always calculated on the SERVER from the package price.
-- ---------------------------------------------------------------------
CREATE TABLE `tour_bookings` (
  `booking_id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`             INT UNSIGNED NOT NULL,
  `package_id`          INT UNSIGNED NOT NULL,
  `number_of_travelers` INT UNSIGNED NOT NULL,
  `travel_date`         DATE NOT NULL,
  `unit_price`          DECIMAL(10,2) NOT NULL COMMENT 'package price at the moment of booking',
  `total_price`         DECIMAL(12,2) NOT NULL,
  `requirements`        VARCHAR(500) NULL DEFAULT NULL,
  `booking_status`      ENUM('pending','confirmed','cancelled','completed') NOT NULL DEFAULT 'pending',
  `created_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`booking_id`),
  KEY `idx_tb_user` (`user_id`),
  KEY `idx_tb_package` (`package_id`),
  KEY `idx_tb_status` (`booking_status`),
  KEY `idx_tb_created` (`created_at`),
  CONSTRAINT `fk_tb_user`    FOREIGN KEY (`user_id`)    REFERENCES `users` (`user_id`)       ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_tb_package` FOREIGN KEY (`package_id`) REFERENCES `packages` (`package_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_tb_travelers` CHECK (`number_of_travelers` >= 1),
  CONSTRAINT `chk_tb_total` CHECK (`total_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- hotel_bookings
--   total_price = price_per_night x nights x number_of_rooms (server side)
-- ---------------------------------------------------------------------
CREATE TABLE `hotel_bookings` (
  `hotel_booking_id`  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`           INT UNSIGNED NOT NULL,
  `hotel_id`          INT UNSIGNED NOT NULL,
  `room_type`         VARCHAR(50)  NOT NULL,
  `number_of_rooms`   INT UNSIGNED NOT NULL,
  `check_in`          DATE NOT NULL,
  `check_out`         DATE NOT NULL,
  `nights`            INT UNSIGNED NOT NULL,
  `number_of_guests`  INT UNSIGNED NOT NULL,
  `price_per_night`   DECIMAL(10,2) NOT NULL COMMENT 'hotel price at the moment of booking',
  `total_price`       DECIMAL(12,2) NOT NULL,
  `special_request`   VARCHAR(500) NULL DEFAULT NULL,
  `booking_status`    ENUM('pending','confirmed','cancelled','completed') NOT NULL DEFAULT 'pending',
  `created_at`        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`hotel_booking_id`),
  KEY `idx_hb_user` (`user_id`),
  KEY `idx_hb_hotel_dates` (`hotel_id`, `check_in`, `check_out`),
  KEY `idx_hb_status` (`booking_status`),
  KEY `idx_hb_created` (`created_at`),
  CONSTRAINT `fk_hb_user`  FOREIGN KEY (`user_id`)  REFERENCES `users` (`user_id`)   ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_hb_hotel` FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`hotel_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_hb_dates`  CHECK (`check_out` > `check_in`),
  CONSTRAINT `chk_hb_rooms`  CHECK (`number_of_rooms` >= 1),
  CONSTRAINT `chk_hb_guests` CHECK (`number_of_guests` >= 1),
  CONSTRAINT `chk_hb_total`  CHECK (`total_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- rate_limits : failed logins / registrations / abuse protection
--   one row per attempt; old rows are purged automatically
-- ---------------------------------------------------------------------
CREATE TABLE `rate_limits` (
  `attempt_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `action`     VARCHAR(20)  NOT NULL COMMENT 'user_login, admin_login, register',
  `identifier` VARCHAR(190) NOT NULL COMMENT 'e-mail / username / IP the limit counts against',
  `ip`         VARCHAR(45)  NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`attempt_id`),
  KEY `idx_rl_identifier` (`action`, `identifier`, `created_at`),
  KEY `idx_rl_ip` (`action`, `ip`, `created_at`),
  KEY `idx_rl_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ======================================================================
--  FIRST ADMINISTRATOR  (username: admin, password: Admin@123  -> change it on first login!)
-- ======================================================================
INSERT INTO `admins` (`username`,`password`,`email`,`full_name`,`role`) VALUES
('admin', '$2y$10$ZfOS4K.ZXLgMvi1bMTTKz.WUY/CD9KxF3kmmd6q6KTb9SvXAeJI9i', 'admin@greenworld.com', 'System Administrator', 'super_admin');
