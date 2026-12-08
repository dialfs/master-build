#!/usr/bin/env python3
"""v1.2.231 (inbox-penuh): Percakapan WA ala WhatsApp Web di komputer (>=861px).
- Menu kiri otomatis jadi ikon saat membuka Percakapan WA, kembali seperti semula saat pindah menu (pilihan tersimpan tidak berubah).
- Judul halaman disembunyikan (sudah ada di bar atas); area chat selebar & setinggi layar (lepas max-width, padding tipis).
- Chip status + dropdown filter + penanda mode pindah ke atas daftar chat (di bawah kotak cari); kolom daftar 360px.
- Panel info & kontrol kanan (>=1280px) bisa ditutup lewat tombol di kepala chat; kontrol kembali ke kepala chat.
  Tanpa pilihan: terbuka di layar >=1600px, tertutup di bawahnya. Pilihan disimpan per browser (dei_wa_info).
- HP tidak berubah.
Butuh v1.2.230. Idempoten. Pakai: patch_v12231.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.231: inbox-penuh'; NEED = 'v1.2.230: jampack-ui'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def save(p, s):
    if not NOBAK: shutil.copy2(p, p + '.bak-v12231-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
rd = lambda f: open(os.path.join(TD, 'src', f), encoding='utf-8').read()
API = T + '/api/index.php'; JS = T + '/dashboard/chatbot-ai/app.js'; HT = T + '/dashboard/chatbot-ai/index.html'
C = '   // ' + TAG

s = open(API, encoding='utf-8').read()
if TAG in s: print('SUDAH', API)
else:
    assert NEED in s, 'v1.2.230 belum terpasang di ' + API
    s = rep(s, "define('DEI_VERSION', 'v1.2.230');   // v1.2.230:",
            "define('DEI_VERSION', 'v1.2.231');   // " + TAG + " — Percakapan WA ala WhatsApp Web (layar penuh, filter di atas daftar, panel info bisa ditutup); v1.2.230:", what='ver')
    save(API, s)

s = open(JS, encoding='utf-8').read()
if TAG in s: print('SUDAH', JS)
else:
    assert NEED in s, 'v1.2.230 belum terpasang di ' + JS
    s = rep(s, "  function ensureFilterBar() {", rd('js231.js') + "\n  function ensureFilterBar() {", what='before ensureFilterBar')
    s = rep(s, "    wrap.parentNode.insertBefore(resLogBox, wrap);\n",
               "    wrap.parentNode.insertBefore(resLogBox, wrap);\n    waInbox231Place();" + C + "\n", what='place')
    s = rep(s, "    document.body.classList.toggle('wa-full', tab === 'wachat');   // v1.2.124: wa-layout-penuh\n",
               "    document.body.classList.toggle('wa-full', tab === 'wachat');   // v1.2.124: wa-layout-penuh\n"
               "    waInbox231Side(tab === 'wachat');" + C + "\n", what='showTab')
    s = rep(s, "  function waCtlWide() { return document.body.classList.contains('wa-full') && window.matchMedia && window.matchMedia('(min-width:1280px)').matches; }",
               "  function waCtlWide() { return document.body.classList.contains('wa-full') && window.matchMedia && window.matchMedia('(min-width:1280px)').matches && waInfo231Paint(); }" + C, what='ctlWide')
    s = rep(s, "    waCtlBind151();\n", "    waCtlBind151();\n    waInfo231Btn();" + C + "\n", what='info btn')
    save(JS, s)

s = open(HT, encoding='utf-8').read()
if TAG in s: print('SUDAH', HT)
else:
    assert NEED in s, 'v1.2.230 belum terpasang di ' + HT
    s = rep(s, 'app.js?v=1.2.230"></script>', 'app.js?v=1.2.231"></script><!-- ' + TAG + ' -->', what='cachebust')
    assert s.find('</style>') < s.find('<body>'), 'style pertama bukan di head'
    s = s.replace('</style>', rd('css231.css') + '</style>', 1)
    save(HT, s)
