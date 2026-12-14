#!/usr/bin/env python3
"""v1.2.234 (mcp-internal): connector Claude menolak (HTTP 403) koneksi yang dibuat dari akun internal Tim DEI
(masuk lewat SSO pusat), karena pengecekan pemilik hanya membaca akun non-internal.
mcp/index.php -> mcp-2.0.1 (userAny), salinan tertanam MCP_EMBED233 di api/index.php disegarkan.
Butuh v1.2.233. Idempoten. Pakai: patch_v12234.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil, base64, re
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.234: mcp-internal'; NEED = 'v1.2.233: claude-connect'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def save(p, s):
    if not NOBAK and os.path.exists(p): shutil.copy2(p, p + '.bak-v12234-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
API = T + '/api/index.php'; MCP = T + '/mcp/index.php'
code = open(os.path.join(TD, 'src', 'mcp-index.php'), encoding='utf-8').read()
assert "const MCP_VERSION = 'mcp-2.0.1';" in code
if os.path.exists(MCP) and open(MCP, encoding='utf-8').read() == code: print('SUDAH', MCP)
else: save(MCP, code)
B64 = base64.b64encode(code.encode('utf-8')).decode('ascii')
EMB = "// MCP-EMBED233-BEGIN (dibuat patch/build v1.2.233 dari mcp/index.php — jangan diedit)\ndefine('MCP_EMBED233', '" + B64 + "');\n// MCP-EMBED233-END\n"
s = open(API, encoding='utf-8').read(); orig = s
assert NEED in s, 'v1.2.233 belum terpasang di ' + API
if TAG not in s:
    old = "define('DEI_VERSION', 'v1.2.233');   // v1.2.233:"
    assert s.count(old) == 1, 'anchor versi'
    s = s.replace(old, "define('DEI_VERSION', 'v1.2.234');   // " + TAG + " — akun internal Tim DEI bisa memakai connector Claude; v1.2.233:")
s = re.sub(r"// MCP-EMBED233-BEGIN.*?// MCP-EMBED233-END\n", lambda m: EMB, s, count=1, flags=re.S)
assert EMB in s, 'blok MCP-EMBED233 tidak ditemukan'
if s != orig: save(API, s)
else: print('SUDAH', API)
print('patch v1.2.234 selesai')
