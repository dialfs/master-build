  // v1.2.232: hp-ganti-chat — pindah chat tidak lagi menampilkan isi chat sebelumnya; gagal muat/tampil terlihat, bukan diam
  function waThBind232() {
    if ($('#waThBack')) $('#waThBack').onclick = function () { var w = document.querySelector('.wachat-wrap'); if (w) w.classList.remove('showing-thread'); };
  }
  function waThHead232(num, sub) {
    var c = (waState.convCache || {})[String(num)] || {}, nm = c.name || ('+' + num);
    $('#waThreadHead').innerHTML = '<div class="wa-th-top"><button type="button" class="wa-th-back" id="waThBack" title="Kembali ke daftar">' + ico('arrow-left', 18) + '</button>' +
      waAvatarHtml(c.name || '', num, 44) + '<div class="wa-th-id"><div class="wa-th-name">' + esc(nm) + '</div><div class="wa-th-sub">' + sub + '</div></div></div>';
    waThBind232();
  }
  function waThLoading232(num) {
    if (!$('#waThreadHead') || !$('#waThreadBody')) return;
    try { waThHead232(num, 'Memuat…'); } catch (e) { $('#waThreadHead').innerHTML = '<span style="color:var(--muted)">Memuat…</span>'; }
    $('#waThreadBody').innerHTML = '<div style="color:var(--muted);margin:auto;padding:24px;text-align:center">Memuat percakapan…</div>';
    waState.bodyNum = null; waState.bodyHtml = ''; waState.waStick = true;
    if ($('#waReplyBar')) $('#waReplyBar').style.display = 'none';
  }
  function waThErr232(num, msg) {
    if (waState.current !== num || !$('#waThreadBody')) return;
    if (waState.bodyNum === num) { toast(msg, true); return; }   // isi chat ini sudah tampil: cukup beri tahu
    try { waThHead232(num, ''); } catch (e) {}
    $('#waThreadBody').innerHTML = '<div style="margin:auto;padding:24px;text-align:center;color:var(--muted)">' + ico('triangle-alert', 16) + ' ' + esc(msg) +
      '<div style="margin-top:10px"><button type="button" class="btn ghost" id="waThRetry232" style="padding:6px 14px;font-size:13px">Coba lagi</button></div></div>';
    waState.bodyNum = null; waState.bodyHtml = '';
    $('#waThRetry232').onclick = function () { waThLoading232(num); fetchWaThread(num); };
  }
