#!/usr/bin/env bash
# Records a demo video for the PixelFlow team: runs a demo/*.demo.ts scenario against the live
# test site (no build or deploy: the plugin already on the site is what is shown) and stitches
# the clips it lists into one mp4. Usage: scripts/demo.sh [demo file] ; PF_DEMO_OUT sets the
# output path (default: <artifacts>/demo.mp4).
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
LIVE_DIR="$(dirname "$HERE")"

[ -f "$LIVE_DIR/.env" ] && set -a && . "$LIVE_DIR/.env" && set +a

: "${PF_ADMIN_PASS:?set PF_ADMIN_PASS (copy e2e/live/.env.example to .env)}"
: "${PF_CUSTOMER_PASS:?set PF_CUSTOMER_PASS (copy e2e/live/.env.example to .env)}"

export PF_ARTIFACTS_DIR="${PF_ARTIFACTS_DIR:-$(mktemp -d -t pixelflow-demo-XXXXXX)}"
echo "Artifacts: $PF_ARTIFACTS_DIR"

. "$HERE/eu-tunnel.sh"

( cd "$LIVE_DIR" && PF_DEMO=1 npx playwright test --config=playwright.config.ts --project=demo "$@" )

CLIPS="$PF_ARTIFACTS_DIR/demo-clips.json"
[ -f "$CLIPS" ] || { echo "The demo wrote no clip list ($CLIPS)." >&2; exit 1; }
mapfile -t FILES < <(node -e 'for (const f of JSON.parse(require("fs").readFileSync(process.argv[1], "utf8"))) console.log(f)' "$CLIPS")

OUT="${PF_DEMO_OUT:-$PF_ARTIFACTS_DIR/demo.mp4}"
INPUTS=()
FILTER=""
for i in "${!FILES[@]}"; do
  INPUTS+=(-i "${FILES[$i]}")
  FILTER+="[$i:v]"
done
FILTER+="concat=n=${#FILES[@]}:v=1:a=0,format=yuv420p[v]"
ffmpeg -hide_banner -loglevel error -y "${INPUTS[@]}" -filter_complex "$FILTER" -map '[v]' \
  -c:v libx264 -crf 20 -preset medium -movflags +faststart "$OUT"
echo "Demo video: $OUT"
