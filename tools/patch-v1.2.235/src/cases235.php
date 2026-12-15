    case 'kbp_list': {   // v1.2.235: claude-kb — usulan KB dari Claude
        requireAuth(['super_admin', 'admin']);
        jsonOut(kbpView235());
        break;
    }
    case 'kbp_decide': {   // v1.2.235: claude-kb — POST {id, action: approve|reject, title?, content?, category?}
        $u = requireAuth(['super_admin', 'admin']);
        $in = bodyInput();
        $id = preg_replace('/[^a-z0-9]/', '', (string)($in['id'] ?? ''));
        $act = (string)($in['action'] ?? '');
        if ($id === '' || !in_array($act, ['approve', 'reject'], true)) jsonOut(['ok' => false, 'error' => 'id & action wajib.'], 400);
        $r = deiWithLock('kb-proposals', function () use ($id, $act, $in, $u) {
            $all = kbpAll235(); $i = null;
            foreach ($all as $k => $p) if (($p['id'] ?? '') === $id) $i = $k;
            if ($i === null) return 'Usulan tidak ditemukan.';
            if (($all[$i]['status'] ?? '') !== 'pending') return 'Usulan ini sudah diputuskan.';
            $p = $all[$i]; $now = wibDate('Y-m-d H:i:s');
            $nm = (string)($u['name'] ?? $u['username']);
            if ($act === 'approve') {
                $title = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['title'] ?? $p['title']))), 0, 300);
                $content = mb_substr(trim(str_replace(["\r\n", "\r"], "\n", (string)($in['content'] ?? $p['content']))), 0, 6000);
                $cat = mb_substr(trim((string)($in['category'] ?? $p['category'])), 0, 60);
                if ($title === '' || $content === '') return 'Judul dan isi tidak boleh kosong.';
                $kbId = '';
                $w = deiWithLock('kb', function () use ($p, $title, $content, $cat, &$kbId) {
                    $kb = readJson(KB_FILE, []); if (!is_array($kb)) $kb = [];
                    $rid = (string)($p['replace_id'] ?? ''); $hit = false;
                    if ($rid !== '') foreach ($kb as $k => $e) if (is_array($e) && (string)($e['id'] ?? '') === $rid) {
                        $kb[$k]['title'] = $title; $kb[$k]['content'] = $content; $kb[$k]['category'] = $cat; $hit = true; $kbId = $rid;
                    }
                    if (!$hit) {
                        $kbId = 'kb_' . substr(md5(uniqid('', true)), 0, 8);
                        array_unshift($kb, ['id' => $kbId, 'category' => $cat, 'title' => $title, 'content' => $content, 'topic' => '', 'images' => [], 'foto_auto' => false]);
                    }
                    return writeJson(KB_FILE, array_values($kb));
                });
                if (!$w) return 'Gagal menyimpan Knowledge Base.';
                $all[$i] = array_merge($p, ['status' => 'approved', 'kb_id' => $kbId, 'title' => $title, 'content' => $content, 'category' => $cat]);
            } else {
                $all[$i]['status'] = 'rejected';
            }
            $all[$i]['decided_by'] = $u['username']; $all[$i]['decided_by_name'] = $nm; $all[$i]['decided_at'] = $now;
            return writeJson(KBP_FILE235, $all) ? '' : 'Gagal menyimpan usulan.';
        });
        if ($r !== '') jsonOut(['ok' => false, 'error' => $r], 400);
        jsonOut(kbpView235() + ['kb_rev' => deiKbRev()]);
        break;
    }
