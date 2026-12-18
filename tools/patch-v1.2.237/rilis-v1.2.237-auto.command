#!/usr/bin/env bash
# Rilis v1.2.237 (sesi-24jam + alarm-cron): tenant — sesi login 24 jam idle, tab lama tidak me-logout tab lain;
# pusat — Telegram bila cron-tick tidak jalan > 10 menit + pesan saat pulih. Butuh v1.2.236 sudah dirilis.
exec > >(tee "$HOME/Herd/master-build/tools/patch-v1.2.237/rilis.log") 2>&1
set -uo pipefail
HERD="$HOME/Herd"; V=v1.2.237; TD="$HERD/master-build/tools/patch-v1.2.237"
TRAILER="Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
stop() { echo "$1"; read -r -p "Tekan Enter untuk menutup..." _; exit 1; }
date
echo "== 0/5 Cek v1.2.236, patch, lint & build =="
[[ -d "$HERD/dei-pusat/releases/v1.2.236" ]] || stop "v1.2.236 belum dirilis — jalankan rilis v1.2.236 dulu."
command -v node >/dev/null || stop "node tidak ada — perlu untuk minify (brew install node)"
python3 "$TD/patch_v12237.py" "$HERD" || stop "PATCH v1.2.237 GAGAL"
for f in "$HERD/dei-tenant/api/index.php" "$HERD/dei-pusat/backend/index.php" "$HERD/dei-pusat/backend/cron-tick.php"; do
  php -l "$f" || stop "LINT GAGAL: $f — tidak ada yang dikirim"
done
node --check "$HERD/dei-tenant/dashboard/chatbot-ai/app.js" || stop "JS GAGAL"
python3 "$TD/build_v12237.py" "$HERD" || stop "BUILD GAGAL"
node --check "$TD/out/app.js" || stop "app.js hasil minify GAGAL"
echo; echo "== 1/5 Commit, sinkron & push GitHub =="
rm -f "$HERD/master-build/.git/"*.lock "$HERD/dei-pusat/.git/"*.lock
(cd "$HERD/master-build" && git add tools/patch-v1.2.237 ':!tools/patch-v1.2.237/out' ':!tools/patch-v1.2.237/rilis.log' \
  && git commit -qm "tools: patch v1.2.237 sesi-24jam + alarm-cron" -m "$TRAILER" && echo "master-build commit OK") || echo "(master-build: tidak ada yang di-commit)"
(cd "$HERD/dei-pusat" && git add releases/v1.2.237 master/dei-master.zip master/master.json backend/index.php backend/cron-tick.php \
  && git commit -qm "release v1.2.237 sesi-24jam + alarm cron-tick mati (Telegram)" -m "$TRAILER" && echo "dei-pusat commit rilis OK") || echo "(dei-pusat: rilis tidak ada yang di-commit)"
for R in master-build dei-pusat; do
  cd "$HERD/$R" && rm -f .git/*.lock && git pull --ff-only origin main && git push -q origin main && echo "$R OK $(git rev-parse --short HEAD)" || stop "$R sinkron/push GAGAL"
done
echo; echo "== 2/5 Cocokkan paket dengan hasil build =="
python3 - "$HERD" <<'PY'
import zipfile,hashlib,sys
H=sys.argv[1]; z=zipfile.ZipFile(H+'/dei-pusat/releases/v1.2.237/update.zip'); O=H+'/master-build/tools/patch-v1.2.237/out/'
for f,p in [('api/index.php',H+'/dei-tenant/api/index.php'),('dashboard/chatbot-ai/app.js',O+'app.js'),('dashboard/chatbot-ai/index.html',H+'/dei-tenant/dashboard/chatbot-ai/index.html'),('dashboard/chatbot-ai/login.html',H+'/dei-tenant/dashboard/chatbot-ai/login.html')]:
    a=hashlib.md5(z.read('dei-chatbot-ai/'+f)).hexdigest(); b=hashlib.md5(open(p,'rb').read()).hexdigest()
    print(('OK   ' if a==b else 'BEDA ')+f)
PY
echo; echo "== 3/5 Deploy LIVE (pusat: paket rilis + alarm cron) =="
cd "$HERD/dei-pusat" || stop "folder dei-pusat tidak ada"
[[ -z "$(git status --porcelain)" ]] || { git status --short; stop "dei-pusat masih punya perubahan belum di-commit; deploy dibatalkan."; }
bash ./dev/deploy.sh --go | tail -6 || stop "DEPLOY GAGAL"
source dev/config.sh
echo; echo "== 4/5 Tenant Support, dias-2, omowaynuenco & demo: update ke $V =="
ssh -p "${SSH_PORT}" "${SSH_USER}@${SSH_HOST}" "cd ${REMOTE_ROOT} && php backend/update-push.php only=dei-support; php backend/update-push.php only=dias-2; php backend/update-push.php only=omowaynuenco; php backend/update-push.php only=demo" || echo "(!) periksa pesan di atas"
echo; echo "== 5/5 Cek live =="
T=$(date +%s); B=https://chatbot.deintegra.com/demo
printf "%-34s HTTP %s  <- harus 403\n" "releases/$V/manifest.json" "$(curl -s -o /dev/null -w '%{http_code}' "https://chat.deintegra.com/releases/$V/manifest.json?x=$T")"
curl -s "$B/dashboard/chatbot-ai/index.html?x=$T" | grep -o 'app.js?v=[0-9.]*' | head -1 | sed 's/$/  <- harus app.js?v=1.2.237/'
ssh -p "${SSH_PORT}" "${SSH_USER}@${SSH_HOST}" "cd ${REMOTE_ROOT} && grep -c alarm-cron backend/index.php backend/cron-tick.php; crontab -l | grep -c backend/cron-tick.php | sed 's/\$/  <- baris cron-tick di crontab (harus 1)/'"
echo; echo "Tenant lain: Admin Pusat > Update ke $V."
echo "SELESAI $(date)"
read -r -p "Tekan Enter untuk menutup..." _
