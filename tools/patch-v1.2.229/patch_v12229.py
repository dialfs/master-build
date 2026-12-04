#!/usr/bin/env python3
"""v1.2.229 (side-mini):
- Banner "Pembaruan baru ..." di atas halaman dihapus; cukup titik merah kecil di ikon menu Pembaruan (tanpa angka).
- Menu kiri (desktop) bisa disembunyikan/ditampilkan: tombol bulat di tepi sidebar, mode ikon saja + tooltip,
  badge menu jadi titik, status disimpan per browser (localStorage dei_side_mini), diterapkan sebelum render (tanpa kedip).
Butuh v1.2.228. Idempoten. Pakai: patch_v12229.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.229: side-mini'; NEED = 'v1.2.228: app-push'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def cut(s, a, b, new, what):
    i = s.find(a); assert i >= 0 and s.count(a) == 1, 'anchor awal ' + what
    j = s.find(b, i); assert j > i, 'anchor akhir ' + what
    return s[:i] + new + s[j:]
def save(p, s):
    if not NOBAK: shutil.copy2(p, p + '.bak-v12229-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
rd = lambda f: open(os.path.join(TD, 'src', f), encoding='utf-8').read()
API = T + '/api/index.php'; JS = T + '/dashboard/chatbot-ai/app.js'; HT = T + '/dashboard/chatbot-ai/index.html'
C = '   // ' + TAG

s = open(API, encoding='utf-8').read()
if TAG in s: print('SUDAH', API)
else:
    assert NEED in s, 'v1.2.228 belum terpasang di ' + API
    s = rep(s, "define('DEI_VERSION', 'v1.2.228');   // v1.2.228:",
            "define('DEI_VERSION', 'v1.2.229');   // " + TAG + " — menu kiri bisa disembunyikan, banner pembaruan jadi titik di ikon; v1.2.228:", what='ver')
    save(API, s)

s = open(JS, encoding='utf-8').read()
if TAG in s: print('SUDAH', JS)
else:
    s = cut(s, "  function relSetBadge(n) {\n", "  function relDismissKey()",
        "  function relSetBadge(n) {" + C + " — titik kecil di ikon Pembaruan, tanpa angka\n"
        "    var b = document.querySelector('#nav [data-tab=\"pembaruan\"]');\n"
        "    if (!b) return;\n"
        "    var old = b.querySelector('.wa-sidebar-badge'); if (old) old.remove();\n"
        "    var ic = b.querySelector('.ic') || b, el = b.querySelector('.rel-dot-nav');\n"
        "    if (n > 0) {\n"
        "      if (!el) { el = document.createElement('span'); el.className = 'rel-dot-nav'; ic.appendChild(el); }\n"
        "      el.title = n + ' pembaruan belum dilihat';\n"
        "    } else if (el) el.remove();\n"
        "  }\n", 'relSetBadge')
    s = cut(s, "  function relRenderBanner(d) {\n", "  function relCheck() {",
        "  function relRenderBanner(d) {" + C + " — banner atas dihapus; cukup titik di ikon menu Pembaruan\n"
        "    var el = document.getElementById('releaseBanner');\n"
        "    if (el) { el.style.display = 'none'; el.innerHTML = ''; }\n"
        "  }\n", 'relRenderBanner')
    s = rep(s, "  $('#menuBtn').onclick = function () { toggleSide(); };\n",
            "  $('#menuBtn').onclick = function () { toggleSide(); };\n" + rd('js229.js'), what='menuBtn')
    save(JS, s)

s = open(HT, encoding='utf-8').read()
if TAG in s: print('SUDAH', HT)
else:
    s = rep(s, 'app.js?v=1.2.227', 'app.js?v=1.2.229', what='cachebust')
    assert s.find('</style>') < s.find('<body>'), 'style pertama bukan di head'
    s = s.replace('</style>', rd('css229.css') + '</style>', 1)
    s = rep(s, '</head>', "<script>/* " + TAG + " */try{if(localStorage.getItem('dei_side_mini')==='1')document.documentElement.classList.add('side-mini')}catch(e){}</script>\n</head>", what='head')
    save(HT, s)
