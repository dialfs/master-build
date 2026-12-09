#!/usr/bin/env python3
"""v1.2.232 (hp-ganti-chat): di HP, klik chat lain kadang tetap menampilkan chat sebelumnya.
- Saat pindah ke chat lain, kepala & isi thread langsung diganti "Memuat…" (tidak lagi menampilkan isi chat lama).
- Gagal memuat (server/koneksi) atau gagal menampilkan (error JS) kini terlihat di area chat + tombol Coba lagi, pesan errornya ikut tampil.
- Error di renderWaConvs tidak lagi menghentikan pemuatan thread.
Butuh v1.2.231. Idempoten. Pakai: patch_v12232.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.232: hp-ganti-chat'; NEED = 'v1.2.231: inbox-penuh'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def save(p, s):
    if not NOBAK: shutil.copy2(p, p + '.bak-v12232-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
rd = lambda f: open(os.path.join(TD, 'src', f), encoding='utf-8').read()
API = T + '/api/index.php'; JS = T + '/dashboard/chatbot-ai/app.js'; HT = T + '/dashboard/chatbot-ai/index.html'
C = '   // ' + TAG

s = open(API, encoding='utf-8').read()
if TAG in s: print('SUDAH', API)
else:
    assert NEED in s, 'v1.2.231 belum terpasang di ' + API
    s = rep(s, "define('DEI_VERSION', 'v1.2.231');   // v1.2.231:",
            "define('DEI_VERSION', 'v1.2.232');   // " + TAG + " — di HP pindah chat tidak lagi menampilkan chat sebelumnya; v1.2.231:", what='ver')
    save(API, s)

s = open(JS, encoding='utf-8').read()
if TAG in s: print('SUDAH', JS)
else:
    assert NEED in s, 'v1.2.231 belum terpasang di ' + JS
    s = rep(s, "  function selectWaConv(num) {\n", rd('js232.js') + "\n  function selectWaConv(num) {\n", what='helper')
    s = rep(s, "    waState.current = num; renderWaConvs(); fetchWaThread(num);\n",
               "    var prev232 = waState.current;\n"
               "    waState.current = num;\n"
               "    if (String(prev232) !== String(num) || waState.bodyNum !== num) waThLoading232(num);" + C + "\n"
               "    try { renderWaConvs(); } catch (e) { console.error('[renderWaConvs]', e); }" + C + "\n"
               "    fetchWaThread(num);\n", what='select')
    s = rep(s, "      if (!res || !res.ok) return;\n      if (waState.current !== num) return;\n      renderWaThread(res);\n    });\n",
               "      if (waState.current !== num) return;\n"
               "      if (!res || !res.ok) { if (!silent) waThErr232(num, (res && res.error) || 'Chat gagal dimuat.'); return; }" + C + "\n"
               "      try { renderWaThread(res); }\n"
               "      catch (e) { console.error('[renderWaThread]', e); waThErr232(num, 'Chat gagal ditampilkan: ' + ((e && e.message) || e)); }" + C + "\n"
               "    }, function (e) { if (!silent) waThErr232(num, 'Koneksi gagal, chat belum termuat.'); });" + C + "\n", what='fetch')
    save(JS, s)

s = open(HT, encoding='utf-8').read()
if TAG in s: print('SUDAH', HT)
else:
    assert NEED in s, 'v1.2.231 belum terpasang di ' + HT
    s = rep(s, 'app.js?v=1.2.231"></script><!-- v1.2.231: inbox-penuh -->', 'app.js?v=1.2.232"></script><!-- ' + TAG + ' -->', what='cachebust')
    save(HT, s)
