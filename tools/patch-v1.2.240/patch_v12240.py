#!/usr/bin/env python3
"""v1.2.240 oconv-header (TENANT): CSV Lead Qualified tanpa baris "Parameters:TimeZone".
Google Ads Data Manager membaca baris pertama sebagai judul kolom, jadi baris Parameters merusak pemetaan.
Zona waktu kini ditulis di tiap Conversion Time (yyyy-MM-dd HH:mm:ss+0700), sah untuk Data Manager maupun upload lama.
Butuh v1.2.239. Idempoten. Pakai: patch_v12240.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
H = os.path.expanduser(sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd')
API = H + '/dei-tenant/api/index.php'
TAG = 'v1.2.240: oconv-header'; C = '   // ' + TAG; stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, label, n=1):
    c = s.count(old); assert c == n, '%s: anchor %d kali (harus %d)' % (label, c, n); return s.replace(old, new)
s = open(API, encoding='utf-8').read()
if TAG in s: print('sudah:', API); sys.exit(0)
assert 'v1.2.239: oconv-path' in s, 'v1.2.239 belum terpasang'
s = rep(s, "define('DEI_VERSION', 'v1.2.239');   // v1.2.239:",
           "define('DEI_VERSION', 'v1.2.240');   // " + TAG + " — CSV Lead Qualified tanpa baris Parameters (Google Ads Data Manager); v1.2.239:", 'versi')
s = rep(s, '    fwrite($f, "Parameters:TimeZone=+0700\\n");\n', '', 'parameters')
s = rep(s, "        $line = [$row['gclid'], $cfg['name'], wibDate('Y-m-d H:i:s', (int)$row['t']), ",
           "        $line = [$row['gclid'], $cfg['name'], wibDate('Y-m-d H:i:s', (int)$row['t']) . '+0700', ", 'time')
s = rep(s, "    $hd = ['Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency'];\n",
           "    $hd = ['Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency'];" + C + "\n", 'tag')
if not NOBAK: shutil.copy2(API, API + '.bak-v12240-' + stamp)
open(API, 'w', encoding='utf-8').write(s); print('OK', API)
