#!/usr/bin/env python3
"""v1.2.235 (claude-kb): Claude klien bisa membaca Knowledge Base, melihat pertanyaan yang gagal dijawab bot,
dan MENGUSULKAN entri KB (dari memory Claude, dokumen lewat connector lain, atau chat pelanggan).
- mcp/index.php -> mcp-2.1.0: tool get_kb, get_unanswered (semua izin), propose_kb_entry (izin baru "kb" = Baca + Task + Usul KB).
- Usulan di data/kb-proposals.json, TIDAK dibaca bot. Admin menyetujui/mengedit/menolak di Knowledge Base > Usulan dari Claude.
- api: kbp_list, kbp_decide; mcp_create & daftar koneksi mengenal izin "kb"; salinan tertanam MCP_EMBED233 disegarkan.
Butuh v1.2.234. Idempoten. Pakai: patch_v12235.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil, base64, re
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.235: claude-kb'; NEED = 'v1.2.234: mcp-internal'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def save(p, s):
    if not NOBAK and os.path.exists(p): shutil.copy2(p, p + '.bak-v12235-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
rd = lambda f: open(os.path.join(TD, 'src', f), encoding='utf-8').read()
API = T + '/api/index.php'; JS = T + '/dashboard/chatbot-ai/app.js'; HT = T + '/dashboard/chatbot-ai/index.html'; MCP = T + '/mcp/index.php'
C = '   // ' + TAG

code = rd('mcp-index.php'); assert "const MCP_VERSION = 'mcp-2.1.0';" in code
if os.path.exists(MCP) and open(MCP, encoding='utf-8').read() == code: print('SUDAH', MCP)
else: save(MCP, code)

B64 = base64.b64encode(code.encode('utf-8')).decode('ascii')
EMB = "// MCP-EMBED233-BEGIN (dibuat patch/build v1.2.233 dari mcp/index.php — jangan diedit)\ndefine('MCP_EMBED233', '" + B64 + "');\n// MCP-EMBED233-END\n"
s = open(API, encoding='utf-8').read(); orig = s
if TAG not in s:
    assert NEED in s, 'v1.2.234 belum terpasang di ' + API
    s = rep(s, "define('DEI_VERSION', 'v1.2.234');   // v1.2.234:",
            "define('DEI_VERSION', 'v1.2.235');   // " + TAG + " — Claude membaca KB & pertanyaan belum terjawab, mengusulkan entri KB (disetujui Admin); v1.2.234:", what='ver')
    s = rep(s, "function deiRememberApiUrl() {", rd('php235.php') + "\nfunction deiRememberApiUrl() {", what='fungsi')
    s = rep(s, "    case 'ntf_me': {", rd('cases235.php') + "    case 'ntf_me': {", what='aksi')
    s = rep(s, "        $scope = ($in['scope'] ?? '') === 'task' ? 'task' : 'read';",
               "        $scope = in_array($in['scope'] ?? '', ['task', 'kb'], true) ? $in['scope'] : 'read';" + C, what='scope-create')
    s = rep(s, "        $o[] = ['id' => (string)$k['id'], 'label' => (string)($k['label'] ?? ''), 'scope' => ($k['scope'] ?? '') === 'task' ? 'task' : 'read',",
               "        $o[] = ['id' => (string)$k['id'], 'label' => (string)($k['label'] ?? ''), 'scope' => in_array($k['scope'] ?? '', ['task', 'kb'], true) ? $k['scope'] : 'read',", what='scope-view')
s = re.sub(r"// MCP-EMBED233-BEGIN.*?// MCP-EMBED233-END\n", lambda m: EMB, s, count=1, flags=re.S)
assert EMB in s, 'blok MCP-EMBED233 tidak ditemukan'
if s != orig: save(API, s)
else: print('SUDAH', API)

s = open(JS, encoding='utf-8').read()
if TAG in s: print('SUDAH', JS)
else:
    assert 'v1.2.233: claude-connect' in s
    s = rep(s, "  var MCP_SC233 = { read: 'Baca saja', task: 'Baca + Task' };", "  var MCP_SC233 = { read: 'Baca saja', task: 'Baca + Task', kb: 'Baca + Task + Usul KB' };" + C, what='sc')
    s = rep(s, '<option value="task">Baca + Task</option></select>', '<option value="task">Baca + Task</option><option value="kb">Baca + Task + Usul KB</option></select>', what='opt')
    s = rep(s, "juga bisa menambah & mengubah task di menu Task (tercatat atas nama Anda). Claude tidak bisa mengirim pesan ke pelanggan.",
               "juga bisa menambah & mengubah task di menu Task (tercatat atas nama Anda). <b>Usul KB</b>: Claude juga bisa mengusulkan entri Knowledge Base (dari memory atau dokumen Anda); usulan baru dipakai bot setelah disetujui di menu Knowledge Base. Claude tidak bisa mengirim pesan ke pelanggan.", what='help')
    s = rep(s, "      '<li>Cek riwayat chat nomor 0812…, lalu cocokkan dengan jadwal di Google Calendar saya.</li></ul></details>';",
               "      '<li>Cek riwayat chat nomor 0812…, lalu cocokkan dengan jadwal di Google Calendar saya.</li>' +\n      '<li>Usulkan entri knowledge base dari info harga & kebijakan bisnis saya yang kamu ingat (izin Usul KB).</li></ul></details>';" + C, what='prompt')
    s = rep(s, "  function loadKb() {\n", "  function loadKb() {\n    try { kbpLoad235(); } catch (e) { console.error('[kbp]', e); }" + C + "\n", what='loadkb')
    a = "\n\n  /* ---- v1.2.218: sales-di-lead — assign Sales dari kartu Leads ---- */"
    s = rep(s, a, "\n\n  /* " + TAG + " */\n" + rd('js235.js') + a, what='js')
    save(JS, s)

s = open(HT, encoding='utf-8').read()
if TAG in s: print('SUDAH', HT)
else:
    s = rep(s, '      <div class="card" id="pdfResult" style="display:none"></div>', '      <div class="card" id="kbpCard" style="display:none"></div><!-- ' + TAG + ' -->\n      <div class="card" id="pdfResult" style="display:none"></div>', what='card')
    s = rep(s, 'app.js?v=1.2.233"></script><!-- v1.2.233: claude-connect -->', 'app.js?v=1.2.235"></script><!-- ' + TAG + ' -->', what='cachebust')
    save(HT, s)
print('patch v1.2.235 selesai')
