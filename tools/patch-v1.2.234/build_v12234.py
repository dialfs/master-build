#!/usr/bin/env python3
"""Build paket v1.2.234 (mcp-internal): update.zip berisi api/index.php + mcp/index.php; master penuh; salinan di master-build."""
import zipfile, hashlib, json, os, time, shutil, sys, base64, re
H=os.path.expanduser(sys.argv[1] if len(sys.argv)>1 else '~/Herd'); T=H+'/dei-tenant'; P=H+'/dei-pusat'; MB=H+'/master-build'
V='v1.2.234'; TAG='v1.2.234: mcp-internal'; now=time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time()+7*3600))
md5=lambda p: hashlib.md5(open(p,'rb').read()).hexdigest()
api=open(T+'/api/index.php', encoding='utf-8').read(); assert TAG in api, 'api belum dipatch'
assert "mcp-2.0.1" in open(T+'/mcp/index.php', encoding='utf-8').read(), 'mcp belum dipatch'
m=re.search(r"define\('MCP_EMBED233', '([A-Za-z0-9+/=]+)'\);", api)
assert m and base64.b64decode(m.group(1))==open(T+'/mcp/index.php','rb').read(), 'MCP_EMBED233 beda dengan mcp/index.php'
assert os.path.isdir(P+'/releases/v1.2.233'), 'rilis v1.2.233 belum dibuat'
pkg={'api/index.php': T+'/api/index.php', 'mcp/index.php': T+'/mcp/index.php'}
os.makedirs(P+'/releases/'+V, exist_ok=True); up=P+'/releases/'+V+'/update.zip'
with zipfile.ZipFile(up,'w',zipfile.ZIP_DEFLATED) as z:
    for f,src in pkg.items(): z.write(src, 'dei-chatbot-ai/'+f)
man={"version":V,"released_at":now,"zip":"update.zip","size":os.path.getsize(up),"md5":md5(up),
 "title":"Perbaikan Hubungkan ke Claude","type":"perbaikan",
 "changelog":"Koneksi Claude yang dibuat dari akun yang masuk lewat server pusat (Tim DEI) sebelumnya ditolak Claude dengan pesan HTTP 403. Sekarang koneksi itu bisa dipakai seperti koneksi akun Super Admin lainnya.",
 "highlights":["Koneksi Claude dari akun Tim DEI tidak lagi ditolak (403)"]}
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
print(man['released_at'], man['size'], man['md5'], 'master', os.path.getsize(src), md5(src))
