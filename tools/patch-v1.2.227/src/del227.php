            if ($id === 'utama') {   // v1.2.227: hapus-nomor-utama — Super Admin melepas nomor utama yang lama tidak disambungkan
                if (($u['role'] ?? '') !== 'super_admin') jsonOut(['ok' => false, 'error' => 'Nomor utama hanya bisa dilepas oleh Super Admin.'], 403);
                if (waMainRemoved($wa)) jsonOut(['ok' => true, 'id' => 'utama', 'already' => true]);
                $old = waChanNumOf($wa, $prov); $note = '';
                if ($prov === 'waha') {
                    whMark($wa, 'manual_at');
                    if (trim((string)($wa['waha_url'] ?? '')) !== '' && (string)($wa['waha_api_key'] ?? '') !== '') {
                        list($c, $d) = wahaApi($wa, 'DELETE', '/api/sessions/' . rawurlencode(wahaSession($wa)));
                        if (($c < 200 || $c >= 300) && $c !== 404) $note = 'Sesi WAHA belum terhapus di server (' . wahaErr($c, $d) . '), tapi nomor sudah dilepas dari chatbot.';
                    }
                }
                $s = getSettings();
                $s['whatsapp_api']['removed_at'] = date('Y-m-d H:i:s');
                $s['whatsapp_api']['removed_by'] = (string)($u['username'] ?? '');
                $s['whatsapp_api']['label'] = '';
                if ($prov === 'waha') $s['whatsapp_api']['waha_number'] = '';
                else { $s['whatsapp_api']['phone_number_id'] = ''; $s['whatsapp_api']['display_number'] = ''; $s['whatsapp_api']['display_pnid'] = ''; }
                writeJson(SETTINGS_FILE, $s);
                whUpdate('utama', function (&$x) { unset($x['dn']); $x['num'] = ''; });
                try {
                    deiWithLock('wa-health-score', function () {
                        $all = readJson(WA_HEALTH_SCORE_FILE, []);
                        if (!is_array($all)) return;
                        if (isset($all['nums']['utama']) || isset($all['alerted']['utama'])) { unset($all['nums']['utama'], $all['alerted']['utama']); writeJson(WA_HEALTH_SCORE_FILE, $all); }
                    });
                } catch (\Throwable $e) { error_log('wa-health score: ' . $e->getMessage()); }
                try { waAuditLog('wa_number_remove_main', $u['username'], '', ['ch' => 'utama', 'number' => $old, 'provider' => $prov]); } catch (\Throwable $e) {}
                jsonOut(['ok' => true, 'id' => 'utama', 'note' => $note]);
            }
