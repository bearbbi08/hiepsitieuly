#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
game=target/Knightageonline-1.0-jar-with-dependencies-panel.jar
bridge=WebAdmin/web-admin-bridge.jar
for archive in "$game" "$bridge"; do
  [[ -f "$archive" ]] || { printf 'Thiếu %s\n' "$archive" >&2; exit 1; }
done
mkdir -p WebAdmin/build
work=$(mktemp -d WebAdmin/build/compile-XXXXXXXX)
trap 'rm -r -- "$work"' EXIT
find src/main/java -name '*.java' | sort > "$work/game.txt"
javac --release 17 -encoding UTF-8 -cp "$game" -d "$work/game" @"$work/game.txt"
# Some WebAdmin features only exist in the supplied JAR. Keep those classes intact.
javac --release 17 -encoding UTF-8 -cp "$bridge:$work/game:$game" -d "$work/bridge" @WebAdmin/build-sources.txt
jar --update --file "$game" -C "$work/game" .
jar --update --file "$bridge" -C "$work/bridge" .
