#!/usr/bin/env python3
"""Build paket v1.2.233 (claude-connect):
releases/v1.2.233 (update.zip: api/index.php + app.js MINIFIED + index.html + login.html + mcp/index.php), master penuh
(mcp/index.php ditambahkan bila belum ada), salinan di master-build. Sumber dei-tenant tetap utuh (tidak di-minify).
Catatan: updater tenant <= v1.2.232 belum mengenal mcp/index.php; berkas itu dipasang oleh api/index.php
(salinan tertanam MCP_EMBED233) saat koneksi pertama dibuat atau lewat cron_tick."""
import zipfile, hashlib, json, os, time, shutil, sys, base64, re
H=os.path.expanduser(sys.argv[1] if len(sys.argv)>1 else '~/Herd'); T=H+'/dei-tenant'; P=H+'/dei-pusat'; MB=H+'/master-build'
sys.path.insert(0, MB+'/tools/minify'); from minify import minify_js
V='v1.2.233'; TAG='v1.2.233: claude-connect'; now=time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time()+7*3600))
TD=MB+'/tools/patch-v1.2.233'; OUT=TD+'/out'
md5=lambda p: hashlib.md5(open(p,'rb').read()).hexdigest()
for f in ('/api/index.php','/dashboard/chatbot-ai/app.js','/dashboard/chatbot-ai/index.html','/mcp/index.php'):
    assert TAG in open(T+f, encoding='utf-8').read(), f+' belum dipatch'
assert os.path.isdir(P+'/releases/v1.2.232'), 'rilis v1.2.232 belum dibuat'
# salinan tertanam di api harus sama persis dengan mcp/index.php
api=open(T+'/api/index.php', encoding='utf-8').read(); m=re.search(r"define\('MCP_EMBED233', '([A-Za-z0-9+/=]+)'\);", api)
assert m and base64.b64decode(m.group(1))==open(T+'/mcp/index.php','rb').read(), 'MCP_EMBED233 beda dengan mcp/index.php — jalankan patch_v12233.py lagi'
os.makedirs(OUT, exist_ok=True)
pkg={'api/index.php': T+'/api/index.php',
     'dashboard/chatbot-ai/app.js': minify_js(T+'/dashboard/chatbot-ai/app.js', OUT+'/app.js', V),
     'dashboard/chatbot-ai/index.html': T+'/dashboard/chatbot-ai/index.html',
     'dashboard/chatbot-ai/login.html': T+'/dashboard/chatbot-ai/login.html',
     'mcp/index.php': T+'/mcp/index.php'}
NEWF={'dei-chatbot-ai/mcp/index.php'}   # boleh belum ada di master lama
os.makedirs(P+'/releases/'+V, exist_ok=True); up=P+'/releases/'+V+'/update.zip'
with zipfile.ZipFile(up,'w',zipfile.ZIP_DEFLATED) as z:
    for f,src in pkg.items(): z.write(src, 'dei-chatbot-ai/'+f)
man={"version":V,"released_at":now,"zip":"update.zip","size":os.path.getsize(up),"md5":md5(up),
 "title":"Hubungkan ke Claude","type":"fitur",
 "changelog":"Data chatbot kini bisa ditanya langsung dari Claude (web, aplikasi HP, atau suara). Di Profil Saya > Hubungkan ke Claude, Super Admin dan Admin membuat koneksi pribadi lalu menempelkan URL-nya sebagai custom connector di Claude. Claude bisa membaca chat masuk, mencari pesan, membuka riwayat kontak, melihat lead dan statistik, serta (dengan izin Baca + Task) menambah dan mengubah task di menu Task atas nama Anda. Claude tidak bisa mengirim pesan ke pelanggan. Setiap koneksi bisa dicabut kapan saja. Tersedia mulai paket Growth.",
 "highlights":["Tanya chat, lead & statistik dari Claude","Tambah task lewat Claude (izin Baca + Task)","Koneksi per akun, bisa dicabut","Paket Growth ke atas"],
 "guide":[{"key":"hubungkan-claude","title":"Hubungkan chatbot ke Claude","content":"Buka Profil Saya > Hubungkan ke Claude. Isi nama koneksi, pilih izin (Baca saja atau Baca + Task), klik Buat koneksi, lalu salin URL yang muncul (hanya ditampilkan sekali). Di claude.ai buka Customize > Connectors > Add > Custom > Web, tempel URL, pilih No sign in, lalu Add. Setelah itu tanya misalnya: \"chat masuk hari ini apa saja?\".","menu":"profile"}]}
json.dump(man, open(P+'/releases/'+V+'/manifest.json','w'), ensure_ascii=False, indent=2)
src=P+'/master/dei-master.zip'; tmp=src+'.tmp'
with zipfile.ZipFile(src) as zi, zipfile.ZipFile(tmp,'w',zipfile.ZIP_DEFLATED) as zo:
    repl={'dei-chatbot-ai/'+f:p for f,p in pkg.items()}; done=set()
    for it in zi.infolist():
        if it.filename in repl: zo.write(repl[it.filename], it.filename); done.add(it.filename)
        else: zo.writestr(it, zi.read(it.filename))
    for f in (set(repl)-done) & NEWF: zo.write(repl[f], f); done.add(f)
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
print(man['released_at'], man['size'], man['md5'], 'master', os.path.getsize(src), md5(src))
