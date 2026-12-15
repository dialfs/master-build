  /* ====================================================================== *
   *  v1.2.236: pasang-hp-app — Profil Saya > Pasang di HP (aplikasi Android)
   *  QR pairing (app_pair_create, sekali pakai 5 menit) + daftar perangkat + notifikasi uji
   * ====================================================================== */
  if (!ICONS.smartphone) ICONS.smartphone = '<rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/>';
  var aph236 = { devs: null, qr: null, exp: 0, tick: null, poll: null, all: false, before: 0 };
  var APH_PLAY236 = 'https://play.google.com/store/apps/details?id=com.deintegra.chatbot';
  function aphInApp236() { return !!(window.DEIApp && typeof window.DEIApp.platform === 'function'); }
  function aphStop236() { if (aph236.tick) clearInterval(aph236.tick); if (aph236.poll) clearInterval(aph236.poll); aph236.tick = aph236.poll = null; }
  function aphProfile236() {
    var card = $('#aphCard'); if (!card) return;
    card.style.display = '';
    var hi = card.querySelector('h3 [data-ico]'); if (hi && !hi.querySelector('svg')) hi.innerHTML = ico('smartphone', 16);
    aphStop236(); aph236.qr = null;
    aphLoad236();
  }
  function aphLoad236(quiet) {
    return api('app_devices', { query: aph236.all ? '&all=1' : '' }).then(function (r) {
      if (!r || !r.ok) { if (!quiet) $('#aphBody').innerHTML = esc((r && r.error) || 'Gagal memuat.'); return null; }
      aph236.devs = r; aphPaint236(); return r;
    });
  }
  function aphQrSvg236(txt) {
    try { var q = gcQr(0, 'M'); q.addData(txt); q.make(); var c = Math.max(2, Math.floor(400 / (q.getModuleCount() + 8)));
      return '<img alt="Kode QR pasang aplikasi" style="width:200px;height:200px;image-rendering:pixelated;display:block" src="' + q.createDataURL(c, c * 4) + '">'; }
    catch (e) { console.error('[aph qr]', e); return ''; }
  }
  function aphLeft236() {
    var s = Math.max(0, Math.round((aph236.exp - Date.now()) / 1000));
    return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
  }
  function aphPaint236() {
    var box = $('#aphBody'); if (!box) return;
    var r = aph236.devs || { devices: [] }, devs = r.devices || [], inApp = aphInApp236(), h = '';
    var isSA = user.role === 'super_admin';
    if (inApp) {
      h += '<p class="crm-p" style="margin:0 0 10px">Anda sedang membuka dashboard dari aplikasi <b>DEI Chatbot</b>. ' +
        '<button type="button" class="btn ghost sm" id="aphTenants">' + ico('smartphone', 13) + ' Kelola akun di aplikasi</button></p>';
    } else if (aph236.qr) {
      h += '<div style="display:flex;gap:16px;flex-wrap:wrap;align-items:center;border:1px solid var(--line,#e5e7eb);border-radius:10px;padding:12px;margin-bottom:12px;background:var(--soft,#f8fafc)">' +
        '<div style="width:200px;height:200px;background:#fff;border-radius:8px;flex:none">' + aphQrSvg236(aph236.qr) + '</div>' +
        '<div style="flex:1;min-width:200px"><ol style="margin:0 0 8px 18px;padding:0;line-height:1.7">' +
        '<li>Buka aplikasi <b>DEI Chatbot</b> di HP Android.</li><li>Ketuk <b>Pindai kode QR</b>, arahkan kamera ke kode ini.</li><li>Selesai, aplikasi langsung masuk sebagai <b>' + esc(user.name || user.username) + '</b>.</li></ol>' +
        '<p class="help" style="margin:0">Kode sekali pakai, berlaku <b id="aphLeft">' + aphLeft236() + '</b>. Jangan dibagikan: siapa pun yang memindainya masuk sebagai akun Anda.</p>' +
        '<div style="margin-top:8px"><button type="button" class="btn ghost sm" id="aphNew">' + ico('qr-code', 13) + ' Buat kode baru</button> <button type="button" class="btn ghost sm" id="aphHide">Tutup</button></div></div></div>';
    } else {
      h += '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px">' +
        '<button type="button" class="btn" id="aphNew">' + ico('qr-code', 14) + ' Tampilkan kode QR</button>' +
        '<a class="btn ghost" style="text-decoration:none" href="' + APH_PLAY236 + '" target="_blank" rel="noopener">' + ico('smartphone', 14) + ' Aplikasi di Google Play</a></div>';
    }
    h += '<h4 class="ntf-h" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">Perangkat terpasang' +
      (isSA ? '<label style="font-weight:400;font-size:12px;margin-left:auto"><input type="checkbox" id="aphAll"' + (aph236.all ? ' checked' : '') + '> Semua pengguna</label>' : '') + '</h4>';
    if (devs.length) {
      h += '<div class="scroll"><table class="tbl"><thead><tr><th>Perangkat</th>' + (aph236.all ? '<th>Akun</th>' : '') + '<th>Notifikasi</th><th>Dipasang</th><th>Terakhir dibuka</th><th></th></tr></thead><tbody>' +
        devs.map(function (d) {
          return '<tr><td><b>' + esc(d.name || 'Perangkat') + '</b><div class="help">' + esc((d.platform || 'android') + (d.app_version ? ' · v' + d.app_version : '')) + '</div></td>' +
            (aph236.all ? '<td>' + esc(d.username) + '</td>' : '') +
            '<td>' + (d.push ? '<span style="color:#15803d">Aktif</span>' : '<span class="help">Belum</span>') + '</td>' +
            '<td>' + esc(crmFmtD215(d.created) + ' ' + String(d.created || '').slice(11, 16)) + '</td><td>' + esc(crmFmtD215(d.last) + ' ' + String(d.last || '').slice(11, 16)) + '</td>' +
            '<td><button type="button" class="btn ghost sm aph-rv" data-id="' + esc(d.id) + '" data-name="' + esc(d.name || 'Perangkat') + '">' + ico('trash-2', 13) + ' Lepas</button></td></tr>';
        }).join('') + '</tbody></table></div>';
      if (!aph236.all && devs.some(function (d) { return d.push; })) h += '<div style="margin-top:8px"><button type="button" class="btn ghost sm" id="aphTest">Kirim notifikasi uji</button></div>';
    } else {
      h += '<p class="help" style="margin:0">Belum ada HP yang dipasang.</p>';
    }
    h += '<p class="help" style="margin-top:8px">Perangkat yang dilepas harus memindai QR lagi. Mengganti password juga melepas semua perangkat akun ini. iPhone: pasang dashboard ke layar utama (Pusat Bantuan &rsaquo; <b>Memasang dashboard di HP</b>).</p>';
    box.innerHTML = h;
    var b;
    if ((b = $('#aphNew'))) b.onclick = aphCreate236;
    if ((b = $('#aphHide'))) b.onclick = function () { aphStop236(); aph236.qr = null; aphPaint236(); };
    if ((b = $('#aphTenants'))) b.onclick = function () { try { window.DEIApp.openTenants(); } catch (e) {} };
    if ((b = $('#aphAll'))) b.onchange = function () { aph236.all = this.checked; aphLoad236(); };
    if ((b = $('#aphTest'))) b.onclick = function () {
      var t = this; t.disabled = true;
      api('app_push_test', { method: 'POST', body: {} }).then(function (x) {
        t.disabled = false;
        if (x && x.ok) toast('Notifikasi uji dikirim ke ' + x.sent + ' perangkat.'); else toast((x && x.error) || 'Gagal mengirim.', true);
      });
    };
    Array.prototype.forEach.call(box.querySelectorAll('.aph-rv'), function (el) {
      el.onclick = function () {
        if (!confirm('Lepas "' + el.dataset.name + '"? Aplikasi di HP itu keluar dan berhenti menerima notifikasi.')) return;
        el.disabled = true;
        api('app_device_revoke', { method: 'POST', body: { id: el.dataset.id } }).then(function (x) {
          if (x && x.ok) { toast('Perangkat dilepas.'); aphLoad236(); } else { el.disabled = false; toast((x && x.error) || 'Gagal.', true); }
        });
      };
    });
  }
  function aphCreate236() {
    aphStop236();
    var mine = ((aph236.devs && aph236.devs.devices) || []).filter(function (d) { return d.username === user.username; });
    aph236.before = mine.length ? mine.map(function (d) { return d.id; }).join(',') : '';
    api('app_pair_create', { method: 'POST', body: {} }).then(function (r) {
      if (!r || !r.ok) { toast((r && r.error) || 'Gagal membuat kode.', true); return; }
      aph236.qr = r.qr; aph236.exp = Date.now() + (r.expires_in || 300) * 1000; aph236.all = false;
      aphPaint236();
      aph236.tick = setInterval(function () {
        var el = $('#aphLeft'); if (!el || !document.body.contains(el)) { aphStop236(); return; }
        if (Date.now() >= aph236.exp) { aphStop236(); aph236.qr = null; aphPaint236(); toast('Kode QR kedaluwarsa. Buat kode baru bila perlu.'); return; }
        el.textContent = aphLeft236();
      }, 1000);
      aph236.poll = setInterval(function () {   // deteksi HP yang baru dipasang
        if (!$('#aphLeft')) { aphStop236(); return; }
        api('app_devices').then(function (x) {
          if (!x || !x.ok) return;
          var fresh = (x.devices || []).filter(function (d) { return aph236.before.split(',').indexOf(d.id) < 0; });
          if (fresh.length) { aphStop236(); aph236.qr = null; aph236.devs = x; aphPaint236(); toast('Terpasang di ' + (fresh[0].name || 'HP') + '.'); }
        });
      }, 4000);
    });
  }
