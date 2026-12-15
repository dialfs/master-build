  // v1.2.236: pasang-hp-app — QR aplikasi terpindai kamera biasa (bukan dari aplikasi): beri petunjuk, jangan login
  if (/^#app-pair=/.test(location.hash) && !(window.DEIApp && typeof window.DEIApp.platform === 'function')) {
    try { history.replaceState(null, '', location.pathname + location.search); } catch (e) {}
    document.body.innerHTML = '<div style="max-width:420px;margin:15vh auto;padding:24px;font-family:system-ui,-apple-system,sans-serif;text-align:center;line-height:1.55">' +
      '<h2 style="margin:0 0 10px">Buka lewat aplikasi DEI Chatbot</h2>' +
      '<p style="color:#555;margin:0 0 14px">Kode QR ini untuk aplikasi Android <b>DEI Chatbot</b>. Buka aplikasinya, ketuk <b>Pindai kode QR</b>, lalu pindai kode yang tampil di layar komputer.</p>' +
      '<p style="margin:0 0 10px"><a href="https://play.google.com/store/apps/details?id=com.deintegra.chatbot" style="color:#1d4ed8;font-weight:600">Aplikasi DEI Chatbot di Google Play</a></p>' +
      '<p style="margin:0"><a href="' + location.pathname + '" style="color:#555">Lanjut ke dashboard di browser</a></p></div>';
    return;
  }
