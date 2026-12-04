    /* v1.2.228: app-push — tenant meminta pusat mengirim notifikasi ke aplikasi Android (FCM HTTP v1).
     * Tenant aktif & trial boleh; suspended/blocked ditolak. Maks 100 token per panggilan, 120 panggilan/menit per tenant.
     * Belum ada data/fcm-service-account.json -> ok:true, configured:false (tenant diam saja). */
    case 'push_relay': {
        $body = bodyInput();
        $tenantId = trim((string)($body['tenant_id'] ?? '')); $licenseKey = trim((string)($body['license_key'] ?? ''));
        if ($tenantId === '' || $licenseKey === '') jsonOut(['ok' => false, 'error' => 'tenant_id & license_key wajib.'], 400);
        $tenant = null;
        foreach (readJson(TENANTS_FILE, []) as $t) { if (tidEq($t['tenant_id'] ?? '', $tenantId)) { $tenant = $t; break; } }
        if (!$tenant) jsonOut(['ok' => false, 'error' => 'Tenant tidak terdaftar di server pusat.'], 404);
        if (!hash_equals((string)($tenant['license_key'] ?? ''), $licenseKey)) jsonOut(['ok' => false, 'error' => 'License key tidak cocok.'], 403);
        if (array_key_exists('active', $tenant) && !$tenant['active']) jsonOut(['ok' => false, 'error' => 'Tenant tidak aktif.'], 403);
        if (in_array((string)($tenant['license_status'] ?? 'active'), ['suspended', 'blocked'], true)) jsonOut(['ok' => false, 'error' => 'Lisensi tenant tidak aktif.'], 403);
        $tid = strtolower((string)$tenant['tenant_id']);
        $tokens = [];
        foreach ((array)($body['tokens'] ?? []) as $t) { if (is_string($t) && preg_match('/^[A-Za-z0-9_:\-\.]{20,4096}$/', $t)) $tokens[$t] = true; }
        $tokens = array_keys($tokens);
        if (!$tokens) jsonOut(['ok' => false, 'error' => 'Token kosong.'], 400);
        if (count($tokens) > 100) jsonOut(['ok' => false, 'error' => 'Maksimal 100 token per panggilan.'], 400);
        $m = is_array($body['msg'] ?? null) ? $body['msg'] : [];
        $one = function ($v, $n) { return mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string)$v)), 0, $n); };
        $title = $one($m['title'] ?? '', 100);
        if ($title === '') jsonOut(['ok' => false, 'error' => 'Judul wajib.'], 400);
        $url = $one($m['url'] ?? '', 500);
        if ($url !== '' && !preg_match('#^https?://#i', $url)) $url = '';
        $prio = ($m['prio'] ?? '') === 'high' ? 'high' : 'normal';
        $chan = in_array($m['channel'] ?? '', ['chat', 'alert', 'info'], true) ? (string)$m['channel'] : 'info';
        $tag = preg_replace('/[^a-z0-9_-]/i', '', (string)($m['tag'] ?? '')) ?: 'dei';
        $data = ['title' => $title, 'body' => $one($m['body'] ?? '', 240), 'url' => $url, 'tag' => $tag, 'prio' => $prio, 'channel' => $chan,
                 'tid' => $tid, 'brand' => $one($m['brand'] ?? '', 40), 'ts' => (string)time()];
        $sa = fcmServiceAccount();
        if (!$sa) jsonOut(['ok' => true, 'configured' => false, 'sent' => 0, 'failed' => 0, 'invalid' => []]);
        if (!fcmRelayAllow($tid)) jsonOut(['ok' => false, 'error' => 'Batas pengiriman notifikasi tercapai, coba lagi sebentar.'], 429);
        $r = fcmSendMany($sa, $tokens, $data, $prio);
        fcmRelayLog($tid, $r, count($tokens), $tag);
        jsonOut(['ok' => true, 'configured' => true, 'sent' => $r['sent'], 'failed' => $r['failed'], 'invalid' => $r['invalid'], 'error' => $r['error']]);
    }

