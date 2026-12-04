    /* ---------- v1.2.228: app-push — aplikasi Android ---------- */
    // Publik: dipakai aplikasi untuk memvalidasi URL tenant yang diketik manual.
    case 'app_info': {
        $cs = getSettings()['central_server'] ?? [];
        jsonOut(['ok' => true, 'app_api' => 1, 'product' => deiBrandProduct(), 'tenant_id' => (string)($cs['tenant_id'] ?? ''),
                 'version' => DEI_VERSION, 'dashboard' => deiDashboardUrl(), 'api' => deiApiUrl()]);
        break;
    }

    // Dashboard -> QR pairing (isi QR: <dashboard>#app-pair=<kode>, berlaku 5 menit, sekali pakai)
    case 'app_pair_create': {
        $me = requireAuth();
        $code = bin2hex(random_bytes(16)); $now = time();
        deiWithLock('app-pair', function () use ($code, $me, $now) {
            $all = readJson(APP_PAIR_FILE, []); if (!is_array($all)) $all = [];
            $all = array_filter($all, function ($p) use ($now) { return (int)($p['exp'] ?? 0) > $now; });
            $mine = array_filter($all, function ($p) use ($me) { return ($p['u'] ?? '') === $me['username']; });
            if (count($mine) >= 5) { uasort($all, function ($a, $b) { return (int)$a['exp'] <=> (int)$b['exp']; }); foreach ($all as $h => $p) { if (($p['u'] ?? '') === $me['username']) { unset($all[$h]); break; } } }
            $all[hash('sha256', $code)] = ['u' => $me['username'], 'exp' => $now + APP_PAIR_TTL];
            writeJson(APP_PAIR_FILE, $all);
        });
        jsonOut(['ok' => true, 'code' => $code, 'expires_in' => APP_PAIR_TTL, 'qr' => deiDashboardUrl() . '#app-pair=' . $code,
                 'dashboard' => deiDashboardUrl(), 'api' => deiApiUrl()]);
        break;
    }

    // Publik: aplikasi menukar kode QR -> token login + device_key (untuk masuk lagi tanpa password)
    case 'app_pair_redeem': {
        $in = bodyInput();
        if (deiAppRlBlocked('pair')) jsonOut(['ok' => false, 'error' => 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.'], 429);
        $code = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string)($in['code'] ?? '')));
        $h = hash('sha256', $code); $now = time();
        $p = strlen($code) === 32 ? deiWithLock('app-pair', function () use ($h, $now) {
            $all = readJson(APP_PAIR_FILE, []); if (!is_array($all)) $all = [];
            $p = $all[$h] ?? null;
            if ($p !== null) { unset($all[$h]); writeJson(APP_PAIR_FILE, $all); }
            return ($p && (int)($p['exp'] ?? 0) >= $now) ? $p : null;
        }) : null;
        if (!$p) { deiAppRlFail('pair'); jsonOut(['ok' => false, 'error' => 'Kode QR tidak valid atau sudah kedaluwarsa. Buat QR baru di dashboard.'], 403); }
        $uname = (string)$p['u'];
        list($u, $role) = deiAppLoginCheck($uname, 'app_pair');
        $key = bin2hex(random_bytes(32)); $id = 'd' . bin2hex(random_bytes(6));
        $dev = ['id' => $id, 'u' => $uname, 'kh' => hash('sha256', $key),
                'name' => mb_substr(trim((string)($in['device'] ?? '')), 0, 60) ?: 'Perangkat',
                'platform' => preg_replace('/[^a-z0-9]/', '', strtolower((string)($in['platform'] ?? 'android'))) ?: 'android',
                'app_version' => mb_substr((string)($in['app_version'] ?? ''), 0, 20),
                'created' => $now, 'last' => $now, 'ip' => clientIp()];
        deiWithLock('app-devices', function () use ($dev, $uname) {
            $all = deiAppDevRead();
            $mine = array_values(array_filter($all, function ($d) use ($uname) { return ($d['u'] ?? '') === $uname; }));
            if (count($mine) >= APP_MAX_DEVICES) {   // perangkat paling lama tidak dipakai dilepas
                usort($mine, function ($a, $b) { return (int)$a['last'] <=> (int)$b['last']; });
                $old = $mine[0]['id'];
                $all = array_values(array_filter($all, function ($d) use ($old) { return ($d['id'] ?? '') !== $old; }));
            }
            $all[] = $dev;
            writeJson(APP_DEVICES_FILE, $all);
        });
        deiLoginLog($uname, true, 'app_pair', '', ['name' => $u['name'] ?? $uname, 'role' => $role, 'dev' => $dev['name']]);
        jsonOut(['ok' => true, 'token' => makeToken($uname), 'user' => deiAppUserOut($u, $role), 'device_id' => $id, 'device_key' => $key]);
        break;
    }

    // Publik: aplikasi dibuka lagi -> device_key ditukar token baru. Gugur bila password diganti / perangkat dilepas.
    case 'app_resume': {
        $in = bodyInput();
        if (deiAppRlBlocked('resume')) jsonOut(['ok' => false, 'error' => 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.'], 429);
        $key = preg_replace('/[^a-f0-9]/', '', strtolower((string)($in['device_key'] ?? '')));
        $kh = hash('sha256', $key); $dev = null;
        if (strlen($key) === 64) foreach (deiAppDevRead() as $d) { if (hash_equals((string)($d['kh'] ?? ''), $kh)) { $dev = $d; break; } }
        if (!$dev) { deiAppRlFail('resume'); jsonOut(['ok' => false, 'error' => 'Perangkat ini sudah dilepas. Pasangkan ulang lewat QR di dashboard.', 'revoked' => true], 401); }
        $uname = (string)$dev['u'];
        $u0 = deiAppUserByName($uname);
        if ($u0 && (int)($u0['pw_changed_at'] ?? 0) > (int)$dev['created']) {
            deiWithLock('app-devices', function () use ($dev) { writeJson(APP_DEVICES_FILE, array_values(array_filter(deiAppDevRead(), function ($d) use ($dev) { return ($d['id'] ?? '') !== $dev['id']; }))); });
            deiLoginLog($uname, false, 'app_resume', 'pw_changed');
            jsonOut(['ok' => false, 'error' => 'Password akun ini sudah diganti. Pasangkan ulang aplikasi lewat QR di dashboard.', 'revoked' => true], 401);
        }
        list($u, $role) = deiAppLoginCheck($uname, 'app_resume');
        $now = time(); $prevLast = (int)($dev['last'] ?? 0);
        deiWithLock('app-devices', function () use ($dev, $now, $in) {
            $all = deiAppDevRead();
            foreach ($all as $i => $d) { if (($d['id'] ?? '') === $dev['id']) { $all[$i]['last'] = $now; $all[$i]['ip'] = clientIp(); if (!empty($in['app_version'])) $all[$i]['app_version'] = mb_substr((string)$in['app_version'], 0, 20); } }
            writeJson(APP_DEVICES_FILE, $all);
        });
        if ($now - $prevLast > 6 * 3600) deiLoginLog($uname, true, 'app_resume', '', ['name' => $u['name'] ?? $uname, 'role' => $role, 'dev' => (string)($dev['name'] ?? '')]);
        jsonOut(['ok' => true, 'token' => makeToken($uname), 'user' => deiAppUserOut($u, $role), 'device_id' => $dev['id']]);
        break;
    }

    // Aplikasi mendaftarkan token FCM untuk pengguna yang sedang login
    case 'save_fcm_token': {
        $me = requireAuth();
        $in = bodyInput();
        $tok = (string)($in['token'] ?? '');
        if (!deiFcmValidToken($tok)) jsonOut(['ok' => false, 'error' => 'Token FCM tidak valid.'], 400);
        $devId = preg_replace('/[^a-z0-9]/', '', (string)($in['device_id'] ?? ''));
        if ($devId !== '') {   // device_id hanya diterima bila memang perangkat milik pengguna ini
            $own = false; foreach (deiAppDevRead() as $d) { if (($d['id'] ?? '') === $devId && ($d['u'] ?? '') === $me['username']) { $own = true; break; } }
            if (!$own) $devId = '';
        }
        $row = ['token' => $tok, 'device' => mb_substr(trim((string)($in['device'] ?? '')), 0, 60), 'device_id' => $devId,
                'platform' => preg_replace('/[^a-z0-9]/', '', strtolower((string)($in['platform'] ?? 'android'))) ?: 'android',
                'app_version' => mb_substr((string)($in['app_version'] ?? ''), 0, 20), 'added' => wibDate('Y-m-d H:i:s')];
        $n = deiWithLock('fcm-subs', function () use ($me, $row) {
            $all = deiFcmSubsRead();
            foreach ($all as $u => $list) {   // satu token = satu pengguna (HP berganti akun)
                $all[$u] = array_values(array_filter((array)$list, function ($d) use ($row) { return ($d['token'] ?? '') !== $row['token']
                    && ($row['device_id'] === '' || ($d['device_id'] ?? '') !== $row['device_id']); }));
                if (!$all[$u]) unset($all[$u]);
            }
            $mine = (array)($all[$me['username']] ?? []);
            $mine[] = $row;
            $all[$me['username']] = array_slice($mine, -APP_MAX_DEVICES);
            writeJson(FCM_SUBS_FILE, $all);
            return count($all[$me['username']]);
        });
        jsonOut(['ok' => true, 'devices' => $n]);
        break;
    }

    case 'delete_fcm_token': {
        $me = requireAuth();
        $tok = (string)(bodyInput()['token'] ?? '');
        if ($tok === '') jsonOut(['ok' => false, 'error' => 'Token wajib.'], 400);
        deiWithLock('fcm-subs', function () use ($me, $tok) {
            $all = deiFcmSubsRead(); $list = (array)($all[$me['username']] ?? []);
            $keep = array_values(array_filter($list, function ($d) use ($tok) { return ($d['token'] ?? '') !== $tok; }));
            if (count($keep) === count($list)) return;
            if ($keep) $all[$me['username']] = $keep; else unset($all[$me['username']]);
            writeJson(FCM_SUBS_FILE, $all);
        });
        jsonOut(['ok' => true]);
        break;
    }

    // Daftar perangkat aplikasi (milik sendiri; Super Admin: all=1 untuk semua pengguna)
    case 'app_devices': {
        $me = requireAuth();
        $all = !empty($_GET['all']) && ($me['role'] ?? '') === 'super_admin';
        $subs = deiFcmSubsRead(); $out = [];
        foreach (deiAppDevRead() as $d) {
            if (!$all && ($d['u'] ?? '') !== $me['username']) continue;
            $push = 0; foreach ((array)($subs[$d['u']] ?? []) as $s) { if (($s['device_id'] ?? '') === $d['id']) $push++; }
            $out[] = ['id' => $d['id'], 'username' => $d['u'], 'name' => $d['name'] ?? '', 'platform' => $d['platform'] ?? '', 'app_version' => $d['app_version'] ?? '',
                      'created' => wibDate('Y-m-d H:i', (int)$d['created']), 'last' => wibDate('Y-m-d H:i', (int)$d['last']), 'push' => $push > 0];
        }
        $tokens = 0; foreach ($subs as $u => $l) { if ($all || $u === $me['username']) $tokens += count((array)$l); }
        jsonOut(['ok' => true, 'devices' => $out, 'push_tokens' => $tokens, 'last_push' => ($me['role'] ?? '') === 'super_admin' ? readJson(DATA_DIR . '/fcm-last.json', null) : null]);
        break;
    }

    case 'app_device_revoke': {
        $me = requireAuth();
        $id = preg_replace('/[^a-z0-9]/', '', (string)(bodyInput()['id'] ?? ''));
        $sa = ($me['role'] ?? '') === 'super_admin';
        $gone = deiWithLock('app-devices', function () use ($id, $me, $sa) {
            $all = deiAppDevRead(); $gone = null;
            foreach ($all as $i => $d) { if (($d['id'] ?? '') === $id && ($sa || ($d['u'] ?? '') === $me['username'])) { $gone = $d; unset($all[$i]); } }
            if ($gone) writeJson(APP_DEVICES_FILE, array_values($all));
            return $gone;
        });
        if (!$gone) jsonOut(['ok' => false, 'error' => 'Perangkat tidak ditemukan.'], 404);
        deiWithLock('fcm-subs', function () use ($gone) {
            $all = deiFcmSubsRead(); $u = (string)$gone['u']; $list = (array)($all[$u] ?? []);
            $keep = array_values(array_filter($list, function ($s) use ($gone) { return ($s['device_id'] ?? '') !== $gone['id']; }));
            if (count($keep) === count($list)) return;
            if ($keep) $all[$u] = $keep; else unset($all[$u]);
            writeJson(FCM_SUBS_FILE, $all);
        });
        jsonOut(['ok' => true]);
        break;
    }

    // Kirim notifikasi uji ke perangkat aplikasi milik sendiri
    case 'app_push_test': {
        $me = requireAuth();
        if (empty(deiFcmSubsRead()[$me['username']])) jsonOut(['ok' => false, 'error' => 'Belum ada perangkat aplikasi yang terdaftar untuk akun ini.'], 400);
        $r = deiFcmPush([$me['username']], 'Tes notifikasi', 'Notifikasi aplikasi ' . deiBrandProduct() . ' sudah aktif.', deiDashboardUrl(), 'dei-test');
        if (!$r || empty($r['ok'])) jsonOut(['ok' => false, 'error' => 'Gagal mengirim: ' . (string)($r['error'] ?? 'tidak ada token')], 502);
        if (empty($r['configured'])) jsonOut(['ok' => false, 'error' => 'Notifikasi aplikasi belum diaktifkan di server pusat.'], 503);
        jsonOut(['ok' => true, 'sent' => $r['sent'], 'failed' => $r['failed'], 'invalid' => $r['invalid']]);
        break;
    }
    // === /v1.2.228 app-push ===

