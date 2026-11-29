#!/usr/bin/env python3
"""v1.2.227 (hapus-nomor-utama): Super Admin bisa melepas Nomor utama WA yang lama tidak disambungkan Admin tenant.
- Kartu Nomor WhatsApp: tombol Hapus di baris Utama (khusus Super Admin) -> wa_numbers op=delete id=utama.
- WAHA: sesi dihapus dari server (best-effort), waha_number dikosongkan. Meta: phone_number_id dikosongkan.
- whatsapp_api.removed_at -> nomor utama dilewati whChannels: tidak ada lagi notif putus (WA/Telegram), skor risiko, pasang-ulang cfg.
- Scan QR lagi (waha_conn qr, nomor utama) / isi Phone Number ID baru -> otomatis aktif kembali.
Butuh v1.2.226. Idempoten. Pakai: patch_v12227.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.227: hapus-nomor-utama'; NEED = 'v1.2.226: buat-template'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def save(p, s):
    if not NOBAK: shutil.copy2(p, p + '.bak-v12227-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
rd = lambda f: open(os.path.join(TD, 'src', f), encoding='utf-8').read()
API = T + '/api/index.php'; JS = T + '/dashboard/chatbot-ai/app.js'; HT = T + '/dashboard/chatbot-ai/index.html'
C = '   // ' + TAG

s = open(API, encoding='utf-8').read()
if TAG in s: print('SUDAH', API)
else:
    assert NEED in s, 'v1.2.226 belum terpasang di ' + API
    s = rep(s, "define('DEI_VERSION', 'v1.2.226');   // v1.2.226:",
            "define('DEI_VERSION', 'v1.2.227');   // " + TAG + " — Super Admin melepas nomor utama WA; v1.2.226:", what='ver')
    s = rep(s, "function whChannels($s = null) {\n",
            "// " + TAG + " — nomor utama dilepas Super Admin (Meta: sampai Phone Number ID diisi lagi; WAHA: sampai scan QR lagi)\n"
            "function waMainRemoved($wa) {\n"
            "    if (empty($wa['removed_at'])) return false;\n"
            "    return (string)($wa['provider'] ?? 'meta') === 'waha' || (string)($wa['phone_number_id'] ?? '') === '';\n"
            "}\n"
            "function whChannels($s = null) {\n", what='fn')
    s = rep(s, "        if (($c['prov'] ?? '') !== 'waha') continue;   // v1.2.128: wa-campur — per nomor\n",
            "        if (($c['prov'] ?? '') !== 'waha') continue;   // v1.2.128: wa-campur — per nomor\n"
            "        if ($c['id'] === 'utama' && waMainRemoved($wa)) continue;" + C + "\n", what='whChannels')
    s = rep(s, "                  'waha_session' => wahaSession($wa)];\n",
            "                  'waha_session' => wahaSession($wa)];\n"
            "            $p['removed'] = waMainRemoved($wa);" + C + "\n"
            "            if ($p['removed']) $p['removed_at'] = (string)($wa['removed_at'] ?? '');\n", what='list')
    s = rep(s, "            if ($id === '' || $id === 'utama') jsonOut(['ok' => false, 'error' => 'Nomor utama tidak bisa dihapus dari sini.'], 400);\n",
            "            if ($id === '') jsonOut(['ok' => false, 'error' => 'Nomor tidak ditemukan.'], 400);\n" + rd('del227.php'), what='delete')
    s = rep(s, "        if ($op === 'qr') {\n            list($ok, $d) = wahaEnsureSession($wa);\n",
            "        if ($op === 'qr' && ($chId === '' || $chId === 'utama') && !empty($wa['removed_at'])) {" + C + " — scan ulang = aktif lagi\n"
            "            $s2 = getSettings(); unset($s2['whatsapp_api']['removed_at'], $s2['whatsapp_api']['removed_by']); writeJson(SETTINGS_FILE, $s2);\n"
            "            unset($wa['removed_at']);\n"
            "            try { waAuditLog('wa_number_restore_main', $u['username'], '', ['ch' => 'utama']); } catch (\\Throwable $e) {}\n"
            "        }\n"
            "        if ($op === 'qr') {\n            list($ok, $d) = wahaEnsureSession($wa);\n", what='qr')
    save(API, s)

s = open(JS, encoding='utf-8').read()
if TAG in s: print('SUDAH', JS)
else:
    s = rep(s, "          if (sa && !x.primary) acts += '<button class=\"btn ghost sm\" type=\"button\" data-wn=\"del\" data-id=\"' + esc(x.id) + '\">Hapus</button>';\n",
            "          if (sa && !x.primary) acts += '<button class=\"btn ghost sm\" type=\"button\" data-wn=\"del\" data-id=\"' + esc(x.id) + '\">Hapus</button>';\n"
            "          if (role === 'super_admin' && x.primary && !x.removed) acts += '<button class=\"btn ghost sm\" type=\"button\" data-wn=\"delmain\" data-id=\"utama\" title=\"Lepas nomor utama (khusus Super Admin)\">Hapus</button>';" + C + "\n", what='acts')
    s = rep(s, "            (x.locked ? ' <span class=\"tag\" style=\"background:#fee2e2;color:#991b1b\" title=\"Di luar batas paket",
            "            (x.removed ? ' <span class=\"tag\" style=\"background:#f1f5f9;color:#475569\" title=\"' + esc('Dilepas Super Admin ' + (x.removed_at || '') + '. Scan QR / isi Phone Number ID lagi untuk memakai.') + '\">Dilepas</span>' : '') +" + C + "\n"
            "            (x.locked ? ' <span class=\"tag\" style=\"background:#fee2e2;color:#991b1b\" title=\"Di luar batas paket", what='tag')
    s = rep(s, "        else if (b.dataset.wn === 'del') wnDelete(row);\n",
            "        else if (b.dataset.wn === 'del') wnDelete(row);\n"
            "        else if (b.dataset.wn === 'delmain') wnDelMain(row);" + C + "\n", what='handler')
    s = rep(s, "  function wnDelete(row) {\n", rd('js227.js') + "  function wnDelete(row) {\n", what='fnjs')
    save(JS, s)

s = open(HT, encoding='utf-8').read()
if TAG in s: print('SUDAH', HT)
else:
    s = rep(s, 'app.js?v=1.2.226', 'app.js?v=1.2.227', what='cachebust')
    s = s.replace('</body>', '<!-- ' + TAG + ' -->\n</body>', 1) if '</body>' in s else s + '\n<!-- ' + TAG + ' -->\n'
    save(HT, s)
