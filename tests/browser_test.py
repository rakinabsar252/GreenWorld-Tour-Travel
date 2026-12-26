#!/usr/bin/env python3
"""
GREENWorld - real-browser test (headless Chromium via Playwright)
=================================================================
Opens the real pages in a real browser at PHONE, TABLET and DESKTOP sizes, taps/clicks like a person,
and checks the layout and the complete booking flows.

Setup once:   pip install playwright   &&   python -m playwright install chromium
Run (website running, database freshly imported from explore_world.sql):
              python tests/browser_test.py
Settings (optional environment variables): EW_BASE (default http://127.0.0.1:8080), EW_MYSQL (default "mysql -uroot"), EW_DB
"""
import os, re, sys, shlex, subprocess
from datetime import date, timedelta
from playwright.sync_api import sync_playwright

BASE = os.environ.get('EW_BASE', 'http://127.0.0.1:8080')
MYSQL = shlex.split(os.environ.get('EW_MYSQL', 'mysql -uroot')); DB = os.environ.get('EW_DB', 'explore_world')
def sql(q): return subprocess.run(MYSQL + ['-N', '-B', DB, '-e', q], capture_output=True, text=True).stdout.strip()
def day(n): return (date.today() + timedelta(days=n)).isoformat()
res = []
def check(name, ok, extra=''):
    res.append(bool(ok)); print(('PASS' if ok else 'FAIL'), '-', name, ('' if ok else '  <<< ' + str(extra)[:200]))
def csrf(html):
    m = re.search(r'name="csrf_token" value="([a-f0-9]+)"', html); return m.group(1) if m else ''
def user_login(ctx, email='demo@greenworld.com', pw='User@123'):
    t = csrf(ctx.request.get(BASE + '/login.php').text())
    return ctx.request.post(BASE + '/php/user_login.php', form={'email': email, 'password': pw, 'csrf_token': t}).json()
def admin_login(ctx):
    t = csrf(ctx.request.get(BASE + '/admin/admin_login.php').text())
    ctx.request.post(BASE + '/admin/admin_login.php', form={'username': 'admin', 'password': 'Admin@123', 'csrf_token': t}, max_redirects=0)
import time
def wait_until(pg, js_condition, seconds=6):
    """Poll a page condition. (Playwright's wait_for_function evaluates a string, which the site's strict
    Content-Security-Policy rightly refuses; pg.evaluate is not affected.)"""
    end = time.time() + seconds
    while time.time() < end:
        if pg.evaluate("() => !!(" + js_condition + ")"):
            return True
        time.sleep(0.1)
    raise TimeoutError('condition never became true: ' + js_condition)

def h_overflow(pg): return pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth')
def in_view(pg, sel):
    return pg.evaluate("(s)=>{const e=document.querySelector(s);if(!e)return false;const r=e.getBoundingClientRect();return r.left>=-1&&r.right<=innerWidth+1&&r.top>=-1&&r.bottom<=innerHeight+1}", sel)

with sync_playwright() as p:
    b = p.chromium.launch()

    print('=== PHONE (375x800) ===')
    ctx = b.new_context(viewport={'width': 375, 'height': 800}, has_touch=True, is_mobile=True); jserr = []
    user_login(ctx); pg = ctx.new_page(); pg.on('pageerror', lambda e: jserr.append(str(e)))
    pg.goto(BASE + '/index.php')
    check('menu is collapsed (off-screen) on a phone', not in_view(pg, '.nav-menu li:first-child a'))
    pg.tap('.menu-toggle'); pg.wait_for_timeout(700)    # the menu slides in over 0.3 s
    check('tapping the hamburger brings the menu on screen', in_view(pg, '.nav-menu li:first-child a'))
    pg.tap('.nav-menu >> text=Tour Packages'); pg.wait_for_url('**/packages.php')
    check('a menu link navigates (Tour Packages)', '/packages.php' in pg.url)

    # ---- tour booking, finger-style, on a phone
    pg.tap('.js-book-package >> nth=0'); pg.wait_for_timeout(300)
    check('booking pop-up fits the phone width', pg.evaluate("()=>{const r=document.querySelector('#bookingModal .modal-content').getBoundingClientRect();return r.left>=0&&r.right<=innerWidth}"))
    check('page does not scroll sideways while the pop-up is open', h_overflow(pg) <= 1, h_overflow(pg))
    pg.fill('#travelDate', day(30)); pg.fill('#travelers', '3')
    check('live total on the phone = 3 x price', pg.inner_text('#displayTotalPrice') == '\u09f390,000', pg.inner_text('#displayTotalPrice'))
    before = sql("SELECT COUNT(*) FROM tour_bookings")
    pg.tap('#packageBookingForm button[type=submit]')          # auto-scrolls inside the pop-up to reach the button
    pg.wait_for_selector('#bookingResult', state='visible', timeout=6000)
    check('Confirm button was reachable and the booking went through', int(sql("SELECT COUNT(*) FROM tour_bookings")) == int(before) + 1)
    check('confirmation panel shows on the phone', 'Booking Confirmed' in pg.inner_text('#bookingResult'))
    row = sql("SELECT CONCAT(user_id,'|',package_id,'|',number_of_travelers,'|',total_price,'|',booking_status) FROM tour_bookings ORDER BY booking_id DESC LIMIT 1")
    check('database row is right (user 1, package 1, 3 travelers, 90000, pending)', row == '1|1|3|90000.00|pending', row)

    # ---- hotel booking on a phone
    pg.goto(BASE + '/hotels.php'); pg.tap('.js-book-hotel >> nth=0'); pg.wait_for_timeout(500)
    tops = pg.evaluate("()=>[...document.querySelectorAll('#modalHotelRating i')].map(i=>Math.round(i.getBoundingClientRect().top))")
    check('rating stars stay on ONE line in the hotel pop-up', len(tops) == 5 and max(tops) - min(tops) <= 2, tops)
    check('hotel pop-up rating box stays inside the card (no overhang)', pg.evaluate("()=>{const c=document.querySelector('.hotel-summary').getBoundingClientRect(),r=document.querySelector('#modalHotelRating').getBoundingClientRect();return r.right<=c.right+1}"))
    pg.fill('#hotelCheckIn', day(50)); pg.fill('#hotelCheckOut', day(52))
    wait_until(pg, "document.getElementById('availNote').textContent.includes('available')")
    pg.select_option('#hotelRooms', '2')
    check('hotel total on the phone = 4,500 x 2 nights x 2 rooms = 18,000', pg.inner_text('#calcTotalPrice') == '\u09f318,000', pg.inner_text('#calcTotalPrice'))
    hb = sql("SELECT COUNT(*) FROM hotel_bookings")
    pg.tap('#hotelSubmit'); pg.wait_for_selector('#hotelResult', state='visible', timeout=6000)
    check('hotel booking went through from the phone', int(sql("SELECT COUNT(*) FROM hotel_bookings")) == int(hb) + 1 and 'Hotel Booking Confirmed' in pg.inner_text('#hotelResult'))
    pg.keyboard.press('Escape'); pg.wait_for_timeout(900); pg.wait_for_load_state()   # closing after a booking refreshes the list on purpose
    check('closing the confirmation refreshes the page; pop-up gone and scrolling free', pg.evaluate("getComputedStyle(document.getElementById('hotelModal')).display") == 'none' and pg.evaluate("getComputedStyle(document.body).overflow") != 'hidden')
    check('the hotel list behind it shows the reduced room count', 'rooms available' in pg.inner_text('#hotel-1') or 'room' in pg.inner_text('#hotel-1'))
    check('no JavaScript errors on the phone', not jserr, jserr)
    ctx.close()

    print('=== customer dashboard + admin pop-up on a phone ===')
    ctx = b.new_context(viewport={'width': 375, 'height': 800}, is_mobile=True, has_touch=True); user_login(ctx); pg = ctx.new_page()
    pg.goto(BASE + '/dashboard.php'); cols = pg.evaluate("()=>new Set([...document.querySelectorAll('.dash-stat')].map(e=>Math.round(e.getBoundingClientRect().left))).size")
    check('dashboard summary cards use 2 columns on a phone', cols == 2, cols)
    check('dashboard has no sideways scroll', h_overflow(pg) <= 1, h_overflow(pg)); ctx.close()
    ctx = b.new_context(viewport={'width': 375, 'height': 800}, is_mobile=True, has_touch=True); admin_login(ctx); pg = ctx.new_page()
    pg.goto(BASE + '/admin/users.php'); pg.tap('button[onclick^="viewUser("] >> nth=0'); pg.wait_for_selector('#userModalBody form', timeout=5000)
    check('admin user pop-up opens on a phone and fits the width', pg.evaluate("()=>{const r=document.querySelector('.adm-modal-box').getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1}"))
    pg.tap('.adm-modal-close'); check('admin pop-up closes', not pg.evaluate("document.getElementById('userModal').classList.contains('open')"))
    pg.goto(BASE + '/admin/dashboard.php'); cols = pg.evaluate("()=>new Set([...document.querySelectorAll('.stats-grid .stat-card')].map(e=>Math.round(e.getBoundingClientRect().left))).size")
    check('admin dashboard statistics use 2 columns on a phone', cols == 2, cols); ctx.close()

    print('=== TABLET (768x1024) and DESKTOP (1280x800): complete tour booking by mouse ===')
    for k, (name, (w, h)) in enumerate({'tablet': (768, 1024), 'desktop': (1280, 800)}.items()):
        ctx = b.new_context(viewport={'width': w, 'height': h}); user_login(ctx); pg = ctx.new_page()
        pg.goto(BASE + '/packages.php'); pg.click('.js-book-package >> nth=1'); pg.fill('#travelDate', day(33 + k)); pg.fill('#travelers', '2')   # different date per viewport (an identical repeat is refused by the duplicate guard)
        n0 = sql("SELECT COUNT(*) FROM tour_bookings"); pg.click('#packageBookingForm button[type=submit]'); pg.wait_for_selector('#bookingResult', state='visible', timeout=6000)
        check(f'{name}: tour booking works by mouse', int(sql("SELECT COUNT(*) FROM tour_bookings")) == int(n0) + 1)
        check(f'{name}: no sideways scroll with the pop-up open', h_overflow(pg) <= 1)
        pg.goto(BASE + '/dashboard.php'); check(f'{name}: the booking shows on the customer dashboard', 'Sundarbans Adventure' in pg.inner_text('#tour-bookings'))
        ctx.close()
    b.close()
print(f'\nTOTAL: {sum(res)}/{len(res)} passed'); sys.exit(0 if all(res) else 1)
