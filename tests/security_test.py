#!/usr/bin/env python3
"""
GREENWorld - Phase 9 security test
==================================
Settings (environment variables):
  EW_BASE        PHP-served site        default http://127.0.0.1:8080   (login limits, sessions, errors, admin password)
  EW_APACHE      Apache, domain root    default http://127.0.0.1:8081   (.htaccess protection, headers)
  EW_APACHE_SUB  Apache, sub-folder     default http://127.0.0.1:8082/explore_world
  EW_MYSQL       mysql client command   default "mysql -uroot"          EW_DB default explore_world
The script temporarily rewrites config.local.php (database user + test limits) and restores it afterwards.
"""
import os, re, sys, json, time, glob, shlex, subprocess, http.client, uuid, urllib.parse, urllib.request, http.cookiejar
from urllib.parse import urlparse

BASE = os.environ.get('EW_BASE', 'http://127.0.0.1:8080')
APACHE = os.environ.get('EW_APACHE', 'http://127.0.0.1:8081')
SUB = os.environ.get('EW_APACHE_SUB', 'http://127.0.0.1:8082/explore_world')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
MYSQL = shlex.split(os.environ.get('EW_MYSQL', 'mysql -uroot')); DB = os.environ.get('EW_DB', 'explore_world')
CFG = f'{ROOT}/config.local.php'; DBCREDS = "define('DB_USER','ew'); define('DB_PASS','ewpass');\n"
res = []
def check(name, ok, extra=''):
    res.append(bool(ok)); print(('PASS' if ok else 'FAIL'), '-', name, ('' if ok else '  <<< ' + str(extra)[:240]))
def sql(q): return subprocess.run(MYSQL + ['-N', '-B', DB, '-e', q], capture_output=True, text=True).stdout.strip()
def set_config(extra=''):
    creds = '' if 'DB_PASS' in extra else DBCREDS          # a constant may only be defined once: the first define wins
    open(CFG, 'w').write('<?php\n' + creds + extra + '\n'); os.chmod(CFG, 0o644)
    time.sleep(3.5)      # opcache re-reads a changed file only every 2 s (opcache.revalidate_freq); a change took ~2.4 s to apply, so wait it out

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
def actor(): return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect)
def get(base, path, op=None, data=None, headers=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    r = urllib.request.Request(base + path, data=body, headers=headers or {})
    try: resp = (op or actor()).open(r, timeout=30)
    except urllib.error.HTTPError as e: resp = e
    return resp.status, {k.lower(): v for k, v in resp.headers.items()}, resp.read().decode('utf-8', 'replace')
def jpost(base, op, path, data):
    s, h, b = get(base, path, op, data)
    try: return s, json.loads(b)
    except Exception: return s, {'raw': b[:200]}
def tok(base, op, path='/login.php'):
    m = re.search(r'name="csrf_token" value="([a-f0-9]+)"', get(base, path, op)[2]); return m.group(1) if m else ''
def ulogin(email, pw, op=None):
    op = op or actor(); return op, jpost(BASE, op, '/php/user_login.php', {'email': email, 'password': pw, 'csrf_token': tok(BASE, op)})
def alogin(user, pw, op=None):
    op = op or actor(); s, h, b = get(BASE, '/admin/admin_login.php', op, {'username': user, 'password': pw, 'csrf_token': tok(BASE, op, '/admin/admin_login.php')}); return op, s, h, b
def reset_limits(): sql('DELETE FROM rate_limits')
def register(email, pw='Secret123', name='Sec Tester'):
    op = actor(); return op, jpost(BASE, op, '/php/user_register.php', {'full_name': name, 'email': email, 'phone': '01711112222', 'address': 'x', 'password': pw, 'confirm_password': pw, 'csrf_token': tok(BASE, op, '/register.php')})
def raw_get(base_url, path, host):
    u = urlparse(base_url); c = http.client.HTTPConnection(u.hostname, u.port, timeout=15)
    c.putrequest('GET', (u.path.rstrip('/') + path), skip_host=True); c.putheader('Host', host); c.endheaders(); r = c.getresponse(); b = r.read().decode('utf-8', 'replace')
    return r.status, {k.lower(): v for k, v in r.getheaders()}, b

orig_admin_hash = sql("SELECT password FROM admins WHERE username='admin'")
set_config(); reset_limits()
for f in glob.glob(ROOT + '/uploads/packages/zz_*'): os.remove(f)

print('=== A. APACHE: files that must NOT be downloadable (domain-root install) ===')
for pth in ['/explore_world.sql', '/config.php', '/config.local.php', '/config.local.php.sample', '/php/db.php', '/php/helpers.php', '/php/security.php', '/php/upload.php', '/php/admin_lib.php',
            '/php/hotel_lib.php', '/php/error_page.php', '/tests/sync_test.py', '/tests/security_test.py', '/docs/SYNC_TEST_REPORT.md', '/docs/sync_results.json',
            '/docs/GREENWorld_Sync_Test_Report.docx', '/logs/', '/logs/error.log', '/partials/site_header.php', '/admin/partials/status_form.php', '/.htaccess', '/uploads/.htaccess', '/assets/vendor/README.txt']:
    s, h, b = get(APACHE, pth); leaked = ('CREATE TABLE' in b or 'DB_PASS' in b or '<?php' in b or 'password_hash' in b)
    check(f'blocked: {pth}', s in (403, 404) and not leaked, (s, b[:60]))
for pth in ['/images/', '/uploads/packages/', '/uploads/', '/assets/', '/css/']:
    s, h, b = get(APACHE, pth); check(f'no directory listing: {pth}', 'Index of' not in b and s != 200, s)
print('=== A2. APACHE: normal pages and assets still work ===')
for pth in ['/index.php', '/packages.php', '/hotels.php', '/guidelines.php', '/login.php', '/register.php', '/css/style.css', '/js/main.js', '/images/i3.png',
            '/assets/vendor/fontawesome/css/all.min.css', '/assets/vendor/fontawesome/webfonts/fa-solid-900.woff2', '/assets/vendor/chartjs/chart.min.js']:
    s, h, b = get(APACHE, pth); check(f'served: {pth}', s == 200, s)
s, j = jpost(APACHE, actor(), '/php/booking.php', {'package_id': 1}); check('AJAX endpoint php/booking.php still reachable (401 JSON, not blocked)', s == 401 and j.get('login_required'), (s, j))
print('=== A3. APACHE: friendly 404 and old URLs ===')
for pth in ['/nope', '/nope.php', '/admin/nope', '/missing/page.html']:
    s, h, b = get(APACHE, pth); check(f'404 page for {pth}', s == 404 and 'Page not found' in b and 'Back to home' in b and 'Fatal' not in b, (s, b[:80]))
for old, new in [('/packages.html', 'packages.php'), ('/hotels.html', 'hotels.php'), ('/guidelines.html', 'guidelines.php')]:
    s, h, b = get(APACHE, old); check(f'old {old} redirects (301) to {new}', s == 301 and h.get('location', '').endswith(new), (s, h.get('location')))
print('=== A4. APACHE: the uploads folder can never run code ===')
up = ROOT + '/uploads/packages'
for name, content in [('zz_evil.php', '<?php echo "EXECUTED-"."PHP"; ?>'), ('zz_evil.phtml', '<?php echo "EXECUTED-"."PHP"; ?>'), ('zz_page.html', '<script>alert(1)</script>'), ('zz_img.svg', '<svg onload=alert(1)>'), ('zz_pic.jpg', '<?php echo "EXECUTED-"."PHP"; ?>')]:
    open(f'{up}/{name}', 'w').write(content); os.chmod(f'{up}/{name}', 0o644)
for name in ['zz_evil.php', 'zz_evil.phtml', 'zz_page.html', 'zz_img.svg']:
    s, h, b = get(APACHE, '/uploads/packages/' + name); check(f'uploads/{name} is refused', s == 403 and 'EXECUTED' not in b, (s, b[:40]))
s, h, b = get(APACHE, '/uploads/packages/zz_pic.jpg'); check('PHP code inside a .jpg is NOT executed (served as plain data)', 'EXECUTED-PHP' not in b and '<?php' in b, b[:60])
check('uploaded files carry nosniff + a locked-down CSP', h.get('x-content-type-options') == 'nosniff' and "default-src 'none'" in h.get('content-security-policy', ''), h)
for f in glob.glob(up + '/zz_*'): os.remove(f)
print('=== B. SECURITY HEADERS ===')
for label, base_, pth in [('PHP page on Apache', APACHE, '/index.php'), ('PHP page (built-in server)', BASE, '/index.php'), ('JSON endpoint', BASE, '/php/hotel_availability.php?hotel_id=1'),
                          ('admin login page', BASE, '/admin/admin_login.php'), ('error page', APACHE, '/nope')]:
    s, h, b = get(base_, pth)
    ok = (h.get('x-frame-options') == 'DENY' and h.get('x-content-type-options') == 'nosniff' and "default-src 'self'" in h.get('content-security-policy', '') and "frame-ancestors 'none'" in h.get('content-security-policy', '')
          and h.get('referrer-policy') and h.get('permissions-policy') and 'x-powered-by' not in h)
    check(f'{label}: X-Frame-Options, nosniff, CSP, Referrer-Policy, Permissions-Policy, no X-Powered-By', ok, {k: v[:50] for k, v in h.items() if k.startswith(('x-', 'content-sec', 'ref', 'perm'))})
s, h, b = get(APACHE, '/css/style.css'); check('static CSS also gets nosniff + X-Frame-Options (from .htaccess)', h.get('x-content-type-options') == 'nosniff' and h.get('x-frame-options') == 'DENY', h)
csp = get(BASE, '/index.php')[1]['content-security-policy']; check("CSP allows no outside hosts (everything is self-hosted)", 'http' not in csp.replace('https:', 'X') and 'cdn' not in csp, csp)
print('=== C. APACHE SUB-FOLDER INSTALL (http://host/explore_world/) ===')
s, h, b = get(SUB, '/index.php'); check('sub-folder: home page 200', s == 200, s)
css = re.search(r'href="([^"]*css/style\.css)"', b).group(1); check('sub-folder: stylesheet link resolves (200)', get(SUB, '/' + css.lstrip('/'))[0] == 200, css)
s, h, b = get(SUB, '/dashboard.php'); check('sub-folder: protected page redirects to /explore_world/login.php (path only)', s == 302 and h.get('location') == '/explore_world/login.php', h.get('location'))
s, h, b = get(SUB, '/admin/dashboard.php'); check('sub-folder: admin redirect keeps the folder', s == 302 and h.get('location') == '/explore_world/admin/admin_login.php', h.get('location'))
s, h, b = get(SUB, '/definitely-missing'); check('sub-folder: friendly 404 page with a working stylesheet', s == 404 and 'Page not found' in b and '/explore_world/css/style.css' in b, (s, re.findall(r'href="([^"]*css[^"]*)"', b)))
s, h, b = get(SUB, '/explore_world.sql'); check('sub-folder: SQL dump blocked', s in (403, 404) and 'CREATE TABLE' not in b, s)
s, h, b = get(SUB, '/packages.html'); check('sub-folder: old URL redirects inside the folder', s == 301 and h.get('location', '').endswith('/explore_world/packages.php'), h.get('location'))
print('=== D. HOST-HEADER INJECTION ===')
for host in ['evil.example', 'attacker.test:81']:
    s, h, b = raw_get(APACHE, '/dashboard.php', host); check(f'Host: {host} -> redirect target is path-only, attacker host never appears', s == 302 and host.split(':')[0] not in h.get('location', '') and h.get('location', '').endswith('login.php'), h.get('location'))
    s, h, b = raw_get(BASE, '/admin/dashboard.php', host); check(f'(built-in server) Host: {host} -> no attacker host in redirect', host.split(':')[0] not in h.get('location', ''), h.get('location'))

print('=== E. LOGIN BRUTE-FORCE PROTECTION (customers) ===')
reset_limits(); msgs = []
for i in range(5): msgs.append(ulogin('demo@greenworld.com', 'WrongPass%d' % i)[1][1].get('message'))
check('attempts 1-5: normal "Invalid login credentials."', all(m == 'Invalid login credentials.' for m in msgs), msgs)
op, (s, j) = ulogin('demo@greenworld.com', 'User@123'); check('6th attempt with the CORRECT password is still refused (account locked) with HTTP 429', s == 429 and 'Too many failed attempts' in j.get('message', '') and '15 minutes' in j['message'], (s, j))
op2, (s, j) = ulogin('someone.else@example.com', 'x'); check('a different account is not locked', s == 200 and j.get('message') == 'Invalid login credentials.', (s, j))
reset_limits()
for i in range(5): ulogin('ghost@nowhere.test', 'x')
s, j = ulogin('ghost@nowhere.test', 'x')[1]; real_lock = j.get('message')
reset_limits()
for i in range(5): ulogin('demo@greenworld.com', 'x')
s2, j2 = ulogin('demo@greenworld.com', 'User@123')[1]
check('a NON-EXISTENT e-mail locks with the same message (no way to tell which accounts exist)', s == 429 and j2.get('message') == real_lock, (j.get('message'), j2.get('message')))
sql("UPDATE rate_limits SET created_at = created_at - INTERVAL 16 MINUTE"); op, (s, j) = ulogin('demo@greenworld.com', 'User@123')
check('after the 15-minute window the lock lifts and the right password works', s == 200 and j.get('success'), (s, j))
reset_limits()
for i in range(3): ulogin('demo@greenworld.com', 'bad')
ulogin('demo@greenworld.com', 'User@123'); check('a successful login wipes that account\'s failure counter', sql("SELECT COUNT(*) FROM rate_limits WHERE action='user_login' AND identifier='demo@greenworld.com'") == '0')
reset_limits()
for i in range(20): ulogin('spray%d@x.test' % i, 'x')
op, (s, j) = ulogin('demo@greenworld.com', 'User@123'); check('password spraying: 20 failures from one address (different e-mails) locks that address, even for a valid login', s == 429, (s, j))
reset_limits()
print('=== F. ADMIN LOGIN BRUTE-FORCE PROTECTION ===')
for i in range(5): alogin('admin', 'wrong%d' % i)
op, s, h, b = alogin('admin', 'Admin@123'); check('after 5 wrong passwords even the right admin password is refused (HTTP 429, message shown)', s == 429 and 'Too many failed attempts' in b, s)
op, s, h, b = alogin('manager', 'Manager@123'); check('the other admin account is not affected', s == 302 and 'dashboard' in h.get('location', ''), (s, h.get('location')))
reset_limits()
for i in range(10): alogin('nobody%d' % i, 'x')
op, s, h, b = alogin('admin', 'Admin@123'); check('admin password spraying: 10 failures from one address locks admin login for that address', s == 429, s)
reset_limits()

print('=== G. REGISTRATION + BOOKING LIMITS, PASSWORD RULES ===')
oks = [register(f'bulk{i}@limit.test')[1][1].get('success') for i in range(10)]
check('10 sign-ups from one address in an hour are allowed', all(oks), oks)
op, (s, j) = register('bulk11@limit.test'); check('the 11th is refused with HTTP 429', s == 429 and 'Too many accounts' in j.get('message', ''), (s, j))
reset_limits()
op, (s, j) = register('typo@limit.test', pw='short'); op, (s, j2) = register('typo2@limit.test', pw='Letters1' + 'x' * 80)
check('invalid sign-ups (typos) do not use up the allowance', sql("SELECT COUNT(*) FROM rate_limits WHERE action='register'") == '0')
check('a password longer than 72 characters is rejected clearly (bcrypt would silently ignore the rest)', not j2.get('success') and 'at most 72' in j2.get('message', ''), j2)
sql("INSERT INTO users(name,email,password,phone) SELECT 'Booker','booker@limit.test',password,'01700000999' FROM users WHERE user_id=1")
bop, bj = ulogin('booker@limit.test', 'User@123'); check('booking test user can log in', bj[1].get('success'), bj)
t = tok(BASE, bop, '/dashboard.php'); today = sql("SELECT CURDATE()")
msgs = []
for i in range(14):
    r = jpost(BASE, bop, '/php/booking.php', {'csrf_token': t, 'package_id': 3, 'travelers': 1, 'travel_date': sql(f"SELECT DATE_ADD(CURDATE(), INTERVAL {10 + i} DAY)")})
    msgs.append((r[0], r[1].get('success')))
ok_n = sum(1 for s, ok in msgs if ok); lim = [m for m in msgs if m[0] == 429]
check('a customer can make 12 bookings in 10 minutes, then gets HTTP 429', ok_n == 12 and len(lim) == 2, msgs)
uid = sql("SELECT user_id FROM users WHERE email='booker@limit.test'")
sql(f"UPDATE tour_bookings SET created_at = created_at - INTERVAL 30 MINUTE WHERE user_id={uid}")
vals = ",".join(f"({uid},1,1,DATE_ADD(CURDATE(),INTERVAL {40 + i} DAY),30000,30000,'pending',NOW() - INTERVAL 1 HOUR)" for i in range(10))
sql(f"INSERT INTO tour_bookings(user_id,package_id,number_of_travelers,travel_date,unit_price,total_price,booking_status,created_at) VALUES {vals}")
r = jpost(BASE, bop, '/php/booking.php', {'csrf_token': t, 'package_id': 3, 'travelers': 1, 'travel_date': sql("SELECT DATE_ADD(CURDATE(), INTERVAL 200 DAY)")})
check('hoarding: a customer holding 20 unconfirmed (pending) bookings cannot create more', r[0] == 429 and 'waiting for confirmation' in r[1].get('message', ''), r)
r = jpost(BASE, bop, '/php/hotel_booking.php', {'csrf_token': t, 'hotel_id': 1, 'check_in': sql("SELECT DATE_ADD(CURDATE(), INTERVAL 300 DAY)"), 'check_out': sql("SELECT DATE_ADD(CURDATE(), INTERVAL 301 DAY)"), 'rooms': 1, 'guests': 1})
check('the same cap protects the hotel endpoint', r[0] == 429, r)

print('=== H. SESSION TIMEOUTS (limits set to a few seconds for this test) ===')
set_config("define('ADMIN_IDLE_SECONDS', 3); define('USER_IDLE_SECONDS', 3); define('ADMIN_MAX_SECONDS', 6);")
reset_limits(); aop, s, h, b = alogin('admin', 'Admin@123'); uop, uj = ulogin('demo@greenworld.com', 'User@123')
check('logged in (admin and customer)', s == 302 and uj[1].get('success'))
time.sleep(1.5); check('active within the limit: admin page still opens', get(BASE, '/admin/users.php', aop)[0] == 200)
time.sleep(1.5); check('each click renews the idle timer (3 s idle, clicks every 1.5 s)', get(BASE, '/admin/users.php', aop)[0] == 200)
time.sleep(3.6)
s, h, b = get(BASE, '/admin/users.php', aop); check('idle admin is logged out (redirect to admin login)', s == 302 and 'admin_login' in h.get('location', ''), (s, h.get('location')))
s, h, b = get(BASE, '/admin/admin_login.php', aop); check('...and sees why: "session expired"', 'expired' in b.lower(), b[-300:])
s, h, b = get(BASE, '/dashboard.php', uop); check('idle customer is logged out too', s == 302 and 'login' in h.get('location', ''), (s, h.get('location')))
reset_limits(); aop, s, h, b = alogin('admin', 'Admin@123'); alive = True
for i in range(5):
    time.sleep(1.4); alive = get(BASE, '/admin/users.php', aop)[0] == 200 if i < 3 else alive
time.sleep(0.5); s, h, b = get(BASE, '/admin/users.php', aop)
check('absolute limit: even a constantly active admin is logged out after the maximum session time', s == 302 and 'admin_login' in h.get('location', ''), (alive, s))
set_config()

print('=== I. ADMIN PASSWORD: warning + change ===')
reset_limits(); aop, s, h, b = alogin('admin', 'Admin@123'); dash = get(BASE, '/admin/dashboard.php', aop)[2]
check('dashboard warns while the demo password is in use', 'still using the demo password' in dash and 'change_password.php' in dash)
page = get(BASE, '/admin/change_password.php', aop)[2]; t = re.search(r'name="csrf_token" value="([a-f0-9]+)"', page).group(1)
def chg(cur, new, conf=None, token=None):
    s, h, b = get(BASE, '/admin/change_password.php', aop, {'current_password': cur, 'new_password': new, 'confirm_password': conf if conf is not None else new, 'csrf_token': token or t}); return s, h, re.sub(r'<[^>]+>', ' ', b)
for label, args, expect in [('wrong current password', ('nope', 'BrandNew#2026x'), 'incorrect'), ('too short (<10)', ('Admin@123', 'Short1a'), 'at least 10'), ('no digits', ('Admin@123', 'OnlyLettersHere'), 'letter and a number'),
                            ('same as the username', ('Admin@123', 'admin'), 'at least 10'), ('a well-known demo password', ('Admin@123', 'Manager@123'), 'well-known'), ('mismatched confirmation', ('Admin@123', 'BrandNew#2026x', 'Different#2026x'), 'do not match'),
                            ('over 72 characters', ('Admin@123', 'A1' + 'b' * 80), 'at most 72')]:
    s, h, b = chg(*args); check(f'change password refused: {label}', expect in b and sql("SELECT password FROM admins WHERE username='admin'") == orig_admin_hash, b[:200])
s, h, b = chg('Admin@123', 'BrandNew#2026x', token='bad'); check('change without a valid CSRF token refused', 'expired' in b)
s, h, b = chg('Admin@123', 'BrandNew#2026x'); check('valid change succeeds and returns to the dashboard', s == 302 and 'dashboard' in h.get('location', ''), (s, b[:150]))
dash = get(BASE, '/admin/dashboard.php', aop)[2]; check('the warning is gone and a success message is shown', 'still using the demo password' not in dash and 'changed successfully' in dash)
new_hash = sql("SELECT password FROM admins WHERE username='admin'"); check('stored as a NEW bcrypt hash (not plain text)', new_hash != orig_admin_hash and new_hash.startswith('$2y$') and 'BrandNew' not in new_hash)
reset_limits(); op, s, h, b = alogin('admin', 'Admin@123'); check('the old password no longer works', s == 200 and 'Invalid' in b)
reset_limits(); op, s, h, b = alogin('admin', 'BrandNew#2026x'); check('the new password works, and no demo-password warning appears', s == 302 and 'still using the demo password' not in get(BASE, '/admin/dashboard.php', op)[2])
sql(f"UPDATE admins SET password='{orig_admin_hash}' WHERE username='admin'"); reset_limits()

print('=== J. ERROR HANDLING IN PRODUCTION MODE ===')
set_config("define('APP_ENV','production');"); open(ROOT + '/logs/error.log', 'w').close()
sql('RENAME TABLE packages TO packages_tmp'); s, h, b = get(BASE, '/packages.php')
bad = [w for w in ('mysqli', 'SQLSTATE', "doesn't exist", 'Stack trace', 'on line', ROOT, 'explore_world.packages', 'Fatal', 'Exception') if w in b]
check('a crash inside a page shows a friendly 500 page and NO technical detail', s == 500 and 'Something went wrong' in b and not bad, (s, bad))
check('...with a way back and no development banner', 'Back to home' in b and 'DEVELOPMENT MODE' not in b)
log = open(ROOT + '/logs/error.log').read(); check('...while the full technical reason is written to the log file', 'packages' in log and ('doesn' in log or 'Table' in log), log[:200])
s, h, b = get(BASE, '/php/hotel_availability.php?hotel_id=1&check_in=2030-01-01&check_out=2030-01-02'); sql('RENAME TABLE packages_tmp TO packages'); sql('RENAME TABLE hotels TO hotels_tmp')
s, h, b = get(BASE, '/php/hotel_availability.php?hotel_id=1&check_in=' + sql("SELECT DATE_ADD(CURDATE(),INTERVAL 5 DAY)") + '&check_out=' + sql("SELECT DATE_ADD(CURDATE(),INTERVAL 6 DAY)")); sql('RENAME TABLE hotels_tmp TO hotels')
try: j = json.loads(b)
except Exception: j = {}
check('a failing JSON endpoint answers with friendly JSON (HTTP 500), not an error page or SQL text', s == 500 and j.get('success') is False and 'SQL' not in b and 'hotels' not in b.lower(), (s, b[:150]))
sql('RENAME TABLE users TO users_tmp'); aop, s0, h0, b0 = alogin('admin', 'Admin@123'); s, h, b = get(BASE, '/login.php'); sql('RENAME TABLE users_tmp TO users')
s, h, b = get(BASE, '/register.php'); check('pages that do not touch the broken table keep working', s == 200)
op = actor(); s, h, b = get(BASE, '/admin/admin_login.php', op)
set_config("define('APP_ENV','production'); define('DB_USER','ew'); define('DB_PASS','wrong-password');")
s, h, b = get(BASE, '/index.php'); check('database unreachable: friendly 503 page, no credentials or host names leaked', s == 503 and 'temporarily unavailable' in b.lower() and 'wrong-password' not in b and 'Access denied' not in b and "'ew'" not in b, (s, b[:120]))
s, h, b = get(BASE, '/php/hotel_availability.php?hotel_id=1'); check('database unreachable: JSON endpoints answer with friendly JSON (503)', s == 503 and 'unavailable' in b.lower() and 'Access denied' not in b, (s, b[:120]))
set_config("define('APP_ENV','production');"); s, h, b = get(BASE, '/404.php'); check('404.php answers 404 with the friendly page', s == 404 and 'Page not found' in b)
s, h, b = get(BASE, '/500.php'); check('500.php answers 500 with the friendly page', s == 500 and 'Something went wrong' in b)
set_config(); sql('RENAME TABLE packages TO packages_tmp'); s, h, b = get(BASE, '/packages.php'); sql('RENAME TABLE packages_tmp TO packages')
check('development mode (APP_ENV default) DOES show the reason, to help while building', s == 500 and 'DEVELOPMENT MODE' in b)
check('after restoring everything the site works again', get(BASE, '/packages.php')[0] == 200)

set_config(); reset_limits()
if len(sys.argv) > 1 and sys.argv[1] == '--keep-config': pass
print(f'\nTOTAL: {sum(res)}/{len(res)} passed'); sys.exit(0 if all(res) else 1)
