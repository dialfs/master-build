#!/usr/bin/env python3
"""v1.2.236 (pasang-hp-app): F3 aplikasi Android di dashboard.
- Profil Saya > Pasang di HP: QR pairing (app_pair_create), daftar perangkat + Lepas (app_devices/app_device_revoke),
  notifikasi uji (app_push_test); Super Admin bisa lihat semua pengguna. Deteksi otomatis HP yang baru terpasang.
- Keluar di dalam aplikasi -> DEIApp.loggedOut() (perangkat dilepas). Tombol Notifikasi di aplikasi pakai izin Android.
- QR terpindai kamera biasa (#app-pair= di browser) -> halaman petunjuk, tidak login.
- Pusat Bantuan "Memasang dashboard di HP" menyebut aplikasi Android.
Butuh v1.2.235 (backend app sudah ada sejak v1.2.228). Idempoten. Pakai: patch_v12236.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.236: pasang-hp-app'; NEED = 'v1.2.235: claude-kb'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def save(p, s):
    if not NOBAK and os.path.exists(p): shutil.copy2(p, p + '.bak-v12236-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
rd = lambda f: open(os.path.join(TD, 'src', f), encoding='utf-8').read()
API = T + '/api/index.php'; JS = T + '/dashboard/chatbot-ai/app.js'; HT = T + '/dashboard/chatbot-ai/index.html'
C = '   // ' + TAG

# 1) api: hanya versi
s = open(API, encoding='utf-8').read()
if TAG in s: print('SUDAH', API)
else:
    assert NEED in s, 'v1.2.235 belum terpasang di ' + API
    assert "case 'app_pair_create'" in s, 'backend aplikasi (v1.2.228) tidak ada'
    s = rep(s, "define('DEI_VERSION', 'v1.2.235');   // v1.2.235:",
            "define('DEI_VERSION', 'v1.2.236');   // " + TAG + " — Profil Saya > Pasang di HP: QR aplikasi Android, daftar perangkat, notifikasi uji; v1.2.235:", what='ver')
    save(API, s)

# 2) app.js
s = open(JS, encoding='utf-8').read()
if TAG in s: print('SUDAH', JS)
else:
    assert NEED in s, 'v1.2.235 belum terpasang di ' + JS
    a = "  var token = localStorage.getItem(TK);\n  var user = JSON.parse(localStorage.getItem(UK) || 'null');\n  if (!token || !user) { location.href = 'login.html'; return; }\n"
    s = rep(s, a, rd('hash236.js') + a, what='hash')
    s = rep(s, "  function logout() {\n    localStorage.removeItem(TK);",
               "  function logout() {\n    try { if (window.DEIApp && typeof window.DEIApp.loggedOut === 'function') window.DEIApp.loggedOut(); } catch (e) {}" + C + " — aplikasi Android melepas perangkat\n    localStorage.removeItem(TK);", what='logout')
    s = rep(s, "  function initPushNotif() {\n    var btn = document.getElementById('btnNotif');\n    if (!btn) return;\n",
               "  function initPushNotif() {\n    var btn = document.getElementById('btnNotif');\n    if (!btn) return;\n" + rd('notif236.js'), what='notif')
    s = rep(s, "    profile: function () { loadProfile(); ntfProfile222(); mcpProfile233(); },",
               "    profile: function () { loadProfile(); ntfProfile222(); mcpProfile233(); aphProfile236(); },   // " + TAG + ";", what='route')
    s = rep(s, "      s: ['Buka alamat dashboard tenant Anda di HP lalu login: <b>Android</b> pakai <b>Chrome</b>, <b>iPhone</b> pakai <b>Safari</b>.',",
               "      s: ['<b>Android, paling praktis:</b> pasang aplikasi <b>DEI Chatbot</b> dari Google Play. Di komputer buka <b>Profil Saya</b> &rsaquo; <b>Pasang di HP</b> &rsaquo; <b>Tampilkan kode QR</b>, lalu di aplikasi ketuk <b>Pindai kode QR</b>. Notifikasi chat masuk langsung aktif.',   // " + TAG + "\n"
               "          'Tanpa aplikasi: buka alamat dashboard tenant Anda di HP lalu login: <b>Android</b> pakai <b>Chrome</b>, <b>iPhone</b> pakai <b>Safari</b>.',", what='help')
    s = rep(s, "dock pwa tambah bagikan share',", "dock pwa tambah bagikan share qr kode pindai scan play store google play aplikasi android',", what='helpk')
    a = "\n\n  /* ---- v1.2.218: sales-di-lead — assign Sales dari kartu Leads ---- */"
    s = rep(s, a, "\n\n  /* " + TAG + " */\n" + rd('js236.js') + a, what='js')
    save(JS, s)

# 3) index.html
s = open(HT, encoding='utf-8').read()
if TAG in s: print('SUDAH', HT)
else:
    assert NEED in s, 'v1.2.235 belum terpasang di ' + HT
    a = '      <!-- v1.2.233: claude-connect -->\n      <div class="card" id="mcpCard"'
    s = rep(s, a, rd('html236.html') + a, what='card')
    s = rep(s, 'app.js?v=1.2.235"></script><!-- v1.2.235: claude-kb -->', 'app.js?v=1.2.236"></script><!-- ' + TAG + ' --><!-- v1.2.235: claude-kb -->', what='cachebust')
    save(HT, s)
print('patch v1.2.236 selesai')
