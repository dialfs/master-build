/* ============================================================================
 *  v1.2.233: claude-connect — Hubungkan ke Claude (MCP connector per pengguna)
 *  mcp/index.php dipasang & diperbarui dari salinan tertanam di bawah (berkas di luar
 *  whitelist updater lama, jadi api/index.php yang memasangnya). Key: data/mcp-keys.json (hash saja).
 * ========================================================================= */
define('MCP_KEYS_FILE233', DATA_DIR . '/mcp-keys.json');
define('MCP_LEGACY_KEY233', DATA_DIR . '/mcp-key.php');
define('MCP_PER_USER233', 5);
define('MCP_MAX233', 30);
define('MCP_ROLES233', ['super_admin', 'admin']);
function mcpCode233() { return base64_decode(MCP_EMBED233); }
function mcpPath233() { return dirname(__DIR__) . '/mcp/index.php'; }
/** Pasang/perbarui mcp/index.php. $create=false: hanya perbarui bila sudah ada. Return '' atau pesan galat. */
function mcpEnsure233($create = true) {
    $p = mcpPath233(); $code = mcpCode233();
    if ($code === '' || $code === false) return 'Salinan connector rusak.';
    if (!is_file($p) && !$create) return '';
    if (is_file($p) && md5_file($p) === md5($code)) return '';
    if (!is_dir(dirname($p)) && !@mkdir(dirname($p), 0755, true)) return 'Gagal membuat folder mcp/.';
    $tmp = $p . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmp, $code, LOCK_EX) === false) { @unlink($tmp); return 'Gagal menulis mcp/index.php (izin folder).'; }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $p)) { @unlink($tmp); return 'Gagal memasang mcp/index.php.'; }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($p, true);
    return '';
}
function mcpKeys233() { $d = readJson(MCP_KEYS_FILE233, []); return (is_array($d) && is_array($d['items'] ?? null)) ? array_values(array_filter($d['items'], 'is_array')) : []; }
function mcpUrl233() {
    $a = deiSelfApiUrl(); if ($a === '') $a = deiRememberedApiUrl();
    if ($a === '') return '';
    return preg_replace('#/api/index\.php$#', '', $a) . '/mcp/';
}
function mcpUserName233($un) {
    foreach ((array)readJson(USERS_FILE, []) as $x) if (is_array($x) && ($x['username'] ?? '') === $un) return (string)($x['name'] ?? $un);
    return $un;
}
function mcpView233($u) {
    $all = $u['role'] === 'super_admin'; $o = [];
    foreach (mcpKeys233() as $k) {
        $mine = ($k['user'] ?? '') === $u['username'];
        if (!$mine && !$all) continue;
        $o[] = ['id' => (string)$k['id'], 'label' => (string)($k['label'] ?? ''), 'scope' => ($k['scope'] ?? '') === 'task' ? 'task' : 'read',
                'user' => (string)($k['user'] ?? ''), 'user_name' => mcpUserName233((string)($k['user'] ?? '')), 'mine' => $mine,
                'created_at' => (string)($k['created_at'] ?? ''), 'last_used' => (string)($k['last_used'] ?? '')];
    }
    if ($all && is_file(MCP_LEGACY_KEY233)) $o[] = ['id' => 'legacy', 'label' => 'Koneksi lama (satu key untuk tenant)', 'scope' => 'task', 'user' => '', 'user_name' => '—', 'mine' => false, 'created_at' => '', 'last_used' => '', 'legacy' => true];
    $pl = tpPlan();
    return ['ok' => true, 'items' => $o, 'all' => $all, 'locked' => !$pl['ok'],
            'lock_msg' => $pl['ok'] ? '' : 'Hubungkan ke Claude tersedia mulai paket Growth. Hubungi ' . deiBrandVendor() . ' untuk upgrade paket.',
            'per_user' => MCP_PER_USER233, 'biz' => deiTenantName(getSettings())];
}
