#!/usr/bin/env python3
"""Build paket v1.2.239 (oconv-path): releases/v1.2.239 (update.zip: api/index.php + index.html), master penuh,
salinan di master-build. app.js TIDAK berubah (kartu pengaturan memakai JS mandiri di index.html)."""
import zipfile, hashlib, json, os, time, shutil, sys
H=os.path.expanduser(sys.argv[1] if len(sys.argv)>1 else '~/Herd'); T=H+'/dei-tenant'; P=H+'/dei-pusat'; MB=H+'/master-build'
V='v1.2.239'; TAG='v1.2.239: oconv-path'; now=time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time()+7*3600))
md5=lambda p: hashlib.md5(open(p,'rb').read()).hexdigest()
for f in ('/api/index.php','/dashboard/chatbot-ai/index.html'):
    assert TAG in open(T+f, encoding='utf-8').read(), f+' belum dipatch'
assert os.path.isdir(P+'/releases/v1.2.238'), 'rilis v1.2.238 belum dibuat'
pkg={'api/index.php': T+'/api/index.php', 'dashboard/chatbot-ai/index.html': T+'/dashboard/chatbot-ai/index.html'}
os.makedirs(P+'/releases/'+V, exist_ok=True); up=P+'/releases/'+V+'/update.zip'
with zipfile.ZipFile(up,'w',zipfile.ZIP_DEFLATED) as z:
    for f,src in pkg.items(): z.write(src, 'dei-chatbot-ai/'+f)
man={"version":V,"released_at":now,"zip":"update.zip","size":os.path.getsize(up),"md5":md5(up),
 "title":"Perbaikan URL Konversi Lead Qualified untuk Google Ads","type":"perbaikan",
 "changelog":"URL Scheduled upload di kartu Konversi Lead Qualified kini berbentuk path tanpa query string (…/api/index.php/oconv/<kunci>/wa-lead-qualified.csv), karena Google Ads Data Manager membuang query string sehingga koneksi HTTPS ditolak sebagai Invalid credentials. URL lama tetap berfungsi. Kartu juga menampilkan percobaan tarik terakhir yang ditolak beserta alasannya.",
 "highlights":["URL CSV Google Ads tanpa query string","Diagnosa tarikan yang ditolak"],"guide":[]}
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
