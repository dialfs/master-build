  // v1.2.230: jampack-ui — bar atas ala Jampack (desktop): judul menu aktif, kotak cari panduan, ikon aksi, menu akun
  (function () {
    var side = document.getElementById('side'), who = side && side.querySelector('.who'), nav = document.getElementById('nav');
    if (!side || !who || !nav || document.getElementById('hkTop')) return;
    var top = document.createElement('header');
    top.className = 'hk-top'; top.id = 'hkTop';
    top.innerHTML =
      '<button type="button" class="hk-ib" id="hkSide" title="Sembunyikan / tampilkan menu" aria-label="Menu">' + ico('menu', 19) + '</button>' +
      '<div class="hk-ttl"><small id="hkCrumb"></small><b id="hkTitle">Dashboard</b></div>' +
      '<div class="hk-search-slot" id="hkSearch"></div><div class="hk-sp"></div><div class="hk-acts" id="hkActs"></div>' +
      '<div class="hk-user" id="hkUser"><button type="button" class="hk-ubtn" id="hkUbtn" aria-haspopup="true" title="Akun"><span class="hk-av" id="hkAv"></span>' +
        '<span class="hk-un"><b id="hkName"></b><small id="hkRole"></small></span>' + ico('chevron-down', 15) + '</button>' +
        '<div class="hk-dd" id="hkDd" hidden><div class="hk-dd-h"><span class="hk-av lg" id="hkAv2"></span><div><b id="hkName2"></b><small id="hkRole2"></small></div></div>' +
        '<button type="button" class="hk-dd-i" id="hkProf">' + ico('user', 16) + ' Profil Saya</button><div class="hk-dd-sep"></div><div id="hkOut"></div></div></div>';
    document.body.insertBefore(top, document.body.firstChild);
    var nm = (($('#whoName') || {}).textContent || '').trim(), rl = (($('#whoRole') || {}).textContent || '').trim();
    var ini = nm.split(/\s+/).filter(Boolean).slice(0, 2).map(function (w) { return w.charAt(0).toUpperCase(); }).join('') || '?';
    $('#hkAv').textContent = $('#hkAv2').textContent = ini;
    $('#hkName').textContent = $('#hkName2').textContent = nm;
    $('#hkRole').textContent = $('#hkRole2').textContent = rl;
    $('#hkSide').onclick = function () { var t = document.getElementById('sideTog'); if (t) t.click(); };
    var dd = $('#hkDd');
    function ddShow(on) { dd.hidden = !on; $('#hkUbtn').classList.toggle('on', on); }
    $('#hkUbtn').onclick = function (e) { e.stopPropagation(); ddShow(dd.hidden); };
    document.addEventListener('click', function (e) { if (!dd.hidden && !(e.target.closest && e.target.closest('#hkUser'))) ddShow(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !dd.hidden) ddShow(false); });
    $('#hkProf').onclick = function () { ddShow(false); var b = document.querySelector('#nav [data-tab="profile"]'); if (b) b.click(); };
    var GRP = {}, hd = '';
    Array.prototype.forEach.call(nav.children, function (el) {
      if (el.classList.contains('nav-hd')) hd = el.textContent.trim(); else if (el.dataset.tab) GRP[el.dataset.tab] = hd;
    });
    var brandEl = document.querySelector('.brand [data-brand-text] b');
    function title() {
      var b = nav.querySelector('button.active');
      var lbl = b ? (b.dataset.lbl || b.textContent || '').trim() : '';
      $('#hkTitle').textContent = lbl || 'Dashboard';
      var crumb = brandEl ? brandEl.textContent.trim() : '';
      if (b && GRP[b.dataset.tab]) crumb += (crumb ? ' / ' : '') + GRP[b.dataset.tab];
      $('#hkCrumb').textContent = crumb;
    }
    function heads() {   // judul grup ikut sembunyi bila semua menunya tidak boleh dibuka peran ini
      Array.prototype.forEach.call(nav.querySelectorAll('.nav-hd'), function (h) {
        var n = h.nextElementSibling, vis = false;
        while (n && !n.classList.contains('nav-hd')) { if (!n.classList.contains('hide') && n.style.display !== 'none') { vis = true; break; } n = n.nextElementSibling; }
        h.classList.toggle('hide', !vis);
      });
    }
    new MutationObserver(function () { title(); heads(); }).observe(nav, { subtree: true, attributes: true, attributeFilter: ['class', 'style'] });
    var tour = $('#btnTour'), mq = window.matchMedia('(min-width: 861px)'), wtop = who.querySelector('.who-top');
    function place() {
      var desk = mq.matches, lo = document.getElementById('logout');
      if (desk) {
        if (tour && tour.parentNode !== $('#hkSearch')) {
          $('#hkSearch').appendChild(tour);
          tour.innerHTML = ico('search', 16) + '<span class="t">Cari menu &amp; panduan…</span><kbd>/</kbd>';
        }
        ['btnAvail', 'btnNotif', 'btnTheme', 'btnSupport'].forEach(function (id) { var el = document.getElementById(id); if (el) $('#hkActs').appendChild(el); });
        if (lo) $('#hkOut').appendChild(lo);
      } else {
        var sup = document.getElementById('btnSupport'); if (sup && wtop) wtop.appendChild(sup);
        ['btnAvail', 'btnTheme', 'btnTour', 'btnNotif', 'logout'].forEach(function (id) { var el = document.getElementById(id); if (el) who.appendChild(el); });
        if (tour && tour.querySelector('kbd')) tour.innerHTML = ico('circle-help', 15, 'style="vertical-align:-3px"') + ' Panduan';
        ddShow(false);
      }
      document.documentElement.classList.toggle('hk-desk', desk);
    }
    if (mq.addEventListener) mq.addEventListener('change', place); else if (mq.addListener) mq.addListener(place);
    place();
    setTimeout(function () { place(); title(); heads(); }, 0);
  })();
