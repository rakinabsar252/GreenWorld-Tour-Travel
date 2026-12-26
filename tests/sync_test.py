#!/usr/bin/env python3
"""
GREENWorld - Phase 8: Admin <-> Database <-> User-website SYNCHRONIZATION TEST
===============================================================================
Drives the real website over HTTP (real sessions, real forms, real CSRF tokens)
and checks the database directly, to prove that:

  * what the ADMIN changes is what the USER sees, immediately, with no HTML edits
  * what the USER does is what the ADMIN sees, immediately
  * the website has no hard-coded copy of tour / hotel / user / booking data

Usage (website running, database freshly imported from explore_world.sql):
    python3 tests/sync_test.py
Settings (environment variables, all optional):
    EW_BASE   website address            (default http://127.0.0.1:8080)
    EW_MYSQL  mysql client command       (default "mysql -uroot")
    EW_DB     database name              (default explore_world)
Output: docs/sync_results.json + docs/SYNC_TEST_REPORT.md   (exit code 1 on any failure)
"""
import os, re, sys, json, zlib, struct, subprocess, shlex, uuid, glob, platform
import urllib.request, urllib.parse, http.cookiejar, html as H
from datetime import datetime, timedelta, timezone

BASE  = os.environ.get('EW_BASE', 'http://127.0.0.1:8080')
ROOT  = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
MYSQL = shlex.split(os.environ.get('EW_MYSQL', 'mysql -uroot'))
DB    = os.environ.get('EW_DB', 'explore_world')
TZ    = timezone(timedelta(hours=6))                       # the site runs on Asia/Dhaka time
def iso(n): return (datetime.now(TZ).date() + timedelta(days=n)).isoformat()

# ------------------------------------------------------------------ plumbing
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
def actor(): return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect)
def req(op, path, data=None, raw=False):
    body = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
    try: r = op.open(urllib.request.Request(BASE + path, data=body), timeout=60)
    except urllib.error.HTTPError as e: r = e
    b = r.read()
    return r.status, dict(r.headers), (b if raw else b.decode('utf-8', 'replace'))
def jreq(op, path, data=None):
    s, h, b = req(op, path, data)
    try: return json.loads(b)
    except Exception: return {'success': False, 'message': 'non-JSON: ' + b[:120]}
def multipart(op, path, fields, files=None):
    bd = '----ew' + uuid.uuid4().hex; parts = []
    for k, v in fields.items(): parts.append(f'--{bd}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
    for k, (fn, ct, content) in (files or {}).items():
        parts.append(f'--{bd}\r\nContent-Disposition: form-data; name="{k}"; filename="{fn}"\r\nContent-Type: {ct}\r\n\r\n'.encode() + content + b'\r\n')
    r = urllib.request.Request(BASE + path, data=b''.join(parts) + f'--{bd}--\r\n'.encode(), headers={'Content-Type': 'multipart/form-data; boundary=' + bd})
    try: resp = op.open(r, timeout=60)
    except urllib.error.HTTPError as e: resp = e
    return resp.status, dict(resp.headers), resp.read().decode('utf-8', 'replace')
def token(op, path):
    m = re.search(r'name="csrf_token" value="([a-f0-9]+)"', req(op, path)[2]); return m.group(1) if m else ''
def sql(q): return subprocess.run(MYSQL + ['-N', '-B', DB, '-e', q], capture_output=True, text=True).stdout.strip()
def make_png(w, h, rgb):
    raw = b''.join(b'\x00' + bytes(rgb) * w for _ in range(h))
    def ch(t, d): return struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    return b'\x89PNG\r\n\x1a\n' + ch(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + ch(b'IDAT', zlib.compress(raw)) + ch(b'IEND', b'')
def txt(s): return re.sub(r'\s+', ' ', H.unescape(re.sub(r'<[^>]+>', ' ', s))).strip()
def num(s): return float(re.sub(r'[^0-9.]', '', s) or 0)
def taka(n): return '\u09f3{:,.0f}'.format(n) if float(n) == int(n) else '\u09f3{:,.2f}'.format(n)

# ------------------------------------------------------------------ report
SCEN = []; CUR = None
def scenario(code, title, desc):
    global CUR
    CUR = {'code': code, 'title': title, 'desc': desc, 'steps': []}; SCEN.append(CUR)
    print(f'\n=== {code}. {title} ===')
def step(action, expected, fn):
    try: ok, observed = fn()
    except Exception as e: ok, observed = False, f'ERROR: {e!r}'
    if isinstance(observed, dict):      # readable: 'a: \u2713; b: \u2717'
        observed = '; '.join(f"{k}: {'\u2713' if v is True else '\u2717' if v is False else v}" for k, v in observed.items())
    observed = re.sub(r"\{((?:'[^']*': (?:True|False)(?:, )?)+)\}",
                      lambda m: '; '.join(f"{k}: {'\u2713' if v == 'True' else '\u2717'}" for k, v in re.findall(r"'([^']*)': (True|False)", m.group(1))), str(observed))
    observed = re.sub(r'\bTrue\b', 'yes', re.sub(r'\bFalse\b', 'no', observed))
    sid = f"{CUR['code']}.{len(CUR['steps']) + 1}"
    CUR['steps'].append({'id': sid, 'action': action, 'expected': expected, 'observed': str(observed), 'ok': bool(ok)})
    print(('PASS' if ok else 'FAIL'), '-', sid, action, ('' if ok else '\n        expected: ' + expected + '\n        observed: ' + str(observed)[:300]))

# ------------------------------------------------------------------ page readers
def cards(b, kind):
    p = re.split(r'<div class="%s-card" id="%s-(\d+)">' % (kind, kind), b)
    return {int(p[i]): p[i + 1].split('</section>')[0] for i in range(1, len(p), 2)}
def pkg_line(pid, op=None):
    """what a visitor reads on packages.php:  'Title - price - N Slots'"""
    c = cards(req(op or anon, '/packages.php')[2], 'package').get(pid)
    if c is None: return None, ''
    title = txt(re.search(r'<h3>(.*?)</h3>', c, re.S).group(1))
    price = re.search(r'class="price">\s*(\u09f3[\d,\.]+)', c).group(1)
    st = txt(re.search(r'<div class="slots[^"]*">(.*?)</div>', c, re.S).group(1))
    n = int(re.search(r'\d+', st).group(0)) if re.search(r'\d', st) else 0
    return f'{title} \u2013 {price} \u2013 {n} Slots', c
def hotel_line(hid, qs='', op=None):
    c = cards(req(op or anon, '/hotels.php' + qs)[2], 'hotel').get(hid)
    if c is None: return None, ''
    title = txt(re.search(r'<h3>(.*?)</h3>', c, re.S).group(1))
    price = re.search(r'class="price">\s*(\u09f3[\d,\.]+)', c).group(1)
    st = txt(re.search(r'<div class="rooms-left[^"]*">(.*?)</div>', c, re.S).group(1))
    n = int(re.search(r'\d+', st).group(0)) if re.search(r'\d', st) else 0
    return f'{title} \u2013 {price} \u2013 {n} Rooms', c
def pkg_ids(qs, op=None): return list(cards(req(op or anon, '/packages.php?' + qs)[2], 'package'))
def hotel_ids(qs, op=None): return list(cards(req(op or anon, '/hotels.php?' + qs)[2], 'hotel'))
def admin_row(html, rid):
    m = re.search(r'<tr>\s*<td>#%d</td>(.*?)</tr>' % rid, html, re.S)
    return [txt(c) for c in re.findall(r'<td[^>]*>(.*?)</td>', m.group(1), re.S)] if m else None
def db_stats():
    q = lambda s: sql(s)
    return {'users': int(q("SELECT COUNT(*) FROM users")), 'packages': int(q("SELECT COUNT(*) FROM packages")), 'hotels': int(q("SELECT COUNT(*) FROM hotels")),
            'tour': int(q("SELECT COUNT(*) FROM tour_bookings")), 'hotel': int(q("SELECT COUNT(*) FROM hotel_bookings")),
            **{st: int(q(f"SELECT (SELECT COUNT(*) FROM tour_bookings WHERE booking_status='{st}')+(SELECT COUNT(*) FROM hotel_bookings WHERE booking_status='{st}')")) for st in ('pending', 'confirmed', 'cancelled')},
            'revenue': float(q("SELECT (SELECT COALESCE(SUM(total_price),0) FROM tour_bookings WHERE booking_status<>'cancelled')+(SELECT COALESCE(SUM(total_price),0) FROM hotel_bookings WHERE booking_status<>'cancelled')"))}
def admin_stats():
    b = req(adm, '/admin/dashboard.php')[2]
    g = lambda label: re.search(r'<h3>([^<]*)</h3>\s*<p>' + re.escape(label), b).group(1)
    return {'users': int(g('Total Users').replace(',', '')), 'packages': int(g('Tour Packages').replace(',', '')), 'hotels': int(g('Hotels').replace(',', '')),
            'tour': int(g('Tour Bookings').replace(',', '')), 'hotel': int(g('Hotel Bookings').replace(',', '')),
            'pending': int(g('Pending Bookings').replace(',', '')), 'confirmed': int(g('Confirmed Bookings').replace(',', '')),
            'cancelled': int(g('Cancelled Bookings').replace(',', '')), 'revenue': num(g('Total Revenue'))}
def checkpoint():
    a, d = admin_stats(), db_stats()
    names = {'users': 'users', 'packages': 'packages', 'hotels': 'hotels', 'tour': 'tour bookings', 'hotel': 'hotel bookings', 'pending': 'pending', 'confirmed': 'confirmed', 'cancelled': 'cancelled'}
    line = ', '.join(f'{names[k]} {a[k]}' for k in names) + f', revenue \u09f3{a["revenue"]:,.2f}'
    return a == d, ('All 9 dashboard statistics equal the MySQL counts: ' + line) if a == d else f'MISMATCH dashboard={a} | database={d}'

# ------------------------------------------------------------------ actors
anon, adm = actor(), actor()
def login_user(email, pw):
    a = actor(); t = token(a, '/login.php'); jreq(a, '/php/user_login.php', {'email': email, 'password': pw, 'csrf_token': t}); return a
def register(name, email, phone='01811112222'):
    a = actor(); t = token(a, '/register.php')
    r = jreq(a, '/php/user_register.php', {'full_name': name, 'email': email, 'phone': phone, 'address': 'Dhaka', 'password': 'Secret123', 'confirm_password': 'Secret123', 'csrf_token': t})
    assert r.get('success'), r
    return a
def admin_login(u='admin', p='Admin@123'):
    a = actor(); t = token(a, '/admin/admin_login.php'); req(a, '/admin/admin_login.php', {'username': u, 'password': p, 'csrf_token': t}); return a
adm = admin_login(); AT = token(adm, '/admin/dashboard.php')
def tok(op): return token(op, '/dashboard.php')
def book_tour(op, pid, n, day):  return jreq(op, '/php/booking.php', {'csrf_token': tok(op), 'package_id': pid, 'travelers': n, 'travel_date': iso(day)})
def book_hotel(op, hid, rooms, d1, d2): return jreq(op, '/php/hotel_booking.php', {'csrf_token': tok(op), 'hotel_id': hid, 'rooms': rooms, 'guests': rooms, 'check_in': iso(d1), 'check_out': iso(d2)})
def status_set(typ, bid, st): req(adm, '/admin/update_booking_status.php', {'type': typ, 'id': bid, 'status': st, 'return': 'dashboard.php', 'csrf_token': AT})

PKG = {}   # current admin form state of the package under test
def pkg_save(pid=None, **ch):
    if pid:   # a freshly opened edit form shows the live slot count, and remembers it as 'slots_seen'
        cur = sql(f"SELECT available_slots FROM packages WHERE package_id={pid}")
        PKG['available_slots'] = cur
        PKG['slots_seen'] = ch.pop('slots_seen', cur)
    PKG.update(ch)
    d = {**PKG, 'csrf_token': AT}
    if pid: d.update(update_package=1, package_id=pid)
    else: d.update(add_package=1)
    return req(adm, '/admin/packages.php', d)
HOT = {}
def hotel_save(hid=None, **ch):
    HOT.update(ch)
    d = {**HOT, 'csrf_token': AT}
    if hid: d.update(update_hotel=1, hotel_id=hid)
    else: d.update(add_hotel=1)
    return req(adm, '/admin/hotels.php', d)

demo = login_user('demo@greenworld.com', 'User@123')
buyer = register('Sync Buyer', 'sync.buyer@example.com')

# ====================================================================================
scenario('S1', 'Tour package: Admin \u2192 Database \u2192 User website',
         'The administrator manages a package ("Saint Martin Tour Package") only through the Admin Panel. Every step checks what a visitor or logged-in customer then sees, with no HTML edited and no cache cleared.')
PKG.update(title='Saint Martin Tour Package', destination='Saint Martin Island, Bangladesh', duration='2 Days 1 Night', price='8500', original_price='',
           available_slots='20', start_date=iso(7), end_date=iso(365), description='Coral island getaway with snorkeling and beach camping.',
           highlights='Snorkeling,Beach camping', image='', status='active')
png1 = make_png(60, 40, (30, 120, 90))
d = {**PKG, 'add_package': 1, 'csrf_token': AT}
multipart(adm, '/admin/packages.php', d, {'image_file': ('saint.png', 'image/png', png1)})
PID = int(sql("SELECT package_id FROM packages WHERE title='Saint Martin Tour Package'") or 0)
step('Admin adds the package in Admin Panel \u2192 Packages \u2192 Add (price \u09f38,500, 20 slots, uploaded image)',
     'A row appears in the database with exactly these values',
     lambda: (sql(f"SELECT CONCAT(title,'|',price,'|',available_slots,'|',status) FROM packages WHERE package_id={PID}") == 'Saint Martin Tour Package|8500.00|20|active',
              sql(f"SELECT CONCAT(package_id,': ',title,' | price ',price,' | slots ',available_slots,' | ',status) FROM packages WHERE package_id={PID}")))
step('A visitor opens User Website \u2192 Tour Packages', 'Shows exactly: "Saint Martin Tour Package \u2013 \u09f38,500 \u2013 20 Slots"',
     lambda: (pkg_line(PID)[0] == 'Saint Martin Tour Package \u2013 \u09f38,500 \u2013 20 Slots', pkg_line(PID)[0]))
def _s1_3():
    line, c = pkg_line(PID); img = sql(f"SELECT image FROM packages WHERE package_id={PID}")
    served = req(anon, '/' + img, raw=True)
    ok = ('Saint Martin Island, Bangladesh' in c and '2 Days 1 Night' in c and 'Coral island getaway' in c and f'src="{img}"' in c and served[0] == 200 and served[1].get('Content-Type', '').startswith('image/'))
    return ok, f'destination, duration, description shown; image {img} served as {served[1].get("Content-Type")}'
step('Same card shows the other fields', 'Destination, duration, description, travel window and the uploaded image (served by the website)', _s1_3)
def _s1_4():
    b = req(demo, '/packages.php')[2]; c = cards(b, 'package')[PID]
    return (f'data-id="{PID}"' in c and 'data-price="8500.00"' in c and 'data-slots="20"' in c), re.search(r'<button type="button" class="btn-secondary js-book-package"(.*?)>', c, re.S).group(1).split('data-duration')[0].strip()
step('A logged-in customer looks at the Book Now button', 'The button carries the database ID, price and slots (this is what the booking form receives)', _s1_4)
def _s1_5():
    r = {'by destination': PID in pkg_ids('q=Saint+Martin+Island'), 'price \u2264 9000': PID in pkg_ids('max_price=9000'),
         'price \u2265 9500 (must exclude)': PID not in pkg_ids('min_price=9500'), 'duration 1-2 days': PID in pkg_ids('duration=short')}
    return all(r.values()), r
step('Visitor uses search and filters', 'The new package is found by destination, by price range and by duration', _s1_5)
def _s1_6():
    r = book_tour(buyer, PID, 2, 30); line = pkg_line(PID)[0]
    return (r.get('success') and r['details']['total'] == 17000 and line == 'Saint Martin Tour Package \u2013 \u09f38,500 \u2013 18 Slots'), f'booking total {r.get("details", {}).get("total")}; site now shows: {line}'
step('Customer "Sync Buyer" books 2 travelers', 'Total = 8,500 \u00d7 2 = \u09f317,000 and the site immediately shows 18 slots', _s1_6)
BOOK1 = sql(f"SELECT booking_id FROM tour_bookings WHERE package_id={PID} ORDER BY booking_id DESC LIMIT 1")
def _s1_7():
    pkg_save(PID, price='9000'); line, c = pkg_line(PID)
    return (line == 'Saint Martin Tour Package \u2013 \u09f39,000 \u2013 18 Slots' and '\u09f38,500' not in c and sql(f"SELECT price FROM packages WHERE package_id={PID}") == '9000.00'), line
step('Admin edits the price \u09f38,500 \u2192 \u09f39,000 (nothing else touched)', 'The very next page load shows "\u2026 \u2013 \u09f39,000 \u2013 18 Slots"; \u09f38,500 is gone',  _s1_7)
def _s1_8():
    r = book_tour(demo, PID, 2, 31); dash = req(buyer, '/dashboard.php')[2]
    old = admin_row(req(adm, '/admin/tour_bookings.php?q=' + BOOK1)[2], int(BOOK1))
    return (r.get('success') and r['details']['total'] == 18000 and '\u09f317,000' in dash and old and '\u09f317,000' in old[4]), f'new booking {r.get("details", {}).get("total")} (9,000\u00d72); old booking still {old[4] if old else None} in admin list'
step('A second customer books after the price change; the first customer\'s booking is checked', 'New booking uses \u09f39,000 (=\u09f318,000 for 2). The earlier booking keeps \u09f317,000 on the customer dashboard and in the admin list', _s1_8)
def _s1_9():
    pkg_save(PID, available_slots='3'); a = pkg_line(PID)[1]
    pkg_save(PID, available_slots='0'); line, c = pkg_line(PID); r = book_tour(buyer, PID, 1, 40)
    ok = ('Only 3 slots left!' in a and 'Sold out' in c and 'disabled' in c and not r.get('success'))
    return ok, f'3 slots \u2192 "Only 3 slots left!"; 0 slots \u2192 "{txt(re.search(chr(34)+"slots none"+chr(34)+".*?</div>", c, re.S).group(0))}", button disabled, booking refused: "{r.get("message")}"'
step('Admin changes available slots to 3, then 0', '3 \u2192 "Only 3 slots left!"; 0 \u2192 "Sold out", Book button disabled, and the server refuses a booking', _s1_9)
pkg_save(PID, available_slots='12')
def _s1_9b():
    pkg_save(PID, available_slots='12')                       # admin has just set 12 seats; the edit form shows 12
    r = book_tour(buyer, PID, 2, 42)                          # ...a customer books 2 seats while the form is still open
    after_booking = int(sql(f"SELECT available_slots FROM packages WHERE package_id={PID}"))
    pkg_save(PID, price='9000', available_slots='12', slots_seen='12')   # admin saves ONLY a price change from the old form
    kept = int(sql(f"SELECT available_slots FROM packages WHERE package_id={PID}"))
    pkg_save(PID, available_slots='15', slots_seen='12')      # admin deliberately types a new slot count
    changed = int(sql(f"SELECT available_slots FROM packages WHERE package_id={PID}"))
    pkg_save(PID, available_slots='12')
    return (r.get('success') and after_booking == 10 and kept == 10 and changed == 15), f'12 seats \u2192 customer books 2 \u2192 {after_booking}; price-only save from the stale form keeps {kept} (not reset to 12); deliberately typing 15 sets {changed}'
step('Admin saves an edit form that was opened BEFORE a customer booked (only the price changed)', 'The live slot count is kept (customers\' seats are not given away again); typing a new slot number still works', _s1_9b)
def _s1_10():
    pkg_save(PID, duration='6 Days 5 Nights', destination='Teknaf Jetty, Bangladesh')
    r = {'leaves 1-2 days filter': PID not in pkg_ids('duration=short'), 'enters 5+ days filter': PID in pkg_ids('duration=long'),
         'found by NEW destination': PID in pkg_ids('q=Teknaf'), 'old destination text no longer matches': PID not in pkg_ids('q=Saint+Martin+Island')}
    return all(r.values()), r
step('Admin edits duration (\u2192 6 Days 5 Nights) and destination (\u2192 Teknaf Jetty)', 'Search and the duration filter follow the new values immediately', _s1_10)
def _s1_11():
    pkg_save(PID, start_date=iso(-30), end_date=iso(-1)); line, c = pkg_line(PID); r = book_tour(buyer, PID, 1, 50)
    pkg_save(PID, start_date=iso(7), end_date=iso(365))
    return ('Booking closed' in c and 'disabled' in c and not r.get('success')), f'card says "Booking closed", button disabled; booking refused: "{r.get("message")}"'
step('Admin moves the travel window into the past', 'Card shows "Booking closed" with a disabled button and the server refuses bookings (then the window is restored)', _s1_11)
def _s1_12():
    pkg_save(PID, status='inactive'); b = req(anon, '/index.php')[2]; r = book_tour(buyer, PID, 1, 41); dash = req(buyer, '/dashboard.php')[2]
    gone = {'listing': PID not in pkg_ids(''), 'search': PID not in pkg_ids('q=Teknaf'), 'home page': 'Saint Martin Tour Package' not in b, 'booking refused': not r.get('success')}
    return (all(gone.values()) and 'Saint Martin Tour Package' in dash), f'{gone}; customer dashboard still lists the old booking'
step('Admin sets the package to Inactive', 'It disappears from the listing, search and home page; booking is refused; existing bookings stay visible to their owners', _s1_12)
def _s1_13():
    pkg_save(PID, status='active'); line = pkg_line(PID)[0]
    return line == 'Saint Martin Tour Package \u2013 \u09f39,000 \u2013 12 Slots', line
step('Admin sets it back to Active', 'It returns with all the latest values (\u09f39,000, 12 slots)', _s1_13)
def _s1_14():
    req(adm, '/admin/packages.php', {'delete_package': 1, 'package_id': PID, 'csrf_token': AT})
    fl = re.search(r'class="flash-message"[^>]*>(.*?)</div>', req(adm, '/admin/packages.php')[2], re.S)
    return (sql(f"SELECT COUNT(*) FROM packages WHERE package_id={PID}") == '1' and PID in pkg_ids('')), txt(fl.group(1)) if fl else 'no message'
step('Admin tries to delete the package while it has bookings', 'Refused by the database rules: the package stays in the database and on the website', _s1_14)
def _s1_15():
    t = {**PKG, 'title': 'Temp Sync Package', 'add_package': 1, 'csrf_token': AT, 'destination': 'Nowhere Temp'}
    multipart(adm, '/admin/packages.php', t, {'image_file': ('t.png', 'image/png', make_png(20, 20, (200, 50, 50)))})
    tid = int(sql("SELECT package_id FROM packages WHERE title='Temp Sync Package'")); img = sql(f"SELECT image FROM packages WHERE package_id={tid}")
    shown = tid in pkg_ids('q=Nowhere'); had_file = os.path.exists(f'{ROOT}/{img}')
    req(adm, '/admin/packages.php', {'delete_package': 1, 'package_id': tid, 'csrf_token': AT})
    gone = {'database': sql(f"SELECT COUNT(*) FROM packages WHERE package_id={tid}") == '0', 'listing': tid not in pkg_ids(''), 'search': tid not in pkg_ids('q=Nowhere'), 'image file removed': not os.path.exists(f'{ROOT}/{img}')}
    return (shown and had_file and all(gone.values())), f'visible before delete: {shown}; after delete: {gone}'
step('Admin adds then deletes a package that has no bookings', 'It appears at once, and after deletion it is gone from the database, listing, search and the disk', _s1_15)
step('Checkpoint: admin dashboard numbers equal the database', 'Every dashboard statistic equals the value counted directly in MySQL', checkpoint)

# ====================================================================================
scenario('S2', 'Hotel: Admin \u2192 Database \u2192 User website',
         'Same test for hotels ("Saint Martin Beach Hotel"), including date-aware room availability.')
HOT.update(hotel_name='Saint Martin Beach Hotel', location='Saint Martin Island', description='Beach hotel with sea view.', room_type='Deluxe',
           price_per_night='4000', available_rooms='5', rating='4.3', reviews_count='12', facilities='WiFi,Pool,Spa', image='', status='active')
multipart(adm, '/admin/hotels.php', {**HOT, 'add_hotel': 1, 'csrf_token': AT}, {'image_file': ('h.png', 'image/png', make_png(60, 40, (40, 90, 160)))})
HID = int(sql("SELECT hotel_id FROM hotels WHERE hotel_name='Saint Martin Beach Hotel'") or 0)
step('Admin adds the hotel in Admin Panel \u2192 Hotels (\u09f34,000/night, 5 rooms, uploaded image)', 'A row appears in the database with exactly these values',
     lambda: (sql(f"SELECT CONCAT(hotel_name,'|',price_per_night,'|',available_rooms,'|',room_type,'|',status) FROM hotels WHERE hotel_id={HID}") == 'Saint Martin Beach Hotel|4000.00|5|Deluxe|active',
              sql(f"SELECT CONCAT(hotel_id,': ',hotel_name,' | ',price_per_night,'/night | rooms ',available_rooms,' | ',room_type) FROM hotels WHERE hotel_id={HID}")))
step('A visitor opens User Website \u2192 Hotels', 'Shows exactly: "Saint Martin Beach Hotel \u2013 \u09f34,000 \u2013 5 Rooms"',
     lambda: (hotel_line(HID)[0] == 'Saint Martin Beach Hotel \u2013 \u09f34,000 \u2013 5 Rooms', hotel_line(HID)[0]))
def _s2_3():
    line, c = hotel_line(HID); img = sql(f"SELECT image FROM hotels WHERE hotel_id={HID}"); served = req(anon, '/' + img, raw=True)
    ok = ('Saint Martin Island' in c and 'Deluxe' in c and 'Pool' in c and 'Spa' in c and '4.3 (12)' in c and f'src="{img}"' in c and served[0] == 200)
    return ok, f'location, room type, facilities (WiFi/Pool/Spa), rating 4.3 (12) and image {img} shown'
step('Same card shows the other fields', 'Location, room type, facilities, rating and the uploaded image', _s2_3)
def _s2_4():
    r = {'search by location': HID in hotel_ids('q=Saint+Martin'), 'room type Deluxe': HID in hotel_ids('room_type=Deluxe'),
         'facilities Pool+Spa': HID in hotel_ids('facilities[]=Pool&facilities[]=Spa'), 'rating 4+': HID in hotel_ids('min_rating=4'),
         'rating 4.5+ (must exclude)': HID not in hotel_ids('min_rating=4.5'), 'price \u2264 4200': HID in hotel_ids('max_price=4200'), 'price \u2264 3000 (must exclude)': HID not in hotel_ids('max_price=3000')}
    return all(r.values()), r
step('Visitor uses search and filters', 'Found by location, room type, facilities, rating and price; excluded when it does not match', _s2_4)
D1, D2 = 60, 62
def _s2_5():
    a = json_av = jreq(anon, f'/php/hotel_availability.php?hotel_id={HID}&check_in={iso(D1)}&check_out={iso(D2)}')
    return (a.get('free_rooms') == 5 and a.get('price_per_night') == 4000 and a.get('nights') == 2), a
step('The booking form asks for availability for 2 nights', 'Reports 5 free rooms, \u09f34,000/night, 2 nights (straight from the database)', _s2_5)
def _s2_6():
    r = book_hotel(buyer, HID, 2, D1, D2); a = jreq(anon, f'/php/hotel_availability.php?hotel_id={HID}&check_in={iso(D1)}&check_out={iso(D2)}')
    line = hotel_line(HID, f'?check_in={iso(D1)}&check_out={iso(D2)}&guests=2')[0]
    return (r.get('success') and r['details']['total'] == 16000 and a['free_rooms'] == 3 and line.endswith('3 Rooms')), f'total {r.get("details", {}).get("total")}; free rooms {a.get("free_rooms")}; site for those dates: {line}'
step('Customer "Sync Buyer" books 2 rooms for 2 nights', 'Total = 4,000 \u00d7 2 nights \u00d7 2 rooms = \u09f316,000; the site then shows 3 free rooms for those dates', _s2_6)
HB1 = sql(f"SELECT hotel_booking_id FROM hotel_bookings WHERE hotel_id={HID} ORDER BY hotel_booking_id DESC LIMIT 1")
def _s2_7():
    hotel_save(HID, price_per_night='4500'); line, c = hotel_line(HID); a = jreq(anon, f'/php/hotel_availability.php?hotel_id={HID}&check_in={iso(D1)}&check_out={iso(D2)}')
    return (line == 'Saint Martin Beach Hotel \u2013 \u09f34,500 \u2013 5 Rooms' and '\u09f34,000' not in c and a['price_per_night'] == 4500 and 'data-price="4500.00"' in req(demo, '/hotels.php')[2]), line
step('Admin edits the price \u09f34,000 \u2192 \u09f34,500', 'Listing, availability service and the booking form all show \u09f34,500 immediately', _s2_7)
def _s2_8():
    r = book_hotel(demo, HID, 1, D1, D2); dash = req(buyer, '/dashboard.php')[2]; old = admin_row(req(adm, '/admin/hotel_bookings.php?q=' + HB1)[2], int(HB1))
    return (r.get('success') and r['details']['total'] == 9000 and '\u09f316,000' in dash and old and '\u09f316,000' in old[6]), f'new booking {r.get("details", {}).get("total")} (4,500\u00d72\u00d71); old booking still {old[6] if old else None}'
step('Another customer books after the change; the first booking is checked', 'New booking uses \u09f34,500; the earlier booking keeps \u09f316,000 on the dashboard and in the admin list', _s2_8)
def _s2_9():
    hotel_save(HID, available_rooms='3')
    with_dates = jreq(anon, f'/php/hotel_availability.php?hotel_id={HID}&check_in={iso(D1)}&check_out={iso(D2)}')['free_rooms']
    hidden = HID not in hotel_ids(f'check_in={iso(D1)}&check_out={iso(D2)}&guests=2'); plain = hotel_line(HID)[0]
    hotel_save(HID, available_rooms='0'); sold = hotel_line(HID)[1]
    hotel_save(HID, available_rooms='6')
    return (with_dates == 0 and hidden and plain.endswith('3 Rooms') and 'Sold out' in sold and 'disabled' in sold), f'capacity 3 with 3 rooms already booked \u2192 free for those dates = {with_dates}, hotel hidden when searching those dates = {hidden}; without dates site shows "{plain}"; capacity 0 \u2192 "Sold out" (disabled)'
step('Admin lowers room capacity to 3 (already fully booked for those dates), then 0, then 6', 'Date-based availability follows at once: hidden for the booked dates, "Sold out" at capacity 0', _s2_9)
def _s2_10():
    hotel_save(HID, facilities='WiFi,Gym', room_type='Suite', location='Teknaf Beach', rating='4.8', hotel_name='Saint Martin Beach Resort')
    line, c = hotel_line(HID); dash = req(buyer, '/dashboard.php')[2]
    r = {'Spa filter now excludes': HID not in hotel_ids('facilities[]=Spa'), 'Gym filter includes': HID in hotel_ids('facilities[]=Gym'), 'room type Suite': HID in hotel_ids('room_type=Suite'),
         'room type Deluxe excludes': HID not in hotel_ids('room_type=Deluxe'), 'new location': HID in hotel_ids('q=Teknaf'), 'rating 4.5+ includes': HID in hotel_ids('min_rating=4.5'),
         'card shows new name': 'Saint Martin Beach Resort' in c and 'Pool' not in c, 'customer dashboard shows renamed hotel': 'Saint Martin Beach Resort' in dash}
    return all(r.values()), r
step('Admin edits facilities, room type, location, rating and the hotel name', 'Filters, search, the card AND the existing bookings on customer dashboards follow the new values', _s2_10)
def _s2_11():
    old = sql(f"SELECT image FROM hotels WHERE hotel_id={HID}")
    multipart(adm, '/admin/hotels.php', {**HOT, 'update_hotel': 1, 'hotel_id': HID, 'csrf_token': AT}, {'image_file': ('h2.png', 'image/png', make_png(60, 40, (160, 90, 40)))})
    new = sql(f"SELECT image FROM hotels WHERE hotel_id={HID}"); c = hotel_line(HID)[1]
    return (new != old and f'src="{new}"' in c and not os.path.exists(f'{ROOT}/{old}') and req(anon, '/' + new, raw=True)[0] == 200), f'{old} \u2192 {new}; old file deleted from disk'
step('Admin uploads a different hotel image', 'The listing shows the new image; the old file is removed from the server', _s2_11)
def _s2_12():
    hotel_save(HID, status='inactive'); r = book_hotel(buyer, HID, 1, 90, 91); dash = req(buyer, '/dashboard.php')[2]; a = jreq(anon, f'/php/hotel_availability.php?hotel_id={HID}&check_in={iso(D1)}&check_out={iso(D2)}')
    gone = {'listing': HID not in hotel_ids(''), 'search': HID not in hotel_ids('q=Teknaf'), 'booking refused': not r.get('success'), 'availability refused': not a.get('success')}
    hotel_save(HID, status='active')
    return (all(gone.values()) and 'Saint Martin Beach Resort' in dash and HID in hotel_ids('')), f'{gone}; customer dashboard still lists the booking; Active again \u2192 back on the site'
step('Admin sets the hotel to Inactive, then Active again', 'Hidden everywhere and unbookable while Inactive (old bookings stay visible); returns when Active', _s2_12)
def _s2_13():
    req(adm, '/admin/hotels.php', {'delete_hotel': 1, 'hotel_id': HID, 'csrf_token': AT})
    return (sql(f"SELECT COUNT(*) FROM hotels WHERE hotel_id={HID}") == '1' and HID in hotel_ids('')), 'hotel still in database and on the site'
step('Admin tries to delete the hotel while it has bookings', 'Refused: the hotel stays in the database and on the website', _s2_13)
def _s2_14():
    multipart(adm, '/admin/hotels.php', {**HOT, 'hotel_name': 'Temp Sync Hotel', 'location': 'Nowhere Temp', 'add_hotel': 1, 'csrf_token': AT}, {'image_file': ('t.png', 'image/png', make_png(20, 20, (200, 50, 50)))})
    tid = int(sql("SELECT hotel_id FROM hotels WHERE hotel_name='Temp Sync Hotel'")); img = sql(f"SELECT image FROM hotels WHERE hotel_id={tid}")
    shown = tid in hotel_ids('q=Nowhere'); had = os.path.exists(f'{ROOT}/{img}')
    req(adm, '/admin/hotels.php', {'delete_hotel': 1, 'hotel_id': tid, 'csrf_token': AT})
    gone = {'database': sql(f"SELECT COUNT(*) FROM hotels WHERE hotel_id={tid}") == '0', 'listing': tid not in hotel_ids(''), 'search': tid not in hotel_ids('q=Nowhere'), 'image file removed': not os.path.exists(f'{ROOT}/{img}')}
    return (shown and had and all(gone.values())), f'visible before delete: {shown}; after delete: {gone}'
step('Admin adds then deletes a hotel that has no bookings', 'It appears at once; after deletion it is gone from the database, listing, search and the disk', _s2_14)
step('Checkpoint: admin dashboard numbers equal the database', 'Every dashboard statistic equals the value counted directly in MySQL', checkpoint)

# ====================================================================================
scenario('S3', 'Customer accounts: Admin \u2192 Database \u2192 User website',
         'The administrator edits and deactivates a customer account; the customer experiences the change on the very next request.')
BUID = int(sql("SELECT user_id FROM users WHERE email='sync.buyer@example.com'"))
def _s3_1():
    req(adm, '/admin/users.php', {'update_user': 1, 'user_id': BUID, 'name': 'Sync Buyer Renamed', 'email': 'sync.buyer@example.com', 'phone': '01999990000', 'address': 'Edited By Admin 7', 'status': 'active', 'csrf_token': AT})
    dash = req(buyer, '/dashboard.php')[2]
    return all(x in dash for x in ['Sync Buyer Renamed', '01999990000', 'Edited By Admin 7']), 'customer dashboard now shows the new name, phone and address'
step('Admin edits the customer\'s name, phone and address (Admin \u2192 Users \u2192 View)', 'The customer\'s own dashboard shows the new details on the next page load', _s3_1)
def _s3_2():
    req(adm, '/admin/users.php', {'user_id': BUID, 'action': 'deactivate', 'csrf_token': AT})
    s, h, _ = req(buyer, '/dashboard.php'); t = token(actor(), '/login.php'); a = actor(); t = token(a, '/login.php')
    r = jreq(a, '/php/user_login.php', {'email': 'sync.buyer@example.com', 'password': 'Secret123', 'csrf_token': t})
    return (s == 302 and not r.get('success') and 'deactivated' in r.get('message', '')), f'logged-in customer redirected (HTTP {s}); new login says: "{r.get("message")}"'
step('Admin deactivates the customer', 'The customer is logged out at the next click and cannot log in again', _s3_2)
def _s3_3():
    req(adm, '/admin/users.php', {'user_id': BUID, 'action': 'activate', 'csrf_token': AT})
    global buyer; buyer = login_user('sync.buyer@example.com', 'Secret123'); s, h, b = req(buyer, '/dashboard.php')
    return s == 200 and 'Sync Buyer Renamed' in b, f'HTTP {s}, dashboard shows the renamed account'
step('Admin re-activates the customer', 'The customer can log in again with the same password', _s3_3)
req(adm, '/admin/users.php', {'update_user': 1, 'user_id': BUID, 'name': 'Sync Buyer Renamed', 'email': 'buyer.new@example.com', 'phone': '01999990000', 'address': 'Edited By Admin 7', 'status': 'active', 'csrf_token': AT})
a_new = actor(); r_new = jreq(a_new, '/php/user_login.php', {'email': 'buyer.new@example.com', 'password': 'Secret123', 'csrf_token': token(a_new, '/login.php')})
a_old = actor(); r_old = jreq(a_old, '/php/user_login.php', {'email': 'sync.buyer@example.com', 'password': 'Secret123', 'csrf_token': token(a_old, '/login.php')})
step('Admin changes the customer\'s email address (sync.buyer@ \u2192 buyer.new@)', 'Login works with the NEW email and fails with the OLD one',
     lambda: (r_new.get('success') and not r_old.get('success'), f'new email login: {r_new.get("success")}; old email login: {r_old.get("success")} ("{r_old.get("message")}")'))
buyer = a_new

# ====================================================================================
scenario('S4', 'Booking status: Admin \u2192 Database \u2192 User website',
         'The administrator moves the customer\'s bookings through Confirmed \u2192 Completed \u2192 Cancelled; the customer dashboard, remaining slots and room availability follow.')
tb = int(BOOK1); hb = int(HB1)
def _slots(): return int(sql(f"SELECT available_slots FROM packages WHERE package_id={PID}"))
def _s4_1():
    status_set('tour', tb, 'confirmed'); status_set('hotel', hb, 'confirmed'); dash = req(buyer, '/dashboard.php')[2]
    sts = {b: sql(f"SELECT booking_status FROM {t} WHERE {k}={i}") for b, (t, k, i) in {'tour': ('tour_bookings', 'booking_id', tb), 'hotel': ('hotel_bookings', 'hotel_booking_id', hb)}.items()}
    return (dash.count('badge-confirmed') == 2 and dash.count('badge-pending') == 1 and sts == {'tour': 'confirmed', 'hotel': 'confirmed'}), f'customer dashboard: {dash.count("badge-confirmed")} Confirmed (the two bookings the admin confirmed) and {dash.count("badge-pending")} Pending (the separate booking from step S1.10, untouched)'
step('Admin confirms the tour booking and the hotel booking (the customer also has a third, untouched booking)', 'Exactly those two bookings become Confirmed on the customer dashboard; the untouched booking stays Pending', _s4_1)
def _s4_2():
    s0 = _slots(); status_set('tour', tb, 'completed'); dash = req(buyer, '/dashboard.php')[2]
    return ('badge-completed' in dash and _slots() == s0), f'Completed badge shown; slots unchanged ({s0} \u2192 {_slots()})'
step('Admin marks the tour Completed', 'Customer sees Completed; the seats stay taken (the trip has happened)', _s4_2)
def _s4_3():
    s0 = _slots(); status_set('tour', tb, 'cancelled'); dash = req(buyer, '/dashboard.php')[2]; line = pkg_line(PID)[0]
    return ('badge-cancelled' in dash and _slots() == s0 + 2 and line.endswith(f'{s0 + 2} Slots')), f'seats returned (+2): website now shows "{line}"; customer total excludes the cancelled \u09f317,000'
step('Admin cancels the 2-traveler tour booking', 'Customer sees Cancelled; the 2 seats are returned and the public website shows the higher slot count', _s4_3)
def _s4_4():
    before = jreq(anon, f'/php/hotel_availability.php?hotel_id={HID}&check_in={iso(D1)}&check_out={iso(D2)}')['free_rooms']
    status_set('hotel', hb, 'cancelled'); after = jreq(anon, f'/php/hotel_availability.php?hotel_id={HID}&check_in={iso(D1)}&check_out={iso(D2)}')['free_rooms']
    return after == before + 2, f'free rooms for those dates {before} \u2192 {after} (+2 rooms returned)'
step('Admin cancels the 2-room hotel booking', 'Those 2 rooms are free again for the booked dates (visible to every visitor)', _s4_4)
def _s4_5():
    dash = req(buyer, '/dashboard.php')[2]; demo_dash = req(demo, '/dashboard.php')[2]
    tot = num(re.search(r'<h3>(\u09f3[\d,\.]+)</h3><p>Total Booking Amount', dash).group(1))
    exp = float(sql(f"SELECT (SELECT COALESCE(SUM(total_price),0) FROM tour_bookings WHERE user_id={BUID} AND booking_status<>'cancelled')+(SELECT COALESCE(SUM(total_price),0) FROM hotel_bookings WHERE user_id={BUID} AND booking_status<>'cancelled')"))
    return (tot == exp and 'Sync Buyer' not in demo_dash), f'customer\'s Total Booking Amount \u09f3{tot:,.2f} = database \u09f3{exp:,.2f}; another customer\'s dashboard shows none of these bookings'
step('Check the customer\'s total and that other customers are unaffected', 'Total Booking Amount equals the database sum (cancelled excluded); a different customer sees nothing of it', _s4_5)
step('Checkpoint: admin dashboard numbers equal the database', 'Every dashboard statistic equals the value counted directly in MySQL', checkpoint)

# ====================================================================================
scenario('S5', 'User \u2192 Database \u2192 Admin Panel',
         'A brand-new visitor registers, edits their profile and books a tour and a hotel. Every action must be visible to the administrator at once.')
S0 = admin_stats()
newc = register('Sync Newcomer', 'newcomer@example.com', '01712340000'); NID = int(sql("SELECT user_id FROM users WHERE email='newcomer@example.com'"))
def _s5_1():
    b = req(adm, '/admin/users.php?q=newcomer%40example.com')[2]; S1 = admin_stats()
    return ('Sync Newcomer' in b and 'status-active' in b and S1['users'] == S0['users'] + 1), f'admin users list finds the account (Active); dashboard Total Users {S0["users"]} \u2192 {S1["users"]}'
step('A new visitor registers an account', 'The account appears in Admin \u2192 Users (Active) and Total Users on the admin dashboard goes up by 1', _s5_1)
def _s5_2():
    t = tok(newc); req(newc, '/dashboard.php', {'update_profile': 1, 'name': 'Sync Newcomer', 'phone': '01788889999', 'address': 'Updated By Customer 9', 'csrf_token': t})
    b = req(adm, f'/admin/ajax/get_user.php?id={NID}')[2]
    return ('01788889999' in b and 'Updated By Customer 9' in b), 'admin user-details window shows the new phone and address'
step('The customer edits their phone and address on their dashboard', 'The administrator\'s user-details window shows the new values', _s5_2)
PKG2 = {**PKG, 'title': 'Newcomer Test Package', 'destination': 'Bandarban', 'duration': '3 Days 2 Nights', 'price': '12000', 'available_slots': '10', 'status': 'active', 'add_package': 1, 'csrf_token': AT}
req(adm, '/admin/packages.php', PKG2); NP = int(sql("SELECT package_id FROM packages WHERE title='Newcomer Test Package'"))
def _s5_3():
    S_a = admin_stats(); r = book_tour(newc, NP, 3, 33); bid = int(r['booking_id'])
    row = admin_row(req(adm, '/admin/tour_bookings.php?q=' + str(bid))[2], bid); S_b = admin_stats()
    pk = admin_row(req(adm, '/admin/packages.php?q=Newcomer+Test+Package')[2], NP)
    ok = (r.get('success') and row and 'Sync Newcomer' in row[0] and 'newcomer@example.com' in row[0] and 'Newcomer Test Package' in row[1] and row[2] == datetime.fromisoformat(iso(33)).strftime('%d %b, %Y')
          and '3 persons' in row[3] and row[4] == '\u09f336,000.00' and row[5] == 'Pending' and row[6] == datetime.now(TZ).strftime('%d %b, %Y') and S_b['tour'] == S_a['tour'] + 1 and S_b['pending'] == S_a['pending'] + 1
          and abs(S_b['revenue'] - S_a['revenue'] - 36000) < 0.01 and pk and pk[5] == '7')
    return ok, f'admin list row: {row[:7] if row else None}; dashboard tour {S_a["tour"]}\u2192{S_b["tour"]}, pending {S_a["pending"]}\u2192{S_b["pending"]}, revenue +\u09f3{S_b["revenue"] - S_a["revenue"]:,.0f}; package slots in admin list: {pk[5] if pk else None} (10\u21927)'
step('The customer books the tour (3 travelers \u00d7 \u09f312,000)', 'Admin \u2192 Tour Bookings shows the booking (ID, customer, package, travel date, travelers, \u09f336,000, Pending, booking date); dashboard counters, revenue and the package\'s remaining slots all update', _s5_3)
NB = int(sql(f"SELECT booking_id FROM tour_bookings WHERE user_id={NID} ORDER BY booking_id DESC LIMIT 1"))
HP = 4
def _s5_4():
    S_a = admin_stats(); r = book_hotel(newc, HP, 1, 35, 38); bid = int(r['booking_id'])
    row = admin_row(req(adm, '/admin/hotel_bookings.php?q=' + str(bid))[2], bid); S_b = admin_stats()
    ok = (r.get('success') and row and 'Sync Newcomer' in row[0] and 'Dwipantor Beach Resort' in row[1] and row[4] == '3 nights' and row[6] == '\u09f345,000.00' and row[7] == 'Pending'
          and S_b['hotel'] == S_a['hotel'] + 1 and S_b['pending'] == S_a['pending'] + 1 and abs(S_b['revenue'] - S_a['revenue'] - 45000) < 0.01)
    return ok, f'admin list row: {row[:8] if row else None}; dashboard hotel bookings {S_a["hotel"]}\u2192{S_b["hotel"]}, revenue +\u09f3{S_b["revenue"] - S_a["revenue"]:,.0f}'
step('The customer books Dwipantor Beach Resort (1 room \u00d7 3 nights \u00d7 \u09f315,000)', 'Admin \u2192 Hotel Bookings shows the booking with hotel, nights, \u09f345,000 and Pending; dashboard counters and revenue update', _s5_4)
def _s5_5():
    b = req(adm, '/admin/dashboard.php')[2]; u = req(adm, f'/admin/ajax/get_user.php?id={NID}')[2]
    return ('Sync Newcomer' in b and 'Newcomer Test Package' in b and 'Dwipantor Beach Resort' in b and 'Newcomer Test Package' in u and 'Dwipantor Beach Resort' in u), 'admin dashboard "recent bookings" tables and the user-details window both list the two new bookings'
step('Administrator looks at the dashboard and the customer\'s details', 'Both bookings appear in "recent bookings" and in the user-details window', _s5_5)
def _s5_6():
    S_a = admin_stats(); status_set('tour', NB, 'cancelled'); S_b = admin_stats()
    pk = admin_row(req(adm, '/admin/packages.php?q=Newcomer+Test+Package')[2], NP); dash = req(newc, '/dashboard.php')[2]
    ok = (S_b['cancelled'] == S_a['cancelled'] + 1 and S_b['pending'] == S_a['pending'] - 1 and abs(S_a['revenue'] - S_b['revenue'] - 36000) < 0.01 and pk[5] == '10' and 'badge-cancelled' in dash)
    return ok, f'cancelled {S_a["cancelled"]}\u2192{S_b["cancelled"]}, pending {S_a["pending"]}\u2192{S_b["pending"]}, revenue \u2212\u09f336,000; slots back to {pk[5]}; customer sees Cancelled'
step('Administrator cancels the customer\'s tour booking', 'Dashboard: cancelled +1, pending \u22121, revenue \u2212\u09f336,000; the package slots return to 10; the customer sees "Cancelled"', _s5_6)
req(adm, '/admin/packages.php', {'delete_package': 1, 'package_id': NP, 'csrf_token': AT})
step('Checkpoint: admin dashboard numbers equal the database', 'Every dashboard statistic equals the value counted directly in MySQL', checkpoint)

# ====================================================================================
scenario('S6', 'Audit: no hard-coded data source, no stale pages',
         'Static and header checks proving the website cannot show anything other than what is in the database.')
def _s6_1():
    names = ['Cox', 'Sundarban', 'Sylhet', 'Saint Martin', 'Seagull', 'Dwipantor', 'Bandarban']
    prices = ['30,000', '35,000', '29,500', '25,000', '4,500', '6,500', '5,500', '15,000', '8,500', '9,000']
    files = [f for pat in ('*.php', 'partials/*.php', 'php/*.php', 'js/*.js', 'admin/*.php', 'admin/partials/*.php', 'admin/ajax/*.php') for f in glob.glob(f'{ROOT}/{pat}')]
    hits = {}
    testimonial_hits = []
    for f in files:
        t = open(f, encoding='utf-8', errors='ignore').read()
        if os.path.relpath(f, ROOT) == 'index.php':   # editorial testimonials are reported separately
            sec = re.search(r'<section class="testimonials">.*?</section>', t, re.S)
            if sec:
                testimonial_hits = [w for w in names if w in sec.group(0)]
                t = t.replace(sec.group(0), '')
        for w in names + prices:
            if w in t: hits.setdefault(os.path.relpath(f, ROOT), []).append(w)
    editorial = {k: v for k, v in hits.items() if k == 'guidelines.php'}
    real = {k: v for k, v in hits.items() if k != 'guidelines.php'}
    note = []
    if testimonial_hits: note.append(f'home-page testimonials mention trips ({", ".join(testimonial_hits)})')
    if editorial: note.append('travel-guide tips text')
    return not real, f'{len(files)} source files scanned for demo package/hotel names and prices: none found in any code or data path (matches outside editorial copy: {real or "none"}). ' + ('Static editorial copy (not data, owner\'s decision): ' + '; '.join(note) + '.' if note else '')
step('Scan all PHP and JavaScript source for any copy of the demo packages, hotels or prices', 'No tour or hotel name or price exists anywhere in the website code (only in the database)', _s6_1)
def _s6_2():
    bad = []
    for f in glob.glob(f'{ROOT}/**/*.php', recursive=True):
        rel = os.path.relpath(f, ROOT)
        if rel in ('php/db.php',) or rel.startswith('tests'): continue
        t = open(f, encoding='utf-8', errors='ignore').read()
        if re.search(r'new\s+mysqli\s*\(|new\s+PDO\s*\(|mysqli_connect\s*\(', t): bad.append(rel + ' (own connection)')
        if re.search(r"""['"](root|localhost)['"]\s*,""", t) and rel != 'config.php': bad.append(rel + ' (hard-coded credentials)')
    return not bad, f'only php/db.php opens a database connection; settings only in config.php. Problems: {bad or "none"}'
step('Scan for a second database connection or hard-coded credentials', 'Exactly one connection file (php/db.php) and one configuration file (config.php)', _s6_2)
def _s6_3():
    out = {}
    for p in ('/packages.php', '/hotels.php', '/index.php', '/dashboard.php'):
        h = req(demo, p)[1]; out[p] = h.get('Cache-Control', '(none)')
    return all('no-store' in v or 'no-cache' in v for v in out.values()), out
step('Check the cache headers of the data pages', 'Every data page tells the browser not to reuse an old copy (no stale prices after an admin change)', _s6_3)
def _s6_4():
    html = req(anon, '/packages.php')[2] + req(anon, '/hotels.php')[2]
    return ('localStorage' not in html and 'packagePrices' not in html and 'hotelData' not in html), 'no browser-side copy of prices or hotels in the delivered pages'
step('Look for browser-side copies of data in the delivered pages', 'No localStorage or JavaScript price tables in the packages/hotels pages', _s6_4)
step('Final checkpoint: admin dashboard numbers equal the database', 'Every dashboard statistic equals the value counted directly in MySQL', checkpoint)

# ------------------------------------------------------------------ write the report
total = sum(len(s['steps']) for s in SCEN); passed = sum(1 for s in SCEN for x in s['steps'] if x['ok'])
env = {'date': datetime.now(TZ).strftime('%d %B %Y, %H:%M (Asia/Dhaka)'), 'php': subprocess.run(['php', '-r', 'echo PHP_VERSION;'], capture_output=True, text=True).stdout or 'n/a',
       'database': sql('SELECT VERSION()'), 'os': platform.system(), 'base': BASE}
os.makedirs(f'{ROOT}/docs', exist_ok=True)
json.dump({'env': env, 'total': total, 'passed': passed, 'scenarios': SCEN}, open(f'{ROOT}/docs/sync_results.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
md = ['# GREENWorld - Synchronization Test Report', '',
      f'Run: {env["date"]}  |  PHP {env["php"]}  |  MySQL/MariaDB {env["database"]}  |  Result: **{passed}/{total} checks passed**', '']
for s in SCEN:
    md += [f'## {s["code"]}. {s["title"]}', '', s['desc'], '', '| # | Action | Expected | Observed | Result |', '|---|---|---|---|---|']
    for x in s['steps']:
        esc = lambda t: t.replace('|', '\\|').replace('\n', ' ')
        md.append(f'| {x["id"]} | {esc(x["action"])} | {esc(x["expected"])} | {esc(x["observed"])} | {"PASS" if x["ok"] else "**FAIL**"} |')
    md.append('')
open(f'{ROOT}/docs/SYNC_TEST_REPORT.md', 'w', encoding='utf-8').write('\n'.join(md))
print(f'\nTOTAL: {passed}/{total} checks passed  -> docs/SYNC_TEST_REPORT.md, docs/sync_results.json')
sys.exit(0 if passed == total else 1)
