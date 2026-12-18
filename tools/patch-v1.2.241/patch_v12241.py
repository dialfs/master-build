#!/usr/bin/env python3
"""v1.2.241 oconv-contoh (TENANT): CSV Lead Qualified berisi satu baris contoh selama belum ada lead asli.
Google Ads Data Manager menolak sumber HTTPS tanpa minimal satu baris data ("Failed to determine the data type or schema").
Baris contoh memakai GCLID palsu CONTOH-DEI-BUKAN-KLIK-ASLI (ditolak Google saat impor, tidak jadi konversi) dan hilang
otomatis begitu ada lead qualified asli. Butuh v1.2.240. Idempoten. Pakai: patch_v12241.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
H = os.path.expanduser(sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd')
API = H + '/dei-tenant/api/index.php'
TAG = 'v1.2.241: oconv-contoh'; C = '   // ' + TAG; stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, label, n=1):
    c = s.count(old); assert c == n, '%s: anchor %d kali (harus %d)' % (label, c, n); return s.replace(old, new)
s = open(API, encoding='utf-8').read()
if TAG in s: print('sudah:', API); sys.exit(0)
assert 'v1.2.240: oconv-header' in s, 'v1.2.240 belum terpasang'
s = rep(s, "define('DEI_VERSION', 'v1.2.240');   // v1.2.240:",
           "define('DEI_VERSION', 'v1.2.241');   // " + TAG + " — CSV Lead Qualified berisi baris contoh selama belum ada lead (skema Data Manager); v1.2.240:", 'versi')
s = rep(s, "        fputcsv($f, $line); $n++;\n    }\n    rewind($f); $csv = stream_get_contents($f); fclose($f);\n",
           "        fputcsv($f, $line); $n++;\n    }\n"
           "    if ($n === 0) {   // Data Manager butuh >= 1 baris untuk membaca skema; GCLID palsu -> ditolak saat impor, bukan konversi" + C + "\n"
           "        $line = ['CONTOH-DEI-BUKAN-KLIK-ASLI', $cfg['name'], wibDate('Y-m-d H:i:s', time() - 3600) . '+0700', $cfg['value'] > 0 ? $cfg['value'] : 1, $cfg['cur']];\n"
           "        if ($cfg['phone']) $line[] = deiOconvPhone('620000000000', true);\n"
           "        fputcsv($f, $line);\n    }\n"
           "    rewind($f); $csv = stream_get_contents($f); fclose($f);\n", 'contoh')
if not NOBAK: shutil.copy2(API, API + '.bak-v12241-' + stamp)
open(API, 'w', encoding='utf-8').write(s); print('OK', API)
