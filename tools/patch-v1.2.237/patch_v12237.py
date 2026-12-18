#!/usr/bin/env python3
"""v1.2.237 (sesi-24jam + alarm-cron):
Tenant
- Token login: batas idle 8 jam -> 24 jam (maks 7 hari sejak login tetap).
- Tab lama / HP yang bangun dari tidur tidak lagi me-logout semua tab: sebelum request token diambil dari
  localStorage (token terbaru dari tab mana pun); 401 dengan token usang -> ulangi sekali pakai token terbaru.
Pusat
- backend/index.php: bila cron-status.json tidak diperbarui > 10 menit (cron-tick mati), kirim Telegram admin
  (maks 1x/jam), dicek saat ada request ke pusat.
- backend/cron-tick.php: kirim Telegram "cron jalan lagi" saat pulih.
Butuh v1.2.236. Idempoten. Pakai: patch_v12237.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'; P = H + '/dei-pusat'
TAG = 'v1.2.237: sesi-24jam'; NEED = 'v1.2.236: pasang-hp-app'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def save(p, s):
    if not NOBAK and os.path.exists(p): shutil.copy2(p, p + '.bak-v12237-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
API = T + '/api/index.php'; JS = T + '/dashboard/chatbot-ai/app.js'; HT = T + '/dashboard/chatbot-ai/index.html'
PB = P + '/backend/index.php'; PC = P + '/backend/cron-tick.php'
C = '   // ' + TAG

# 1) api tenant
s = open(API, encoding='utf-8').read()
if TAG in s: print('SUDAH', API)
else:
    assert NEED in s, 'v1.2.236 belum terpasang di ' + API
    s = rep(s, "define('DEI_VERSION', 'v1.2.236');   // v1.2.236:",
            "define('DEI_VERSION', 'v1.2.237');   // " + TAG + " — sesi login bertahan 24 jam tanpa aktivitas, tab lama tidak me-logout tab lain; v1.2.236:", what='ver')
    s = rep(s, "define('TOKEN_IDLE_SEC', 28800);         // 8 jam tanpa aktivitas (fix auto sign out)",
            "define('TOKEN_IDLE_SEC', 86400);         // 24 jam tanpa aktivitas" + C, what='idle')
    save(API, s)

# 2) app.js
s = open(JS, encoding='utf-8').read()
if TAG in s: print('SUDAH', JS)
else:
    assert NEED in s, 'v1.2.236 belum terpasang di ' + JS
    s = rep(s, "  function api(action, opts) {\n",
            "  // " + TAG + " — pakai token terbaru dari localStorage (tab lain bisa sudah memperbarui).\n"
            "  // sent: token yang dipakai request yang gagal; true bila ada token lain yang lebih baru.\n"
            "  function adoptTok237(sent) {\n"
            "    try { var t = localStorage.getItem(TK); if (t && t !== (sent === undefined ? token : sent)) { token = t; return true; } } catch (e) {}\n"
            "    return false;\n"
            "  }\n\n"
            "  function api(action, opts) {\n", what='fn')
    s = rep(s, "    var conf = { method: opts.method || 'GET', headers: { 'X-Auth-Token': token }, cache: 'no-store' };",
            "    adoptTok237(); var sent = token;" + C + "\n    var conf = { method: opts.method || 'GET', headers: { 'X-Auth-Token': sent }, cache: 'no-store' };", what='conf')
    s = rep(s, "      if (r.status === 401) { logout(); throw new Error('unauth'); }",
            "      if (r.status === 401) {\n        if (!opts._re237 && adoptTok237(sent)) { opts._re237 = 1; return api(action, opts); }" + C + " — token usang tab ini, ulangi sekali\n        logout(); throw new Error('unauth');\n      }", what='401')
    s = rep(s, "if (xhr.status === 401) { logout(); return; }",
            "if (xhr.status === 401) { if (adoptTok237()) { toast('Sesi diperbarui — silakan ulangi.', true); return; } logout(); return; }", n=3, what='xhr401')
    s = rep(s, "xhr.setRequestHeader('X-Auth-Token', token);", "adoptTok237(); xhr.setRequestHeader('X-Auth-Token', token);", n=4, what='xhrtok')
    save(JS, s)

# 3) index.html
s = open(HT, encoding='utf-8').read()
if TAG in s: print('SUDAH', HT)
else:
    s = rep(s, 'app.js?v=1.2.236"></script><!-- v1.2.236: pasang-hp-app -->', 'app.js?v=1.2.237"></script><!-- ' + TAG + ' --><!-- v1.2.236: pasang-hp-app -->', what='cachebust')
    save(HT, s)

# 4) pusat backend/index.php — alarm cron mati
TP = 'v1.2.237: alarm-cron'
s = open(PB, encoding='utf-8').read()
if TP in s: print('SUDAH', PB)
else:
    blk = r'''/* v1.2.237: alarm-cron — cron-tick.php menulis data/cron-status.json tiap menit. Bila berkas itu tidak
 * diperbarui > 10 menit (cron hilang/mati), request apa pun ke pusat memicu Telegram admin (maks 1x/jam).
 * cron-tick.php mengirim "jalan lagi" dan menghapus penanda saat pulih. */
function cronStaleCheck237() {
    if (PHP_SAPI === 'cli') return;
    $mt = @filemtime(DATA_DIR . '/cron-status.json');
    if (!$mt || time() - $mt < 600) return;
    $fl = DATA_DIR . '/cron-stale-alert.json';
    $prev = readJson($fl, []);
    if (time() - (int)($prev['at'] ?? 0) < 3600) return;
    @file_put_contents($fl, json_encode(['at' => time(), 'since' => $mt]), LOCK_EX);
    $cfg = readJson(DATA_DIR . '/admin-config.json', []);
    $tok = trim((string)($cfg['telegram']['bot_token'] ?? '')); $chat = trim((string)($cfg['telegram']['chat_id'] ?? ''));
    if ($tok === '' || $chat === '') { error_log('[alarm-cron] cron-tick tidak jalan sejak ' . date('Y-m-d H:i:s', $mt)); return; }
    $wib = gmdate('d/m H:i', $mt + 7 * 3600);
    $txt = "\u{26A0}\u{FE0F} DEI Pusat: cron-tick TIDAK JALAN sejak {$wib} WIB (" . (int)round((time() - $mt) / 60) . " menit).\n"
         . "Pesan terjadwal, auto-closing, eskalasi, laporan & pengingat berhenti di semua tenant.\n"
         . "Cek crontab cPanel: * * * * * /usr/local/bin/php \$HOME/public_html/chat.deintegra.com/backend/cron-tick.php";
    $ch = curl_init("https://api.telegram.org/bot{$tok}/sendMessage");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_POSTFIELDS => http_build_query(['chat_id' => $chat, 'text' => $txt])]);
    @curl_exec($ch); curl_close($ch);
}
try { cronStaleCheck237(); } catch (\Throwable $e) { error_log('cronStaleCheck237: ' . $e->getMessage()); }

'''
    s = rep(s, "/* ---------- routing ---------- */\n$action = $_GET['action'] ?? '';", blk + "/* ---------- routing ---------- */\n$action = $_GET['action'] ?? '';", what='pusat-route')
    save(PB, s)

# 5) pusat cron-tick.php — pesan pulih
s = open(PC, encoding='utf-8').read()
if TP in s: print('SUDAH', PC)
else:
    s = rep(s, "ctWrite(PUSAT_DATA . '/cron-status.json', $status);\n",
            "ctWrite(PUSAT_DATA . '/cron-status.json', $status);\n"
            "if (is_file(PUSAT_DATA . '/cron-stale-alert.json')) { @unlink(PUSAT_DATA . '/cron-stale-alert.json'); ctTelegram(\"\\u{2705} DEI Pusat: cron-tick jalan lagi (\" . date('d/m H:i') . \" WIB).\"); }   // " + TP + "\n", what='cron-pulih')
    save(PC, s)
print('patch v1.2.237 selesai')
