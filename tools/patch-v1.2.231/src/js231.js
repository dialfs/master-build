  // v1.2.231: inbox-penuh — Percakapan WA ala WhatsApp Web (desktop)
  var _rs231 = 0, _info231 = null;   // state menu-otomatis di window._dei231SideAuto (showTab bisa jalan sebelum baris ini)
  if (!ICONS['panel-right']) ICONS['panel-right'] = '<rect width="18" height="18" x="3" y="3" rx="2"/><path d="M15 3v18"/>';
  function waDesk231() { return !!(window.matchMedia && window.matchMedia('(min-width:861px)').matches); }
  function waSideTitles231() {
    var on = document.documentElement.classList.contains('side-mini');
    $$('#nav button').forEach(function (b) { if (on) b.title = b.dataset.lbl || ''; else b.removeAttribute('title'); });
    var t = document.getElementById('sideTog'); if (t) { t.title = on ? 'Tampilkan menu' : 'Sembunyikan menu'; t.setAttribute('aria-label', t.title); }
  }
  // menu kiri otomatis jadi ikon saat masuk Percakapan WA, kembali seperti semula saat keluar (tidak mengubah pilihan tersimpan)
  function waInbox231Side(on) {
    var root = document.documentElement, ch = false;
    if (on && waDesk231() && !root.classList.contains('side-mini')) { root.classList.add('side-mini'); window._dei231SideAuto = true; ch = true; }
    else if (!on && window._dei231SideAuto) { root.classList.remove('side-mini'); window._dei231SideAuto = false; ch = true; }
    if (ch) { root.classList.add('side-anim'); waSideTitles231(); setTimeout(function () { try { window.dispatchEvent(new Event('resize')); } catch (e) {} }, 230); }
  }
  document.addEventListener('click', function (e) { if (e.target && e.target.closest && e.target.closest('#sideTog')) window._dei231SideAuto = false; }, true);
  // kartu ringkasan + filter pindah ke atas daftar chat (desktop); di HP tetap di tempat lama
  function waInbox231Place() {
    var lcol = $('#panel-wachat .wachat-lcol'), wrap = $('#panel-wachat .wachat-wrap'); if (!lcol || !wrap) return;
    var cards = document.getElementById('waFlagCards'), bar = document.getElementById('waFilterBar');
    if (waDesk231()) {
      var hd = document.getElementById('waLHead231');
      if (!hd) { hd = document.createElement('div'); hd.id = 'waLHead231'; hd.className = 'wa-lhead'; var sr = lcol.querySelector('.wa-search-row'); lcol.insertBefore(hd, sr ? sr.nextSibling : lcol.firstChild); }
      if (cards && cards.parentNode !== hd) hd.appendChild(cards);
      if (bar && bar.parentNode !== hd) hd.appendChild(bar);
    } else {
      var ph = $('#panel-wachat .ph');
      if (cards && ph && cards.parentNode !== ph) ph.appendChild(cards);
      if (bar && bar.parentNode !== wrap.parentNode) wrap.parentNode.insertBefore(bar, document.getElementById('waAuditBox') || wrap);
    }
  }
  // panel info kanan (>=1280px) bisa ditutup; tanpa pilihan: terbuka di layar >=1600px
  function waInfo231On() {
    var v = ''; try { v = localStorage.getItem('dei_wa_info') || ''; } catch (e) {}
    if (v === '1') return true; if (v === '0') return false;
    return !!(window.matchMedia && window.matchMedia('(min-width:1600px)').matches);
  }
  function waInfo231Paint() { var on = waInfo231On(); document.body.classList.toggle('wa-info-off', !on); return on; }
  function waInfo231Btn() {
    if (!document.body.classList.contains('wa-full') || !window.matchMedia || !window.matchMedia('(min-width:1280px)').matches) return;
    var h = document.getElementById('waThreadHead'); if (!h || document.getElementById('waInfoTog231')) return;
    var host = h.querySelector('.wa-th-slim') || h.querySelector('.wa-th-act'); if (!host) return;
    var on = !document.body.classList.contains('wa-info-off');
    var b = document.createElement('button');
    b.type = 'button'; b.id = 'waInfoTog231'; b.className = 'wa-ibtn' + (on ? ' on' : '');
    b.title = on ? 'Tutup panel info & kontrol (kontrol pindah ke kepala chat)' : 'Buka panel info & kontrol di kanan';
    b.setAttribute('aria-label', b.title); b.style.marginLeft = '6px';
    b.innerHTML = ico('panel-right', 16);
    b.onclick = function () {
      try { localStorage.setItem('dei_wa_info', on ? '0' : '1'); } catch (e) {}
      waInfo231Paint(); _info231 = !on;
      if (waState.current) fetchWaThread(waState.current, true);
    };
    host.appendChild(b);
  }
  window.addEventListener('resize', function () {
    clearTimeout(_rs231);
    _rs231 = setTimeout(function () {
      if (!document.body.classList.contains('wa-full')) return;
      waInbox231Place();
      var on = waInfo231Paint();
      if (_info231 !== null && on !== _info231 && waState.current) fetchWaThread(waState.current, true);
      _info231 = on;
    }, 200);
  });
