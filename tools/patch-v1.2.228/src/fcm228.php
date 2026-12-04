
/* ============================================================
 * v1.2.228: app-push — aplikasi Android "DEI Chatbot"
 *  - fcm-subs.json  : token FCM per pengguna (per perangkat)
 *  - app-devices.json: perangkat yang dipasangkan lewat QR (device_key, hanya hash yang disimpan)
 *  - app-pair.json  : kode pairing sekali pakai (5 menit, hanya hash)
 *  Kirim notifikasi: tenant -> pusat ?action=push_relay -> FCM HTTP v1.
 *  Kredensial Firebase hanya ada di pusat. Web Push lama tetap jalan.
 * ============================================================ */
define('FCM_SUBS_FILE', DATA_DIR . '/fcm-subs.json');
define('APP_DEVICES_FILE', DATA_DIR . '/app-devices.json');
define('APP_PAIR_FILE', DATA_DIR . '/app-pair.json');
define('APP_PAIR_TTL', 300);
define('APP_MAX_DEVICES', 10);

function deiFcmSubsRead() { $a = readJson(FCM_SUBS_FILE, []); return is_array($a) ? $a : []; }
// Pengguna yang bisa menerima notifikasi: Web Push ATAU aplikasi (menggantikan array_keys(push-subs.json)).
function deiPushSubscribers() {
    $k = [];
    foreach ([DATA_DIR . '/push-subs.json', FCM_SUBS_FILE] as $f) {
        $a = readJson($f, []);
        if (!is_array($a)) continue;
        foreach ($a as $u => $list) { if (is_array($list) && $list) $k[(string)$u] = true; }
    }
    return array_keys($k);
}
function deiApiUrl() { return preg_replace('#dashboard/chatbot-ai/$#', 'api/index.php', deiDashboardUrl()); }
function deiFcmPrio($tag) { return in_array((string)$tag, ['dei-wa', 'dei-web', 'dei-wa-health', 'dei-test'], true) ? 'high' : 'normal'; }
function deiFcmChannel($tag) {
    $tag = (string)$tag;
    if ($tag === 'dei-wa-health') return 'alert';
    return in_array($tag, ['dei-wa', 'dei-web', 'dei-test'], true) ? 'chat' : 'info';
}
function deiFcmValidToken($t) { return is_string($t) && preg_match('/^[A-Za-z0-9_:\-\.]{20,4096}$/', $t); }

/* Kirim ke perangkat aplikasi milik $users. Return null bila tidak ada yang dikirim, atau hasil relay. */
function deiFcmPush($users, $title, $body, $url, $tag = 'dei-wa') {
    try {
        $all = deiFcmSubsRead();
        if (!$all) return null;
        $toks = [];
        foreach (array_unique(array_map('strval', (array)$users)) as $u) {
            foreach ((array)($all[$u] ?? []) as $d) { $t = (string)($d['token'] ?? ''); if ($t !== '') $toks[$t] = true; }
        }
        if (!$toks) return null;
        $cs = getSettings()['central_server'] ?? [];
        if (empty($cs['url']) || empty($cs['tenant_id']) || empty($cs['license_key'])) return ['ok' => false, 'error' => 'Server pusat belum dikonfigurasi.'];
        $toks = array_slice(array_keys($toks), 0, 100);
        if (!empty($GLOBALS['dei_dry'])) return ['ok' => true, 'dry' => true, 'tokens' => count($toks)];
        $msg = ['title' => mb_substr(trim((string)$title), 0, 100), 'body' => mb_substr(trim((string)$body), 0, 240),
                'url' => mb_substr((string)$url, 0, 500), 'tag' => (string)$tag, 'prio' => deiFcmPrio($tag), 'channel' => deiFcmChannel($tag),
                'tid' => (string)$cs['tenant_id'], 'brand' => deiBrandProduct()];
        $ch = curl_init(rtrim($cs['url'], '/') . '/backend/index.php?action=push_relay');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['tenant_id' => $cs['tenant_id'], 'license_key' => $cs['license_key'], 'tokens' => $toks, 'msg' => $msg], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
        $j = json_decode((string)$resp, true);
        $res = ($code === 200 && is_array($j) && !empty($j['ok']))
            ? ['ok' => true, 'configured' => !empty($j['configured']), 'sent' => (int)($j['sent'] ?? 0), 'failed' => (int)($j['failed'] ?? 0), 'invalid' => count((array)($j['invalid'] ?? []))]
            : ['ok' => false, 'error' => is_array($j) && !empty($j['error']) ? (string)$j['error'] : ('HTTP ' . $code . ($cerr ? ' ' . $cerr : ''))];
        $bad = array_values(array_filter((array)($j['invalid'] ?? []), 'is_string'));
        if ($bad) deiFcmDropTokens($bad);
        @file_put_contents(DATA_DIR . '/fcm-last.json', json_encode(['at' => wibDate('Y-m-d H:i:s'), 'tag' => (string)$tag, 'tokens' => count($toks)] + $res), LOCK_EX);
        if (empty($res['ok'])) error_log('[app-push] relay gagal: ' . $res['error']);
        return $res;
    } catch (\Throwable $e) { error_log('deiFcmPush: ' . $e->getMessage()); return ['ok' => false, 'error' => $e->getMessage()]; }
}
function deiFcmDropTokens($tokens) {
    $drop = array_fill_keys(array_map('strval', (array)$tokens), true);
    deiWithLock('fcm-subs', function () use ($drop) {
        $all = deiFcmSubsRead(); $ch = false;
        foreach ($all as $u => $list) {
            $keep = array_values(array_filter((array)$list, function ($d) use ($drop) { return empty($drop[(string)($d['token'] ?? '')]); }));
            if (count($keep) !== count((array)$list)) { $ch = true; if ($keep) $all[$u] = $keep; else unset($all[$u]); }
        }
        if ($ch) writeJson(FCM_SUBS_FILE, $all);
    });
}

/* ---------- perangkat (device_key) ---------- */
function deiAppDevRead() { $a = readJson(APP_DEVICES_FILE, []); return is_array($a) ? $a : []; }
function deiAppUserByName($uname) {
    foreach ((array)readJson(USERS_FILE, []) as $x) { if (is_array($x) && ($x['username'] ?? '') === $uname) return $x; }
    return null;
}
// Batas percobaan gagal per IP (kode pairing / device_key salah)
function deiAppRlBlocked($kind) {
    $all = readJson(DATA_DIR . '/app-rl.json', []); $k = $kind . ':' . clientIp(); $now = time();
    $hits = array_filter((array)($all[$k] ?? []), function ($t) use ($now) { return (int)$t > $now - 900; });
    return count($hits) >= 10;
}
function deiAppRlFail($kind) {
    deiWithLock('app-rl', function () use ($kind) {
        $all = readJson(DATA_DIR . '/app-rl.json', []); if (!is_array($all)) $all = [];
        $now = time(); $k = $kind . ':' . clientIp();
        foreach ($all as $kk => $v) { $all[$kk] = array_values(array_filter((array)$v, function ($t) use ($now) { return (int)$t > $now - 900; })); if (!$all[$kk]) unset($all[$kk]); }
        $all[$k][] = $now;
        writeJson(DATA_DIR . '/app-rl.json', $all);
    });
}
// Cek akun boleh masuk lewat aplikasi; return [user, role] atau jsonOut error.
function deiAppLoginCheck($uname, $method) {
    $users = readJson(USERS_FILE, []);
    $u = deiAppUserByName($uname);
    if (!$u) { deiLoginLog($uname, false, $method, 'unknown_user'); jsonOut(['ok' => false, 'error' => 'Akun tidak ditemukan. Pasangkan ulang aplikasi dari dashboard.', 'revoked' => true], 401); }
    $role = (string)($u['role'] ?? '');
    if (($role === 'wa_agent' || $role === 'supervisor') && !deiSeatAllowed($uname, $role, $users)) {
        deiLoginLog($uname, false, $method, 'seat_limit', ['name' => $u['name'] ?? $uname, 'role' => $role]);
        jsonOut(['ok' => false, 'error' => deiSeatMsg($role, deiFeatures())], 403);
    }
    if ($role === 'sales' && !crmOk215()) jsonOut(['ok' => false, 'error' => 'Akun Sales hanya bisa dipakai di paket Growth ke atas.'], 403);
    return [$u, $role];
}
function deiAppUserOut($u, $role) {
    return ['username' => (string)$u['username'], 'name' => $u['name'] ?? $u['username'], 'role' => $role, 'tour_seen' => (int)($u['tour_seen'] ?? 0)];
}
// === /v1.2.228 app-push ===
