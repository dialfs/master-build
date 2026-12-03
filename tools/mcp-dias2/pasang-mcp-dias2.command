#!/usr/bin/env bash
# Pasang MCP connector Claude ke tenant dias-2 SAJA (chatbot.deintegra.com/dias-2/mcp/).
# 1) uji lokal di Herd (dei-tenant.test)  2) commit tools  3) kirim mcp/index.php ke dias-2, buat key bila belum ada  4) uji live.
# Task ditulis ke kanban menu Task (data/tasks.json). Aman diulang: key yang sudah ada TIDAK ditimpa. Ganti key: jalankan dengan argumen  --key-baru
set -uo pipefail
HERD="$HOME/Herd"; TD="$HERD/master-build/tools/mcp-dias2"; LT="$HERD/dei-tenant"
TEN=dias-2; LIVE="https://chatbot.deintegra.com/$TEN/mcp/"
TRAILER="Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01F3pjwc5QTkpPxxNwKcQCas"
stop() { echo "$1"; read -r -p "Tekan Enter untuk menutup..." _; exit 1; }
NEWKEY=0; [[ "${1:-}" == "--key-baru" ]] && NEWKEY=1
rpc() { curl -s -X POST "$1" -H 'Content-Type: application/json' -d "$2"; }
date
echo "== 1/4 Lint & uji lokal ($LT) =="
php -l "$TD/mcp/index.php" || stop "LINT GAGAL"
mkdir -p "$LT/mcp" && cp "$TD/mcp/index.php" "$LT/mcp/index.php"
[[ -f "$LT/data/mcp-key.php" ]] || php -r 'file_put_contents($argv[1], "<?php return \x27" . bin2hex(random_bytes(24)) . "\x27;\n"); chmod($argv[1], 0600);' "$LT/data/mcp-key.php"
LK=$(php -r 'echo include $argv[1];' "$LT/data/mcp-key.php")
LU="http://dei-tenant.test/mcp/index.php?k=$LK"
printf "key salah            HTTP %s  <- harus 401\n" "$(curl -s -o /dev/null -w '%{http_code}' -X POST -d '{}' 'http://dei-tenant.test/mcp/index.php?k=salah')"
rpc "$LU" '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}' | grep -o '"serverInfo":{[^}]*}' || stop "initialize lokal GAGAL"
rpc "$LU" '{"jsonrpc":"2.0","id":2,"method":"tools/list"}' | python3 -c 'import sys,json;print("tools:", [t["name"] for t in json.load(sys.stdin)["result"]["tools"]])' || stop "tools/list lokal GAGAL"
rpc "$LU" '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"get_stats","arguments":{"period":"30d"}}}' | python3 -c 'import sys,json;r=json.load(sys.stdin)["result"];print("get_stats:", "GAGAL" if r["isError"] else "ok")'

echo; echo "== 2/4 Commit tools =="
rm -f "$HERD/master-build/.git/"*.lock
(cd "$HERD/master-build" && git add tools/mcp-dias2 && git commit -qm "tools: MCP connector Claude untuk tenant dias-2" -m "$TRAILER" && echo "commit OK") || echo "(tidak ada yang di-commit)"
(cd "$HERD/master-build" && rm -f .git/*.lock && git pull --ff-only origin main && git push -q origin main && echo "push OK $(git rev-parse --short HEAD)") || echo "(!) push gagal — lanjut, push nanti"

echo; echo "== 3/4 Kirim ke $TEN =="
source "$HERD/dei-pusat/dev/config.sh" || stop "dev/config.sh dei-pusat tidak ada"
SSHC=(ssh -p "${SSH_PORT}" "${SSH_USER}@${SSH_HOST}")
R='public_html/chatbot.deintegra.com/'"$TEN"
"${SSHC[@]}" "test -f ~/$R/api/index.php && mkdir -p ~/$R/mcp" || stop "Folder tenant ~/$R tidak ditemukan di server."
scp -P "${SSH_PORT}" "$TD/mcp/index.php" "${SSH_USER}@${SSH_HOST}:$R/mcp/index.php" || stop "SCP GAGAL"
"${SSHC[@]}" "cd ~/$R && chmod 644 mcp/index.php && php -l mcp/index.php >/dev/null && \
  if [ ! -f data/mcp-key.php ] || [ $NEWKEY = 1 ]; then php -r 'file_put_contents(\"data/mcp-key.php\", \"<?php return \x27\" . bin2hex(random_bytes(24)) . \"\x27;\n\");' && echo 'key baru dibuat'; else echo 'key lama dipakai'; fi && \
  chmod 600 data/mcp-key.php && echo 'server OK'" || stop "PASANG DI SERVER GAGAL"
KEY=$("${SSHC[@]}" "cd ~/$R && php -r 'echo include \"data/mcp-key.php\";'")
[[ ${#KEY} -ge 32 ]] || stop "Gagal membaca key dari server."
URL="$LIVE?k=$KEY"

echo; echo "== 4/4 Uji live =="
T=$(date +%s)
printf "tanpa key            HTTP %s  <- harus 401\n" "$(curl -s -o /dev/null -w '%{http_code}' -X POST -d '{}' "$LIVE?x=$T")"
printf "GET                  HTTP %s  <- harus 405\n" "$(curl -s -o /dev/null -w '%{http_code}' "$URL&x=$T")"
printf "notifikasi           HTTP %s  <- harus 202\n" "$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Content-Type: application/json' -d '{"jsonrpc":"2.0","method":"notifications/initialized"}' "$URL")"
printf "data/mcp-key.php     isi publik: '%s'  <- harus kosong\n" "$(curl -s "https://chatbot.deintegra.com/$TEN/data/mcp-key.php?x=$T" | head -c 40)"
printf "data/tasks.json      HTTP %s  <- harus 403\n" "$(curl -s -o /dev/null -w '%{http_code}' "https://chatbot.deintegra.com/$TEN/data/tasks.json?x=$T")"
rpc "$URL" '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}' | grep -o '"serverInfo":{[^}]*}' || echo "(!) initialize live GAGAL"
rpc "$URL" '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"get_recent_chats","arguments":{"since":"today","limit":3}}}' | python3 -c 'import sys,json;r=json.load(sys.stdin)["result"];print(r["content"][0]["text"][:400])' || echo "(!) get_recent_chats live GAGAL"
rpc "$URL" '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"list_tasks","arguments":{"limit":3}}}' | python3 -c 'import sys,json;r=json.load(sys.stdin)["result"];print(r["content"][0]["text"][:400])' || echo "(!) list_tasks live GAGAL"
echo; echo "URL connector (rahasia, sudah disalin ke clipboard):"; echo "$URL"; printf "%s" "$URL" | pbcopy
echo; echo "claude.ai > Settings > Connectors > Add custom connector > tempel URL di atas."
echo "SELESAI $(date)"
read -r -p "Tekan Enter untuk menutup..." _
