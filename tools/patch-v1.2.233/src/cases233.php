    case 'mcp_list': {   // v1.2.233: claude-connect — koneksi Claude milik akun (Super Admin: semua)
        $u = requireAuth(MCP_ROLES233);
        if (mcpKeys233() || is_file(mcpPath233())) mcpEnsure233(true);   // perbarui berkas connector lama (mis. dias-2)
        jsonOut(mcpView233($u));
        break;
    }
    case 'mcp_create': {   // v1.2.233: claude-connect — POST {label, scope: read|task}; URL+key hanya ditampilkan sekali
        $u = requireAuth(MCP_ROLES233);
        if (!tpPlan()['ok']) jsonOut(['ok' => false, 'locked' => true, 'error' => mcpView233($u)['lock_msg']], 403);
        $in = bodyInput();
        $label = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['label'] ?? ''))), 0, 40);
        if ($label === '') $label = 'Claude ' . wibDate('d/m/Y');
        $scope = ($in['scope'] ?? '') === 'task' ? 'task' : 'read';
        $base = mcpUrl233();
        if ($base === '') jsonOut(['ok' => false, 'error' => 'Alamat dashboard belum dikenali. Muat ulang halaman lalu coba lagi.'], 500);
        if (strpos($base, 'https://') !== 0 && !preg_match('#^http://[^/]+\.(test|localhost)(/|:)#', $base)) jsonOut(['ok' => false, 'error' => 'Connector Claude butuh alamat HTTPS. Buka dashboard lewat https:// lalu coba lagi.'], 400);
        if (($e = mcpEnsure233(true)) !== '') jsonOut(['ok' => false, 'error' => $e], 500);
        $key = 'dei_' . bin2hex(random_bytes(24));
        $r = deiWithLock('mcp-keys', function () use ($u, $label, $scope, $key) {
            $items = mcpKeys233(); $mine = 0;
            foreach ($items as $k) if (($k['user'] ?? '') === $u['username']) $mine++;
            if ($mine >= MCP_PER_USER233) return 'Maksimal ' . MCP_PER_USER233 . ' koneksi per akun. Cabut koneksi yang tidak dipakai dulu.';
            if (count($items) >= MCP_MAX233) return 'Batas ' . MCP_MAX233 . ' koneksi per tenant tercapai.';
            do { $id = 'm' . bin2hex(random_bytes(4)); } while (in_array($id, array_column($items, 'id'), true));
            $items[] = ['id' => $id, 'hash' => hash('sha256', $key), 'user' => $u['username'], 'scope' => $scope, 'label' => $label,
                        'created_at' => wibDate('Y-m-d H:i:s'), 'created_by' => $u['username'], 'last_used' => '', 'last_ip' => ''];
            if (!writeJson(MCP_KEYS_FILE233, ['items' => $items])) return 'Gagal menyimpan koneksi.';
            return ['id' => $id];
        });
        if (!is_array($r)) jsonOut(['ok' => false, 'error' => $r], 400);
        jsonOut(mcpView233($u) + ['new' => ['id' => $r['id'], 'url' => $base . '?k=' . $key, 'scope' => $scope, 'label' => $label]]);
        break;
    }
    case 'mcp_revoke': {   // v1.2.233: claude-connect — POST {id}; pemilik atau Super Admin
        $u = requireAuth(MCP_ROLES233);
        $id = preg_replace('/[^a-z0-9]/', '', (string)(bodyInput()['id'] ?? ''));
        if ($id === 'legacy') {
            if ($u['role'] !== 'super_admin') jsonOut(['ok' => false, 'error' => 'Hanya Super Admin.'], 403);
            if (is_file(MCP_LEGACY_KEY233) && !@unlink(MCP_LEGACY_KEY233)) jsonOut(['ok' => false, 'error' => 'Gagal menghapus key lama.'], 500);
            jsonOut(mcpView233($u));
        }
        $r = deiWithLock('mcp-keys', function () use ($u, $id) {
            $items = mcpKeys233(); $hit = null;
            foreach ($items as $i => $k) if (($k['id'] ?? '') === $id) $hit = $i;
            if ($hit === null) return 'Koneksi tidak ditemukan.';
            if (($items[$hit]['user'] ?? '') !== $u['username'] && $u['role'] !== 'super_admin') return 'Anda hanya bisa mencabut koneksi milik sendiri.';
            array_splice($items, $hit, 1);
            return writeJson(MCP_KEYS_FILE233, ['items' => $items]) ? '' : 'Gagal menyimpan.';
        });
        if ($r !== '') jsonOut(['ok' => false, 'error' => $r], 400);
        jsonOut(mcpView233($u));
        break;
    }
