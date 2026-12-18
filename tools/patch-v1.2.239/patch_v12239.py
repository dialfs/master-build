#!/usr/bin/env python3
"""v1.2.239 oconv-path (TENANT): URL CSV Lead Qualified tanpa query string.
Google Ads (Data Manager > HTTPS) membuang query string, sehingga ?action=oconv_csv&k=... ditolak ("Invalid credentials").
- /api/index.php/oconv/<kunci-40-hex>/wa-lead-qualified.csv -> action oconv_csv (kunci dari path). URL lama tetap jalan.
- Kartu menampilkan URL bentuk path.
- Percobaan tarik yang ditolak dicatat (waktu, alasan, user agent) dan ditampilkan di kartu untuk diagnosa.
Butuh v1.2.238. Idempoten. Pakai: patch_v12239.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
H = os.path.expanduser(sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd')
T = H + '/dei-tenant'; API = T + '/api/index.php'; HTML = T + '/dashboard/chatbot-ai/index.html'
TAG = 'v1.2.239: oconv-path'; C = '   // ' + TAG; stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, label, n=1):
    c = s.count(old); assert c == n, '%s: anchor %d kali (harus %d)' % (label, c, n); return s.replace(old, new)
def patch(p, fn):
    s = open(p, encoding='utf-8').read()
    if TAG in s: print('sudah:', p); return
    if not NOBAK: shutil.copy2(p, p + '.bak-v12239-' + stamp)
    open(p, 'w', encoding='utf-8').write(fn(s)); print('OK', p)

def api(s):
    assert 'v1.2.238: lead-qualified' in s, 'v1.2.238 belum terpasang'
    s = rep(s, "define('DEI_VERSION', 'v1.2.238');   // v1.2.238:",
               "define('DEI_VERSION', 'v1.2.239');   // " + TAG + " — URL CSV Lead Qualified tanpa query string (Google Ads HTTPS); v1.2.238:", 'versi')
    s = rep(s, "$action = isset($_GET['action']) ? $_GET['action'] : '';\n",
               "$action = isset($_GET['action']) ? $_GET['action'] : '';\n"
               "if ($action === '' && preg_match('#/oconv/([0-9a-f]{40})/[^/?]*\\.csv$#', (string)($_SERVER['PATH_INFO'] ?? strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?')), $ocm)) { $action = 'oconv_csv'; $_GET['k'] = $ocm[1]; }" + C + "\n", 'route')
    s = rep(s, "        if (!$cfg['on'] || $cfg['k'] === '' || strlen($k) < 20 || !hash_equals($cfg['k'], $k)) { http_response_code(403); header('Content-Type: text/plain'); echo 'forbidden'; exit; }\n",
               "        if (!$cfg['on'] || $cfg['k'] === '' || strlen($k) < 20 || !hash_equals($cfg['k'], $k)) {\n"
               "            try { $pf = readJson(DATA_DIR . '/oconv-pull.json', []); if (!is_array($pf)) $pf = [];" + C + "\n"
               "                  $pf['fail_at'] = date('Y-m-d H:i:s'); $pf['fail_why'] = !$cfg['on'] ? 'fitur mati' : ($k === '' ? 'tanpa kunci (query string terbuang?)' : 'kunci salah');\n"
               "                  $pf['fail_ua'] = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120); writeJson(DATA_DIR . '/oconv-pull.json', $pf); } catch (\\Throwable $e) {}\n"
               "            http_response_code(403); header('Content-Type: text/plain'); echo 'forbidden'; exit;\n        }\n", 'fail-log')
    s = rep(s, "        try { writeJson(DATA_DIR . '/oconv-pull.json', ['at' => date('Y-m-d H:i:s'), 'n' => $n, 'ua' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120)]); } catch (\\Throwable $e) {}\n",
               "        try { $pf = readJson(DATA_DIR . '/oconv-pull.json', []); if (!is_array($pf)) $pf = [];" + C + "\n"
               "              $pf['at'] = date('Y-m-d H:i:s'); $pf['n'] = $n; $pf['ua'] = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120); writeJson(DATA_DIR . '/oconv-pull.json', $pf); } catch (\\Throwable $e) {}\n", 'ok-log')
    s = rep(s, "'csv_url' => $cfg['k'] !== '' ? deiOconvBaseUrl() . '?action=oconv_csv&k=' . $cfg['k'] : '',",
               "'csv_url' => $cfg['k'] !== '' ? deiOconvBaseUrl() . '/oconv/' . $cfg['k'] . '/wa-lead-qualified.csv' : '',   // " + TAG + "\n"
               "                 'pull_ua' => (string)($o['ua'] ?? ''), 'fail_at' => (string)($o['fail_at'] ?? ''), 'fail_why' => (string)($o['fail_why'] ?? ''), 'fail_ua' => (string)($o['fail_ua'] ?? ''),", 'csv-url')
    return s

def html(s):
    assert 'v1.2.238: lead-qualified' in s, 'kartu v1.2.238 belum ada'
    return rep(s, "      $('oc_pull').textContent = d.pulled_at ? ('Terakhir ditarik: ' + d.pulled_at + ' (' + d.pulled_n + ' baris)') : 'Belum pernah ditarik Google Ads.';\n",
                  "      $('oc_pull').textContent = (d.pulled_at ? ('Terakhir ditarik: ' + d.pulled_at + ' (' + d.pulled_n + ' baris' + (d.pull_ua ? ', ' + d.pull_ua : '') + ')') : 'Belum pernah ditarik Google Ads.')" + C + "\n"
                  "        + (d.fail_at && (!d.pulled_at || d.fail_at > d.pulled_at) ? ' · Ditolak terakhir: ' + d.fail_at + ' (' + d.fail_why + (d.fail_ua ? ', ' + d.fail_ua : '') + ')' : '');\n", 'card')

patch(API, api); patch(HTML, html)
