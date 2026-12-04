#!/usr/bin/env python3
"""v1.2.228 (app-push): backend aplikasi Android DEI Chatbot (F1).
Tenant (api/index.php):
- fcm-subs.json: save_fcm_token / delete_fcm_token (semua peran, termasuk Sales).
- sendPushToUsers: selain Web Push, kirim ke perangkat aplikasi lewat pusat push_relay; token UNREGISTERED dihapus.
- Semua titik notifikasi memakai deiPushSubscribers() (Web Push + aplikasi), jadi pengguna yang hanya pakai aplikasi tetap dapat notif.
- Pairing QR: app_pair_create (login) -> <dashboard>#app-pair=<kode> 5 menit sekali pakai; app_pair_redeem (publik) -> token + device_key.
- app_resume (publik): device_key -> token baru; gugur bila password diganti / perangkat dilepas. app_devices, app_device_revoke, app_push_test, app_info.
Pusat (backend/index.php + backend/fcm-lib.php): push_relay -> FCM HTTP v1 (service account hanya di pusat), aktif & trial boleh.
Butuh v1.2.227. Idempoten. Pakai: patch_v12228.py [~/Herd] [--no-backup]"""
import os, sys, time, shutil
arg = sys.argv[1] if len(sys.argv) > 1 and not sys.argv[1].startswith('--') else '~/Herd'
H = os.path.expanduser(arg); T = H + '/dei-tenant'; P = H + '/dei-pusat'
TD = os.path.dirname(os.path.abspath(__file__))
TAG = 'v1.2.228: app-push'; NEED = 'v1.2.227: hapus-nomor-utama'
stamp = time.strftime('%Y%m%d-%H%M%S'); NOBAK = '--no-backup' in sys.argv
def rep(s, old, new, n=1, what=''):
    c = s.count(old); assert c == n, 'anchor %s: ditemukan %d, harus %d' % (what or old[:60], c, n)
    return s.replace(old, new)
def save(p, s):
    if not NOBAK and os.path.exists(p): shutil.copy2(p, p + '.bak-v12228-' + stamp)
    open(p, 'w', encoding='utf-8').write(s); print('OK', p)
rd = lambda f: open(os.path.join(TD, 'src', f), encoding='utf-8').read()
C = '   // ' + TAG

# ---------------- tenant ----------------
API = T + '/api/index.php'
s = open(API, encoding='utf-8').read()
if TAG in s: print('SUDAH', API)
else:
    assert NEED in s, 'v1.2.227 belum terpasang di ' + API
    s = rep(s, "define('DEI_VERSION', 'v1.2.227');   // v1.2.227:",
            "define('DEI_VERSION', 'v1.2.228');   // " + TAG + " — backend aplikasi Android: token FCM, relay notifikasi lewat pusat, pairing QR & device key; v1.2.227:", what='ver')
    s = rep(s, "// === /v1.2.8 sendPushToUsers ===\n", "// === /v1.2.8 sendPushToUsers ===\n" + rd('fcm228.php'), what='fn')
    s = rep(s, "    if (!file_exists($vendorAutoload) || !file_exists($vapidFile) || !file_exists($subsFile)) return;\n",
            "    if (function_exists('deiFcmPush')) deiFcmPush($targetUsers, $title, $body, $url, $tag);" + C + " — perangkat aplikasi\n"
            "    if (!file_exists($vendorAutoload) || !file_exists($vapidFile) || !file_exists($subsFile)) return;\n", what='sendPush')
    s = rep(s, "        $f = DATA_DIR . '/push-subs.json';\n        if (!is_file($f)) return;\n"
               "        $subs = json_decode((string)file_get_contents($f), true);\n        if (!is_array($subs) || !$subs) return;\n"
               "        $keys = array_keys($subs);\n",
            "        $keys = deiPushSubscribers();" + C + "\n        if (!$keys) return;\n", what='webNotify')
    s = rep(s, "array_keys(readJson(DATA_DIR . '/push-subs.json', []))", "deiPushSubscribers()", n=2, what='subs2')
    s = rep(s, "array_keys((array)readJson(DATA_DIR . '/push-subs.json', []))", "deiPushSubscribers()", what='subs-gc')
    s = rep(s, "    $deiPushSubsFile = DATA_DIR . '/push-subs.json';\n    if (file_exists($deiPushSubsFile)) {\n"
               "        $deiPushSubs = json_decode(file_get_contents($deiPushSubsFile), true);\n"
               "        if (is_array($deiPushSubs) && !empty($deiPushSubs)) {\n",
            "    $deiPushKeys = deiPushSubscribers();" + C + " — Web Push + aplikasi\n    if ($deiPushKeys) {\n        {\n", what='wa-hook1')
    s = rep(s, "            $deiWaTargets = getPushTargetsByTopic($deiWaTopic, array_keys($deiPushSubs));\n",
            "            $deiWaTargets = getPushTargetsByTopic($deiWaTopic, $deiPushKeys);\n", what='wa-hook2')
    s = rep(s, "            $deiWebPushFile = DATA_DIR . '/push-subs.json';\n            if (file_exists($deiWebPushFile)) {\n"
               "                $deiWebSubs = json_decode(file_get_contents($deiWebPushFile), true);\n"
               "                if (is_array($deiWebSubs) && !empty($deiWebSubs)) {\n",
            "            $deiWebKeys = deiPushSubscribers();" + C + " — Web Push + aplikasi\n            if ($deiWebKeys) {\n                {\n", what='web-hook1')
    s = rep(s, "                    $deiWebTargets = getPushTargetsByTopic($deiWebTopic, array_keys($deiWebSubs));\n",
            "                    $deiWebTargets = getPushTargetsByTopic($deiWebTopic, $deiWebKeys);\n", what='web-hook2')
    s = rep(s, "'tasks_list', 'task_save', 'task_note', 'task_delete', 'sales_list'];\n",
            "'tasks_list', 'task_save', 'task_note', 'task_delete', 'sales_list',\n"
            "            'save_fcm_token', 'delete_fcm_token', 'app_pair_create', 'app_devices', 'app_device_revoke', 'app_push_test'];" + C + "\n", what='sales')
    s = rep(s, "    case 'save_push_subscription': {\n", rd('case228.php') + "    case 'save_push_subscription': {\n", what='cases')
    assert "'/push-subs.json', []))" not in s, 'masih ada pembacaan push-subs lama'
    save(API, s)

# ---------------- pusat ----------------
PB = P + '/backend/index.php'
s = open(PB, encoding='utf-8').read()
if TAG in s: print('SUDAH', PB)
else:
    s = rep(s, " *   - wa_down_notify    tenant: nomor WAHA terputus -> WA ke pemilik lewat sesi OTP (v1.2.179: notif-putus-wa)\n",
            " *   - wa_down_notify    tenant: nomor WAHA terputus -> WA ke pemilik lewat sesi OTP (v1.2.179: notif-putus-wa)\n"
            " *   - push_relay        tenant: notifikasi aplikasi Android lewat FCM HTTP v1 (" + TAG + ")\n", what='doc')
    s = rep(s, "require_once __DIR__ . '/support-lib.php';   // v1.2.192: asisten-support\n",
            "require_once __DIR__ . '/support-lib.php';   // v1.2.192: asisten-support\n"
            "require_once __DIR__ . '/fcm-lib.php';" + C + "\n", what='req')
    s = rep(s, "    /* v1.2.184: lupa-password — tenant meminta pusat mengirim email transaksional",
            rd('relay228.php') + "    /* v1.2.184: lupa-password — tenant meminta pusat mengirim email transaksional", what='case')
    save(PB, s)
FL = P + '/backend/fcm-lib.php'
if os.path.exists(FL) and open(FL, encoding='utf-8').read() == rd('fcm-lib.php'): print('SUDAH', FL)
else: save(FL, rd('fcm-lib.php'))
