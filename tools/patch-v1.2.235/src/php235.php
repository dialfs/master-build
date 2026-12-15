/* ============================================================================
 *  v1.2.235: claude-kb — usulan Knowledge Base dari Claude (data/kb-proposals.json).
 *  Usulan tidak dibaca bot; baru masuk KB_FILE saat Admin menyetujui.
 * ========================================================================= */
define('KBP_FILE235', DATA_DIR . '/kb-proposals.json');
function kbpAll235() { $d = readJson(KBP_FILE235, []); return is_array($d) ? array_values(array_filter($d, 'is_array')) : []; }
function kbpView235() {
    $pend = []; $done = [];
    $kb = []; foreach ((array)readJson(KB_FILE, []) as $e) if (is_array($e) && !empty($e['id'])) $kb[(string)$e['id']] = $e;
    foreach (kbpAll235() as $p) {
        $x = ['id' => (string)$p['id'], 'title' => (string)($p['title'] ?? ''), 'content' => (string)($p['content'] ?? ''), 'category' => (string)($p['category'] ?? ''),
              'replace_id' => (string)($p['replace_id'] ?? ''), 'source' => (string)($p['source'] ?? ''), 'status' => (string)($p['status'] ?? 'pending'),
              'by_name' => (string)($p['by_name'] ?? ''), 'at' => (string)($p['at'] ?? ''), 'decided_by_name' => (string)($p['decided_by_name'] ?? ''), 'decided_at' => (string)($p['decided_at'] ?? '')];
        if ($x['status'] === 'pending') {
            if ($x['replace_id'] !== '') { $o = $kb[$x['replace_id']] ?? null; $x['old'] = $o ? ['title' => (string)($o['title'] ?? ''), 'content' => (string)($o['content'] ?? ''), 'category' => (string)($o['category'] ?? '')] : null; }
            $pend[] = $x;
        } elseif (count($done) < 15) $done[] = $x;
    }
    return ['ok' => true, 'pending' => $pend, 'recent' => $done];
}
