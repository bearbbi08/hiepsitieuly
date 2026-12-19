#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
exec "${JAVA_BIN:-java}" -Xms32m -Xmx128m -Dfile.encoding=UTF-8 \
  -cp "WebAdmin/web-admin-bridge.jar:target/Knightageonline-1.0-jar-with-dependencies-panel.jar" \
  admin.web.GameServerControl
