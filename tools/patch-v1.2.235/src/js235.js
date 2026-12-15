  /* ====================================================================== *
   *  v1.2.235: claude-kb — Knowledge Base > Usulan dari Claude (setujui / edit / tolak)
   * ====================================================================== */
  var kbpData235 = null;
  function kbpLoad235() {
    var card = $('#kbpCard'); if (!card) return;
    api('kbp_list').then(function (r) { if (r && r.ok) { kbpData235 = r; kbpPaint235(); } });
  }
  function kbpPaint235() {
    var r = kbpData235, card = $('#kbpCard'); if (!r || !card) return;
    var pend = r.pending || [];
    if (!pend.length && !(r.recent || []).length) { card.style.display = 'none'; return; }
    card.style.display = '';
    var h = '<h3 style="margin-top:0;display:flex;align-items:center;gap:8px">' + ico('sparkles', 17) + ' Usulan dari Claude' + (pend.length ? ' <span class="badge" style="background:#f59e0b;color:#fff;border-radius:10px;padding:1px 8px;font-size:12px">' + pend.length + '</span>' : '') + '</h3>' +
      '<p class="help" style="margin:0 0 10px">Entri yang diusulkan Claude lewat <b>Hubungkan ke Claude</b>. Belum dipakai bot sampai Anda klik <b>Setujui</b>. Periksa dan ubah isinya dulu bila perlu.</p>';
    if (pend.length && kbDirty) h += '<p class="crm-p crm-warn" style="margin:0 0 10px">Simpan dulu perubahan Knowledge Base Anda sebelum menyetujui usulan.</p>';
    h += pend.map(function (p) {
      return '<div class="kbp-it" data-id="' + esc(p.id) + '" style="border:1px solid var(--line,#e5e7eb);border-radius:10px;padding:10px 12px;margin-bottom:10px">' +
        '<div class="help" style="margin-bottom:6px">' + (p.replace_id ? '<b style="color:#b45309">Ganti entri</b>' : '<b style="color:#0f766e">Entri baru</b>') +
          ' · oleh ' + esc(p.by_name) + ' · ' + esc(crmFmtD215(p.at) + ' ' + String(p.at).slice(11, 16)) + (p.source ? ' · sumber: ' + esc(p.source) : '') + '</div>' +
        (p.old ? '<details style="margin-bottom:6px"><summary class="help" style="cursor:pointer">Isi lama: ' + esc(p.old.title) + '</summary><div class="help" style="white-space:pre-wrap;margin-top:4px">' + esc(p.old.content) + '</div></details>' : '') +
        (p.replace_id && !p.old ? '<p class="crm-p crm-warn" style="margin:0 0 6px">Entri lama sudah tidak ada; bila disetujui akan menjadi entri baru.</p>' : '') +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:6px"><input type="text" class="input kbp-cat" value="' + esc(p.category) + '" placeholder="Kategori" style="width:180px">' +
          '<input type="text" class="input kbp-title" value="' + esc(p.title) + '" placeholder="Judul / pertanyaan" style="flex:1;min-width:200px"></div>' +
        '<textarea class="input kbp-content" rows="4" style="width:100%">' + esc(p.content) + '</textarea>' +
        '<div style="display:flex;gap:8px;margin-top:8px"><button type="button" class="btn sm kbp-ok"' + (kbDirty ? ' disabled' : '') + '>' + ico('check-circle-2', 13) + ' Setujui</button>' +
          '<button type="button" class="btn ghost sm kbp-no">Tolak</button></div></div>';
    }).join('');
    if ((r.recent || []).length) {
      h += '<details><summary class="help" style="cursor:pointer">Riwayat keputusan</summary><table class="tbl" style="margin-top:6px"><tbody>' + r.recent.map(function (p) {
        return '<tr><td>' + esc(p.title) + '</td><td>' + (p.status === 'approved' ? '<span style="color:#166534">disetujui</span>' : '<span style="color:#b91c1c">ditolak</span>') + '</td><td class="help">' + esc(p.decided_by_name) + ' · ' + esc(crmFmtD215(p.decided_at)) + '</td></tr>';
      }).join('') + '</tbody></table></details>';
    }
    card.innerHTML = h;
    Array.prototype.slice.call(card.querySelectorAll('.kbp-it')).forEach(function (el) {
      var id = el.getAttribute('data-id');
      var go = function (action, btn) {
        btn.disabled = true;
        var body = { id: id, action: action };
        if (action === 'approve') { body.title = el.querySelector('.kbp-title').value; body.content = el.querySelector('.kbp-content').value; body.category = el.querySelector('.kbp-cat').value; }
        api('kbp_decide', { method: 'POST', body: body }).then(function (x) {
          btn.disabled = false;
          if (!x || !x.ok) { toast((x && x.error) || 'Gagal.', true); return; }
          kbpData235 = x; kbpPaint235();
          if (action === 'approve') {
            toast('Disetujui, entri masuk Knowledge Base dan langsung dipakai bot.');
            api('get_kb').then(function (k) { if (k.ok) { kbData = k.kb || []; kbRev = k.rev || ''; kbDirty = false; kbSaveUi(); renderKb(); } });
          } else toast('Usulan ditolak.');
        });
      };
      el.querySelector('.kbp-ok').onclick = function () { go('approve', this); };
      el.querySelector('.kbp-no').onclick = function () { go('reject', this); };
    });
  }
