#!/usr/bin/env bash
# bash make.sh new <folder> | voice | stills [seconds] | render        (run the last three inside the project)
set -euo pipefail
K="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; HF="hyperframes@0.9.40"
export HYPERFRAMES_SKIP_SKILLS=1 HYPERFRAMES_NO_TELEMETRY=1 npm_config_before=2026-11-13T00:45:00Z
if [ -d /root/.ccr ]; then   # Claude cloud session: send everything through its proxy, use its browser
  export NO_PROXY=localhost,127.0.0.1,::1 no_proxy=localhost,127.0.0.1,::1 npm_config_noproxy=localhost,127.0.0.1,::1 SSL_CERT_FILE=/root/.ccr/ca-bundle.crt
  B=$(ls -d /opt/pw-browsers/chromium_headless_shell-*/chrome-headless-shell-linux64/chrome-headless-shell 2>/dev/null | head -1 || true); [ -n "$B" ] && export HYPERFRAMES_BROWSER_PATH="$B"
fi
py() { V="$HOME/.cache/bangla-3d-shorts"; if [ ! -x "$V/bin/python" ]; then if command -v uv >/dev/null; then uv venv -q "$V"; uv pip install -q --python "$V/bin/python" edge-tts numpy; else python3 -m venv "$V"; "$V/bin/pip" -q install edge-tts numpy; fi; fi; "$V/bin/python" "$@"; }
case "${1:-}" in
  new) [ -e "$2" ] && { echo "$2 already exists"; exit 1; }; mkdir -p "$2/example" "$2/renders" "$2/build"; cp "$K"/* "$2/"; cp "$K/../example/"*.json "$2/"; cp -r "$K/../example/assets" "$2/example/"; echo "Project ready: $2";;
  voice) py voice.py; py sound.py; node build.mjs;;
  stills) node build.mjs; AT="${2:-$(node -e 'const s=require("./timing.json").shots;console.log(s.slice(1).flatMap((e,i)=>[.25,.85].map(k=>(s[i]+(e-s[i])*k).toFixed(2))).join())')}"
    rm -rf renders/snaps; npx -y $HF snapshot example --output "$PWD/renders/snaps" --at "$AT" --no-end >/dev/null
    ffmpeg -v error -y -pattern_type glob -i 'renders/snaps/frame-*.png' -vf 'scale=300:-1,tile=7x4:padding=6' -frames:v 1 renders/sheet.jpg; echo "Look at renders/sheet.jpg";;
  render) node build.mjs; py sound.py; O="renders/video-$(date +%H%M%S)"; npx -y $HF render example --fps 30 --quality high --output "$PWD/$O-silent.mp4" >/dev/null
    ffmpeg -v error -y -i "$O-silent.mp4" -i build/mix.wav -map 0:v -map 1:a -c:v copy -c:a aac -b:a 192k -af loudnorm=I=-14:TP=-1.5:LRA=9 -ar 48000 -shortest -movflags +faststart "$O.mp4"; echo "$PWD/$O.mp4";;
  *) sed -n 2p "$0"; exit 1;;
esac
