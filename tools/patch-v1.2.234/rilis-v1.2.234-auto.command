#!/usr/bin/env bash
# Rilis v1.2.234 (mcp-internal): connector Claude dari akun internal Tim DEI (SSO pusat) tidak lagi ditolak 403. Hanya tenant.
exec > >(tee "$HOME/Herd/master-build/tools/patch-v1.2.234/rilis.log") 2>&1
set -uo pipefail
HERD="$HOME/Herd"; V=v1.2.234; TD="$HERD/master-build/tools/patch-v1.2.234"
TRAILER="Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
stop() { echo "$1"; read -r -p "Tekan Enter untuk menutup..." _; exit 1; }
date
echo "== 0/5 Cek v1.2.233, patch, lint & build =="
[[ -d "$HERD/dei-pusat/releases/v1.2.233" ]] || stop "v1.2.233 belum dirilis."
python3 "$TD/patch_v12234.py" "$HERD" || stop "PATCH GAGAL"
php -l "$HERD/dei-tenant/api/index.php" || stop "LINT api GAGAL"
php -l "$HERD/dei-tenant/mcp/index.php" || stop "LINT mcp GAGAL"
python3 "$TD/build_v12234.py" "$HERD" || stop "BUILD GAGAL"
echo; echo "== 1/5 Commit, sinkron & push GitHub =="
rm -f "$HERD/master-build/.git/"*.lock "$HERD/dei-pusat/.git/"*.lock
(cd "$HERD/master-build" && git add tools/patch-v1.2.234 ':!tools/patch-v1.2.234/rilis.log' \
  && git commit -qm "tools: patch v1.2.234 mcp-internal" -m "$TRAILER" && echo "master-build commit OK") || echo "(master-build: tidak ada yang di-commit)"
(cd "$HERD/dei-pusat" && git add releases/v1.2.234 master/dei-master.zip master/master.json \
  && git commit -qm "release v1.2.234 mcp-internal (connector Claude akun Tim DEI)" -m "$TRAILER" && echo "dei-pusat commit rilis OK") || echo "(dei-pusat: rilis tidak ada yang di-commit)"
for R in master-build dei-pusat; do
  cd "$HERD/$R" && rm -f .git/*.lock && git pull --ff-only origin main && git push -q origin main && echo "$R OK $(git rev-parse --short HEAD)" || stop "$R sinkron/push GAGAL"
done
echo; echo "== 2/5 Cocokkan paket =="
python3 - "$HERD" <<'PY'
import zipfile,hashlib,sys
H=sys.argv[1]; z=zipfile.ZipFile(H+'/dei-pusat/releases/v1.2.234/update.zip')
for f in ['api/index.php','mcp/index.php']:
    a=hashlib.md5(z.read('dei-chatbot-ai/'+f)).hexdigest(); b=hashlib.md5(open(H+'/dei-tenant/'+f,'rb').read()).hexdigest()
    print(('OK   ' if a==b else 'BEDA ')+f)
PY
echo; echo "== 3/5 Deploy LIVE (pusat: paket rilis) =="
cd "$HERD/dei-pusat" || stop "folder dei-pusat tidak ada"
[[ -z "$(git status --porcelain)" ]] || { git status --short; stop "dei-pusat masih punya perubahan belum di-commit; deploy dibatalkan."; }
bash ./dev/deploy.sh --go | tail -6 || stop "DEPLOY GAGAL"
source dev/config.sh
echo; echo "== 4/5 Update tenant ke $V =="
ssh -p "${SSH_PORT}" "${SSH_USER}@${SSH_HOST}" "cd ${REMOTE_ROOT} && php backend/update-push.php only=dei-support; php backend/update-push.php only=dias-2; php backend/update-push.php only=omowaynuenco; php backend/update-push.php only=demo" || echo "(!) periksa pesan di atas"
echo; echo "== 5/5 Cek live =="
printf "%-20s HTTP %s  <- harus 401\n" "dias-2/mcp/" "$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Content-Type: application/json' -d '{}' "https://chatbot.deintegra.com/dias-2/mcp/?x=$(date +%s)")"
echo; echo "Berikutnya: buka dashboard dias-2 > Profil Saya sekali (memperbarui mcp/index.php), lalu tambah lagi connector di Claude dengan URL yang sama."
echo "SELESAI $(date)"
read -r -p "Tekan Enter untuk menutup..." _
