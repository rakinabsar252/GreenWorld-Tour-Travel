#!/usr/bin/env python3
"""
Builds the two hosting-friendly SQL files from the master file explore_world.sql, so they can never drift apart:
  explore_world_hosting.sql  same demo data, but WITHOUT "CREATE DATABASE" / "USE" (shared hosts forbid them)
  explore_world_clean.sql    for going live: the tables + ONE administrator, no demo data, and no DROP TABLE
                             statements (importing it twice FAILS instead of wiping your real data)
Run after changing explore_world.sql:   python3 tools/build_sql_variants.py
"""
import os, re
root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
src = open(os.path.join(root, 'explore_world.sql'), encoding='utf-8').read()

# ---- hosting variant -------------------------------------------------------------------------
hosting = re.sub(r"CREATE DATABASE IF NOT EXISTS `[^`]+`\s*\n\s*CHARACTER SET[^;]*;\s*\nUSE `[^`]+`;\s*\n", "", src)
assert '\nUSE `' not in hosting and not re.search(r'^CREATE DATABASE', hosting, re.M)
hosting = re.sub(r"--  LOCALHOST \(XAMPP / phpMyAdmin\):.*?--\n--  Demo logins", """--  SHARED HOSTING (cPanel etc.):
--    1. Create the database + user in your control panel.
--    2. phpMyAdmin > click YOUR database in the left list > Import > choose this file.
--  (This file has no CREATE DATABASE / USE lines, so it works inside the database you selected.)
--  It contains DEMO data and it DROPs the tables first, so only import it into an EMPTY database.
--  For a real launch use explore_world_clean.sql instead.
--
--  Demo logins""", hosting, flags=re.S)
hosting = hosting.replace('--  Database schema + demo data', '--  Database schema + demo data   (hosting version: generated from explore_world.sql)')
open(os.path.join(root, 'explore_world_hosting.sql'), 'w', encoding='utf-8').write(hosting)

# ---- clean (go-live) variant -----------------------------------------------------------------
head = hosting[:hosting.index('-- =====================================================================\n--  DEMO DATA')]
head = re.sub(r"^DROP TABLE IF EXISTS `[a-z_]+`;\n", "", head, flags=re.M)                # never wipe a live database
head = head.replace("-- Drop in dependency order so the file can be re-imported safely\n", "-- (No DROP TABLE statements on purpose: importing this file a second time fails instead of erasing real data.)\n")
head = re.sub(r"--  Database schema \+ demo data.*", "--  Database schema, CLEAN (no demo data) - for going live", head, count=1)
head = re.sub(r"--  SHARED HOSTING \(cPanel etc\.\):.*?--  Demo logins.*?\n-- =+", """--  GOING LIVE (cPanel etc.):
--    1. Create an EMPTY database + user in your control panel.
--    2. phpMyAdmin > click YOUR database > Import > choose this file.
--    3. Open /admin/admin_login.php, log in as   admin / Admin@123   and CHANGE THE PASSWORD AT ONCE
--       (sidebar > Change password). Then add your own packages and hotels in the Admin Panel.
--  Contains: the tables and one administrator. No customers, packages, hotels or bookings.
-- ======================================================================""", head, flags=re.S)
admin_hash = re.search(r"\('admin',\s*'(\$2y\$[^']+)'", src).group(1)
clean = head + f"""-- ======================================================================
--  FIRST ADMINISTRATOR  (username: admin, password: Admin@123  -> change it on first login!)
-- ======================================================================
INSERT INTO `admins` (`username`,`password`,`email`,`full_name`,`role`) VALUES
('admin', '{admin_hash}', 'admin@greenworld.com', 'System Administrator', 'super_admin');
"""
open(os.path.join(root, 'explore_world_clean.sql'), 'w', encoding='utf-8').write(clean)
print('written: explore_world_hosting.sql (%d bytes), explore_world_clean.sql (%d bytes)' % (len(hosting), len(clean)))
