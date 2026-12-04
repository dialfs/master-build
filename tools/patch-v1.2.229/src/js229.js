  // v1.2.229: side-mini — menu kiri bisa disembunyikan (desktop): tinggal ikon, status disimpan per browser
  (function () {
    if (!ICONS['chevron-left']) ICONS['chevron-left'] = '<path d="m15 18-6-6 6-6"/>';
    var side = document.getElementById('side'); if (!side) return;
    var KEY = 'dei_side_mini', root = document.documentElement;
    $$('#nav button').forEach(function (b) { b.dataset.lbl = (b.textContent || '').trim(); });
    var lo = document.getElementById('logout');
    if (lo) { lo.innerHTML = ico('log-out', 15, 'style="vertical-align:-3px"') + ' Keluar'; lo.title = 'Keluar'; }
    var tog = document.createElement('button');
    tog.type = 'button'; tog.id = 'sideTog'; tog.className = 'side-tog';
    tog.innerHTML = ico('chevron-left', 15);
    side.appendChild(tog);
    function paint() {
      var on = root.classList.contains('side-mini');
      tog.title = on ? 'Tampilkan menu' : 'Sembunyikan menu';
      tog.setAttribute('aria-label', tog.title);
      $$('#nav button').forEach(function (b) { if (on) b.title = b.dataset.lbl || ''; else b.removeAttribute('title'); });
    }
    tog.onclick = function () {
      root.classList.add('side-anim');
      var on = !root.classList.contains('side-mini');
      root.classList.toggle('side-mini', on);
      try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) {}
      paint();
      setTimeout(function () { try { window.dispatchEvent(new Event('resize')); } catch (e) {} }, 230);
    };
    paint();
  })();
