#!/usr/bin/env bash
# Records a local demo: demo/record.sh <name> runs demo/<name>.demo.ts against the local
# WordPress and writes the stitched mp4 to $PF_DEMO_DIR/<name>.mp4 (default /tmp/pixelflow-demo).
set -euo pipefail
NAME="${1:?usage: demo/record.sh <name of demo/NAME.demo.ts>}"
E2E_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
export PF_DEMO_DIR="${PF_DEMO_DIR:-${TMPDIR:-/tmp}/pixelflow-demo}"
rm -rf "$PF_DEMO_DIR" && mkdir -p "$PF_DEMO_DIR"

( cd "$E2E_DIR" && npx playwright test --config=demo.config.ts "demo/$NAME.demo.ts" )

mapfile -t FILES < <(node -e 'for (const f of JSON.parse(require("fs").readFileSync(process.argv[1], "utf8"))) console.log(f)' "$PF_DEMO_DIR/demo-clips.json")
INPUTS=(); FILTER=""
for i in "${!FILES[@]}"; do INPUTS+=(-i "${FILES[$i]}"); FILTER+="[$i:v]"; done
FILTER+="concat=n=${#FILES[@]}:v=1:a=0,format=yuv420p[v]"
OUT="$PF_DEMO_DIR/$NAME.mp4"
ffmpeg -hide_banner -loglevel error -y "${INPUTS[@]}" -filter_complex "$FILTER" -map '[v]' \
  -c:v libx264 -crf 20 -preset medium -movflags +faststart "$OUT"
echo "Demo video: $OUT"
