    if (window.DEIApp && typeof window.DEIApp.requestNotifications === 'function') {   // v1.2.236: pasang-hp-app — di aplikasi Android notifikasi lewat FCM, bukan Web Push
      var appSt = function () {
        var st = {}; try { st = JSON.parse(window.DEIApp.status() || '{}') || {}; } catch (e) {}
        btn.style.display = ''; btn.style.opacity = st.notifications ? '1' : '0.7';
        btn.innerHTML = ico(st.notifications ? 'bell' : 'bell-off', 15) + (st.notifications ? ' Notif Aktif' : ' Notifikasi');
        return st;
      };
      appSt();
      btn.onclick = function () {
        if (appSt().notifications) { toast('Notifikasi aplikasi sudah aktif. Untuk mematikan: Setelan HP > Aplikasi > DEI Chatbot > Notifikasi.'); return; }
        try { window.DEIApp.requestNotifications(); } catch (e) {}
        setTimeout(appSt, 4000);
      };
      document.addEventListener('visibilitychange', function () { if (!document.hidden) appSt(); });
      return;
    }
