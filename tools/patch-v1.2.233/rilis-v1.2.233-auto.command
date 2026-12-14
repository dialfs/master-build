#!/usr/bin/env bash
# Rilis v1.2.233 (claude-connect): Hubungkan ke Claude — MCP connector per akun (Profil Saya), izin baca/task, Growth+. Hanya tenant, pusat tidak berubah.
# Butuh v1.2.232 sudah dirilis.
exec > >(tee "$HOME/Herd/master-build/tools/patch-v1.2.233/rilis.log") 2>&1
set -uo pipefail
HERD="$HOME/Herd"; V=v1.2.233; TD="$HERD/master-build/tools/patch-v1.2.233"
TRAILER="Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
stop() { echo "$1"; read -r -p "Tekan Enter untuk menutup..." _; exit 1; }
date
echo "== 0/5 Cek v1.2.232, patch, lint & build =="
[[ -d "$HERD/dei-pusat/releases/v1.2.232" ]] || stop "v1.2.232 belum dirilis — jalankan rilis v1.2.232 dulu."
command -v node >/dev/null || stop "node tidak ada — perlu untuk minify (brew install node)"
python3 "$TD/patch_v12233.py" "$HERD" || stop "PATCH v1.2.233 GAGAL"
php -l "$HERD/dei-tenant/api/index.php" || stop "LINT api GAGAL — tidak ada yang dikirim"
php -l "$HERD/dei-tenant/mcp/index.php" || stop "LINT mcp GAGAL — tidak ada yang dikirim"
node --check "$HERD/dei-tenant/dashboard/chatbot-ai/app.js" || stop "JS GAGAL"
python3 "$HERD/master-build/tools/cek-storage.py" "$HERD/dei-tenant/api/index.php" || echo "(i) cek-storage: lihat catatan di atas (baris lama sudah ada sebelum v1.2.233)"
python3 "$TD/build_v12233.py" "$HERD" || stop "BUILD GAGAL"
node --check "$TD/out/app.js" || stop "app.js hasil minify GAGAL"
echo; echo "== 1/5 Commit, sinkron & push GitHub =="
rm -f "$HERD/master-build/.git/"*.lock "$HERD/dei-pusat/.git/"*.lock
(cd "$HERD/master-build" && git add tools/patch-v1.2.233 ':!tools/patch-v1.2.233/out' ':!tools/patch-v1.2.233/rilis.log' \
  && git commit -qm "tools: patch v1.2.233 claude-connect" -m "$TRAILER" && echo "master-build commit OK") || echo "(master-build: tidak ada yang di-commit)"
(cd "$HERD/dei-pusat" && git add releases/v1.2.233 master/dei-master.zip master/master.json \
  && git commit -qm "release v1.2.233 claude-connect (Hubungkan ke Claude)" -m "$TRAILER" && echo "dei-pusat commit rilis OK") || echo "(dei-pusat: rilis tidak ada yang di-commit)"
for R in master-build dei-pusat; do
  cd "$HERD/$R" && rm -f .git/*.lock && git pull --ff-only origin main && git push -q origin main && echo "$R OK $(git rev-parse --short HEAD)" || stop "$R sinkron/push GAGAL"
done
echo; echo "== 2/5 Cocokkan paket dengan hasil build =="
python3 - "$HERD" <<'PY'
import zipfile,hashlib,sys
H=sys.argv[1]; z=zipfile.ZipFile(H+'/dei-pusat/releases/v1.2.233/update.zip'); O=H+'/master-build/tools/patch-v1.2.233/out/'
for f,p in [('api/index.php',H+'/dei-tenant/api/index.php'),('dashboard/chatbot-ai/app.js',O+'app.js'),('dashboard/chatbot-ai/index.html',H+'/dei-tenant/dashboard/chatbot-ai/index.html'),('dashboard/chatbot-ai/login.html',H+'/dei-tenant/dashboard/chatbot-ai/login.html'),('mcp/index.php',H+'/dei-tenant/mcp/index.php')]:
    a=hashlib.md5(z.read('dei-chatbot-ai/'+f)).hexdigest(); b=hashlib.md5(open(p,'rb').read()).hexdigest()
    print(('OK   ' if a==b else 'BEDA ')+f)
PY
echo; echo "== 3/5 Deploy LIVE (pusat: paket rilis) =="
cd "$HERD/dei-pusat" || stop "folder dei-pusat tidak ada"
[[ -z "$(git status --porcelain)" ]] || { git status --short; stop "dei-pusat masih punya perubahan belum di-commit; deploy dibatalkan."; }
bash ./dev/deploy.sh --go | tail -6 || stop "DEPLOY GAGAL"
source dev/config.sh
echo; echo "== 4/5 Tenant Support, dias-2, omowaynuenco & demo: update ke $V =="
ssh -p "${SSH_PORT}" "${SSH_USER}@${SSH_HOST}" "cd ${REMOTE_ROOT} && php backend/update-push.php only=dei-support; php backend/update-push.php only=dias-2; php backend/update-push.php only=omowaynuenco && php backend/update-push.php only=demo" || echo "(!) periksa pesan di atas"
echo; echo "== 5/5 Cek live =="
T=$(date +%s); B=https://chatbot.deintegra.com/demo
printf "%-34s HTTP %s  <- harus 403\n" "releases/$V/manifest.json" "$(curl -s -o /dev/null -w '%{http_code}' "https://chat.deintegra.com/releases/$V/manifest.json?x=$T")"
curl -s "$B/dashboard/chatbot-ai/index.html?x=$T" | grep -o 'app.js?v=[0-9.]*' | head -1 | sed 's/$/  <- harus app.js?v=1.2.233/'
curl -s "$B/dashboard/chatbot-ai/index.html?x=$T" | grep -c "mcpCard" | sed 's/$/  <- harus >= 1 (kartu Hubungkan ke Claude)/'
printf "%-34s HTTP %s  <- harus 401 (connector aktif, tanpa key)\n" "dias-2/mcp/" "$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Content-Type: application/json' -d '{}' "https://chatbot.deintegra.com/dias-2/mcp/?x=$T")"
echo; echo "Berikutnya: buka dashboard dias-2 (Cmd+Shift+R) > Profil Saya > Hubungkan ke Claude. Connector Claude lama tetap jalan (tampil sebagai \"Koneksi lama\")."
echo "Buat koneksi baru, ganti URL di Claude (Customize > Connectors: hapus lalu tambah lagi), lalu cabut Koneksi lama. Tenant lain: Admin Pusat > Update ke $V."
echo "SELESAI $(date)"
read -r -p "Tekan Enter untuk menutup..." _
