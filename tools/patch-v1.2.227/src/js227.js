  function wnDelMain(row) {   // v1.2.227: hapus-nomor-utama
    var w = (row.provider || _wn.prov) === 'waha';
    if (!row || !confirm('Lepas nomor utama "' + (row.label || (row.number ? '+' + row.number : 'Nomor utama')) + '" dari chatbot?\n\n' +
      (w ? 'Sesi WAHA nomor ini dihapus dari server. ' : 'Phone Number ID nomor utama dikosongkan. ') +
      'Pemberitahuan "WA terputus" (WhatsApp/Telegram) dan skor risiko untuk nomor ini berhenti. Chat & kontak lama tetap tersimpan.\n\n' +
      (w ? 'Untuk memakai lagi: scan QR di kartu Koneksi WhatsApp.' : 'Untuk memakai lagi: isi Phone Number ID di kartu WhatsApp Bot.'))) return;
    api('wa_numbers', { method: 'POST', body: { op: 'delete', id: 'utama' } }).then(function (r) {
      if (r && r.ok) toast('Nomor utama dilepas.' + (r.note ? ' ' + r.note : ''), !!r.note);
      else toast((r && r.error) || 'Gagal melepas nomor utama.', true);
      wnLoad();
    });
  }
