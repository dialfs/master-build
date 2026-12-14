#!/usr/bin/env python3
"""v1.2.233 (claude-connect): Hubungkan ke Claude — MCP connector untuk semua tenant.
- mcp/index.php v2 (mcp-2.0.0): key per pengguna (data/mcp-keys.json, hash), izin Baca saja / Baca + Task,
  rate limit per koneksi, cek peran pemilik, paket Growth+ & lisensi, task tercatat atas nama pemilik.
  Key lama dias-2 (data/mcp-key.php) tetap diterima.
- api/index.php: salinan mcp/index.php tertanam (MCP_EMBED233) -> dipasang/diperbarui otomatis
  (updater lama tidak mengenal folder mcp/); aksi mcp_list / mcp_create / mcp_revoke; whitelist updater + mcp/index.php;
  cron_tick memperbarui mcp/index.php yang sudah ada.
- Dashboard: Profil Saya > kartu "Hubungkan ke Claude" (Super Admin & Admin).
Butuh v1.2.232. Idempoten (blok tertanam selalu disegarkan dari src/mcp-index.php).
Pakai: patch_v12233.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil, base64, re
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.233: claude-connect'; NEED = 'v1.2.232: hp-ganti-chat'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def save(p, s):
    if not NOBAK and os.path.exists(p): shutil.copy2(p, p + '.bak-v12233-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
rd = lambda f: open(os.path.join(TD, 'src', f), encoding='utf-8').read()
API = T + '/api/index.php'; JS = T + '/dashboard/chatbot-ai/app.js'; HT = T + '/dashboard/chatbot-ai/index.html'; MCP = T + '/mcp/index.php'
C = '   // ' + TAG

# 1) mcp/index.php (sumber kebenaran: src/mcp-index.php)
code = rd('mcp-index.php')
assert "const MCP_VERSION = 'mcp-2.0.0';" in code
os.makedirs(os.path.dirname(MCP), exist_ok=True)
if os.path.exists(MCP) and open(MCP, encoding='utf-8').read() == code: print('SUDAH', MCP)
else: save(MCP, code)

# 2) api/index.php
B64 = base64.b64encode(code.encode('utf-8')).decode('ascii')
EMB = "// MCP-EMBED233-BEGIN (dibuat patch/build v1.2.233 dari mcp/index.php — jangan diedit)\ndefine('MCP_EMBED233', '" + B64 + "');\n// MCP-EMBED233-END\n"
s = open(API, encoding='utf-8').read(); orig = s
if TAG not in s:
    assert NEED in s, 'v1.2.232 belum terpasang di ' + API
    s = rep(s, "define('DEI_VERSION', 'v1.2.232');   // v1.2.232:",
            "define('DEI_VERSION', 'v1.2.233');   // " + TAG + " — Hubungkan ke Claude: MCP connector per akun (Profil Saya), izin baca/task, paket Growth+; v1.2.232:", what='ver')
    s = rep(s, "function deiRememberApiUrl() {", EMB + rd('php233.php') + "\nfunction deiRememberApiUrl() {", what='fungsi')
    s = rep(s, "    case 'ntf_me': {", rd('cases233.php') + "    case 'ntf_me': {", what='aksi')
    s = rep(s, "            'assets/js/chat-widget.js',\n        ];", "            'assets/js/chat-widget.js',\n            'mcp/index.php',   // " + TAG + "\n        ];", what='whitelist')
    a = "        if (!is_file(LIC_BLOCK_FLAG) && deiHtaccessHarden() && !is_file(HT_HARDEN_FLAG)) @file_put_contents(HT_HARDEN_FLAG, gmdate('c'));   // v1.2.197: kode-terlindung\n"
    s = rep(s, a, a + "        try { mcpEnsure233(false); } catch (\\Throwable $e) { error_log('mcpEnsure233: ' . $e->getMessage()); }" + C + "\n", what='cron')
else:
    s = re.sub(r"// MCP-EMBED233-BEGIN.*?// MCP-EMBED233-END\n", lambda m: EMB, s, count=1, flags=re.S)
    assert EMB in s, 'blok MCP-EMBED233 tidak ditemukan'
if s != orig: save(API, s)
else: print('SUDAH', API)

# 3) app.js
s = open(JS, encoding='utf-8').read()
if TAG in s: print('SUDAH', JS)
else:
    assert NEED in s, 'v1.2.232 belum terpasang di ' + JS
    a = "\n\n  /* ---- v1.2.218: sales-di-lead — assign Sales dari kartu Leads ---- */"
    s = rep(s, a, "\n\n  /* " + TAG + " */\n" + rd('js233.js') + a, what='js')
    s = rep(s, "    profile: function () { loadProfile(); ntfProfile222(); },   // v1.2.222: notif-wa",
               "    profile: function () { loadProfile(); ntfProfile222(); mcpProfile233(); },   // v1.2.222: notif-wa; " + TAG, what='route')
    save(JS, s)

# 4) index.html
s = open(HT, encoding='utf-8').read()
if TAG in s: print('SUDAH', HT)
else:
    assert NEED in s, 'v1.2.232 belum terpasang di ' + HT
    a = '      <!-- v1.2.112: login-log -->\n      <div class="card" id="myLlCard"'
    s = rep(s, a, rd('html233.html') + a, what='card')
    s = rep(s, 'app.js?v=1.2.232"></script><!-- v1.2.232: hp-ganti-chat -->', 'app.js?v=1.2.233"></script><!-- ' + TAG + ' -->', what='cachebust')
    save(HT, s)
print('patch v1.2.233 selesai')
