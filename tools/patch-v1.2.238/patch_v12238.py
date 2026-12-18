#!/usr/bin/env python3
"""v1.2.238 lead-qualified (TENANT): konversi offline dari chat WhatsApp ke Google Ads & Meta.
- Lead Rating naik ke tahap qualified (bawaan Hot Prospect / Active Customer) -> dicatat sekali di data/oconv.json
  beserta klik iklan dari wa-attr.json (v1.2.175: gclid/gbraid/wbraid/fbclid, maks 90 hari).
- Google Ads: action=oconv_csv&k=<token> (Scheduled upload HTTPS), kolom GCLID + Phone Number SHA-256 (EC for leads).
- Meta: Conversions API action_source system_generated, ph/external_id SHA-256, fbc dari fbclid; retry di cron_tick.
- Pengaturan: Widget & API > kartu "Konversi Lead Qualified" (Super Admin), JS mandiri di index.html — app.js TIDAK berubah.
Idempoten: backup -> replace anchor. Argumen: folder Herd (bawaan ~/Herd)."""
import os, sys, time, shutil
H = os.path.expanduser(sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd')
T = H + '/dei-tenant'; TD = os.path.dirname(os.path.abspath(__file__))
API = T + '/api/index.php'; HTML = T + '/dashboard/chatbot-ai/index.html'
TAG = 'v1.2.238: lead-qualified'; stamp = time.strftime('%Y%m%d-%H%M%S')
NOBAK = '--no-backup' in sys.argv
rd = lambda p: open(p, encoding='utf-8').read()
def wr(p, s): open(p, 'w', encoding='utf-8').write(s)
def rep(s, old, new, label, n=1):
    c = s.count(old); assert c == n, '%s: anchor %d kali (harus %d)' % (label, c, n); return s.replace(old, new)
def patch(p, fn):
    s = rd(p)
    if TAG in s: print('sudah:', p); return
    if not NOBAK: shutil.copy2(p, p + '.bak-v12238-' + stamp)
    wr(p, fn(s)); print('OK', p)
C = '   // ' + TAG
FUNCS = rd(TD + '/src/funcs238.php')
ACTS = rd(TD + '/src/actions238.php')
CARD = rd(TD + '/src/card238.html')

def api(s):
    assert "define('DEI_VERSION', 'v1.2.237');" in s, 'dei-tenant bukan v1.2.237'
    s = rep(s, "define('DEI_VERSION', 'v1.2.237');   // v1.2.237:",
               "define('DEI_VERSION', 'v1.2.238');   // " + TAG + " — Lead Rating qualified dikirim balik ke Google Ads (CSV scheduled upload, GCLID + HP hash) & Meta Conversions API; v1.2.237:", 'versi')
    s = rep(s, "/* Kode ref di teks -> simpan atribusi nomor ini; kembalikan teks tanpa kode. */\n",
               FUNCS + "/* Kode ref di teks -> simpan atribusi nomor ini; kembalikan teks tanpa kode. */\n", 'funcs')
    s = rep(s, "    if ($number === '' || !contactStageValid($stage)) return false;\n"
               "    waContactUpdate($number, function (&$c) use ($stage, $vip) {   // v1.2.71\n"
               "        $c['stage']            = $stage;\n",
               "    if ($number === '' || !contactStageValid($stage)) return false;\n"
               "    $prev = '';" + C + "\n"
               "    waContactUpdate($number, function (&$c) use ($stage, $vip, &$prev) {   // v1.2.71\n"
               "        $prev = (string)($c['stage'] ?? '');" + C + "\n"
               "        $c['stage']            = $stage;\n", 'stage-prev')
    s = rep(s, "        $c['stage_updated_at'] = date('Y-m-d H:i:s');\n    });\n    return true;\n}\n",
               "        $c['stage_updated_at'] = date('Y-m-d H:i:s');\n    });\n"
               "    try { deiOconvOnStage($number, $prev, $stage); } catch (\\Throwable $e) { error_log('oconv: ' . $e->getMessage()); }" + C + "\n"
               "    return true;\n}\n", 'stage-hook')
    s = rep(s, "    /* ---------- v1.2.176: meta-campaign — token Meta Ads (ads_read), super admin ---------- */\n",
               ACTS + "    /* ---------- v1.2.176: meta-campaign — token Meta Ads (ads_read), super admin ---------- */\n", 'actions')
    s = rep(s, "        try { $r['closed'] = autoClosingSweep($s); }",
               "        try { $r['oconv_meta'] = deiOconvMetaRetry(); } catch (\\Throwable $e) { $r['err_oconv'] = $e->getMessage(); }" + C + "\n"
               "        try { $r['closed'] = autoClosingSweep($s); }", 'cron')
    return s

def html(s):
    return rep(s, '        <div class="help" id="ma_result"></div>\n      </div>\n',
                  '        <div class="help" id="ma_result"></div>\n      </div>\n' + CARD, 'card')

patch(API, api)
patch(HTML, html)
