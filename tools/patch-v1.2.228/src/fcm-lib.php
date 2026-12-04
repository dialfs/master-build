<?php
/* v1.2.228: app-push — relay notifikasi aplikasi Android (FCM HTTP v1).
 * Kredensial: data/fcm-service-account.json (unduh dari Firebase Console > Project settings > Service accounts).
 * Token akses OAuth2 di-cache di data/fcm-access.json (±55 menit).
 * Log: data/push-relay-log.json (300 terakhir). Gagal beruntun >= 5 -> Telegram (maks 1x/jam). */

const FCM_SA_FILE = DATA_DIR . '/fcm-service-account.json';
const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

function fcmB64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

function fcmServiceAccount(): ?array {
    if (!is_file(FCM_SA_FILE)) return null;
    $sa = json_decode((string)file_get_contents(FCM_SA_FILE), true);
    if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key']) || empty($sa['project_id'])) return null;
    return $sa;
}

/** @return array{0:?string,1:string} [token, error] */
function fcmAccessToken(array $sa, bool $force = false): array {
    $cf = DATA_DIR . '/fcm-access.json'; $now = time();
    $c = readJson($cf, []);
    if (!$force && is_array($c) && !empty($c['tok']) && (int)($c['exp'] ?? 0) > $now + 120 && ($c['ce'] ?? '') === $sa['client_email']) return [(string)$c['tok'], ''];
    $aud = (string)($sa['token_uri'] ?? 'https://oauth2.googleapis.com/token');
    $jwt = fcmB64u(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.'
         . fcmB64u(json_encode(['iss' => $sa['client_email'], 'scope' => FCM_SCOPE, 'aud' => $aud, 'iat' => $now, 'exp' => $now + 3600]));
    $pk = openssl_pkey_get_private((string)$sa['private_key']);
    if (!$pk || !openssl_sign($jwt, $sig, $pk, OPENSSL_ALGO_SHA256)) return [null, 'private_key service account tidak bisa dipakai'];
    $jwt .= '.' . fcmB64u($sig);
    $ch = curl_init($aud);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt])]);
    $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    $j = json_decode((string)$resp, true);
    if ($code !== 200 || empty($j['access_token'])) return [null, 'OAuth Google HTTP ' . $code . ' ' . ($err ?: mb_substr((string)($j['error_description'] ?? $j['error'] ?? $resp), 0, 160))];
    writeJson($cf, ['tok' => $j['access_token'], 'exp' => $now + (int)($j['expires_in'] ?? 3600), 'ce' => $sa['client_email']]);
    return [(string)$j['access_token'], ''];
}

/** Kirim satu pesan data ke banyak token (paralel, 20 sekaligus).
 *  @return array{sent:int,failed:int,invalid:string[],error:string} */
function fcmSendMany(array $sa, array $tokens, array $data, string $prio, bool $retried = false): array {
    list($at, $err) = fcmAccessToken($sa);
    if (!$at) return ['sent' => 0, 'failed' => count($tokens), 'invalid' => [], 'error' => $err];
    $base = rtrim((string)($sa['dei_fcm_base'] ?? 'https://fcm.googleapis.com'), '/');
    $url = $base . '/v1/projects/' . rawurlencode((string)$sa['project_id']) . '/messages:send';
    $sent = 0; $failed = 0; $invalid = []; $lastErr = ''; $authFail = [];
    foreach (array_chunk($tokens, 20) as $chunk) {
        $mh = curl_multi_init(); $hs = [];
        foreach ($chunk as $t) {
            $msg = ['message' => ['token' => $t, 'data' => $data,
                    'android' => ['priority' => $prio === 'high' ? 'HIGH' : 'NORMAL', 'ttl' => $prio === 'high' ? '86400s' : '259200s']]];
            $h = curl_init($url);
            curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $at],
                CURLOPT_POSTFIELDS => json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            curl_multi_add_handle($mh, $h); $hs[$t] = $h;
        }
        do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1.0); } while ($run && $st === CURLM_OK);
        foreach ($hs as $t => $h) {
            $code = (int)curl_getinfo($h, CURLINFO_HTTP_CODE); $body = (string)curl_multi_getcontent($h); $cerr = curl_error($h);
            curl_multi_remove_handle($mh, $h); curl_close($h);
            if ($code === 200) { $sent++; continue; }
            $j = json_decode($body, true); $e = is_array($j['error'] ?? null) ? $j['error'] : [];
            $codes = [];
            foreach ((array)($e['details'] ?? []) as $d) { if (!empty($d['errorCode'])) $codes[] = (string)$d['errorCode']; }
            $msgTxt = (string)($e['message'] ?? '');
            if ($code === 401) { $authFail[] = $t; continue; }
            if ($code === 404 || in_array('UNREGISTERED', $codes, true)
                || ($code === 400 && stripos($msgTxt, 'registration token') !== false)) { $invalid[] = $t; continue; }
            $failed++; $lastErr = 'FCM HTTP ' . $code . ' ' . ($cerr ?: mb_substr($msgTxt ?: $body, 0, 160));
        }
        curl_multi_close($mh);
    }
    if ($authFail) {
        if (!$retried) {   // token akses ditolak: minta baru sekali, ulangi yang gagal
            @unlink(DATA_DIR . '/fcm-access.json');
            $r = fcmSendMany($sa, $authFail, $data, $prio, true);
            return ['sent' => $sent + $r['sent'], 'failed' => $failed + $r['failed'], 'invalid' => array_merge($invalid, $r['invalid']), 'error' => $r['error'] ?: $lastErr];
        }
        $failed += count($authFail); $lastErr = 'FCM HTTP 401 (token akses ditolak)';
    }
    return ['sent' => $sent, 'failed' => $failed, 'invalid' => $invalid, 'error' => $lastErr];
}

/** Batas: 120 panggilan relay / menit per tenant. true = boleh. */
function fcmRelayAllow(string $tid): bool {
    $f = DATA_DIR . '/push-relay-rl.json'; $now = time();
    $fp = @fopen($f, 'c+'); $rows = [];
    if ($fp) { flock($fp, LOCK_EX); $rows = json_decode((string)stream_get_contents($fp), true); if (!is_array($rows)) $rows = []; }
    foreach ($rows as $k => $v) { $rows[$k] = array_values(array_filter((array)$v, function ($t) use ($now) { return (int)$t > $now - 60; })); if (!$rows[$k]) unset($rows[$k]); }
    $ok = count($rows[$tid] ?? []) < 120;
    if ($ok) $rows[$tid][] = $now;
    if ($fp) { ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($rows)); fflush($fp); flock($fp, LOCK_UN); fclose($fp); }
    return $ok;
}

function fcmRelayLog(string $tid, array $r, int $n, string $tag): void {
    $now = time();
    $lf = DATA_DIR . '/push-relay-log.json'; $log = readJson($lf, []); if (!is_array($log)) $log = [];
    array_unshift($log, ['ts' => gmdate('Y-m-d H:i:s', $now + 7 * 3600), 'tid' => $tid, 'tag' => $tag, 'n' => $n, 'sent' => $r['sent'], 'failed' => $r['failed'], 'invalid' => count($r['invalid']), 'err' => $r['error']]);
    writeJson($lf, array_slice($log, 0, 300));
    $sf = DATA_DIR . '/push-relay-state.json'; $s = readJson($sf, []); if (!is_array($s)) $s = [];
    $bad = $r['sent'] === 0 && $r['failed'] > 0;
    $s['streak'] = $bad ? (int)($s['streak'] ?? 0) + 1 : 0;
    if ($bad && $s['streak'] >= 5 && $now - (int)($s['alerted'] ?? 0) > 3600) {
        $s['alerted'] = $now;
        if (function_exists('suTelegram')) suTelegram("Notifikasi aplikasi (FCM) gagal {$s['streak']}x beruntun. Terakhir: tenant {$tid} — {$r['error']}");
    }
    writeJson($sf, $s);
}
