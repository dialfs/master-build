#!/usr/bin/env python3
"""v1.2.230 (jampack-ui): tampilan dashboard mengikuti template Jampack (Hencework, folder tanstack di Project).
- Bar atas (desktop): tombol sembunyikan menu, judul menu aktif + grup, kotak cari panduan (/), ikon Notifikasi/Tema/Bantuan,
  status Tersedia, menu akun (Profil Saya, Keluar). Tombol asli dipindah (bukan disalin) -> semua fungsi & tur tetap.
- Menu kiri bergrup (Ringkasan, Percakapan, Penjualan & CRM, Tim & Chatbot, Akun & Sistem); judul grup hilang bila kosong untuk peran itu.
- Token tampilan Jampack: teks #262a2e, garis #eaeaea, radius 8px, kartu/tabel/form/tombol lebih bersih; tema warna "Jampack" (teal #007d88)
  jadi bawaan untuk instalasi DEI (instalasi ber-brand sendiri tetap warna brand); "Bawaan" tetap bisa dipilih.
- Halaman masuk gaya Jampack.
Butuh v1.2.229. Idempoten. Pakai: patch_v12230.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.230: jampack-ui'; NEED = 'v1.2.229: side-mini'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def save(p, s):
    if not NOBAK: shutil.copy2(p, p + '.bak-v12230-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
rd = lambda f: open(os.path.join(TD, 'src', f), encoding='utf-8').read()
API = T + '/api/index.php'; JS = T + '/dashboard/chatbot-ai/app.js'; HT = T + '/dashboard/chatbot-ai/index.html'; LG = T + '/dashboard/chatbot-ai/login.html'
C = '   // ' + TAG

s = open(API, encoding='utf-8').read()
if TAG in s: print('SUDAH', API)
else:
    assert NEED in s, 'v1.2.229 belum terpasang di ' + API
    s = rep(s, "define('DEI_VERSION', 'v1.2.229');   // v1.2.229:",
            "define('DEI_VERSION', 'v1.2.230');   // " + TAG + " — tampilan dashboard gaya Jampack (bar atas, menu bergrup); v1.2.229:", what='ver')
    save(API, s)

s = open(JS, encoding='utf-8').read()
if TAG in s: print('SUDAH', JS)
else:
    assert NEED in s, 'v1.2.229 belum terpasang di ' + JS
    s = rep(s, "    paint();\n  })();\n  // Click backdrop", "    paint();\n  })();\n" + rd('js230.js') + "  // Click backdrop", what='after side-mini')
    s = rep(s, "  function thmCur() { try { return localStorage.getItem('dei_theme') || ''; } catch (e) { return ''; } }",
            "  function thmCur() {" + C + " — tanpa pilihan: Jampack (instalasi DEI); 'bawaan' = warna brand\n"
            "    var v = ''; try { v = localStorage.getItem('dei_theme') || ''; } catch (e) {}\n"
            "    if (!v && !BRAND && (window.DEI_THEMES || {}).jampack) v = 'jampack';\n"
            "    return v === 'bawaan' ? '' : v;\n  }", what='thmCur')
    s = rep(s, "      try { if (id) localStorage.setItem('dei_theme', id); else localStorage.removeItem('dei_theme'); } catch (er) {}",
            "      try { localStorage.setItem('dei_theme', id || 'bawaan'); } catch (er) {}" + C, what='thmSave')
    save(JS, s)

s = open(HT, encoding='utf-8').read()
if TAG in s: print('SUDAH', HT)
else:
    assert NEED in s, 'v1.2.229 belum terpasang di ' + HT
    s = rep(s, 'app.js?v=1.2.229', 'app.js?v=1.2.230', what='cachebust')
    # token & aturan dasar diganti di tempat (urutan cascade tetap; aturan komponen tetap menang)
    s = rep(s, '--ink:#15152b;--muted:#6b6b82;--line:#e6e6ef;--bg:#f4f5fb;', '--ink:#262a2e;--muted:#6f6f6f;--line:#eaeaea;--bg:#f7f8fa;', what='tokens')
    s = rep(s, '    --radius:12px;\n  }', '    --radius:8px;   /* ' + TAG + ' */\n  }', what='radius')
    s = rep(s, '  .brand{padding:20px 20px 16px;display:flex;align-items:center;gap:11px;border-bottom:1px solid var(--line)}',
               '  .brand{height:64px;flex:none;padding:0 18px;display:flex;align-items:center;gap:11px;border-bottom:1px solid var(--line)}', what='brand')
    s = rep(s, '  nav{padding:12px 10px;flex:1;overflow-y:auto}', '  nav{padding:10px 12px 14px;flex:1;overflow-y:auto}', what='nav')
    s = rep(s, 'padding:11px 12px;border-radius:9px;font-size:13.5px;font-weight:500;color:var(--muted);cursor:pointer;font-family:inherit;margin-bottom:2px}',
               'padding:8px 12px;min-height:38px;border-radius:8px;font-size:14px;font-weight:500;color:var(--ink);cursor:pointer;font-family:inherit;margin-bottom:2px}', what='nav button')
    s = rep(s, '  nav button:hover{background:var(--bg);color:var(--ink)}', '  nav button:hover{background:#f4f4f4;color:var(--ink)}', what='nav hover')
    s = rep(s, '  main{flex:1;margin-left:248px;padding:28px 32px 60px;max-width:1100px}', '  main{flex:1;margin-left:248px;padding:28px 32px 60px;max-width:1100px;min-width:0}', what='main')
    s = rep(s, '  .ph h2{font-size:22px;font-weight:700;letter-spacing:-.02em}', '  .ph h2{font-size:20px;font-weight:600;letter-spacing:-.01em}', what='ph')
    s = rep(s, '  .card{background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:22px;margin-bottom:18px}',
               '  .card{background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:20px;margin-bottom:18px}', what='card')
    s = rep(s, '  .stat .v{font-size:26px;font-weight:700;letter-spacing:-.02em}', '  .stat .v{font-size:24px;font-weight:600;letter-spacing:-.01em}', what='stat')
    s = rep(s, '    width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:9px;font-size:14px;font-family:inherit;outline:none;background:#fff}\n  input:focus,select:focus,textarea:focus{border-color:var(--brand)}',
               '    width:100%;padding:9px 12px;border:1px solid #dcdcdc;border-radius:8px;font-size:14px;font-family:inherit;outline:none;background:#fff;color:var(--ink);transition:border-color .15s,box-shadow .15s}\n'
               '  input:focus,select:focus,textarea:focus{border-color:var(--brand);box-shadow:0 0 0 3px rgba(var(--brand-rgb),.12)}', what='input')
    s = rep(s, '  .btn{background:var(--brand);color:#fff;border:none;padding:10px 18px;border-radius:9px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit}',
               '  .btn{background:var(--brand);color:#fff;border:1px solid transparent;padding:9px 16px;border-radius:8px;font-size:14px;font-weight:500;cursor:pointer;font-family:inherit;transition:background .15s,border-color .15s,color .15s}', what='btn')
    s = rep(s, '  .btn.ghost{background:#fff;color:var(--brand);border:1px solid var(--brand)}', '  .btn.ghost{background:#fff;color:var(--brand);border:1px solid var(--brand-line)}', what='ghost')
    s = rep(s, '  .btn.ghost:hover{background:var(--brand-soft)}', '  .btn.ghost:hover{background:var(--brand-soft);border-color:var(--brand)}', what='ghost hover')
    s = rep(s, '  .btn.sm{padding:7px 12px;font-size:12.5px}', '  .btn.sm{padding:6px 12px;font-size:12.5px;border-radius:7px}', what='btn sm')
    s = rep(s, '  .btn.danger{background:#fff;color:var(--warn);border:1px solid var(--line)}', '  .btn.danger{background:#fff;color:var(--warn);border:1px solid #dcdcdc}', what='danger')
    s = rep(s, 'letter-spacing:.04em;padding:10px 10px;border-bottom:1px solid var(--line)}', 'letter-spacing:.05em;padding:10px 12px;border-bottom:1px solid var(--line);background:#fafafa}', what='th')
    s = rep(s, '  .tbl td{padding:11px 10px;border-bottom:1px solid var(--line);vertical-align:top}', '  .tbl td{padding:12px;border-bottom:1px solid #f1f1f1;vertical-align:top}', what='td')
    s = rep(s, '  .tbl tr:hover td{background:var(--bg)}', '  .tbl tr:hover td{background:#fafafa}', what='tr hover')
    s = rep(s, '  .tag{display:inline-block;font-size:11px;padding:2px 8px;border-radius:6px;', '  .tag{display:inline-block;font-size:11px;padding:2px 9px;border-radius:50rem;', what='tag')
    # menu bergrup
    for tab, name in (('reports', 'Ringkasan'), ('wachat', 'Percakapan'), ('leads', 'Penjualan &amp; CRM'), ('tim', 'Tim &amp; Chatbot'), ('users', 'Akun &amp; Sistem')):
        s = rep(s, '      <button data-tab="' + tab + '"', '      <div class="nav-hd">' + name + '</div>\n      <button data-tab="' + tab + '"', what='hd ' + tab)
    # tema Jampack di urutan pertama + jadi bawaan instalasi DEI
    s = rep(s, "  var T = {\n    samudra:",
            "  var T = {\n    jampack: {n:'Jampack', d:'Teal bersih ala Jampack', c:['#007d88','#00939f','#006a74','#00b8c4','#e1f1f2','#b3d9dc','#f3f9fa','#e9f5f6','#f7f8fa'], p:['#007d88','#00d67f','#ffc400','#18ddef','#ff6b5c','#8b5cf6','#2c7be5','#94a3b8']},   // " + TAG + "\n    samudra:", what='theme')
    s = rep(s, "  try { cur = localStorage.getItem('dei_theme') || ''; } catch (e) {}\n  apply(cur);",
            "  try { cur = localStorage.getItem('dei_theme') || ''; } catch (e) {}\n  if (!cur && !window.DEI_BRAND) cur = 'jampack';   // " + TAG + "\n  apply(cur);", what='theme default')
    assert s.find('</style>') < s.find('<body>'), 'style pertama bukan di head'
    s = s.replace('</style>', rd('css230.css') + '</style>', 1)
    save(HT, s)

s = open(LG, encoding='utf-8').read()
if TAG in s: print('SUDAH', LG)
else:
    s = rep(s, '</style>', rd('login230.css') + '</style>', what='login css')
    s = rep(s, '</head>', "<script>/* " + TAG + " */try{var _t=localStorage.getItem('dei_theme')||'';if(!window.DEI_BRAND&&(!_t||_t==='jampack')){var _s=document.createElement('style');"
            "_s.textContent=':root{--brand:#007d88;--brand-2:#00939f;--brand-rgb:0,125,136;--brand-2-rgb:0,147,159;--bg:#f7f8fa;--ink:#262a2e;--muted:#6f6f6f;--line:#eaeaea}';document.head.appendChild(_s)}}catch(e){}</script>\n</head>", what='login head')
    save(LG, s)
