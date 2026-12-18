#!/usr/bin/env python3
"""Build paket v1.2.238 (lead-qualified): releases/v1.2.238 (update.zip: api/index.php + index.html), master penuh,
salinan di master-build. app.js TIDAK berubah (kartu pengaturan memakai JS mandiri di index.html)."""
import zipfile, hashlib, json, os, time, shutil, sys
H=os.path.expanduser(sys.argv[1] if len(sys.argv)>1 else '~/Herd'); T=H+'/dei-tenant'; P=H+'/dei-pusat'; MB=H+'/master-build'
V='v1.2.238'; TAG='v1.2.238: lead-qualified'; now=time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time()+7*3600))
md5=lambda p: hashlib.md5(open(p,'rb').read()).hexdigest()
for f in ('/api/index.php','/dashboard/chatbot-ai/index.html'):
    assert TAG in open(T+f, encoding='utf-8').read(), f+' belum dipatch'
assert os.path.isdir(P+'/releases/v1.2.237'), 'rilis v1.2.237 belum dibuat'
pkg={'api/index.php': T+'/api/index.php', 'dashboard/chatbot-ai/index.html': T+'/dashboard/chatbot-ai/index.html'}
os.makedirs(P+'/releases/'+V, exist_ok=True); up=P+'/releases/'+V+'/update.zip'
with zipfile.ZipFile(up,'w',zipfile.ZIP_DEFLATED) as z:
    for f,src in pkg.items(): z.write(src, 'dei-chatbot-ai/'+f)
man={"version":V,"released_at":now,"zip":"update.zip","size":os.path.getsize(up),"md5":md5(up),
 "title":"Konversi Lead Qualified: chat WhatsApp kembali ke Google Ads & Meta","type":"fitur",
 "changelog":"Pengaturan > Widget & API punya kartu baru Konversi Lead Qualified (Super Admin). Saat Lead Rating kontak WhatsApp naik ke tahap yang dipilih (bawaan Hot Prospect atau Active Customer), kontak dicatat sekali sebagai Lead Qualified beserta klik iklannya dari kode ref. Google Ads menarik datanya lewat URL CSV (Scheduled upload) berisi GCLID dan nomor HP ter-hash untuk Enhanced Conversions for leads. Meta menerima event lewat Conversions API dengan nomor HP ter-hash; pengiriman yang gagal dicoba ulang otomatis. Fitur ini mati sampai diaktifkan.",
 "highlights":["Lead Rating qualified jadi konversi Google Ads","Event Meta Conversions API dengan nomor HP ter-hash","Daftar lead qualified & status kirim"],
 "guide":[{"key":"lead-qualified","title":"Mengirim Lead Qualified ke Google Ads & Meta","content":"Pastikan Lacak Sumber Iklan ke WhatsApp aktif. Di Google Ads buat conversion action jenis Import > Conversions from clicks bernama sama dengan di kartu (bawaan WA Lead Qualified). Di kartu Konversi Lead Qualified aktifkan fitur, simpan, salin URL Scheduled upload, lalu di Google Ads buka Goals > Uploads > Schedules > sumber HTTPS dan tempel URL itu (harian). Untuk Meta isi Dataset ID dan token Conversions API, coba dengan Test Event Code, lalu kosongkan kodenya untuk live. Setelah itu cukup ubah Lead Rating kontak di Percakapan atau Kontak.","menu":"widget"}]}
json.dump(man, open(P+'/releases/'+V+'/manifest.json','w'), ensure_ascii=False, indent=2)
src=P+'/master/dei-master.zip'; tmp=src+'.tmp'
with zipfile.ZipFile(src) as zi, zipfile.ZipFile(tmp,'w',zipfile.ZIP_DEFLATED) as zo:
    repl={'dei-chatbot-ai/'+f:p for f,p in pkg.items()}; done=set()
    for it in zi.infolist():
        if it.filename in repl: zo.write(repl[it.filename], it.filename); done.add(it.filename)
        else: zo.writestr(it, zi.read(it.filename))
    assert done==set(repl), 'berkas tidak ada di master: %s' % (set(repl)-done)
os.replace(tmp, src)
json.dump({"version":V,"released_at":now,"size":os.path.getsize(src),"md5":md5(src),"description":"paket penuh untuk instalasi baru ("+V+")"}, open(P+'/master/master.json','w'), ensure_ascii=False, indent=2)
if os.path.isdir(MB): shutil.copy2(src, MB+'/dei-master-'+V+'.zip'); shutil.copy2(src, MB+'/dei-master.zip'); shutil.copy2(up, MB+'/dei-update-'+V+'-slim.zip')
with zipfile.ZipFile(up) as z:
    for f,p in pkg.items(): assert hashlib.md5(z.read('dei-chatbot-ai/'+f)).hexdigest()==md5(p), f
with zipfile.ZipFile(src) as z:
    for f,p in pkg.items(): assert hashlib.md5(z.read('dei-chatbot-ai/'+f)).hexdigest()==md5(p), 'master: '+f
    bad=[n for n in z.namelist() if '.bak' in n or n.endswith(('.zip','.tar.gz'))]; assert not bad, 'master memuat cadangan: %s' % bad[:5]
    assert not [n for n in z.namelist() if 'mcp-key' in n], 'master memuat key MCP'
    assert not [n for n in z.namelist() if n.endswith('oconv.json')], 'master memuat data oconv'
print(man['released_at'], man['size'], man['md5'], 'master', os.path.getsize(src), md5(src))
