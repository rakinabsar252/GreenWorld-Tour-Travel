-- =====================================================================
--  GREENWorld - Travel & Tourism Management System
--  Database schema + demo data   (hosting version: generated from explore_world.sql)
--  Engine: MySQL 5.7+/8.x or MariaDB 10.3+ (XAMPP compatible)
--
--  SHARED HOSTING (cPanel etc.):
--    1. Create the database + user in your control panel.
--    2. phpMyAdmin > click YOUR database in the left list > Import > choose this file.
--  (This file has no CREATE DATABASE / USE lines, so it works inside the database you selected.)
--  It contains DEMO data and it DROPs the tables first, so only import it into an EMPTY database.
--  For a real launch use explore_world_clean.sql instead.
--
--  Demo logins (CHANGE THESE after deploying):
--    Admin : admin   / Admin@123      (super_admin)
--    Admin : manager / Manager@123    (manager)
--    User  : demo@greenworld.com / User@123
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Drop in dependency order so the file can be re-imported safely
DROP TABLE IF EXISTS `rate_limits`;
DROP TABLE IF EXISTS `hotel_bookings`;
DROP TABLE IF EXISTS `tour_bookings`;
DROP TABLE IF EXISTS `hotels`;
DROP TABLE IF EXISTS `packages`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `admins`;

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

-- =====================================================================
--  DEMO DATA
-- =====================================================================

-- Admins (passwords are bcrypt hashes of the demo passwords above)
INSERT INTO `admins` (`username`,`password`,`email`,`full_name`,`role`) VALUES
('admin',   '$2y$10$ZfOS4K.ZXLgMvi1bMTTKz.WUY/CD9KxF3kmmd6q6KTb9SvXAeJI9i', 'admin@greenworld.com',   'System Administrator', 'super_admin'),
('manager', '$2y$10$LYlzn6T.rJPjHlNtrniWIuj3adzeH9yAK6XLDzFMyg4yLmeWhmMFu', 'manager@greenworld.com', 'Operations Manager',   'manager');

-- Demo customer
INSERT INTO `users` (`name`,`email`,`password`,`phone`,`address`) VALUES
('Demo Traveler', 'demo@greenworld.com', '$2y$10$IMxgo/b5emVzs3KXijGFe.4IDSml1mmi60Hy09fbTWLJ8sshpCV8W', '01700000000', 'Dhaka, Bangladesh');

-- Tour packages (travel window starts next week and runs for a year,
-- so the demo data never expires)
INSERT INTO `packages`
(`title`,`destination`,`description`,`highlights`,`image`,`duration`,`price`,`original_price`,`available_slots`,`start_date`,`end_date`,`status`) VALUES
("Cox's Bazar Beach Tour", "Cox's Bazar, Bangladesh",
 "Relax on the longest natural sea beach in the world with sunset walks, seafood and sea-view stays.",
 "Longest sea beach,Himchari & Inani,Sunset walk,Fresh seafood",
 "images/i(2.2).jpg", "3 Days 2 Nights", 30000.00, 40000.00, 18,
 DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'active'),
("Sundarbans Adventure", "Khulna, Bangladesh",
 "Explore the largest mangrove forest in the world by boat and look for the Royal Bengal Tiger.",
 "Boat safari,Wildlife spotting,Traditional fishing,Mangrove exploration",
 "images/i3.png", "4 Days 3 Nights", 35000.00, 45000.00, 20,
 DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'active'),
("Sylhet Hill Station", "Sylhet, Bangladesh",
 "Discover endless tea gardens, misty hills and spectacular waterfalls in the north-east.",
 "Tea garden tour,Waterfall visit,Hill trekking,Local market",
 "images/i4.jpg", "3 Days 2 Nights", 29500.00, 30000.00, 24,
 DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'active'),
("Saint Martin Island", "Saint Martin, Bangladesh",
 "Bangladesh's only coral island: crystal water, snorkeling and beach camping under the stars.",
 "Coral reef viewing,Snorkeling,Beach camping,Fresh seafood",
 "images/i5.jpg", "2 Days 2 Nights", 25000.00, NULL, 16,
 DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'active');

-- Hotels
INSERT INTO `hotels`
(`hotel_name`,`location`,`description`,`image`,`room_type`,`price_per_night`,`available_rooms`,`facilities`,`rating`,`reviews_count`,`status`) VALUES
("Hotel Seagull", "Cox's Bazar Beach Road",
 "Beachfront hotel with sea-view rooms, a pool and an in-house restaurant.",
 "images/h1.jpg", "Deluxe", 4500.00, 12, "WiFi,Pool,Restaurant,Parking", 4.5, 128, 'active'),
("Sundarban Resort", "Khulna, near Sundarbans",
 "Peaceful garden resort at the edge of the mangrove forest, ideal for safari trips.",
 "images/h2.jpg", "Standard", 6500.00, 10, "WiFi,Parking,Garden,Restaurant", 5.0, 96, 'active'),
("Sylhet Grand Hotel", "Sylhet City Center",
 "Modern city hotel with a gym and spa, close to tea gardens and waterfalls.",
 "images/h3.jpg", "Standard", 5500.00, 15, "WiFi,Gym,Parking,Spa", 4.2, 85, 'active'),
("Dwipantor Beach Resort", "Saint Martin Island",
 "Island resort steps from the sea, with beach access, pool and spa.",
 "images/h4.png", "Suite", 15000.00, 8, "WiFi,Pool,Spa,Beach Access", 4.7, 215, 'active');

-- Demo bookings for the demo user (prices follow the formulas exactly)
-- Tour: Cox's Bazar 30,000 x 2 travelers = 60,000
INSERT INTO `tour_bookings`
(`user_id`,`package_id`,`number_of_travelers`,`travel_date`,`unit_price`,`total_price`,`requirements`,`booking_status`) VALUES
(1, 1, 2, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 30000.00, 60000.00, 'Vegetarian meals please', 'confirmed');

-- Hotel: Hotel Seagull 4,500 x 2 nights x 1 room = 9,000
INSERT INTO `hotel_bookings`
(`user_id`,`hotel_id`,`room_type`,`number_of_rooms`,`check_in`,`check_out`,`nights`,`number_of_guests`,`price_per_night`,`total_price`,`special_request`,`booking_status`) VALUES
(1, 1, 'Deluxe', 1, DATE_ADD(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 32 DAY), 2, 2, 4500.00, 9000.00, NULL, 'pending');
