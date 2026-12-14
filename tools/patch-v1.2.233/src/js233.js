  /* ====================================================================== *
   *  v1.2.233: claude-connect — Profil Saya > Hubungkan ke Claude (MCP connector per akun)
   * ====================================================================== */
  var mcpData233 = null, mcpNew233 = null;
  var MCP_SC233 = { read: 'Baca saja', task: 'Baca + Task' };
  function mcpProfile233() {
    var card = $('#mcpCard'); if (!card) return;
    if (!(user.role === 'super_admin' || user.role === 'admin')) { card.style.display = 'none'; return; }
    card.style.display = '';
    api('mcp_list').then(function (r) {
      if (!r || !r.ok) { $('#mcpBody').innerHTML = esc((r && r.error) || 'Gagal memuat.'); return; }
      mcpData233 = r; mcpPaint233();
    });
  }
  function mcpCopy233(txt, btn) {
    var done = function () { toast('URL disalin.'); if (btn) { btn.innerHTML = ico('copy', 13) + ' Tersalin'; } };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(txt).then(done, function () { mcpCopyOld233(txt); done(); }); }
    else { mcpCopyOld233(txt); done(); }
  }
  function mcpCopyOld233(txt) {
    var t = document.createElement('textarea'); t.value = txt; t.style.position = 'fixed'; t.style.opacity = '0';
    document.body.appendChild(t); t.select(); try { document.execCommand('copy'); } catch (e) {} document.body.removeChild(t);
  }
  function mcpWhen233(s) { return s ? esc(crmFmtD215(s) + ' ' + String(s).slice(11, 16)) : '<span class="help">belum pernah</span>'; }
  function mcpPaint233() {
    var r = mcpData233, box = $('#mcpBody'); if (!r || !box) return;
    var h = '';
    if (r.locked) h += '<p class="crm-p crm-warn" style="margin:0 0 10px">' + esc(r.lock_msg) + '</p>';
    if (mcpNew233) {
      var n = mcpNew233;
      h += '<div style="border:1px solid var(--line,#e5e7eb);border-radius:10px;padding:12px;margin-bottom:12px;background:var(--soft,#f8fafc)">' +
        '<div style="font-weight:600;margin-bottom:6px">Koneksi “' + esc(n.label) + '” dibuat (' + esc(MCP_SC233[n.scope]) + ')</div>' +
        '<div style="display:flex;gap:6px;align-items:center"><input type="text" class="input" id="mcpUrl" readonly value="' + esc(n.url) + '" style="flex:1;font-family:monospace;font-size:12px">' +
        '<button type="button" class="btn sm" id="mcpCopy">' + ico('copy', 13) + ' Salin</button></div>' +
        '<p class="crm-p crm-warn" style="margin:8px 0 0">Simpan sekarang. URL ini hanya ditampilkan sekali dan berlaku seperti password: siapa pun yang memegangnya bisa membaca chat & lead Anda. Jangan dibagikan; cabut bila bocor.</p>' +
        '</div>';
    }
    var items = r.items || [];
    if (items.length) {
      h += '<div class="scroll"><table class="tbl"><thead><tr><th>Koneksi</th>' + (r.all ? '<th>Akun</th>' : '') + '<th>Izin</th><th>Dibuat</th><th>Terakhir dipakai</th><th></th></tr></thead><tbody>' +
        items.map(function (k) {
          return '<tr><td><b>' + esc(k.label) + '</b></td>' + (r.all ? '<td>' + esc(k.user_name) + '</td>' : '') +
            '<td>' + esc(MCP_SC233[k.scope] || k.scope) + '</td><td>' + (k.created_at ? mcpWhen233(k.created_at) : '—') + '</td><td>' + (k.legacy ? '—' : mcpWhen233(k.last_used)) + '</td>' +
            '<td><button type="button" class="btn ghost sm mcp-rv" data-id="' + esc(k.id) + '" title="Cabut">' + ico('trash-2', 13) + ' Cabut</button></td></tr>';
        }).join('') + '</tbody></table></div>';
    } else {
      h += '<p class="help" style="margin:0 0 10px">Belum ada koneksi.</p>';
    }
    if (!r.locked) {
      h += '<h4 class="ntf-h">Buat koneksi baru</h4>' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">' +
        '<div style="flex:1;min-width:180px"><label style="display:block;font-size:13px;color:var(--muted);margin-bottom:4px">Nama koneksi</label><input type="text" class="input" id="mcpLabel" maxlength="40" placeholder="mis. Claude HP saya"></div>' +
        '<div><label style="display:block;font-size:13px;color:var(--muted);margin-bottom:4px">Izin</label><select id="mcpScope" style="width:auto"><option value="read">Baca saja</option><option value="task">Baca + Task</option></select></div>' +
        '<button type="button" class="btn" id="mcpCreate">' + ico('sparkles', 14) + ' Buat koneksi</button></div>' +
        '<p class="help" style="margin-top:6px"><b>Baca saja</b>: chat, kontak, lead, statistik, dan daftar task. <b>Baca + Task</b>: juga bisa menambah & mengubah task di menu Task (tercatat atas nama Anda). Claude tidak bisa mengirim pesan ke pelanggan.</p>';
    }
    h += '<details style="margin-top:10px"' + (mcpNew233 ? ' open' : '') + '><summary style="cursor:pointer;font-weight:600">Cara memasang di Claude</summary>' +
      '<p style="margin:8px 0 4px"><b>Claude Free, Pro, Max</b></p><ol style="margin:0 0 6px 18px;padding:0;line-height:1.6">' +
      '<li>Buka <b>claude.ai</b> di browser, lalu <b>Customize &gt; Connectors</b>.</li>' +
      '<li>Klik <b>+</b> / <b>Add</b>, pilih <b>Custom &gt; Web</b> (“Add custom connector”).</li>' +
      '<li>Nama: <b>' + esc(r.biz || 'Chatbot') + '</b>. URL: tempel URL koneksi di atas, lalu <b>Continue</b>.</li>' +
      '<li>Bila ditanya cara masuk, pilih <b>No sign in</b>, lalu <b>Add</b>.</li>' +
      '<li>Di chat Claude, aktifkan connector ini dari menu <b>+</b> &gt; connectors. Connector ikut tersedia di aplikasi Claude HP & desktop.</li></ol>' +
      '<p class="help" style="margin:0 0 6px">Paket Free hanya bisa memasang 1 custom connector.</p>' +
      '<p style="margin:8px 0 4px"><b>Claude Team / Enterprise</b></p>' +
      '<p class="help" style="margin:0 0 6px">Hanya Owner organisasi yang bisa menambah custom connector (Organization settings &gt; Connectors), dan connector itu dipakai seluruh anggota dengan akses akun pembuat koneksi. Untuk organisasi, gunakan izin <b>Baca saja</b>.</p>' +
      '<p style="margin:8px 0 4px"><b>Contoh pertanyaan</b></p><ul style="margin:0 0 0 18px;padding:0;line-height:1.6">' +
      '<li>Chat masuk hari ini apa saja, mana yang perlu dibalas?</li>' +
      '<li>Lead Hot Prospect minggu ini siapa saja? Buatkan task follow up untuk besok.</li>' +
      '<li>Statistik chat 7 hari terakhir, lalu tulis ringkasannya ke Google Sheets laporan saya.</li>' +
      '<li>Cek riwayat chat nomor 0812…, lalu cocokkan dengan jadwal di Google Calendar saya.</li></ul></details>';
    box.innerHTML = h;
    var cp = $('#mcpCopy'); if (cp) cp.onclick = function () { mcpCopy233($('#mcpUrl').value, cp); };
    var cr = $('#mcpCreate');
    if (cr) cr.onclick = function () {
      cr.disabled = true;
      api('mcp_create', { method: 'POST', body: { label: $('#mcpLabel').value.trim(), scope: $('#mcpScope').value } }).then(function (x) {
        cr.disabled = false;
        if (!x || !x.ok) { toast((x && x.error) || 'Gagal membuat koneksi.', true); return; }
        mcpNew233 = x.new || null; mcpData233 = x; mcpPaint233(); toast('Koneksi dibuat. Salin URL-nya sekarang.');
      });
    };
    Array.prototype.slice.call(box.querySelectorAll('.mcp-rv')).forEach(function (b) {
      b.onclick = function () {
        if (!confirm('Cabut koneksi ini? Claude yang memakai URL ini langsung tidak bisa mengakses data lagi.')) return;
        b.disabled = true;
        api('mcp_revoke', { method: 'POST', body: { id: b.getAttribute('data-id') } }).then(function (x) {
          b.disabled = false;
          if (!x || !x.ok) { toast((x && x.error) || 'Gagal mencabut.', true); return; }
          if (mcpNew233 && mcpNew233.id === b.getAttribute('data-id')) mcpNew233 = null;
          mcpData233 = x; mcpPaint233(); toast('Koneksi dicabut.');
        });
      };
    });
  }
