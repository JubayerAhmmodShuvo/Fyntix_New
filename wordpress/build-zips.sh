#!/bin/bash
# Rebuild the plugin assets from the original site source, then package both zips.
#   cd wordpress && ./build-zips.sh     (needs `npm ci` in the repo root first)
set -e
cd "$(dirname "$0")"
node frontend/build.mjs > /dev/null 2>&1
mkdir -p release
rm -f release/fyntix-theme.zip release/fyntix-blocks.zip
python3 frontend/zip.py
ls -lh release/*.zip
