    /* ---------- v1.2.238: lead-qualified — konversi offline (Google Ads CSV + Meta CAPI) ---------- */
    case 'oconv_csv': {   // tanpa login: dipanggil Google Ads Scheduled upload, kunci di ?k=
        $cfg = deiOconvCfg();
        $k = (string)($_GET['k'] ?? '');
        if (!$cfg['on'] || $cfg['k'] === '' || strlen($k) < 20 || !hash_equals($cfg['k'], $k)) { http_response_code(403); header('Content-Type: text/plain'); echo 'forbidden'; exit; }
        list($csv, $n) = deiOconvCsv($cfg);
        try { writeJson(DATA_DIR . '/oconv-pull.json', ['at' => date('Y-m-d H:i:s'), 'n' => $n, 'ua' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120)]); } catch (\Throwable $e) {}
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: inline; filename="wa-lead-qualified.csv"');
        header('Cache-Control: no-store');
        echo $csv; exit;
    }
    case 'oconv_get': {
        requireAuth(['super_admin']);
        $s = getSettings(); $cfg = deiOconvCfg($s);
        $all = readJson(deiOconvFile(), []); if (!is_array($all)) $all = [];
        $rows = []; $c = ['total' => 0, 'gclid' => 0, 'meta_ok' => 0, 'meta_err' => 0];
        foreach ($all as $num => $r) {
            if (!is_array($r)) continue;
            $c['total']++; if (($r['gclid'] ?? '') !== '') $c['gclid']++;
            if (!empty($r['m_ok'])) $c['meta_ok']++; elseif (($r['m_err'] ?? '') !== '') $c['meta_err']++;
            $rows[] = ['number' => (string)$num, 'name' => waContactName((string)$num), 'at' => wibDate('Y-m-d H:i', (int)$r['t']), 'stage' => (string)($r['stage'] ?? ''),
                       'src' => trim((string)($r['src'] ?? '') . ' / ' . (string)($r['med'] ?? ''), ' /'), 'cmp' => (string)($r['cmp'] ?? ''),
                       'click' => ($r['gclid'] ?? '') !== '' ? 'gclid' : (($r['gbraid'] ?? '') !== '' ? 'gbraid' : (($r['wbraid'] ?? '') !== '' ? 'wbraid' : (($r['fbclid'] ?? '') !== '' ? 'fbclid' : ''))),
                       'meta' => !empty($r['m_ok']) ? (!empty($r['m_test']) ? 'tes' : 'terkirim') : (string)($r['m_err'] ?? ''), 't' => (int)$r['t']];
        }
        usort($rows, function ($a, $b) { return $b['t'] <=> $a['t']; });
        $o = readJson(DATA_DIR . '/oconv-pull.json', []); if (!is_array($o)) $o = [];
        jsonOut(['ok' => true, 'cfg' => ['on' => $cfg['on'], 'stages' => $cfg['stages'], 'name' => $cfg['name'], 'value' => $cfg['value'], 'cur' => $cfg['cur'], 'phone' => $cfg['phone'],
                 'meta' => ['on' => $cfg['meta']['on'], 'pixel' => $cfg['meta']['pixel'], 'event' => $cfg['meta']['event'], 'test' => $cfg['meta']['test'],
                            'token_set' => $cfg['meta']['token'] !== '', 'masked' => maskKey($cfg['meta']['token'])]],
                 'csv_url' => $cfg['k'] !== '' ? deiOconvBaseUrl() . '?action=oconv_csv&k=' . $cfg['k'] : '',
                 'pulled_at' => (string)($o['at'] ?? ''), 'pulled_n' => (int)($o['n'] ?? 0),
                 'wa_attr' => (bool)($s['widget']['wa_attr'] ?? true), 'count' => $c, 'rows' => array_slice($rows, 0, 50)]);
        break;
    }
    case 'oconv_save': {
        $me = requireAuth(['super_admin']);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') jsonOut(['ok' => false, 'error' => 'Gunakan POST.'], 405);
        $in = bodyInput();
        $res = deiWithLock('settings-oconv', function () use ($in) {
            $s = getSettings(); $o = is_array($s['oconv'] ?? null) ? $s['oconv'] : []; $m = is_array($o['meta'] ?? null) ? $o['meta'] : [];
            if (array_key_exists('on', $in)) $o['on'] = !empty($in['on']);
            if (isset($in['stages']) && is_array($in['stages'])) {
                $st = array_values(array_unique(array_filter(array_map('strval', $in['stages']), function ($x) { return in_array($x, ['warm', 'hot_prospect', 'active_customer'], true); })));
                if (!$st) return ['ok' => false, 'error' => 'Pilih minimal satu Lead Rating.'];
                $o['stages'] = $st;
            }
            if (isset($in['name'])) { $nm = trim((string)$in['name']); if ($nm === '') return ['ok' => false, 'error' => 'Nama conversion action wajib diisi.']; $o['name'] = mb_substr($nm, 0, 100); }
            if (isset($in['value'])) $o['value'] = max(0, round((float)$in['value'], 2));
            if (isset($in['cur'])) { $cu = strtoupper(trim((string)$in['cur'])); if (!preg_match('/^[A-Z]{3}$/', $cu)) return ['ok' => false, 'error' => 'Mata uang 3 huruf, mis. IDR.']; $o['cur'] = $cu; }
            if (array_key_exists('phone', $in)) $o['phone'] = !empty($in['phone']);
            if (!empty($in['regen']) || (($o['k'] ?? '') === '' && !empty($o['on']))) $o['k'] = bin2hex(random_bytes(20));
            if (isset($in['meta']) && is_array($in['meta'])) {
                $mi = $in['meta'];
                if (array_key_exists('on', $mi)) $m['on'] = !empty($mi['on']);
                if (isset($mi['pixel'])) $m['pixel'] = preg_replace('/\D/', '', (string)$mi['pixel']);
                if (isset($mi['event'])) { $ev = trim((string)$mi['event']); if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{1,49}$/', $ev)) return ['ok' => false, 'error' => 'Nama event Meta: huruf/angka/garis bawah, mis. QualifiedLead.']; $m['event'] = $ev; }
                if (isset($mi['test'])) $m['test'] = preg_replace('/[^A-Za-z0-9]/', '', (string)$mi['test']);
                if (!empty($mi['token_clear'])) $m['token'] = '';
                elseif (trim((string)($mi['token'] ?? '')) !== '') {
                    $tk = trim((string)$mi['token']);
                    if (!preg_match('/^[A-Za-z0-9_\-|.]{20,600}$/', $tk)) return ['ok' => false, 'error' => 'Format token Meta tidak dikenali.'];
                    $m['token'] = $tk;
                }
                if (!empty($m['on']) && (($m['pixel'] ?? '') === '' || ($m['token'] ?? '') === '')) return ['ok' => false, 'error' => 'Isi Dataset/Pixel ID dan token Conversions API sebelum mengaktifkan Meta.'];
                $o['meta'] = $m;
            }
            $wasTest = (string)($s['oconv']['meta']['test'] ?? '') !== '';
            $s['oconv'] = $o; writeJson(SETTINGS_FILE, $s);
            if ($wasTest && (string)($o['meta']['test'] ?? '') === '') {   // Test Event Code dihapus -> lead yang tadi hanya masuk Test events dikirim ulang ke live
                deiWithLock('oconv', function () {
                    $all = readJson(deiOconvFile(), []); if (!is_array($all)) return;
                    foreach ($all as $k => $r) { if (is_array($r) && !empty($r['m_test'])) { unset($all[$k]['m_ok'], $all[$k]['m_test']); $all[$k]['m_try'] = 0; $all[$k]['m_last'] = 0; } }
                    writeJson(deiOconvFile(), $all);
                });
            }
            return ['ok' => true];
        });
        if (!$res['ok']) jsonOut($res, 400);
        try { waAuditLog('oconv_save', $me['username'] ?? '?', '', ['on' => !empty($in['on'])]); } catch (\Throwable $e) {}
        jsonOut(['ok' => true]);
        break;
    }
    case 'oconv_meta_test': {   // kirim satu event uji (wajib Test Event Code) untuk memeriksa Dataset ID & token
        requireAuth(['super_admin']);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') jsonOut(['ok' => false, 'error' => 'Gunakan POST.'], 405);
        $cfg = deiOconvCfg(); $m = $cfg['meta'];
        if ($m['pixel'] === '' || $m['token'] === '') jsonOut(['ok' => false, 'error' => 'Dataset/Pixel ID atau token belum diisi.'], 400);
        if ($m['test'] === '') jsonOut(['ok' => false, 'error' => 'Isi Test Event Code (Events Manager > Test events) dulu supaya uji tidak tercatat sebagai data asli.'], 400);
        $ev = deiOconvMetaEvent('628000000000', ['t' => time(), 'stage' => 'hot_prospect', 'fbclid' => '', 'ft' => 0], $cfg);
        $ev['event_id'] = 'dei_ql_test_' . time();
        $r = deiOconvMetaPost($m['pixel'], $m['token'], ['data' => [$ev], 'test_event_code' => $m['test']]);
        jsonOut($r['ok'] ? ['ok' => true, 'received' => $r['received']] : ['ok' => false, 'error' => $r['error']], $r['ok'] ? 200 : 400);
        break;
    }
