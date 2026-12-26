# GREENWorld - Synchronization Test Report

Run: 11 October 2026, 07:36 (Asia/Dhaka)  |  PHP 8.3.6  |  MySQL/MariaDB 10.11.14-MariaDB-0ubuntu0.24.04.1  |  Result: **54/54 checks passed**

## S1. Tour package: Admin → Database → User website

The administrator manages a package ("Saint Martin Tour Package") only through the Admin Panel. Every step checks what a visitor or logged-in customer then sees, with no HTML edited and no cache cleared.

| # | Action | Expected | Observed | Result |
|---|---|---|---|---|
| S1.1 | Admin adds the package in Admin Panel → Packages → Add (price ৳8,500, 20 slots, uploaded image) | A row appears in the database with exactly these values | 5: Saint Martin Tour Package \| price 8500.00 \| slots 20 \| active | PASS |
| S1.2 | A visitor opens User Website → Tour Packages | Shows exactly: "Saint Martin Tour Package – ৳8,500 – 20 Slots" | Saint Martin Tour Package – ৳8,500 – 20 Slots | PASS |
| S1.3 | Same card shows the other fields | Destination, duration, description, travel window and the uploaded image (served by the website) | destination, duration, description shown; image uploads/packages/63880edb7c631d34fbfb8d0a.png served as image/png | PASS |
| S1.4 | A logged-in customer looks at the Book Now button | The button carries the database ID, price and slots (this is what the booking form receives) | data-id="5"                                 data-title="Saint Martin Tour Package" | PASS |
| S1.5 | Visitor uses search and filters | The new package is found by destination, by price range and by duration | by destination: ✓; price ≤ 9000: ✓; price ≥ 9500 (must exclude): ✓; duration 1-2 days: ✓ | PASS |
| S1.6 | Customer "Sync Buyer" books 2 travelers | Total = 8,500 × 2 = ৳17,000 and the site immediately shows 18 slots | booking total 17000; site now shows: Saint Martin Tour Package – ৳8,500 – 18 Slots | PASS |
| S1.7 | Admin edits the price ৳8,500 → ৳9,000 (nothing else touched) | The very next page load shows "… – ৳9,000 – 18 Slots"; ৳8,500 is gone | Saint Martin Tour Package – ৳9,000 – 18 Slots | PASS |
| S1.8 | A second customer books after the price change; the first customer's booking is checked | New booking uses ৳9,000 (=৳18,000 for 2). The earlier booking keeps ৳17,000 on the customer dashboard and in the admin list | new booking 18000 (9,000×2); old booking still ৳17,000.00 in admin list | PASS |
| S1.9 | Admin changes available slots to 3, then 0 | 3 → "Only 3 slots left!"; 0 → "Sold out", Book button disabled, and the server refuses a booking | 3 slots → "Only 3 slots left!"; 0 slots → ""slots none"> Sold out", button disabled, booking refused: "Sorry, this package is fully booked." | PASS |
| S1.10 | Admin saves an edit form that was opened BEFORE a customer booked (only the price changed) | The live slot count is kept (customers' seats are not given away again); typing a new slot number still works | 12 seats → customer books 2 → 10; price-only save from the stale form keeps 10 (not reset to 12); deliberately typing 15 sets 15 | PASS |
| S1.11 | Admin edits duration (→ 6 Days 5 Nights) and destination (→ Teknaf Jetty) | Search and the duration filter follow the new values immediately | leaves 1-2 days filter: ✓; enters 5+ days filter: ✓; found by NEW destination: ✓; old destination text no longer matches: ✓ | PASS |
| S1.12 | Admin moves the travel window into the past | Card shows "Booking closed" with a disabled button and the server refuses bookings (then the window is restored) | card says "Booking closed", button disabled; booking refused: "Please choose a date between 11 Sep 2026 and 10 Oct 2026." | PASS |
| S1.13 | Admin sets the package to Inactive | It disappears from the listing, search and home page; booking is refused; existing bookings stay visible to their owners | listing: ✓; search: ✓; home page: ✓; booking refused: ✓; customer dashboard still lists the old booking | PASS |
| S1.14 | Admin sets it back to Active | It returns with all the latest values (৳9,000, 12 slots) | Saint Martin Tour Package – ৳9,000 – 12 Slots | PASS |
| S1.15 | Admin tries to delete the package while it has bookings | Refused by the database rules: the package stays in the database and on the website | This package has 3 booking(s) and cannot be deleted. Set it to Inactive instead to hide it from the website. | PASS |
| S1.16 | Admin adds then deletes a package that has no bookings | It appears at once, and after deletion it is gone from the database, listing, search and the disk | visible before delete: yes; after delete: database: ✓; listing: ✓; search: ✓; image file removed: ✓ | PASS |
| S1.17 | Checkpoint: admin dashboard numbers equal the database | Every dashboard statistic equals the value counted directly in MySQL | All 9 dashboard statistics equal the MySQL counts: users 2, packages 5, hotels 4, tour bookings 4, hotel bookings 1, pending 4, confirmed 1, cancelled 0, revenue ৳122,000.00 | PASS |

## S2. Hotel: Admin → Database → User website

Same test for hotels ("Saint Martin Beach Hotel"), including date-aware room availability.

| # | Action | Expected | Observed | Result |
|---|---|---|---|---|
| S2.1 | Admin adds the hotel in Admin Panel → Hotels (৳4,000/night, 5 rooms, uploaded image) | A row appears in the database with exactly these values | 5: Saint Martin Beach Hotel \| 4000.00/night \| rooms 5 \| Deluxe | PASS |
| S2.2 | A visitor opens User Website → Hotels | Shows exactly: "Saint Martin Beach Hotel – ৳4,000 – 5 Rooms" | Saint Martin Beach Hotel – ৳4,000 – 5 Rooms | PASS |
| S2.3 | Same card shows the other fields | Location, room type, facilities, rating and the uploaded image | location, room type, facilities (WiFi/Pool/Spa), rating 4.3 (12) and image uploads/hotels/e88b39249a4f7e562abc325f.png shown | PASS |
| S2.4 | Visitor uses search and filters | Found by location, room type, facilities, rating and price; excluded when it does not match | search by location: ✓; room type Deluxe: ✓; facilities Pool+Spa: ✓; rating 4+: ✓; rating 4.5+ (must exclude): ✓; price ≤ 4200: ✓; price ≤ 3000 (must exclude): ✓ | PASS |
| S2.5 | The booking form asks for availability for 2 nights | Reports 5 free rooms, ৳4,000/night, 2 nights (straight from the database) | success: ✓; nights: 2; free_rooms: 5; price_per_night: 4000 | PASS |
| S2.6 | Customer "Sync Buyer" books 2 rooms for 2 nights | Total = 4,000 × 2 nights × 2 rooms = ৳16,000; the site then shows 3 free rooms for those dates | total 16000; free rooms 3; site for those dates: Saint Martin Beach Hotel – ৳4,000 – 3 Rooms | PASS |
| S2.7 | Admin edits the price ৳4,000 → ৳4,500 | Listing, availability service and the booking form all show ৳4,500 immediately | Saint Martin Beach Hotel – ৳4,500 – 5 Rooms | PASS |
| S2.8 | Another customer books after the change; the first booking is checked | New booking uses ৳4,500; the earlier booking keeps ৳16,000 on the dashboard and in the admin list | new booking 9000 (4,500×2×1); old booking still ৳16,000.00 | PASS |
| S2.9 | Admin lowers room capacity to 3 (already fully booked for those dates), then 0, then 6 | Date-based availability follows at once: hidden for the booked dates, "Sold out" at capacity 0 | capacity 3 with 3 rooms already booked → free for those dates = 0, hotel hidden when searching those dates = yes; without dates site shows "Saint Martin Beach Hotel – ৳4,500 – 3 Rooms"; capacity 0 → "Sold out" (disabled) | PASS |
| S2.10 | Admin edits facilities, room type, location, rating and the hotel name | Filters, search, the card AND the existing bookings on customer dashboards follow the new values | Spa filter now excludes: ✓; Gym filter includes: ✓; room type Suite: ✓; room type Deluxe excludes: ✓; new location: ✓; rating 4.5+ includes: ✓; card shows new name: ✓; customer dashboard shows renamed hotel: ✓ | PASS |
| S2.11 | Admin uploads a different hotel image | The listing shows the new image; the old file is removed from the server | NULL → uploads/hotels/d958104ab21389be90ba2498.png; old file deleted from disk | PASS |
| S2.12 | Admin sets the hotel to Inactive, then Active again | Hidden everywhere and unbookable while Inactive (old bookings stay visible); returns when Active | listing: ✓; search: ✓; booking refused: ✓; availability refused: ✓; customer dashboard still lists the booking; Active again → back on the site | PASS |
| S2.13 | Admin tries to delete the hotel while it has bookings | Refused: the hotel stays in the database and on the website | hotel still in database and on the site | PASS |
| S2.14 | Admin adds then deletes a hotel that has no bookings | It appears at once; after deletion it is gone from the database, listing, search and the disk | visible before delete: yes; after delete: database: ✓; listing: ✓; search: ✓; image file removed: ✓ | PASS |
| S2.15 | Checkpoint: admin dashboard numbers equal the database | Every dashboard statistic equals the value counted directly in MySQL | All 9 dashboard statistics equal the MySQL counts: users 2, packages 5, hotels 5, tour bookings 4, hotel bookings 3, pending 6, confirmed 1, cancelled 0, revenue ৳147,000.00 | PASS |

## S3. Customer accounts: Admin → Database → User website

The administrator edits and deactivates a customer account; the customer experiences the change on the very next request.

| # | Action | Expected | Observed | Result |
|---|---|---|---|---|
| S3.1 | Admin edits the customer's name, phone and address (Admin → Users → View) | The customer's own dashboard shows the new details on the next page load | customer dashboard now shows the new name, phone and address | PASS |
| S3.2 | Admin deactivates the customer | The customer is logged out at the next click and cannot log in again | logged-in customer redirected (HTTP 302); new login says: "Your account is deactivated. Please contact support." | PASS |
| S3.3 | Admin re-activates the customer | The customer can log in again with the same password | HTTP 200, dashboard shows the renamed account | PASS |
| S3.4 | Admin changes the customer's email address (sync.buyer@ → buyer.new@) | Login works with the NEW email and fails with the OLD one | new email login: yes; old email login: no ("Invalid login credentials.") | PASS |

## S4. Booking status: Admin → Database → User website

The administrator moves the customer's bookings through Confirmed → Completed → Cancelled; the customer dashboard, remaining slots and room availability follow.

| # | Action | Expected | Observed | Result |
|---|---|---|---|---|
| S4.1 | Admin confirms the tour booking and the hotel booking (the customer also has a third, untouched booking) | Exactly those two bookings become Confirmed on the customer dashboard; the untouched booking stays Pending | customer dashboard: 2 Confirmed (the two bookings the admin confirmed) and 1 Pending (the separate booking from step S1.10, untouched) | PASS |
| S4.2 | Admin marks the tour Completed | Customer sees Completed; the seats stay taken (the trip has happened) | Completed badge shown; slots unchanged (12 → 12) | PASS |
| S4.3 | Admin cancels the 2-traveler tour booking | Customer sees Cancelled; the 2 seats are returned and the public website shows the higher slot count | seats returned (+2): website now shows "Saint Martin Tour Package – ৳9,000 – 14 Slots"; customer total excludes the cancelled ৳17,000 | PASS |
| S4.4 | Admin cancels the 2-room hotel booking | Those 2 rooms are free again for the booked dates (visible to every visitor) | free rooms for those dates 3 → 5 (+2 rooms returned) | PASS |
| S4.5 | Check the customer's total and that other customers are unaffected | Total Booking Amount equals the database sum (cancelled excluded); a different customer sees nothing of it | customer's Total Booking Amount ৳18,000.00 = database ৳18,000.00; another customer's dashboard shows none of these bookings | PASS |
| S4.6 | Checkpoint: admin dashboard numbers equal the database | Every dashboard statistic equals the value counted directly in MySQL | All 9 dashboard statistics equal the MySQL counts: users 2, packages 5, hotels 5, tour bookings 4, hotel bookings 3, pending 4, confirmed 1, cancelled 2, revenue ৳114,000.00 | PASS |

## S5. User → Database → Admin Panel

A brand-new visitor registers, edits their profile and books a tour and a hotel. Every action must be visible to the administrator at once.

| # | Action | Expected | Observed | Result |
|---|---|---|---|---|
| S5.1 | A new visitor registers an account | The account appears in Admin → Users (Active) and Total Users on the admin dashboard goes up by 1 | admin users list finds the account (Active); dashboard Total Users 2 → 3 | PASS |
| S5.2 | The customer edits their phone and address on their dashboard | The administrator's user-details window shows the new values | admin user-details window shows the new phone and address | PASS |
| S5.3 | The customer books the tour (3 travelers × ৳12,000) | Admin → Tour Bookings shows the booking (ID, customer, package, travel date, travelers, ৳36,000, Pending, booking date); dashboard counters, revenue and the package's remaining slots all update | admin list row: ['Sync Newcomer newcomer@example.com 01788889999', 'Newcomer Test Package Bandarban', '13 Nov, 2026', '3 persons', '৳36,000.00', 'Pending', '11 Oct, 2026']; dashboard tour 4→5, pending 4→5, revenue +৳36,000; package slots in admin list: 7 (10→7) | PASS |
| S5.4 | The customer books Dwipantor Beach Resort (1 room × 3 nights × ৳15,000) | Admin → Hotel Bookings shows the booking with hotel, nights, ৳45,000 and Pending; dashboard counters and revenue update | admin list row: ['Sync Newcomer newcomer@example.com 01788889999', 'Dwipantor Beach Resort Saint Martin Island', '15 Nov, 2026 Sun', '18 Nov, 2026 Wed', '3 nights', '1 rooms 1 guests · Suite', '৳45,000.00', 'Pending']; dashboard hotel bookings 3→4, revenue +৳45,000 | PASS |
| S5.5 | Administrator looks at the dashboard and the customer's details | Both bookings appear in "recent bookings" and in the user-details window | admin dashboard "recent bookings" tables and the user-details window both list the two new bookings | PASS |
| S5.6 | Administrator cancels the customer's tour booking | Dashboard: cancelled +1, pending −1, revenue −৳36,000; the package slots return to 10; the customer sees "Cancelled" | cancelled 2→3, pending 6→5, revenue −৳36,000; slots back to 10; customer sees Cancelled | PASS |
| S5.7 | Checkpoint: admin dashboard numbers equal the database | Every dashboard statistic equals the value counted directly in MySQL | All 9 dashboard statistics equal the MySQL counts: users 3, packages 6, hotels 5, tour bookings 5, hotel bookings 4, pending 5, confirmed 1, cancelled 3, revenue ৳159,000.00 | PASS |

## S6. Audit: no hard-coded data source, no stale pages

Static and header checks proving the website cannot show anything other than what is in the database.

| # | Action | Expected | Observed | Result |
|---|---|---|---|---|
| S6.1 | Scan all PHP and JavaScript source for any copy of the demo packages, hotels or prices | No tour or hotel name or price exists anywhere in the website code (only in the database) | 46 source files scanned for demo package/hotel names and prices: none found in any code or data path (matches outside editorial copy: none). Static editorial copy (not data, owner's decision): home-page testimonials mention trips (Cox, Sundarban, Sylhet). | PASS |
| S6.2 | Scan for a second database connection or hard-coded credentials | Exactly one connection file (php/db.php) and one configuration file (config.php) | only php/db.php opens a database connection; settings only in config.php. Problems: none | PASS |
| S6.3 | Check the cache headers of the data pages | Every data page tells the browser not to reuse an old copy (no stale prices after an admin change) | /packages.php: no-store, no-cache, must-revalidate; /hotels.php: no-store, no-cache, must-revalidate; /index.php: no-store, no-cache, must-revalidate; /dashboard.php: no-store, no-cache, must-revalidate | PASS |
| S6.4 | Look for browser-side copies of data in the delivered pages | No localStorage or JavaScript price tables in the packages/hotels pages | no browser-side copy of prices or hotels in the delivered pages | PASS |
| S6.5 | Final checkpoint: admin dashboard numbers equal the database | Every dashboard statistic equals the value counted directly in MySQL | All 9 dashboard statistics equal the MySQL counts: users 3, packages 6, hotels 5, tour bookings 5, hotel bookings 4, pending 5, confirmed 1, cancelled 3, revenue ৳159,000.00 | PASS |
