# GREENWorld: Travel & Tourism Management System

A complete, database-driven travel website: customers browse tour packages and hotels, register, book and follow their bookings; administrators manage everything from an Admin Panel. Built with PHP, MySQL, HTML, CSS and JavaScript.

> **The one-minute version.** Install XAMPP, copy this folder to `C:\xampp\htdocs\explore_world`, start Apache and MySQL, import `explore_world.sql` in phpMyAdmin, then open `http://localhost/explore_world/`. Admin Panel: `http://localhost/explore_world/admin/admin_login.php` (user `admin`, password `Admin@123`).

## Quick start in Bengali (বাংলায় দ্রুত শুরু)

1. XAMPP ইনস্টল করুন এবং XAMPP Control Panel থেকে **Apache** ও **MySQL** চালু করুন।
2. এই প্রজেক্ট ফোল্ডারটি `C:\xampp\htdocs\explore_world` নামে কপি করুন।
3. ব্রাউজারে `http://localhost/phpmyadmin` খুলুন, **Import** ট্যাবে গিয়ে `explore_world.sql` ফাইলটি দিন এবং **Go** চাপুন (এটি নিজেই ডাটাবেস তৈরি করে)।
4. `http://localhost/explore_world/` খুললেই ওয়েবসাইট চলবে। কোনো কনফিগ বদলানোর দরকার নেই।
5. অ্যাডমিন প্যানেল: `http://localhost/explore_world/admin/admin_login.php` — ইউজারনেম `admin`, পাসওয়ার্ড `Admin@123`।
6. ডেমো গ্রাহক: `demo@greenworld.com` / `User@123`।
7. কিছু ঠিকমতো না চললে `http://localhost/explore_world/install_check.php` খুলুন: এটি কোথায় সমস্যা তা লাল রঙে দেখায় এবং কী করতে হবে তা বলে দেয়।
8. ইন্টারনেটে (লাইভ হোস্টিংয়ে) দেওয়ার ধাপ নিচে ইংরেজিতে ধাপে ধাপে লেখা আছে (অংশ ১৫ ও ১৬)।

## Contents

1. [Project name](#1-project-name)
2. [Project description](#2-project-description)
3. [Features](#3-features)
4. [Technology stack and requirements](#4-technology-stack-and-requirements)
5. [Folder structure](#5-folder-structure)
6. [Database](#6-database)
7. [How to import the SQL file](#7-how-to-import-the-sql-file)
8. [How to configure the database connection](#8-how-to-configure-the-database-connection)
9. [How to run it with XAMPP (localhost)](#9-how-to-run-it-with-xampp-localhost)
10. [Admin login setup](#10-admin-login-setup)
11. [Customer registration and login](#11-customer-registration-and-login)
12. [How to add tour packages](#12-how-to-add-tour-packages)
13. [How to add hotels](#13-how-to-add-hotels)
14. [How bookings work](#14-how-bookings-work)
15. [How to deploy to hosting](#15-how-to-deploy-to-hosting)
16. [How to connect a domain](#16-how-to-connect-a-domain)
17. [Common errors and solutions](#17-common-errors-and-solutions)
18. [Appendix A: security features](#appendix-a-security-features)
19. [Appendix B: tests](#appendix-b-tests)
20. [Appendix C: backup and restore](#appendix-c-backup-and-restore)
21. [Appendix D: going-live checklist](#appendix-d-going-live-checklist)
22. [Appendix E: what is not included](#appendix-e-what-is-not-included)

## 1. Project name

**GREENWorld** is the name shown on the website and in the Admin Panel. The database and the SQL file are called `explore_world` (an earlier working title); that name is only technical and is never shown to visitors. The folder can be named anything: the web address simply follows the folder name.

## 2. Project description

GREENWorld lets a travel business run its tours and hotel bookings online.

- **Visitors** browse tour packages and hotels, search and filter them, and read the travel guide.
- **Customers** register, log in, book a tour or a hotel room, and follow all their bookings and totals on a personal dashboard.
- **Administrators** manage packages, hotels, customers and bookings in the Admin Panel. Whatever the administrator changes appears on the website immediately: there is no HTML to edit, because the website and the Admin Panel use the **same MySQL database**.

## 3. Features

### Customer website

| Area | What it does |
|---|---|
| Tour packages | Loaded from the database: title, destination, duration, description, price (with optional old price struck through), open slots ("Only 3 slots left!" / "Sold out"), travel window and image. Search by destination, filter by price and duration, sort. |
| Hotels | Loaded from the database: location, room type, facilities, rating, price per night and rooms free. Search by location, filter by price, room type, rating and facilities, and search by dates to see only hotels with enough free rooms. |
| Booking | A pop-up booking form with a live price calculation. **Tour total = price per person x travelers. Hotel total = price per night x nights x rooms.** The server recalculates every total itself; nothing the browser sends about money is trusted. |
| Accounts | Registration with validation and duplicate-e-mail protection, login, logout, profile editing and password change. |
| Dashboard | The customer sees only their own tour and hotel bookings, each booking status, and the total booking amount (cancelled bookings are not counted). |
| Design | Responsive: tested on phone, tablet and desktop screen sizes in a real browser. Works without any internet connection (icons and charts are included in the project). |

### Admin Panel

| Area | What it does |
|---|---|
| Dashboard | Real statistics from the database: users, packages, hotels, tour and hotel bookings, pending / confirmed / cancelled bookings, total revenue, recent bookings and a revenue chart. |
| Packages and hotels | Add, edit, delete (refused when bookings exist; deactivate instead), activate / deactivate, upload images, search and filter, pagination. |
| Users | Search, view details and booking history, edit information, activate / deactivate, delete (only when the user has no bookings). Passwords are never shown. |
| Bookings | Search, filter by status, package or hotel and dates; change a booking's status; export every filtered booking to a CSV (Excel) file. |
| Accounts | Change your own password. Two roles: **super_admin** (can delete records) and **manager** (cannot delete). |

### Security (details in Appendix A)

Passwords stored as bcrypt hashes, SQL injection and XSS protection, CSRF tokens on every form, brute-force lockout, rate limits, safe image uploads, session timeouts, security headers, friendly error pages (no technical details for visitors) and `.htaccess` protection for private files.

## 4. Technology stack and requirements

| Layer | Used |
|---|---|
| Frontend | HTML5, CSS3, JavaScript (no framework), Font Awesome icons and Chart.js (both included, no CDN needed) |
| Backend | PHP |
| Database | MySQL / MariaDB (InnoDB, utf8mb4) |
| Local development | XAMPP (Apache + MySQL + phpMyAdmin) |

**Server requirements**

- PHP **7.4 or newer** (tested on 8.3). Extensions: `mysqli`, `mbstring`, `fileinfo`, `json`, `session`; `gd` is recommended.
- MySQL 5.7+ or MariaDB 10.3+ (tested on MariaDB 10.11, the database that comes with XAMPP).
- Apache with `mod_rewrite` and `mod_headers` (both are standard). The `.htaccess` file needs `AllowOverride All`, which XAMPP and cPanel hosts provide.
- For live use: an SSL certificate (HTTPS).

## 5. Folder structure

```

explore_world/
|-- index.php                                 Home page (featured packages)
|-- packages.php                              Tour packages: search, booking pop-up
|-- hotels.php                                Hotels: date search, booking pop-up
|-- guidelines.php                            Travel guide (editorial text)
|-- login.php, register.php, logout.php       Customer accounts
|-- dashboard.php                             Customer dashboard
|-- 403.php, 404.php, 500.php                 Friendly error pages
|-- install_check.php                         Install self-check (delete later)
|-- config.php                                ALL settings (defaults = XAMPP)
|-- config.local.php.sample                   Copy to config.local.php
|-- explore_world.sql                         XAMPP: creates database + demo data
|-- explore_world_hosting.sql                 Hosting: demo data, no CREATE DB
|-- explore_world_clean.sql                   Go live: tables + 1 admin
|-- robots.txt, .htaccess                     Search rules; Apache protection
|
|-- admin/                                    ADMIN PANEL (separate login)
|   |-- admin_login.php, logout.php           Admin session
|   |-- change_password.php                   Admin changes own password
|   |-- dashboard.php, users.php              Statistics; customers
|   |-- packages.php, hotels.php              Packages; hotels
|   |-- tour_bookings.php, hotel_bookings.php Booking lists, CSV export
|   |-- update_booking_status.php             Changes a booking status
|   |-- ajax/                                 Pop-up contents (package, user)
|   `-- partials/                             Shared admin form pieces
|
|-- php/                                      Back-end code (not opened directly)
|   |-- db.php                                THE one database connection
|   |-- helpers.php                           Sessions, CSRF, login checks, rules
|   |-- security.php                          Brute-force and abuse limits
|   |-- upload.php                            Safe image uploads
|   |-- admin_lib.php                         Admin search, paging, CSV
|   |-- hotel_lib.php                         Hotel availability rules
|   |-- error_page.php                        Friendly error pages
|   |-- user_login.php, user_register.php     Customer endpoints (AJAX)
|   `-- booking.php, hotel_booking.php,       Booking endpoints
|       hotel_availability.php
|
|-- partials/                                 Shared website header and footer
|-- css/  js/  images/                        Styles, scripts, bundled pictures
|-- assets/vendor/                            Font Awesome, Chart.js (offline)
|-- uploads/                                  Admin-uploaded images
|-- logs/                                     error.log (never shown to visitors)
|-- tools/                                    make_password_hash.php, SQL builder
|-- tests/                                    sync, browser, security tests
`-- docs/                                     Test report, diagram, this guide
```

## 6. Database

The website and the Admin Panel share one MySQL database, so there is **no second copy of any data**. Tours, hotels, customers and bookings exist only in the database.

![Database diagram](docs/img/er_diagram.png)

### The three SQL files

| File | Use it when | Creates the database? | Contains |
|---|---|---|---|
| `explore_world.sql` | You run XAMPP on your own computer | **Yes** (named `explore_world`) | Tables + demo data |
| `explore_world_hosting.sql` | A hosting provider gave you an empty database and you want to try the demo data | No (use the database you selected) | Tables + demo data |
| `explore_world_clean.sql` | You are **going live** | No | Tables + one administrator. No demo data. Importing it a second time **fails safely** instead of wiping your data. |

The two hosting files are generated from `explore_world.sql` by `tools/build_sql_variants.py`, so they always have the same structure.

### Complete schema

Relationships: `tour_bookings.user_id` refers to `users`, `tour_bookings.package_id` to `packages`, `hotel_bookings.user_id` to `users` and `hotel_bookings.hotel_id` to `hotels`. All use **ON DELETE RESTRICT**: a customer, package or hotel that has bookings cannot be deleted by accident (deactivate it instead). Booking tables keep a copy of the price at booking time (`unit_price`, `price_per_night`), so later price changes never alter old bookings. Status values are stored in lowercase (`pending`, `confirmed`, `cancelled`, `completed`) and shown capitalised.


#### Table `admins`

Administrator logins for the Admin Panel. Completely separate from customers.

| Column | Type | Notes |
|---|---|---|
| `admin_id` | int(10) unsigned | **Primary key** |
| `username` | varchar(50) | unique; required |
| `password` | varchar(255) | required; password_hash() output |
| `email` | varchar(150) | unique; required |
| `full_name` | varchar(100) | required; default 'Administrator' |
| `role` | enum('super_admin','manager') | required; default 'manager' |
| `status` | enum('active','inactive') | required; default 'active' |
| `last_login` | datetime |  |
| `created_at` | timestamp | required; set automatically |

#### Table `users`

Customers (website visitors who registered).

| Column | Type | Notes |
|---|---|---|
| `user_id` | int(10) unsigned | **Primary key** |
| `name` | varchar(100) | required |
| `email` | varchar(150) | unique; required |
| `password` | varchar(255) | required; password_hash() output |
| `phone` | varchar(20) | required |
| `address` | varchar(255) |  |
| `registration_date` | timestamp | required; set automatically |
| `status` | enum('active','inactive') | required; default 'active' |

#### Table `packages`

Tour packages shown on the website and managed in the Admin Panel.

| Column | Type | Notes |
|---|---|---|
| `package_id` | int(10) unsigned | **Primary key** |
| `title` | varchar(150) | required |
| `destination` | varchar(150) | required |
| `description` | text |  |
| `highlights` | varchar(500) | comma separated list |
| `image` | varchar(255) | relative path, e.g. uploads/packages/x.jpg |
| `duration` | varchar(50) | required; e.g. 3 Days 2 Nights |
| `price` | decimal(10,2) | required; price per traveler |
| `original_price` | decimal(10,2) | optional struck-through price |
| `available_slots` | int(10) unsigned | required; default 0 |
| `start_date` | date |  |
| `end_date` | date |  |
| `status` | enum('active','inactive') | required; default 'active' |
| `created_at` | timestamp | required; set automatically |
| `updated_at` | timestamp | required; set automatically |

#### Table `hotels`

Hotels shown on the website and managed in the Admin Panel.

| Column | Type | Notes |
|---|---|---|
| `hotel_id` | int(10) unsigned | **Primary key** |
| `hotel_name` | varchar(150) | required |
| `location` | varchar(150) | required |
| `description` | text |  |
| `image` | varchar(255) | relative path, e.g. uploads/hotels/x.jpg |
| `room_type` | varchar(50) | required; default 'Standard' |
| `price_per_night` | decimal(10,2) | required |
| `available_rooms` | int(10) unsigned | required; default 0 |
| `facilities` | varchar(500) | comma separated list |
| `rating` | decimal(2,1) | required; default 0.0 |
| `reviews_count` | int(10) unsigned | required; default 0 |
| `status` | enum('active','inactive') | required; default 'active' |
| `created_at` | timestamp | required; set automatically |
| `updated_at` | timestamp | required; set automatically |

#### Table `tour_bookings`

One row per tour booking, linked to the customer and the package.

| Column | Type | Notes |
|---|---|---|
| `booking_id` | int(10) unsigned | **Primary key** |
| `user_id` | int(10) unsigned | **Foreign key** to `users.user_id`; required |
| `package_id` | int(10) unsigned | **Foreign key** to `packages.package_id`; required |
| `number_of_travelers` | int(10) unsigned | required |
| `travel_date` | date | required |
| `unit_price` | decimal(10,2) | required; package price at the moment of booking |
| `total_price` | decimal(12,2) | required |
| `requirements` | varchar(500) |  |
| `booking_status` | enum('pending','confirmed','cancelled','completed') | required; default 'pending' |
| `created_at` | timestamp | required; set automatically |
| `updated_at` | timestamp | required; set automatically |

#### Table `hotel_bookings`

One row per hotel booking, linked to the customer and the hotel.

| Column | Type | Notes |
|---|---|---|
| `hotel_booking_id` | int(10) unsigned | **Primary key** |
| `user_id` | int(10) unsigned | **Foreign key** to `users.user_id`; required |
| `hotel_id` | int(10) unsigned | **Foreign key** to `hotels.hotel_id`; required |
| `room_type` | varchar(50) | required |
| `number_of_rooms` | int(10) unsigned | required |
| `check_in` | date | required |
| `check_out` | date | required |
| `nights` | int(10) unsigned | required |
| `number_of_guests` | int(10) unsigned | required |
| `price_per_night` | decimal(10,2) | required; hotel price at the moment of booking |
| `total_price` | decimal(12,2) | required |
| `special_request` | varchar(500) |  |
| `booking_status` | enum('pending','confirmed','cancelled','completed') | required; default 'pending' |
| `created_at` | timestamp | required; set automatically |
| `updated_at` | timestamp | required; set automatically |

#### Table `rate_limits`

Counters for brute-force protection (failed logins, sign-ups). Cleaned automatically.

| Column | Type | Notes |
|---|---|---|
| `attempt_id` | bigint(20) unsigned | **Primary key** |
| `action` | varchar(20) | required; user_login, admin_login, register |
| `identifier` | varchar(190) | required; e-mail / username / IP the limit counts against |
| `ip` | varchar(45) | required |
| `created_at` | timestamp | required; set automatically |

## 7. How to import the SQL file

### On your computer (XAMPP, phpMyAdmin)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open `http://localhost/phpmyadmin`.
3. Click the **Import** tab (top menu, with nothing selected on the left).
4. **Choose file** > `explore_world.sql` > scroll down and press **Go**.
5. The database `explore_world` appears in the left list with 7 tables. Done: the file creates the database itself.

Importing `explore_world.sql` again at any time **resets the database to the demo state** (it drops the tables first). To start again from a clean demo, simply import it again.

### On a hosting account (cPanel)

1. **MySQL Databases** > create a database and a user, then **add the user to the database** with **ALL PRIVILEGES**. Write down the three names and the password (cPanel adds a prefix such as `cpaneluser_`).
2. Open **phpMyAdmin**, click **your database** in the left list.
3. **Import** > choose `explore_world_clean.sql` (going live) or `explore_world_hosting.sql` (trial with demo data) > **Go**.

Do **not** import `explore_world.sql` on shared hosting: it tries to create a database, which hosting providers do not allow.

## 8. How to configure the database connection

All settings live in **one file**: `config.php`. It already contains the XAMPP defaults (database `explore_world`, user `root`, empty password), so **on XAMPP you change nothing.**

For any other server, never edit `config.php`. Copy `config.local.php.sample` to `config.local.php` and put your values there; they override the defaults:

| Setting | Meaning | Example |
|---|---|---|
| `DB_HOST` | Database server | `localhost` (almost always) |
| `DB_NAME` | Database name | `cpaneluser_explore_world` |
| `DB_USER` | Database user | `cpaneluser_ewuser` |
| `DB_PASS` | Database password | your strong password |
| `APP_URL` | The site's web address, no trailing slash. Empty = detected automatically. | `https://www.yourdomain.com` |
| `APP_ENV` | `development` shows technical details to help you build; **`production` hides them from visitors** | `production` |
| `INSTALL_CHECK_KEY` | A secret that lets you open `install_check.php` on a live server | `a-long-random-secret` |

Other optional settings (session timeouts, login limits, booking limits) are listed in `config.local.php.sample`. Nothing else in the project contains a database name, user, password or web address.

> **Good to know.** PHP keeps files in a short-term cache, so after you edit `config.local.php` the change can take a few seconds (XAMPP) up to about a minute (some hosts) to take effect.

## 9. How to run it with XAMPP (localhost)

1. Download and install **XAMPP** (the version with PHP 7.4 or newer).
2. Copy the project folder to `C:\xampp\htdocs\` so you have `C:\xampp\htdocs\explore_world\`.
3. Open **XAMPP Control Panel** and click **Start** next to **Apache** and **MySQL**.
4. Import `explore_world.sql` as described in section 7.
5. Open these addresses:

| What | Address |
|---|---|
| Website | `http://localhost/explore_world/` |
| Admin Panel | `http://localhost/explore_world/admin/admin_login.php` |
| phpMyAdmin | `http://localhost/phpmyadmin` |
| Installation check | `http://localhost/explore_world/install_check.php` |

6. Open the installation check once. Everything should be green or "OK". Yellow items are advice for going live; red items tell you what to fix.

**If your MySQL root user has a password**, create `config.local.php` (copy the sample) and set `DB_PASS`. If you installed the project in a folder with a different name, use that name in the addresses.

## 10. Admin login setup

| Account | Username | Password | Role |
|---|---|---|---|
| Main administrator | `admin` | `Admin@123` | super_admin (can delete records) |
| Manager | `manager` | `Manager@123` | manager (cannot delete records) |

These are **demo passwords, written in this document, so change them before anyone else can reach the site.** The Admin Panel reminds you with a yellow warning on the dashboard until you do.

- **Change your password:** log in > sidebar > **Change password**. Administrator passwords need at least 10 characters with letters and numbers.
- **Add another administrator, or reset a forgotten password:** run the helper on your computer. In a Command Prompt inside the project folder:
  `C:\xampp\php\php.exe tools\make_password_hash.php`
  It asks a few questions and prints one line of SQL. Paste it in phpMyAdmin > your database > **SQL** tab > **Go**. (Resetting also lifts any login lock.)
- **Locked out after wrong passwords?** Wait 15 minutes, or run `DELETE FROM rate_limits;` in phpMyAdmin.
- **Demo customer:** `demo@greenworld.com` / `User@123` (only in the demo SQL files).

## 11. Customer registration and login

1. Click **Register**: full name, e-mail, phone, address (optional) and a password of at least 8 characters with a letter and a number (at most 72). The e-mail must not be used already.
2. After registering you are logged in and taken to your **dashboard**.
3. **Login** with e-mail and password. After five wrong passwords the account is locked for 15 minutes. The login page never says whether an e-mail exists.
4. **Dashboard:** your profile (editable), tour bookings, hotel bookings, each status, and your total booking amount. You can change your password there.
5. **Logout** ends the session completely. Customers are also logged out automatically after 2 hours without activity.

You can only ever see your own bookings.

## 12. How to add tour packages

Admin Panel > **Packages** > tab **Add New Package**:

| Field | Meaning |
|---|---|
| Package Title, Destination | Shown on the website; destination is searchable. |
| Duration | Must **start with the number of days**, e.g. `3 Days 2 Nights` (the duration filter uses it). |
| Available Slots | **Seats still open.** It goes down when customers book and back up when a booking is cancelled. |
| Price per Traveler | The price used for every new booking. |
| Original Price | Optional. Shown struck through next to the price. |
| Travel Window Start / End | Customers can only choose travel dates inside this window. |
| Description, Highlights | Text for the package card. |
| Package Image | JPG, PNG or WebP, up to 2 MB. Or type the path of an existing image. |
| Status | **Active** = visible and bookable. **Inactive** = hidden. |

Press **Add Package**: it is on the website immediately. **Edit** and **Delete** are on each row. A package that has bookings **cannot be deleted** (set it to Inactive instead); existing bookings keep their original price.

**Example.** Add "Saint Martin Tour Package", price 8500, 20 slots: the website shows `Saint Martin Tour Package - 8,500 - 20 slots`. Change the price to 9000: the next page load shows 9,000.

## 13. How to add hotels

Admin Panel > **Hotels** > **Add New Hotel**:

| Field | Meaning |
|---|---|
| Hotel Name, Location | Shown and searchable. |
| Room Type | One room type per hotel entry (for example Standard, Deluxe, Suite). For several room types, add several entries. |
| Price per Night | Used for every new booking. |
| Available Rooms | The hotel's **room capacity**. Availability for a date range is calculated automatically from the bookings that overlap those dates. |
| Facilities | Comma separated, for example `WiFi,Pool,Parking`. These become icons and filters. |
| Rating, Reviews Count | Display values (there is no review system). |
| Hotel Image | JPG, PNG or WebP, up to 2 MB. |
| Status | Active / Inactive. |

A hotel with bookings cannot be deleted; set it to Inactive. If you lower the capacity below rooms already booked, existing bookings stay valid and only new bookings for those dates are blocked.

## 14. How bookings work

### Customer workflow

1. Log in. (A logged-out visitor who presses **Book Now** is sent to the login page and returned to the same package afterwards.)
2. Open **Tour Packages** or **Hotels**, search or filter, press **Book Now**.
3. **Tour:** choose the travel date (inside the package's travel window) and the number of travelers (1 to 20, never more than the open slots). **Hotel:** choose check-in, check-out, rooms (1 to 10) and guests (up to 4 per room). The form shows the live total and, for hotels, whether rooms are free.
4. Press **Confirm Booking**. A confirmation shows the booking number, details, total and the status **Pending**.
5. The booking appears on **My Dashboard**. The status changes when the administrator updates it.

### Administrator workflow

1. **Dashboard**: new bookings show in "recent bookings" and the Pending counter.
2. **Tour Bookings** / **Hotel Bookings**: search and filter, then change the status in the dropdown on each row. **Export CSV** downloads every booking that matches the current filters.
3. **Users**: open a customer (eye icon) to see their bookings, edit their details or deactivate them.

### Rules the system enforces

| Rule | Detail |
|---|---|
| Prices | Calculated only on the server from the database price, never from the browser. |
| Statuses | `pending` (new) > `confirmed` / `completed` / `cancelled`. The customer dashboard shows them as colored badges. |
| Seats and rooms | A new tour booking takes its seats at once. **Cancelling returns them** (once). Completed bookings keep their seats. Re-confirming a cancelled booking is refused if the seats were taken meanwhile. Hotel rooms are counted per date range; cancelled bookings never block rooms. |
| Overbooking | Impossible: many people booking the last seat at the same moment get exactly one winner (tested with simultaneous requests). |
| Double clicks | The identical booking sent twice within 30 seconds is refused. |
| Limits | A customer can make 12 bookings per 10 minutes and hold 20 unconfirmed (pending) bookings at a time. |
| Old bookings | Never change when a price later changes. |

Note that a **pending booking holds its seats until the administrator confirms or cancels it.** Review pending bookings regularly.

## 15. How to deploy to hosting

These steps use cPanel, the most common hosting control panel. Other panels (Plesk, DirectAdmin) use the same ideas with different menu names.

**Before you start:** hosting with PHP 7.4+ and MySQL (any normal shared hosting), and a way to upload files (cPanel File Manager or FTP such as FileZilla).

1. **Choose the PHP version.** cPanel > *Select PHP Version* (or *MultiPHP Manager*): choose 8.1 or newer and make sure the extensions `mysqli`, `mbstring`, `fileinfo`, `gd` and `json` are ticked.
2. **Create the database.** cPanel > *MySQL Databases*: create a database and a user, then add the user to the database with ALL PRIVILEGES. Keep the names and password.
3. **Import the tables.** phpMyAdmin > select your database > *Import* > `explore_world_clean.sql` (see section 7).
4. **Upload the website.** Upload `greenworld_hosting_upload.zip` into `public_html` (File Manager > Upload) and **Extract** it, or upload the files by FTP. Make sure the hidden file `.htaccess` is uploaded too (File Manager > Settings > *Show Hidden Files*).
   - Website at the **domain root** (`https://yourdomain.com/`): put the files directly in `public_html`.
   - Website in a **sub-folder** (`https://yourdomain.com/travel/`): put them in `public_html/travel`.
5. **Create your settings file.** In the project folder copy `config.local.php.sample` to `config.local.php`, open it with the editor and fill in the database names and password, `APP_ENV` = `production`, `APP_URL` = your web address (add the sub-folder if you use one) and a long random `INSTALL_CHECK_KEY`.
6. **Set folder permissions.** `uploads`, `uploads/packages`, `uploads/hotels` and `logs` must be writable: permission **755** (use **775** if uploads fail). Keep `config.local.php` at **640** or **600** if your host allows it.
7. **Run the installation check.** Open `https://yourdomain.com/install_check.php?key=YOUR_SECRET`. Fix every red item. Read every yellow item.
8. **Secure the administrator.** Open `/admin/admin_login.php`, log in as `admin` / `Admin@123` and use **Change password** immediately.
9. **Enable HTTPS.** cPanel > *SSL/TLS Status* > *Run AutoSSL*. When the padlock works, open `.htaccess` and remove the `#` in front of the three `Rewrite` lines of the "force HTTPS" block.
10. **Clean up.** Delete `install_check.php`. You may also delete the `tests`, `docs` and `tools` folders on the live server (the upload package already leaves them out).
11. **Add your content.** Add your packages and hotels in the Admin Panel. Test one booking yourself, then cancel it.

## 16. How to connect a domain

1. **Buy a domain** from any registrar, then point it to your hosting. There are two ways:
   - **Nameservers (easiest):** in the registrar's panel replace the nameservers with the two your hosting provider gave you (for example `ns1.yourhost.com`, `ns2.yourhost.com`).
   - **A record:** keep the registrar's nameservers and create an **A record** for `@` pointing to your hosting's IP address, plus a **CNAME** record for `www` pointing to your domain.
2. **Add the domain to the hosting account** (cPanel > *Domains* > *Create A New Domain*, or make it the main domain) so the server knows which folder to show for it.
3. **Wait for DNS to spread.** This usually takes minutes, sometimes up to 24 to 48 hours.
4. **Install the SSL certificate** (section 15, step 9) once the domain opens in the browser.
5. **Tell the website its address.** Set `APP_URL` in `config.local.php`, for example `https://www.yourdomain.com`.
6. **Pick one address.** Decide between `yourdomain.com` and `www.yourdomain.com` and redirect the other one to it (cPanel > *Redirects*), so visitors and search engines see a single site.
7. **Test:** open the home page, log in, make a booking, open the Admin Panel, and open a page that does not exist (you should see the GREENWorld "Page not found" page).

`robots.txt` only works at the **root** of a domain. If the site is in a sub-folder, put the rules into the domain root's own `robots.txt`.

## 17. Common errors and solutions

| What you see | Likely cause | What to do |
|---|---|---|
| "The site is temporarily unavailable" (503) | The database is not reachable | XAMPP: start **MySQL**. Hosting: check `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` in `config.local.php`. `install_check.php` shows the exact database message. |
| "Access denied for user" (in install_check) | Wrong database user or password, or the user is not attached to the database | On cPanel add the user to the database with ALL PRIVILEGES; remember the cPanel prefix on both names. |
| "Something went wrong" (500) | A program error | Open `logs/error.log`: the technical reason is written there. Set `APP_ENV` to `development` temporarily to see it on the page. |
| Every page except the home page says "Page not found" or shows a server error | `mod_rewrite` is off or `.htaccess` is not allowed | XAMPP: in `httpd.conf` enable `LoadModule rewrite_module` and set `AllowOverride All`. Hosting: ask the provider. |
| **500 Internal Server Error** right after uploading `.htaccess` | The host does not allow some `.htaccess` directives | Put `#` in front of the lines `Options -Indexes -MultiViews` and `ServerSignature Off` in `.htaccess`, and try again. |
| Pages look unstyled, images missing | Wrong `APP_URL`, or the files were uploaded to a different folder than the address | Make `APP_URL` match the real address (including the sub-folder), or leave it empty. |
| Icons show as empty squares | The `assets/vendor` folder was not uploaded | Upload the whole `assets` folder. |
| Image upload fails with "too large" | PHP's upload limit is lower than the image | Use a smaller image, or raise `upload_max_filesize` to 4M and `post_max_size` to 8M (cPanel > *MultiPHP INI Editor*). |
| "The upload folder is not writable" | Wrong folder permissions | Set `uploads/packages` and `uploads/hotels` to 755 or 775. |
| "Your session expired" appears again and again | PHP cannot save sessions, or the clock/time limits are very short | `install_check.php` > *Session storage*. Ask the host for a writable session folder. |
| "Too many failed attempts. Please try again in N minutes" | The brute-force protection locked the login | Wait, or run `DELETE FROM rate_limits;` in phpMyAdmin. |
| phpMyAdmin import fails: "Access denied ... CREATE DATABASE" | You used `explore_world.sql` on a host | Use `explore_world_hosting.sql` or `explore_world_clean.sql` inside your own database. |
| phpMyAdmin import fails: "Table already exists" | The database already contains the tables | Use an empty database (this protects real data). |
| I changed `config.local.php` but nothing changed | PHP's file cache | Wait up to a minute and reload. |
| Cannot log in to the Admin Panel | Wrong password or locked | Use `tools/make_password_hash.php` to reset it (section 10). |
| Mixed-content warnings after enabling HTTPS | `APP_URL` still starts with `http://` | Change it to `https://...`. |
| The `.sql` file or `config.local.php` opens in the browser | `.htaccess` is missing or ignored | Upload `.htaccess`; ask the host to allow it (`AllowOverride All`). This is serious: fix it before going live. |

When in doubt, run `install_check.php` first. It tests the database, extensions, folders, limits and settings, and says what to do.

## Appendix A: security features

| Threat | Protection |
|---|---|
| Stolen passwords | Passwords are stored as bcrypt hashes (`password_hash` / `password_verify`), never as text. Admin and customer logins are separate. |
| SQL injection | Every database query uses prepared statements. |
| Cross-site scripting (XSS) | Everything shown on a page is escaped. A strict Content-Security-Policy allows no outside scripts. |
| Cross-site request forgery | Every form and every state-changing request carries a secret token. |
| Password guessing | 5 wrong passwords lock an account for 15 minutes (and limits per visitor address). Unknown e-mails lock the same way, so nobody can find out which accounts exist. |
| Spam and abuse | Limits on sign-ups per address and on bookings per customer; a duplicate-booking guard. |
| Price tampering | Totals are calculated on the server only. |
| Overbooking | Database row locking; tested with simultaneous requests. |
| Dangerous uploads | Real file type is checked from the file's bytes (JPG/PNG/WebP only), size and dimensions are limited, files get random names, images are re-encoded, and the uploads folder cannot run code. |
| Session theft | HttpOnly and SameSite cookies, a new session id at login, idle and absolute time limits (admin 30 minutes idle). |
| Clickjacking, MIME sniffing | Security headers on every page. |
| Host-header tricks | Redirects use paths, never the `Host` header. |
| Data exposure | The SQL files, configuration, tests and logs cannot be downloaded (`.htaccess`). Visitors never see error details. |
| Access control | Admin pages need an admin session; customers can only see their own bookings; managers cannot delete records. |

## Appendix B: tests

Three test programs are included in `tests/`. They need Python 3 and the `mysql` command-line client; `browser_test.py` also needs `pip install playwright` and `python -m playwright install chromium`. Start the website, import `explore_world.sql`, then run (Windows example with XAMPP):

```
set EW_BASE=http://localhost/explore_world
set EW_MYSQL=C:\xampp\mysql\bin\mysql.exe -uroot
python tests\sync_test.py
python tests\browser_test.py
python tests\security_test.py
```

| Test | What it checks | Result when delivered |
|---|---|---|
| `sync_test.py` | Admin to website and website to Admin Panel stay in step; no hard-coded data (writes `docs/SYNC_TEST_REPORT.md`) | 54 of 54 passed |
| `browser_test.py` | Real Chromium at phone, tablet and desktop sizes: menu, booking on a phone, pop-ups, layout | 27 of 27 passed |
| `security_test.py` | Apache protection rules, headers, login lockouts, limits, session timeouts, admin password, error pages (needs a test Apache; see the top of the file) | 122 of 122 passed |

Re-import `explore_world.sql` before each run, because the tests create records. The delivered results were produced on Linux with Apache 2.4, PHP 8.3 and MariaDB 10.11; please run them once on your own computer.

## Appendix C: backup and restore

**Back up (weekly, and before any change):**
1. **Database:** phpMyAdmin > your database > *Export* > Quick > SQL > Go. Keep the `.sql` file.
2. **Images:** download the `uploads` folder (cPanel > File Manager > select it > *Compress* > download).
3. **Settings:** keep a private copy of `config.local.php`.

**Restore:** create an empty database, import the saved `.sql` file, upload the `uploads` folder back, and recreate `config.local.php`.

## Appendix D: going-live checklist

- [ ] Imported `explore_world_clean.sql` into an empty database
- [ ] `config.local.php` has the real database details, `APP_ENV` = `production` and `APP_URL`
- [ ] Changed the administrator password; removed or changed the demo `manager` account if you do not need it
- [ ] `uploads/` and `logs/` are writable; `config.local.php` is 640 or 600
- [ ] HTTPS works and the redirect in `.htaccess` is switched on
- [ ] `install_check.php` shows no red items and has been **deleted**
- [ ] `https://yourdomain.com/explore_world.sql` and `/config.php` show an error (cannot be downloaded)
- [ ] A page that does not exist shows the GREENWorld "Page not found" page
- [ ] Made a test booking and cancelled it
- [ ] First backup taken
- [ ] (Your own server) set `ServerTokens Prod` in the main Apache configuration

## Appendix E: what is not included

Being honest about the limits helps you plan the next steps:

- **Online payment.** Bookings are requests; payment is handled outside the system.
- **E-mail or SMS notifications.** Customers see status changes on their dashboard only.
- **"Forgot password" for customers.** There is no self-service reset; an administrator cannot reset a customer password in the panel either. Customers can change their password when logged in.
- **Automatic release of unconfirmed bookings.** A pending booking keeps its seats until an administrator acts.
- **Customer reviews.** The rating and review count on a hotel are values the administrator types in.
- **Several room types inside one hotel entry.** Add one entry per room type.
- **The home-page testimonials** are fixed text written by the original author; edit `index.php` to change or remove them.
- **Tested on:** PHP 8.3, MariaDB 10.11, Apache 2.4, Chromium (Linux). The code needs PHP 7.4+ and standard MySQL features, but these other versions were not tested.
