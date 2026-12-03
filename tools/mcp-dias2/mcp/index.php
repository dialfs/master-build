<?php
/**
 * DEI Chatbot — MCP connector untuk Claude (tenant dias-2)
 * URL: https://chatbot.deintegra.com/dias-2/mcp/?k=<key>
 * MCP Streamable HTTP: JSON-RPC 2.0 lewat POST, balasan application/json (tanpa SSE).
 * Data chat, kontak & lead hanya DIBACA. Yang ditulis hanya task Claude (data/mcp-tasks.json).
 * Berdiri sendiri (tidak ikut paket update tenant). Mendukung penyimpanan file maupun mysql (data/server.php).
 */
date_default_timezone_set('Asia/Jakarta');   // semua tanggal = WIB
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
ini_set('display_errors', '0');

const MCP_VERSION = 'mcp-1.0.0';
define('DATA_DIR', dirname(__DIR__) . '/data');
define('KEY_FILE', DATA_DIR . '/mcp-key.php');       // <?php return '...';  (PHP: tidak bisa dibaca lewat browser)
define('TASKS_FILE', DATA_DIR . '/mcp-tasks.json');  // terpisah dari data/tasks.json milik menu Task dashboard
define('LOG_FILE', DATA_DIR . '/mcp-access.log');
define('RATE_FILE', DATA_DIR . '/mcp-rate.json');
define('RATE_MAX', 60);                              // permintaan per menit per IP
define('CUT', 300);                                  // potong pesan panjang (karakter)

/* ============================== util ============================== */
function readJson($f, $fb) { if (!is_file($f)) return $fb; $d = json_decode((string)@file_get_contents($f), true); return $d === null ? $fb : $d; }
/** Sama dengan writeJson tenant: tolak json_encode gagal, tulis ke berkas sementara lalu rename (atomic). */
function writeJson($f, $data) {
    $j = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($j === false) { error_log('mcp writeJson: json_encode gagal ' . json_last_error_msg()); return false; }
    $tmp = $f . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (file_put_contents($tmp, $j, LOCK_EX) === false) { @unlink($tmp); return false; }
    if (is_file($f) && ($p = @fileperms($f)) !== false) @chmod($tmp, $p & 0777);
    if (!@rename($tmp, $f)) { @unlink($tmp); return false; }
    return true;
}
function clientIp() {
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $k)
        if (!empty($_SERVER[$k])) { $ip = trim(explode(',', $_SERVER[$k])[0]); if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip; }
    return '0.0.0.0';
}
function accessLog($what) {   // tanpa isi pesan
    if (is_file(LOG_FILE) && filesize(LOG_FILE) > 1048576) @rename(LOG_FILE, LOG_FILE . '.1');
    @file_put_contents(LOG_FILE, date('Y-m-d H:i:s') . "\t" . clientIp() . "\t" . preg_replace('/[\r\n\t]+/', ' ', $what) . "\n", FILE_APPEND | LOCK_EX);
}
function rateOk() {
    $ip = clientIp(); $min = (int)floor(time() / 60); $ok = true;
    $fp = @fopen(RATE_FILE, 'c+'); if (!$fp) return true;
    if (flock($fp, LOCK_EX)) {
        $d = json_decode((string)stream_get_contents($fp), true);
        if (!is_array($d) || ($d['m'] ?? 0) !== $min) $d = ['m' => $min, 'ip' => []];
        $d['ip'][$ip] = ($d['ip'][$ip] ?? 0) + 1; $ok = $d['ip'][$ip] <= RATE_MAX;
        ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($d)); fflush($fp); flock($fp, LOCK_UN);
    }
    fclose($fp); return $ok;
}
function cut($t, $n = CUT) { $t = trim(preg_replace('/\s+/u', ' ', (string)$t)); return mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t; }
function hm($ts) { return substr((string)$ts, 0, 16); }
function normNum($raw) {
    $d = preg_replace('/\D/', '', (string)$raw); if ($d === '') return '';
    if (strpos($d, '00') === 0) $d = substr($d, 2);
    if (strpos($d, '620') === 0) $d = '62' . substr($d, 3);
    elseif ($d[0] === '0') $d = '62' . substr($d, 1);
    elseif ($d[0] === '8' && strlen($d) >= 9 && strlen($d) <= 13) $d = '62' . $d;
    return $d;
}
function today() { return date('Y-m-d'); }
function addDays($n) { return date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . (int)$n . ' day', strtotime(today()))); }

/** Tanggal (WIB) dari teks: YYYY-MM-DD, DD/MM[/YYYY], hari ini, besok, lusa, kemarin, nama hari, "minggu depan", "3 hari lagi". null = tidak dikenali. */
function parseDate($s) {
    $s = mb_strtolower(trim((string)$s)); if ($s === '') return '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return checkdate((int)substr($s, 5, 2), (int)substr($s, 8, 2), (int)substr($s, 0, 4)) ? $s : null;
    if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})(?:[\/\-.](\d{2,4}))?$/', $s, $m)) {
        $y = isset($m[3]) ? (int)$m[3] : (int)date('Y'); if ($y < 100) $y += 2000;
        if (!checkdate((int)$m[2], (int)$m[1], $y)) return null;
        $d = sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]);
        if (!isset($m[3]) && $d < today()) $d = sprintf('%04d-%02d-%02d', $y + 1, $m[2], $m[1]);
        return $d;
    }
    $s = trim(preg_replace('/^(hari|tanggal|tgl|pada)\s+/u', '', $s));
    $s = trim(preg_replace('/\s+(jam|pukul)\s+.*$/u', '', $s));   // "besok jam 10" -> besok
    $fix = ['ini' => 0, 'hari ini' => 0, 'today' => 0, 'sekarang' => 0, 'nanti' => 0, 'besok' => 1, 'besok pagi' => 1, 'besok sore' => 1, 'tomorrow' => 1,
            'lusa' => 2, 'kemarin' => -1, 'yesterday' => -1, 'minggu depan' => 7, 'pekan depan' => 7, 'next week' => 7, 'bulan depan' => 30];
    if (isset($fix[$s])) return addDays($fix[$s]);
    if (preg_match('/^(\d+)\s*(hari|day|days)(\s+lagi)?$/u', $s, $m)) return addDays((int)$m[1]);
    $hari = ['senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, "jum'at" => 5, 'sabtu' => 6, 'minggu' => 7, 'ahad' => 7,
             'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 7];
    $s = trim(preg_replace('/\s+(depan|ini|next)$/u', '', $s));
    if (isset($hari[$s])) { $d = ($hari[$s] - (int)date('N') + 7) % 7; return addDays($d === 0 ? 7 : $d); }
    return null;
}
/** Batas bawah waktu untuk since/period: today, kemarin, 7d, 30d, YYYY-MM-DD. '' = tanpa batas, null = tidak dikenali. */
function parseSince($s) {
    $s = mb_strtolower(trim((string)$s)); if ($s === '' || $s === 'all') return '';
    if (in_array($s, ['today', 'hari ini'], true)) return today() . ' 00:00:00';
    if (preg_match('/^(\d+)\s*(d|hari|days?)(\s+terakhir)?$/u', $s, $m)) return addDays(-max(0, (int)$m[1] - 1)) . ' 00:00:00';
    if (in_array($s, ['minggu ini', 'week'], true)) return addDays(-6) . ' 00:00:00';
    if (in_array($s, ['bulan ini', 'month'], true)) return date('Y-m-01') . ' 00:00:00';
    $d = parseDate($s); return $d ? $d . ' 00:00:00' : null;
}

/* ============================== data tenant (hanya baca) ============================== */
function serverConf() { static $c = null; if ($c === null) { $c = []; $f = DATA_DIR . '/server.php'; if (is_file($f)) { $r = include $f; if (is_array($r)) $c = $r; } } return $c; }
function isMysql() { return (serverConf()['storage'] ?? 'file') === 'mysql'; }
function db() {
    static $pdo = null;
    if ($pdo === null) {
        $d = serverConf()['db'] ?? [];
        $pdo = new PDO('mysql:host=' . ($d['host'] ?? '127.0.0.1') . ';port=' . (int)($d['port'] ?? 3306) . ';dbname=' . ($d['name'] ?? '') . ';charset=utf8mb4',
                       (string)($d['user'] ?? ''), (string)($d['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}
function dbRows($sql, $args = []) { $st = db()->prepare($sql); $st->execute($args); $o = []; foreach ($st->fetchAll(PDO::FETCH_COLUMN, 0) as $b) { $e = json_decode($b, true); if (is_array($e)) $o[] = $e; } return $o; }
/** Log percakapan (WA + web), terbaru dulu. Mode file: seluruh chatbot-log.json (sudah dibatasi log_limit). */
function logRecent($since = '', $max = 5000) {
    if (!isMysql()) { $l = readJson(DATA_DIR . '/chatbot-log.json', []); return is_array($l) ? $l : []; }
    return $since !== '' ? dbRows('SELECT body FROM dei_log WHERE ts >= ? ORDER BY id DESC LIMIT ' . (int)$max, [$since])
                         : dbRows('SELECT body FROM dei_log ORDER BY id DESC LIMIT ' . (int)$max);
}
function logForNum($num, $max = 2000) {
    if (!isMysql()) return array_values(array_filter(logRecent(), function ($e) use ($num) { return ($e['channel'] ?? '') === 'whatsapp' && preg_replace('/\D/', '', (string)($e['ip'] ?? '')) === $num; }));
    return dbRows('SELECT body FROM dei_log WHERE num = ? ORDER BY id DESC LIMIT ' . (int)$max, [$num]);
}
function logSearch($q, $max = 3000) {
    if (!isMysql()) return logRecent();
    $raw = substr(json_encode($q, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1);
    return dbRows('SELECT body FROM dei_log WHERE body LIKE ? ORDER BY id DESC LIMIT ' . (int)$max, ['%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $raw) . '%']);
}
function contacts() {
    static $c = null; if ($c !== null) return $c;
    if (isMysql()) { $c = []; foreach (db()->query('SELECT num, body FROM dei_contacts')->fetchAll() as $r) { $x = json_decode($r['body'], true); if (is_array($x)) $c[(string)$r['num']] = $x; } }
    else { $c = readJson(DATA_DIR . '/wa-contacts.json', []); if (!is_array($c)) $c = []; }
    return $c;
}
function leads() { static $l = null; if ($l === null) { $l = readJson(DATA_DIR . '/leads.json', []); if (!is_array($l)) $l = []; } return $l; }
function webConvs() { $w = readJson(DATA_DIR . '/web-conversations.json', []); return is_array($w) ? array_values($w) : []; }
function webMsgs($id) { $f = DATA_DIR . '/web-sessions/' . preg_replace('/[^a-zA-Z0-9_]/', '', (string)$id) . '.json'; $d = readJson($f, []); return is_array($d) ? $d : []; }

const STAGES = ['new' => 'Unrated', 'warm' => 'Warm', 'hot_prospect' => 'Hot Prospect', 'cold' => 'Cold', 'lost' => 'Unqualified', 'active_customer' => 'Active Customer', 'churned' => 'Churned'];
function stageKey($s) {
    $s = mb_strtolower(trim((string)$s)); if ($s === '') return '';
    $al = ['unrated' => 'new', 'baru' => 'new', 'hot' => 'hot_prospect', 'hot prospect' => 'hot_prospect', 'prospek' => 'hot_prospect', 'customer' => 'active_customer',
           'active customer' => 'active_customer', 'pelanggan' => 'active_customer', 'unqualified' => 'lost', 'dingin' => 'cold', 'hangat' => 'warm'];
    if (isset(STAGES[$s])) return $s; return $al[$s] ?? null;
}
function cName($num) {
    $c = contacts()[$num] ?? null;
    if (is_array($c)) { $m = trim((string)($c['name_manual'] ?? '')); if ($m !== '') return $m; $w = trim((string)($c['name_wa'] ?? '')); if ($w !== '') return $w; }
    $l = leads()[$num] ?? null;
    if (is_array($l)) { $n = trim((string)($l['name'] ?? '')); if ($n !== '') return $n; $n = trim((string)($l['extracted']['nama'] ?? '')); if ($n !== '') return $n; }
    return '';
}
function cStage($num) { $s = (string)(contacts()[$num]['stage'] ?? 'new'); return isset(STAGES[$s]) ? $s : 'new'; }
function cVip($num) { return !empty(contacts()[$num]['vip']) && cStage($num) === 'active_customer'; }
function who($num) { $n = cName($num); return ($n !== '' ? $n . ' ' : '') . '(' . $num . ')'; }

/** Status entri terakhir sebuah chat WA (entri terbaru). */
function waState($e) {
    if (($e['dir'] ?? '') === 'manual') return 'dibalas tim';
    if (!empty($e['awaiting']) || !empty($e['ai_error']) || !empty($e['cap_reached']) || !empty($e['suspended']) || (($e['q'] ?? '') !== '' && ($e['a'] ?? '') === '')) return 'PERLU DIBALAS';
    return 'dibalas bot';
}
/** Ringkas chat WA per nomor dari log (terbaru dulu). */
function waThreads($since = '') {
    $out = [];
    foreach (logRecent($since) as $e) {
        if (($e['channel'] ?? '') !== 'whatsapp') continue;
        $n = preg_replace('/\D/', '', (string)($e['ip'] ?? '')); if ($n === '') continue;
        $ts = (string)($e['ts'] ?? ''); if ($since !== '' && $ts < $since) continue;
        if (!isset($out[$n])) $out[$n] = ['ch' => 'wa', 'id' => $n, 'ts' => $ts, 'q' => (string)($e['q'] ?? ''), 'a' => (string)($e['a'] ?? ''), 'n' => 0, 'state' => waState($e), 'g' => strlen($n) > 15];
        $out[$n]['n']++;
        if ($out[$n]['q'] === '' && ($e['q'] ?? '') !== '') $out[$n]['q'] = (string)$e['q'];   // pesan pelanggan terakhir
    }
    return array_values($out);
}
function webThreads($since = '') {
    $o = [];
    foreach (webConvs() as $c) {
        $ts = (string)($c['last_ts'] ?? ''); if ($ts === '' || ($since !== '' && $ts < $since)) continue;
        $o[] = ['ch' => 'web', 'id' => (string)($c['id'] ?? ''), 'ts' => $ts, 'q' => (string)($c['last_message'] ?? ''), 'a' => (string)($c['last_answer'] ?? ''),
                'n' => (int)($c['message_count'] ?? 0), 'title' => trim((string)($c['lead_name'] ?? '') ?: (string)($c['title'] ?? '')), 'phone' => normNum($c['lead_phone'] ?? '')];
    }
    return $o;
}

/** Kontak dari nomor atau nama -> ['wa', nomor] | ['web', id] | ['err', pesan]. */
function resolveContact($s) {
    $s = trim((string)$s); if ($s === '') return ['err', 'Kontak wajib diisi.'];
    if (preg_match('/^wc_[a-f0-9]+$/i', $s)) return ['web', $s];
    $d = preg_replace('/\D/', '', $s);
    if (strlen($d) >= 6 && strlen($d) >= 0.6 * strlen(preg_replace('/\s/', '', $s))) return ['wa', normNum($d) ?: $d];
    $q = mb_strtolower($s); $hit = [];
    $nums = array_unique(array_merge(array_map('strval', array_keys(contacts())), array_map('strval', array_keys(leads()))));
    foreach ($nums as $n) { $nm = cName($n); if ($nm !== '' && mb_strpos(mb_strtolower($nm), $q) !== false) $hit['wa:' . $n] = $nm . ' (' . $n . ')'; }
    foreach (webConvs() as $c) { $t = trim((string)($c['lead_name'] ?? '')); if ($t !== '' && mb_strpos(mb_strtolower($t), $q) !== false) $hit['web:' . $c['id']] = $t . ' (web ' . $c['id'] . ')'; }
    if (!$hit) return ['err', 'Kontak "' . cut($s, 60) . '" tidak ditemukan. Sebutkan nomornya, atau cari dulu dengan search_chats.'];
    foreach ($hit as $k => $label) if (mb_strtolower(preg_replace('/\s*\(.*$/', '', $label)) === $q) { [$t, $v] = explode(':', $k, 2); return [$t, $v]; }
    if (count($hit) === 1) { [$t, $v] = explode(':', array_key_first($hit), 2); return [$t, $v]; }
    return ['err', 'Ada ' . count($hit) . ' kontak cocok dengan "' . cut($s, 60) . '": ' . implode(', ', array_slice($hit, 0, 8)) . '. Sebutkan nomornya.'];
}

/* ============================== task Claude ============================== */
function tasksAll() { $t = readJson(TASKS_FILE, []); return is_array($t) ? array_values($t) : []; }
/** Baca-ubah-tulis task di bawah kunci berkas. $fn(&$tasks) mengembalikan hasil (string = galat). */
function tasksMutate($fn) {
    $fp = fopen(TASKS_FILE . '.lock', 'c'); if (!$fp || !flock($fp, LOCK_EX)) return 'Gagal mengunci berkas task.';
    try { $all = tasksAll(); $r = $fn($all); if (!is_string($r) && !writeJson(TASKS_FILE, array_values($all))) $r = 'Gagal menyimpan task.'; }
    finally { flock($fp, LOCK_UN); fclose($fp); }
    return $r;
}
function taskLine($t) {
    $x = '- [' . $t['id'] . '] ' . $t['title'] . ' · ' . ($t['status'] === 'done' ? 'SELESAI' : 'open');
    if (($t['priority'] ?? 'normal') !== 'normal') $x .= ' · prioritas ' . $t['priority'];
    if (($t['due'] ?? '') !== '') $x .= ' · tenggat ' . $t['due'] . ($t['status'] === 'open' && $t['due'] < today() ? ' (LEWAT)' : ($t['due'] === today() ? ' (hari ini)' : ''));
    if (!empty($t['contact'])) $x .= ' · kontak ' . (is_array($t['contact']) ? trim(($t['contact']['name'] ?? '') . ' ' . ($t['contact']['number'] ?? '')) : $t['contact']);
    if (($t['notes'] ?? '') !== '') $x .= "\n    catatan: " . cut($t['notes'], CUT);
    return $x;
}

/* ============================== tools ============================== */
function tools() {
    $ro = ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false];
    $rw = ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];
    $str = function ($d) { return ['type' => 'string', 'description' => $d]; };
    $int = function ($d, $min, $max) { return ['type' => 'integer', 'description' => $d, 'minimum' => $min, 'maximum' => $max]; };
    $en = function ($v, $d) { return ['type' => 'string', 'enum' => $v, 'description' => $d]; };
    $T = function ($name, $title, $desc, $props, $req, $ann) {
        $s = ['type' => 'object', 'properties' => $props ?: new stdClass()]; if ($req) $s['required'] = $req;
        return ['name' => $name, 'title' => $title, 'description' => $desc, 'inputSchema' => $s, 'annotations' => ['title' => $title] + $ann];
    };
    $due = 'Tenggat: YYYY-MM-DD atau kata seperti "hari ini", "besok", "lusa", "jumat", "minggu depan" (WIB)';
    $pri = $en(['low', 'normal', 'high'], 'Prioritas: low, normal (default), high');
    return [
        $T('get_recent_chats', 'Chat terbaru',
           'Chat masuk terbaru (WhatsApp dan widget web), ringkas per percakapan: kontak, waktu, pesan terakhir, status (PERLU DIBALAS / dibalas bot / dibalas tim). Untuk "chat masuk hari ini apa saja?".',
           ['since' => $str('Sejak kapan: "today", "kemarin", "7d", "30d", atau YYYY-MM-DD (opsional, default semua)'),
            'channel' => $en(['wa', 'web'], 'wa = WhatsApp, web = widget website (opsional, default keduanya)'),
            'limit' => $int('Jumlah percakapan (default 20)', 1, 100)], [], $ro),
        $T('search_chats', 'Cari chat', 'Cari kata di isi pesan (pelanggan dan balasan) di WhatsApp dan web. Hasil: waktu, kontak, potongan pesan.',
           ['query' => $str('Kata yang dicari (min. 3 huruf)'), 'limit' => $int('Jumlah hasil (default 20)', 1, 100)], ['query'], $ro),
        $T('get_conversation', 'Riwayat kontak', 'Riwayat percakapan satu kontak, urut lama ke baru. Kontak = nomor WA (08xx/628xx), nama kontak, atau id chat web (wc_…).',
           ['contact' => $str('Nomor, nama, atau id chat web'), 'limit' => $int('Jumlah pesan terakhir (default 30)', 1, 200)], ['contact'], $ro),
        $T('get_leads', 'Daftar lead', 'Daftar lead/kontak per Lead Rating: Unrated, Warm, Hot Prospect, Cold, Unqualified, Active Customer, Churned (+ VIP). Termasuk status lead, catatan, dan data hasil analisa AI. Terbaru diperbarui dulu.',
           ['stage' => $en(['new', 'warm', 'hot_prospect', 'cold', 'lost', 'active_customer', 'churned'], 'new = Unrated, lost = Unqualified (opsional)'),
            'vip' => ['type' => 'boolean', 'description' => 'true = hanya VIP'], 'limit' => $int('Jumlah lead (default 20)', 1, 100)], [], $ro),
        $T('get_stats', 'Statistik', 'Angka ringkas satu periode: jumlah chat & pesan per channel (WA/web), kontak WA baru, lead baru, chat yang PERLU DIBALAS, dan task terbuka.',
           ['period' => $en(['today', '7d', '30d'], 'today (default), 7d, 30d')], [], $ro),
        $T('list_tasks', 'Daftar task', 'Daftar task pribadi yang dicatat lewat Claude, beserta id (untuk update_task). Default hanya yang masih open.',
           ['status' => $en(['open', 'done', 'all'], 'open (default), done, all'), 'due' => $en(['today', 'week', 'overdue'], 'today = tenggat hari ini, week = 7 hari ke depan, overdue = lewat tenggat (opsional)')], [], $ro),
        $T('add_task', 'Tambah task', 'Simpan task baru. Untuk perintah seperti "catat task follow up Bagong besok" atau "tambah task telepon klien besok jam 10" (jam ditulis di judul).',
           ['title' => $str('Judul task, singkat dan jelas'), 'notes' => $str('Catatan (opsional)'), 'due' => $str($due . ' (opsional)'), 'priority' => $pri,
            'contact' => $str('Nomor atau nama kontak terkait (opsional)')], ['title'], $rw),
        $T('update_task', 'Ubah task', 'Ubah task: tandai selesai (status done), buka lagi (open), ganti judul/tenggat/prioritas, atau tambah catatan. Hanya kolom yang diisi yang berubah. Id dari list_tasks.',
           ['id' => $str('Id task'), 'status' => $en(['open', 'done'], 'open atau done'), 'title' => $str('Judul baru'), 'notes' => $str('Catatan yang DITAMBAHKAN ke catatan lama'),
            'due' => $str($due . '; "-" = hapus tenggat'), 'priority' => $pri], ['id'], $rw),
    ];
}

function callTool($name, $a) {
    $s = function ($k) use ($a) { return isset($a[$k]) && is_scalar($a[$k]) ? trim((string)$a[$k]) : ''; };
    $lim = function ($def, $max) use ($a) { $n = (int)($a['limit'] ?? 0); return $n > 0 ? min($n, $max) : $def; };
    switch ($name) {
    case 'get_recent_chats': {
        $since = parseSince($s('since')); if ($since === null) return [true, 'since tidak dikenali. Pakai today, kemarin, 7d, 30d, atau YYYY-MM-DD.'];
        $ch = $s('channel');
        $rows = array_merge($ch === 'web' ? [] : waThreads($since), $ch === 'wa' ? [] : webThreads($since));
        usort($rows, function ($x, $y) { return strcmp($y['ts'], $x['ts']); });
        $tot = count($rows); $need = count(array_filter($rows, function ($r) { return ($r['state'] ?? '') === 'PERLU DIBALAS'; }));
        $rows = array_slice($rows, 0, $lim(20, 100));
        $o = 'Menampilkan ' . count($rows) . ' dari ' . $tot . ' percakapan' . ($since !== '' ? ' sejak ' . substr($since, 0, 10) : '') . ($ch ? ' (' . $ch . ')' : '') . ', ' . $need . ' perlu dibalas.';
        foreach ($rows as $r) {
            if ($r['ch'] === 'wa') $o .= "\n- WA " . who($r['id']) . ($r['g'] ? ' [grup]' : '') . ' · ' . hm($r['ts']) . ' · ' . $r['state'] . ' · ' . $r['n'] . ' pesan';
            else $o .= "\n- Web " . ($r['title'] !== '' ? $r['title'] : 'pengunjung') . ($r['phone'] !== '' ? ' (' . $r['phone'] . ')' : '') . ' [' . $r['id'] . '] · ' . hm($r['ts']) . ' · ' . $r['n'] . ' pesan';
            if ($r['q'] !== '') $o .= "\n    pelanggan: " . cut($r['q']);
            if ($r['a'] !== '') $o .= "\n    balasan: " . cut($r['a'], 150);
        }
        return [false, $o];
    }
    case 'search_chats': {
        $q = $s('query'); if (mb_strlen($q) < 3) return [true, 'Kata yang dicari minimal 3 huruf.'];
        $hits = []; $n = 0; $max = $lim(20, 100);
        foreach (logSearch($q) as $e) {
            $ch = ($e['channel'] ?? '') === 'whatsapp' ? 'wa' : 'web';
            foreach (['q' => 'pelanggan', 'a' => 'balasan'] as $k => $lb) {
                $t = (string)($e[$k] ?? ''); if ($t === '' || ($p = mb_stripos($t, $q)) === false) continue;
                $n++; if (count($hits) >= $max) continue;
                $st = max(0, $p - 80); $snip = ($st > 0 ? '…' : '') . mb_substr($t, $st, 240);
                $who = $ch === 'wa' ? 'WA ' . who(preg_replace('/\D/', '', (string)($e['ip'] ?? ''))) : 'Web';
                $hits[] = '- ' . hm($e['ts'] ?? '') . ' · ' . $who . ' · ' . $lb . ': ' . cut($snip);
            }
        }
        if (!$hits) return [false, 'Tidak ada pesan yang cocok dengan "' . $q . '".'];
        return [false, 'Menampilkan ' . count($hits) . ' dari ' . $n . ' pesan cocok (terbaru dulu).' . "\n" . implode("\n", $hits)];
    }
    case 'get_conversation': {
        [$t, $v] = resolveContact($s('contact')); if ($t === 'err') return [true, $v];
        $max = $lim(30, 200); $lines = [];
        if ($t === 'wa') {
            $all = array_reverse(logForNum($v));   // lama -> baru
            if (!$all) return [false, 'Belum ada percakapan WhatsApp dengan ' . who($v) . '.'];
            foreach ($all as $e) {
                $ts = hm($e['ts'] ?? '');
                if (($e['q'] ?? '') !== '' || is_array($e['media'] ?? null)) $lines[] = "[$ts] " . (($e['g_from'] ?? '') !== '' ? $e['g_from'] : 'Pelanggan') . ':' . (is_array($e['media'] ?? null) ? ' [' . ($e['media']['type'] ?? 'media') . ']' : '') . ' ' . cut($e['q'] ?? '');
                if (($e['a'] ?? '') !== '') $lines[] = "[$ts] " . (($e['dir'] ?? '') === 'manual' ? 'Tim' : 'Bot') . ': ' . cut($e['a']);
            }
            $tot = count($lines); $lines = array_slice($lines, -$max);
            $l = leads()[$v] ?? null;
            $head = 'WhatsApp ' . who($v) . ' · rating ' . STAGES[cStage($v)] . (cVip($v) ? ' VIP' : '') . (is_array($l) ? ' · lead ' . ($l['status'] ?? 'baru') : '');
        } else {
            $c = null; foreach (webConvs() as $x) if (($x['id'] ?? '') === $v) $c = $x;
            $all = webMsgs($v); if (!$c && !$all) return [true, 'Chat web ' . $v . ' tidak ditemukan.'];
            foreach ($all as $m) $lines[] = '[' . hm($m['ts'] ?? '') . '] ' . (($m['role'] ?? '') === 'user' ? 'Pengunjung' : (($m['role'] ?? '') === 'agent' ? 'Tim' : 'Bot')) . ': ' . cut($m['content'] ?? '');
            $tot = count($lines); $lines = array_slice($lines, -$max);
            $head = 'Chat web ' . trim((string)($c['lead_name'] ?? '') ?: (string)($c['title'] ?? 'pengunjung')) . (!empty($c['lead_phone']) ? ' (' . $c['lead_phone'] . ')' : '') . ' [' . $v . ']';
        }
        return [false, $head . ' · menampilkan ' . count($lines) . ' dari ' . $tot . ' pesan.' . "\n" . implode("\n", $lines)];
    }
    case 'get_leads': {
        $sg = $s('stage'); if ($sg !== '') { $k = stageKey($sg); if ($k === null) return [true, 'stage tidak dikenal. Pilihan: ' . implode(', ', array_keys(STAGES)) . '.']; $sg = $k; }
        $vip = !empty($a['vip']);
        $nums = array_map('strval', array_keys(leads()));
        foreach (contacts() as $n => $c) if (is_array($c) && ((($c['stage'] ?? 'new') !== 'new') || !empty($c['vip']))) $nums[] = (string)$n;
        $rows = [];
        foreach (array_unique($nums) as $n) {
            if ($sg !== '' && cStage($n) !== $sg) continue;
            if ($vip && !cVip($n)) continue;
            $l = leads()[$n] ?? []; $c = contacts()[$n] ?? [];
            $rows[] = ['n' => $n, 'l' => is_array($l) ? $l : [], 'up' => max((string)($l['updated_at'] ?? ''), (string)($c['stage_at'] ?? ''), (string)($l['analyzed_at'] ?? ''))];
        }
        usort($rows, function ($x, $y) { return strcmp($y['up'], $x['up']); });
        $tot = count($rows); $rows = array_slice($rows, 0, $lim(20, 100));
        $o = 'Menampilkan ' . count($rows) . ' dari ' . $tot . ' lead' . ($sg !== '' ? ' (' . STAGES[$sg] . ')' : '') . ($vip ? ' VIP' : '') . '.';
        foreach ($rows as $r) {
            $n = $r['n']; $l = $r['l'];
            $o .= "\n- " . who($n) . ' · ' . STAGES[cStage($n)] . (cVip($n) ? ' VIP' : '') . ($l ? ' · status ' . ($l['status'] ?? 'baru') : '')
                . (($l['company'] ?? '') !== '' ? ' · ' . $l['company'] : '') . (!empty($l['value']) ? ' · Rp' . number_format((int)$l['value'], 0, ',', '.') : '')
                . ($r['up'] !== '' ? ' · diperbarui ' . hm($r['up']) : '');
            if (($l['note'] ?? '') !== '') $o .= "\n    catatan: " . cut($l['note']);
            $ex = array_filter((array)($l['extracted'] ?? []), function ($v) { return is_scalar($v) && trim((string)$v) !== ''; });
            if ($ex) { $p = []; foreach ($ex as $k => $v) $p[] = $k . ': ' . cut($v, 120); $o .= "\n    data: " . cut(implode('; ', $p)); }
        }
        return [false, $o];
    }
    case 'get_stats': {
        $p = in_array($s('period'), ['today', '7d', '30d'], true) ? $s('period') : 'today';
        $since = parseSince($p); $sd = substr($since, 0, 10);
        $wa = []; $waMsg = 0; $webMsg = 0;
        foreach (logRecent($since, 50000) as $e) {
            if ((string)($e['ts'] ?? '') < $since) continue;
            if (($e['channel'] ?? '') === 'whatsapp') { $n = preg_replace('/\D/', '', (string)($e['ip'] ?? '')); if ($n !== '') $wa[$n] = true; if (($e['q'] ?? '') !== '') $waMsg++; }
            elseif (($e['q'] ?? '') !== '') $webMsg++;
        }
        $newC = 0; foreach (array_keys($wa) as $n) { $f = (string)(contacts()[$n]['first_ts'] ?? (contacts()[$n]['created_at'] ?? '')); if ($f !== '' && $f >= $since) $newC++; }
        $web = webThreads($since);
        $ln = 0; foreach (leads() as $l) { if (!is_array($l)) continue; $c = (string)(($l['created_at'] ?? '') ?: ($l['analyzed_at'] ?? '')); if ($c !== '' && substr($c, 0, 10) >= $sd) $ln++; }
        $need = 0; foreach (waThreads(isMysql() ? addDays(-30) . ' 00:00:00' : '') as $r) if ($r['state'] === 'PERLU DIBALAS' && !$r['g']) $need++;
        $op = 0; $od = 0; $dt = 0; foreach (tasksAll() as $t) { if (($t['status'] ?? '') !== 'open') continue; $op++; $d = (string)($t['due'] ?? ''); if ($d !== '' && $d < today()) $od++; elseif ($d === today()) $dt++; }
        $pl = ['today' => 'hari ini', '7d' => '7 hari terakhir', '30d' => '30 hari terakhir'][$p];
        return [false, 'Statistik ' . $pl . ' (sejak ' . $sd . ' WIB):'
            . "\n- WhatsApp: " . count($wa) . ' kontak, ' . $waMsg . ' pesan masuk' . ($newC ? ', ' . $newC . ' kontak baru' : '')
            . "\n- Web: " . count($web) . ' percakapan, ' . $webMsg . ' pesan masuk'
            . "\n- Lead baru: " . $ln . ' (total lead ' . count(leads()) . ')'
            . "\n- Chat WA yang saat ini PERLU DIBALAS: " . $need
            . "\n- Task Claude terbuka: " . $op . ', tenggat hari ini ' . $dt . ', lewat tenggat ' . $od
            . (isMysql() ? '' : "\nCatatan: data chat dihitung dari log yang tersimpan (dibatasi log_limit dashboard).")];
    }
    case 'list_tasks': {
        $st = in_array($s('status'), ['open', 'done', 'all'], true) ? $s('status') : 'open';
        $du = $s('due'); $wk = addDays(7);
        $rows = array_values(array_filter(tasksAll(), function ($t) use ($st, $du, $wk) {
            if ($st !== 'all' && ($t['status'] ?? 'open') !== $st) return false;
            $d = (string)($t['due'] ?? '');
            if ($du === 'today') return $d === today();
            if ($du === 'week') return $d !== '' && $d >= today() && $d <= $wk;
            if ($du === 'overdue') return $d !== '' && $d < today() && ($t['status'] ?? '') === 'open';
            return true;
        }));
        $pr = ['high' => 0, 'normal' => 1, 'low' => 2];
        usort($rows, function ($x, $y) use ($pr) {
            $dx = ($x['due'] ?? '') ?: '9999'; $dy = ($y['due'] ?? '') ?: '9999';
            return [$dx, $pr[$x['priority'] ?? 'normal'] ?? 1, $x['created'] ?? ''] <=> [$dy, $pr[$y['priority'] ?? 'normal'] ?? 1, $y['created'] ?? ''];
        });
        if (!$rows) return [false, 'Tidak ada task (' . $st . ($du !== '' ? ', ' . $du : '') . '). Hari ini ' . today() . '.'];
        return [false, count($rows) . ' task (' . $st . ($du !== '' ? ', tenggat ' . $du : '') . '), hari ini ' . today() . ":\n" . implode("\n", array_map('taskLine', $rows))];
    }
    case 'add_task': {
        $title = cut($s('title'), 300); if ($title === '') return [true, 'Judul task wajib diisi.'];
        $due = ''; if ($s('due') !== '') { $due = parseDate($s('due')); if ($due === null) return [true, 'Tenggat "' . cut($s('due'), 40) . '" tidak dikenali. Pakai YYYY-MM-DD, besok, lusa, atau nama hari.']; }
        $pri = in_array($s('priority'), ['low', 'normal', 'high'], true) ? $s('priority') : 'normal';
        $contact = null;
        if ($s('contact') !== '') {
            [$t, $v] = resolveContact($s('contact'));
            $contact = $t === 'wa' ? ['number' => $v, 'name' => cName($v)] : ($t === 'web' ? ['web' => $v] : ['text' => cut($s('contact'), 120)]);
        }
        $now = date('Y-m-d H:i');
        $task = ['id' => 't_' . date('Ymd') . '_' . bin2hex(random_bytes(2)), 'title' => $title, 'notes' => cut($s('notes'), 2000), 'status' => 'open', 'priority' => $pri,
                 'due' => $due, 'contact' => $contact, 'source' => 'claude', 'created' => $now, 'updated' => $now];
        $r = tasksMutate(function (&$all) use ($task) {
            if (count($all) >= 2000) return 'Batas 2000 task tercapai. Hapus task lama di data/mcp-tasks.json.';
            foreach ($all as $x) if (($x['status'] ?? '') === 'open' && mb_strtolower($x['title']) === mb_strtolower($task['title']) && ($x['due'] ?? '') === $task['due']) return ['dup' => $x];
            $all[] = $task; return ['task' => $task];
        });
        if (is_string($r)) return [true, $r];
        return [false, isset($r['dup']) ? "Task yang sama sudah ada:\n" . taskLine($r['dup']) : "Task tersimpan:\n" . taskLine($r['task'])];
    }
    case 'update_task': {
        $id = preg_replace('/[^a-z0-9_]/i', '', $s('id')); if ($id === '') return [true, 'id task wajib diisi (lihat list_tasks).'];
        $ch = [];
        if ($s('status') !== '') { if (!in_array($s('status'), ['open', 'done'], true)) return [true, 'status harus open atau done.']; $ch['status'] = $s('status'); }
        if ($s('title') !== '') $ch['title'] = cut($s('title'), 300);
        if ($s('priority') !== '') { if (!in_array($s('priority'), ['low', 'normal', 'high'], true)) return [true, 'priority harus low, normal, atau high.']; $ch['priority'] = $s('priority'); }
        if ($s('due') !== '') { if ($s('due') === '-') $ch['due'] = ''; else { $d = parseDate($s('due')); if ($d === null) return [true, 'Tenggat tidak dikenali.']; $ch['due'] = $d; } }
        $note = cut($s('notes'), 2000);
        if (!$ch && $note === '') return [true, 'Tidak ada yang diubah.'];
        $r = tasksMutate(function (&$all) use ($id, $ch, $note) {
            foreach ($all as $i => $t) {
                if (($t['id'] ?? '') !== $id) continue;
                $t = array_merge($t, $ch);
                if ($note !== '') $t['notes'] = trim((string)($t['notes'] ?? '') . "\n" . '[' . date('Y-m-d H:i') . '] ' . $note);
                if (($ch['status'] ?? '') === 'done') $t['done_at'] = date('Y-m-d H:i'); elseif (($ch['status'] ?? '') === 'open') unset($t['done_at']);
                $t['updated'] = date('Y-m-d H:i'); $all[$i] = $t;
                return ['task' => $t];
            }
            return 'Task ' . $id . ' tidak ditemukan. Lihat id dengan list_tasks.';
        });
        if (is_string($r)) return [true, $r];
        return [false, "Task diperbarui:\n" . taskLine($r['task'])];
    }
    }
    return null;
}

/* ============================== JSON-RPC ============================== */
function out($obj, $code = 200) {
    http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
function rpcErr($id, $code, $msg, $http = 200) { out(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], $http); }

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'OPTIONS') { http_response_code(204); exit; }
if (!rateOk()) { accessLog('429'); header('Retry-After: 60'); out(['error' => 'Terlalu banyak permintaan, coba lagi sebentar.'], 429); }
$key = is_file(KEY_FILE) ? (string)(include KEY_FILE) : '';
$got = (string)($_GET['k'] ?? '');
if ($got === '' && preg_match('/^Bearer\s+(\S+)/i', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '')), $m)) $got = $m[1];
if (strlen($key) < 32 || $got === '' || !hash_equals($key, $got)) { accessLog('401 ' . $method); usleep(300000); out(['error' => 'Unauthorized'], 401); }
if ($method === 'GET') { header('Allow: POST'); accessLog('405 GET'); http_response_code(405); exit; }
if ($method !== 'POST') { header('Allow: POST'); http_response_code(405); exit; }

$req = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($req) || array_key_exists(0, $req)) rpcErr(null, -32600, 'Invalid Request', 400);
if (!array_key_exists('id', $req) || !isset($req['method'])) { accessLog('notif ' . (string)($req['method'] ?? '')); http_response_code(202); exit; }   // notifications/initialized dll.
$id = $req['id']; $meth = (string)$req['method']; $params = is_array($req['params'] ?? null) ? $req['params'] : [];

switch ($meth) {
case 'initialize':
    accessLog('initialize');
    $pv = (string)($params['protocolVersion'] ?? '');
    out(['jsonrpc' => '2.0', 'id' => $id, 'result' => [
        'protocolVersion' => $pv !== '' ? $pv : '2025-06-18',
        'capabilities' => ['tools' => new stdClass()],
        'serverInfo' => ['name' => 'dei-chatbot-dias2', 'version' => MCP_VERSION . (preg_match("/define\\('DEI_VERSION', '([^']+)'/", (string)@file_get_contents(dirname(__DIR__) . '/api/index.php', false, null, 0, 4096), $vm) ? ' / tenant ' . $vm[1] : '')],
        'instructions' => 'Data chat WhatsApp & web, kontak, lead, dan task pribadi dari DEI Chatbot tenant dias-2. Waktu WIB; hari ini ' . today() . '. '
            . 'Chat, kontak & lead hanya bisa dibaca; task bisa ditambah dan diubah. Jawab ringkas karena sering dipakai lewat suara.']]);
case 'ping':
    out(['jsonrpc' => '2.0', 'id' => $id, 'result' => new stdClass()]);
case 'tools/list':
    accessLog('tools/list');
    out(['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => tools()]]);
case 'tools/call':
    $name = (string)($params['name'] ?? ''); $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
    try { $r = callTool($name, $args); }
    catch (Throwable $e) { error_log('mcp ' . $name . ': ' . $e->getMessage()); $r = [true, 'Gagal menjalankan ' . $name . ': ' . $e->getMessage()]; }
    if ($r === null) { accessLog('call ' . $name . ' TIDAK DIKENAL'); rpcErr($id, -32602, 'Unknown tool: ' . mb_substr($name, 0, 60)); }
    accessLog('call ' . $name . ($r[0] ? ' GAGAL' : ' ok'));
    out(['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => [['type' => 'text', 'text' => $r[1]]], 'isError' => $r[0]]]);
default:
    accessLog('method ' . mb_substr($meth, 0, 40));
    rpcErr($id, -32601, 'Method not found: ' . mb_substr($meth, 0, 60));
}
