#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
for file in hso.conf web-admin.properties target/Knightageonline-1.0-jar-with-dependencies-panel.jar; do
    if [[ ! -f "$file" ]]; then printf 'Thiếu %s trong thư mục game.\n' "$file" >&2; exit 1; fi
done
if ! command -v flock >/dev/null; then printf 'Cần util-linux (flock).\n' >&2; exit 1; fi
exec 9>.web-admin-process.lock
if ! flock -n 9; then printf 'Game đã được chạy bởi một launcher khác.\n' >&2; exit 1; fi
read -r -a java_options <<< "${JAVA_OPTS:--Xms256m -Xmx2048m -Xss512k}"
exec "${JAVA_BIN:-java}" "${java_options[@]}" -Djava.awt.headless=true -Dfile.encoding=UTF-8 -Duser.timezone=Asia/Ho_Chi_Minh -cp "WebAdmin/web-admin-bridge.jar:target/Knightageonline-1.0-jar-with-dependencies-panel.jar" admin.web.WebAdminStart --headless
