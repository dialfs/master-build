/* ---------- v1.2.238: lead-qualified — konversi offline dari chat WhatsApp ----------
 * Menutup loop wa-atribusi (v1.2.175): saat Lead Rating kontak naik ke tahap "qualified"
 * (bawaan Hot Prospect / Active Customer), kontak dicatat SEKALI di data/oconv.json beserta
 * klik iklannya (gclid / gbraid / wbraid / fbclid dari wa-attr.json, maks 90 hari).
 *  - Google Ads: CSV untuk Scheduled upload (HTTPS) di action=oconv_csv&k=<token>,
 *    kolom Google Click ID + Phone Number (SHA-256, E.164) untuk Enhanced Conversions for leads.
 *  - Meta: event Conversions API (action_source system_generated) dengan nomor HP ter-hash,
 *    fbc dari fbclid bila ada; gagal -> dicoba ulang oleh cron_tick (maks 6 hari, 5x).
 * Pengaturan: settings.oconv (Super Admin, Pengaturan > Widget & API). Bawaan MATI. */
function deiOconvCfg($s = null) {
    $s = is_array($s) ? $s : getSettings();
    $o = (isset($s['oconv']) && is_array($s['oconv'])) ? $s['oconv'] : [];
    $m = (isset($o['meta']) && is_array($o['meta'])) ? $o['meta'] : [];
    $st = array_values(array_filter((array)($o['stages'] ?? ['hot_prospect', 'active_customer']), function ($x) { return in_array($x, ['warm', 'hot_prospect', 'active_customer'], true); }));
    return ['on' => !empty($o['on']), 'stages' => $st ?: ['hot_prospect', 'active_customer'],
            'name' => trim((string)($o['name'] ?? '')) !== '' ? mb_substr(trim((string)$o['name']), 0, 100) : 'WA Lead Qualified',
            'value' => max(0, (float)($o['value'] ?? 0)), 'cur' => preg_match('/^[A-Z]{3}$/', (string)($o['cur'] ?? '')) ? (string)$o['cur'] : 'IDR',
            'phone' => !array_key_exists('phone', $o) || !empty($o['phone']), 'k' => (string)($o['k'] ?? ''),
            'meta' => ['on' => !empty($m['on']), 'pixel' => preg_replace('/\D/', '', (string)($m['pixel'] ?? '')), 'token' => (string)($m['token'] ?? ''),
                       'event' => preg_match('/^[A-Za-z][A-Za-z0-9_]{1,49}$/', (string)($m['event'] ?? '')) ? (string)$m['event'] : 'QualifiedLead',
                       'test' => preg_replace('/[^A-Za-z0-9]/', '', (string)($m['test'] ?? ''))]];
}
function deiOconvFile() { return DATA_DIR . '/oconv.json'; }
/* atribusi mentah nomor ini (tanpa batas 30 hari deiWaAttrFor), maks 90 hari = jendela klik Google Ads */
function deiOconvAttr($num) {
    $all = readJson(DATA_DIR . '/wa-attr.json', []);
    $a = (is_array($all) && is_array($all[$num] ?? null)) ? $all[$num] : null;
    return ($a && time() - (int)($a['t'] ?? 0) <= 90 * 86400) ? $a : null;
}
/* klik iklan dari atribusi: jenis ID klik Google dibaca dari query halaman landing (widget menyimpan gclid||gbraid||wbraid) */
function deiOconvClick($a) {
    $o = ['gclid' => '', 'gbraid' => '', 'wbraid' => '', 'fbclid' => '', 'ft' => (int)($a['t'] ?? 0)];
    if (!is_array($a)) return $o;
    $q = []; $pg = (string)($a['page'] ?? ''); $qs = strpos($pg, '?') !== false ? substr($pg, strpos($pg, '?') + 1) : '';
    if ($qs !== '') parse_str($qs, $q);
    foreach (['gclid', 'gbraid', 'wbraid', 'fbclid'] as $k) { $v = trim((string)($q[$k] ?? '')); if ($v !== '' && preg_match('/^[A-Za-z0-9_\-.]{6,300}$/', $v)) $o[$k] = $v; }
    $g = trim((string)($a['gclid'] ?? ''));
    if (($a['how'] ?? '') !== 'ctwa' && $g !== '' && $o['gclid'] === '' && $o['gbraid'] === '' && $o['wbraid'] === '' && preg_match('/^[A-Za-z0-9_\-.]{6,300}$/', $g)) $o['gclid'] = $g;
    return $o;
}
function deiOconvPhone($num, $plus) {
    $d = preg_replace('/\D/', '', (string)$num);
    if (strpos($d, '0') === 0) $d = '62' . substr($d, 1);
    return hash('sha256', ($plus ? '+' : '') . $d);
}
/* dipanggil waSetContactStage: catat sekali saat pertama kali masuk tahap qualified */
function deiOconvOnStage($num, $prev, $stage) {
    $num = preg_replace('/\D/', '', (string)$num);
    $cfg = deiOconvCfg();
    if (!$cfg['on'] || $num === '' || !in_array($stage, $cfg['stages'], true) || in_array($prev, $cfg['stages'], true)) return null;
    $a = deiOconvAttr($num); $ck = deiOconvClick($a);
    $row = ['t' => time(), 'stage' => (string)$stage, 'how' => (string)($a['how'] ?? ''), 'src' => (string)($a['src'] ?? ''), 'med' => (string)($a['med'] ?? ''),
            'cmp' => (string)($a['cmp'] ?? ''), 'code' => (string)($a['code'] ?? '')] + $ck;
    $new = deiWithLock('oconv', function () use ($num, $row) {
        $all = readJson(deiOconvFile(), []); if (!is_array($all)) $all = [];
        if (isset($all[$num])) return false;
        $lim = time() - 180 * 86400;
        foreach ($all as $k => $v) { if (!is_array($v) || (int)($v['t'] ?? 0) < $lim) unset($all[$k]); }
        if (count($all) >= 20000) $all = array_slice($all, -15000, null, true);
        $all[$num] = $row;
        writeJson(deiOconvFile(), $all);
        return true;
    });
    if (!$new) return null;
    if ($cfg['meta']['on']) deiOconvMetaSend($num, $cfg);
    return $row;
}
function deiOconvSet($num, $patch) {
    deiWithLock('oconv', function () use ($num, $patch) {
        $all = readJson(deiOconvFile(), []); if (!is_array($all) || !is_array($all[$num] ?? null)) return;
        $all[$num] = array_merge($all[$num], $patch);
        writeJson(deiOconvFile(), $all);
    });
}
function deiOconvMetaPost($pixel, $token, $body) {
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'cURL tidak tersedia di server.'];
    $ch = curl_init(DEI_META_GRAPH . '/' . $pixel . '/events?access_token=' . rawurlencode($token));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES)]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
    if ($raw === false) return ['ok' => false, 'error' => 'Koneksi ke Meta gagal: ' . $cerr];
    $d = json_decode((string)$raw, true);
    if (!is_array($d)) return ['ok' => false, 'error' => 'Respons Meta tidak valid (HTTP ' . $code . ').'];
    if (isset($d['error'])) return ['ok' => false, 'error' => mb_substr((string)($d['error']['error_user_msg'] ?? ($d['error']['message'] ?? 'Error Meta')), 0, 200)];
    return ['ok' => true, 'received' => (int)($d['events_received'] ?? 0)];
}
function deiOconvMetaEvent($num, $row, $cfg) {
    $ud = ['ph' => [deiOconvPhone($num, false)], 'external_id' => [deiOconvPhone($num, false)]];
    if (($row['fbclid'] ?? '') !== '') $ud['fbc'] = 'fb.1.' . (max(1, (int)($row['ft'] ?? 0)) * 1000) . '.' . $row['fbclid'];
    $cd = ['lead_event_source' => 'DEI Chatbot', 'event_source' => 'crm', 'lead_stage' => (string)($row['stage'] ?? '')];
    if ($cfg['value'] > 0) { $cd['value'] = $cfg['value']; $cd['currency'] = $cfg['cur']; }
    return ['event_name' => $cfg['meta']['event'], 'event_time' => (int)$row['t'], 'event_id' => 'dei_ql_' . $num,
            'action_source' => 'system_generated', 'user_data' => $ud, 'custom_data' => $cd];
}
function deiOconvMetaSend($num, $cfg = null) {
    $cfg = $cfg ?: deiOconvCfg();
    $m = $cfg['meta'];
    if (!$m['on'] || $m['pixel'] === '' || $m['token'] === '') return false;
    $all = readJson(deiOconvFile(), []); $row = is_array($all[$num] ?? null) ? $all[$num] : null;
    if (!$row || !empty($row['m_ok'])) return false;
    if (time() - (int)$row['t'] > 6 * 86400) { deiOconvSet($num, ['m_err' => 'Lewat 7 hari, tidak dikirim ke Meta.', 'm_try' => 99]); return false; }
    $body = ['data' => [deiOconvMetaEvent($num, $row, $cfg)]];
    if ($m['test'] !== '') $body['test_event_code'] = $m['test'];
    $r = deiOconvMetaPost($m['pixel'], $m['token'], $body);
    deiOconvSet($num, $r['ok'] ? ['m_ok' => time(), 'm_err' => '', 'm_test' => $m['test'] !== '' ? 1 : 0]
                               : ['m_err' => (string)$r['error'], 'm_try' => (int)($row['m_try'] ?? 0) + 1, 'm_last' => time()]);
    return $r['ok'];
}
/* cron_tick: kirim ulang yang gagal (maks 5x, jeda >= 10 menit, maks 20 per tick) */
function deiOconvMetaRetry() {
    $cfg = deiOconvCfg();
    if (!$cfg['on'] || !$cfg['meta']['on']) return 0;
    $all = readJson(deiOconvFile(), []); if (!is_array($all)) return 0;
    $n = 0;
    foreach ($all as $num => $row) {
        if ($n >= 20) break;
        if (!is_array($row) || !empty($row['m_ok']) || (int)($row['m_try'] ?? 0) >= 5 || time() - (int)($row['m_last'] ?? 0) < 600) continue;
        if (time() - (int)($row['t'] ?? 0) > 7 * 86400) continue;
        deiOconvMetaSend((string)$num, $cfg); $n++;
    }
    return $n;
}
/* CSV Google Ads (conversions from clicks + data pengguna); hanya baris ber-gclid, qualified <= 60 hari, klik <= 90 hari */
function deiOconvCsv($cfg) {
    $all = readJson(deiOconvFile(), []); if (!is_array($all)) $all = [];
    $f = fopen('php://temp', 'w+');
    fwrite($f, "Parameters:TimeZone=+0700\n");
    $hd = ['Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency'];
    if ($cfg['phone']) $hd[] = 'Phone Number';
    fputcsv($f, $hd);
    $n = 0;
    foreach ($all as $num => $row) {
        if (!is_array($row) || ($row['gclid'] ?? '') === '') continue;
        if (time() - (int)$row['t'] > 60 * 86400 || ((int)($row['ft'] ?? 0) > 0 && (int)$row['t'] - (int)$row['ft'] > 90 * 86400)) continue;
        $line = [$row['gclid'], $cfg['name'], wibDate('Y-m-d H:i:s', (int)$row['t']), $cfg['value'] > 0 ? $cfg['value'] : 1, $cfg['cur']];
        if ($cfg['phone']) $line[] = deiOconvPhone((string)$num, true);
        fputcsv($f, $line); $n++;
    }
    rewind($f); $csv = stream_get_contents($f); fclose($f);
    return [$csv, $n];
}
function deiOconvBaseUrl() {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $path = (string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/api/index.php'), '?');
    return ($https ? 'https' : 'http') . '://' . $host . $path;
}
