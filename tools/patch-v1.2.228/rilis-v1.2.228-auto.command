#!/usr/bin/env bash
# Rilis v1.2.228 (app-push): backend aplikasi Android — token FCM, relay notifikasi lewat pusat, pairing QR & device key.
# Tenant (api/index.php) + pusat (backend/index.php, backend/fcm-lib.php). Butuh v1.2.227 sudah dirilis.
exec > >(tee "$HOME/Herd/master-build/tools/patch-v1.2.228/rilis.log") 2>&1
set -uo pipefail
HERD="$HOME/Herd"; V=v1.2.228; TD="$HERD/master-build/tools/patch-v1.2.228"
TRAILER="Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01F3pjwckzhxKAuwdqZSAck8"
stop() { echo "$1"; read -r -p "Tekan Enter untuk menutup..." _; exit 1; }
date
echo "== 0/5 Cek v1.2.227, patch, lint & build =="
[[ -d "$HERD/dei-pusat/releases/v1.2.227" ]] || stop "v1.2.227 belum dirilis."
python3 "$TD/patch_v12228.py" "$HERD" || stop "PATCH v1.2.228 GAGAL"
php -l "$HERD/dei-tenant/api/index.php" || stop "LINT tenant GAGAL — tidak ada yang dikirim"
php -l "$HERD/dei-pusat/backend/index.php" || stop "LINT pusat GAGAL — tidak ada yang dikirim"
php -l "$HERD/dei-pusat/backend/fcm-lib.php" || stop "LINT fcm-lib GAGAL — tidak ada yang dikirim"
python3 "$HERD/master-build/tools/cek-storage.py" "$HERD/dei-tenant/api/index.php" || echo "(i) cek-storage: lihat catatan di atas"
python3 "$TD/build_v12228.py" "$HERD" || stop "BUILD GAGAL"
echo; echo "== 1/5 Commit, sinkron & push GitHub =="
rm -f "$HERD/master-build/.git/"*.lock "$HERD/dei-pusat/.git/"*.lock
(cd "$HERD/master-build" && git add tools/patch-v1.2.228 ':!tools/patch-v1.2.228/rilis.log' \
  && git commit -qm "tools: patch v1.2.228 app-push" -m "$TRAILER" && echo "master-build commit OK") || echo "(master-build: tidak ada yang di-commit)"
(cd "$HERD/dei-pusat" && git add releases/v1.2.228 master/dei-master.zip master/master.json backend/index.php backend/fcm-lib.php \
  && git commit -qm "release v1.2.228 app-push (backend aplikasi Android: push_relay FCM, pairing QR)" -m "$TRAILER" && echo "dei-pusat commit rilis OK") || echo "(dei-pusat: rilis tidak ada yang di-commit)"
for R in master-build dei-pusat; do
  cd "$HERD/$R" && rm -f .git/*.lock && git pull --ff-only origin main && git push -q origin main && echo "$R OK $(git rev-parse --short HEAD)" || stop "$R sinkron/push GAGAL"
done
echo; echo "== 2/5 Cocokkan paket dengan sumber =="
python3 - "$HERD" <<'PY'
import zipfile,hashlib,sys
H=sys.argv[1]; z=zipfile.ZipFile(H+'/dei-pusat/releases/v1.2.228/update.zip')
a=hashlib.md5(z.read('dei-chatbot-ai/api/index.php')).hexdigest(); b=hashlib.md5(open(H+'/dei-tenant/api/index.php','rb').read()).hexdigest()
print(('OK   ' if a==b else 'BEDA ')+'api/index.php')
PY
echo; echo "== 3/5 Deploy LIVE (pusat: backend + paket rilis) =="
cd "$HERD/dei-pusat" || stop "folder dei-pusat tidak ada"
[[ -z "$(git status --porcelain)" ]] || { git status --short; stop "dei-pusat masih punya perubahan belum di-commit; deploy dibatalkan."; }
./dev/deploy.sh --go | tail -6 || stop "DEPLOY GAGAL"
source dev/config.sh
echo; echo "== 4/5 Tenant Support, omowaynuenco & demo: update ke $V =="
ssh -p "${SSH_PORT}" "${SSH_USER}@${SSH_HOST}" "cd ${REMOTE_ROOT} && php backend/update-push.php only=dei-support && php backend/update-push.php only=omowaynuenco && php backend/update-push.php only=demo" || echo "(!) periksa pesan di atas"
echo; echo "== 5/5 Cek live =="
T=$(date +%s); B=https://chatbot.deintegra.com/demo
printf "%-34s HTTP %s  <- harus 403\n" "releases/$V/manifest.json" "$(curl -s -o /dev/null -w '%{http_code}' "https://chat.deintegra.com/releases/$V/manifest.json?x=$T")"
curl -s -o /dev/null -w "push_relay tanpa lisensi            HTTP %{http_code}  <- harus 400\n" -X POST -H 'Content-Type: application/json' -d '{}' "https://chat.deintegra.com/backend/index.php?action=push_relay&x=$T"
curl -s "$B/api/index.php?action=app_info&x=$T" | grep -o '"version":"[^"]*"' | sed 's/$/  <- harus v1.2.228/'
curl -s -o /dev/null -w "app_pair_create tanpa login        HTTP %{http_code}  <- harus 401\n" -X POST "$B/api/index.php?action=app_pair_create&x=$T"
ssh -p "${SSH_PORT}" "${SSH_USER}@${SSH_HOST}" "cd ${REMOTE_ROOT} && test -f data/fcm-service-account.json && echo 'fcm-service-account.json: ADA' || echo 'fcm-service-account.json: BELUM ADA (push_relay menjawab configured:false sampai diunggah)'"
echo; echo "Berikutnya: buat project Firebase + service account, unggah JSON-nya ke data/fcm-service-account.json di pusat (chmod 600). Tenant lain: Admin Pusat > Update ke $V."
echo "SELESAI $(date)"
read -r -p "Tekan Enter untuk menutup..." _
