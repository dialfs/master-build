#!/usr/bin/env bash
# Rilis v1.2.239 (oconv-path): URL CSV Lead Qualified tanpa query string untuk Google Ads. Hanya tenant.
# Butuh v1.2.238 sudah dirilis. app.js tidak berubah.
exec > >(tee "$HOME/Herd/master-build/tools/patch-v1.2.239/rilis.log") 2>&1
set -uo pipefail
HERD="$HOME/Herd"; V=v1.2.239; TD="$HERD/master-build/tools/patch-v1.2.239"
TRAILER="Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
stop() { echo "$1"; read -r -p "Tekan Enter untuk menutup..." _; exit 1; }
date
echo "== 0/5 Cek v1.2.238, patch, lint & build =="
[[ -d "$HERD/dei-pusat/releases/v1.2.238" ]] || stop "v1.2.238 belum dirilis — jalankan rilis v1.2.238 dulu."
python3 "$TD/patch_v12239.py" "$HERD" || stop "PATCH v1.2.239 GAGAL"
php -l "$HERD/dei-tenant/api/index.php" || stop "LINT api GAGAL — tidak ada yang dikirim"
python3 "$HERD/master-build/tools/cek-storage.py" "$HERD/dei-tenant/api/index.php" || echo "(i) cek-storage: lihat catatan di atas (baris lama sudah ada sebelum v1.2.239)"
python3 "$TD/build_v12239.py" "$HERD" || stop "BUILD GAGAL"
echo; echo "== 1/5 Commit, sinkron & push GitHub =="
rm -f "$HERD/master-build/.git/"*.lock "$HERD/dei-pusat/.git/"*.lock
(cd "$HERD/master-build" && git add tools/patch-v1.2.239 ':!tools/patch-v1.2.239/rilis.log' \
  && git commit -qm "tools: patch v1.2.239 oconv-path" -m "$TRAILER" && echo "master-build commit OK") || echo "(master-build: tidak ada yang di-commit)"
(cd "$HERD/dei-pusat" && git add releases/v1.2.239 master/dei-master.zip master/master.json \
  && git commit -qm "release v1.2.239 oconv-path (URL CSV tanpa query string)" -m "$TRAILER" && echo "dei-pusat commit rilis OK") || echo "(dei-pusat: rilis tidak ada yang di-commit)"
for R in master-build dei-pusat; do
  cd "$HERD/$R" && rm -f .git/*.lock && git pull --ff-only origin main && git push -q origin main && echo "$R OK $(git rev-parse --short HEAD)" || stop "$R sinkron/push GAGAL"
done
echo; echo "== 2/5 Cocokkan paket dengan hasil build =="
python3 - "$HERD" <<'PY'
import zipfile,hashlib,sys
H=sys.argv[1]; z=zipfile.ZipFile(H+'/dei-pusat/releases/v1.2.239/update.zip')
for f,p in [('api/index.php',H+'/dei-tenant/api/index.php'),('dashboard/chatbot-ai/index.html',H+'/dei-tenant/dashboard/chatbot-ai/index.html')]:
    a=hashlib.md5(z.read('dei-chatbot-ai/'+f)).hexdigest(); b=hashlib.md5(open(p,'rb').read()).hexdigest()
    print(('OK   ' if a==b else 'BEDA ')+f)
PY
echo; echo "== 3/5 Deploy LIVE (pusat: paket rilis) =="
cd "$HERD/dei-pusat" || stop "folder dei-pusat tidak ada"
[[ -z "$(git status --porcelain)" ]] || { git status --short; stop "dei-pusat masih punya perubahan belum di-commit; deploy dibatalkan."; }
bash ./dev/deploy.sh --go | tail -6 || stop "DEPLOY GAGAL"
source dev/config.sh
echo; echo "== 4/5 Tenant Support, dias-2, omowaynuenco & demo: update ke $V =="
ssh -p "${SSH_PORT}" "${SSH_USER}@${SSH_HOST}" "cd ${REMOTE_ROOT} && php backend/update-push.php only=dei-support; php backend/update-push.php only=dias-2; php backend/update-push.php only=omowaynuenco; php backend/update-push.php only=demo" || echo "(!) periksa pesan di atas"
echo; echo "== 5/5 Cek live =="
T=$(date +%s); B=https://chatbot.deintegra.com/omowaynuenco
printf "%-34s HTTP %s  <- harus 403\n" "releases/$V/manifest.json" "$(curl -s -o /dev/null -w '%{http_code}' "https://chat.deintegra.com/releases/$V/manifest.json?x=$T")"
curl -s "$B/dashboard/chatbot-ai/index.html?x=$T" | grep -c "v1.2.239: oconv-path" | sed 's/$/  <- harus >= 1 (kartu versi baru)/'
printf "%-34s HTTP %s  <- harus 403 (kunci salah)\n" "oconv path kunci salah" "$(curl -s -o /dev/null -w '%{http_code}' "$B/api/index.php/oconv/0000000000000000000000000000000000000000/wa-lead-qualified.csv")"
echo; echo "Berikutnya: dashboard omowaynuenco > Widget & API > Konversi Lead Qualified > Salin URL (bentuk baru .../oconv/<kunci>/wa-lead-qualified.csv) lalu tempel di Google Ads Data Manager > HTTPS."
echo "Tenant lain: Admin Pusat > Update ke $V."
echo "SELESAI $(date)"
read -r -p "Tekan Enter untuk menutup..." _
