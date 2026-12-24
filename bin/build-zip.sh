#!/bin/sh
# Builds the release zip from the committed tree. Files excluded from the
# release are marked export-ignore in .gitattributes (same list as .distignore).
set -e
cd "$(dirname "$0")/.."
version=$(sed -n 's/^Stable tag: *//p' readme.txt)
git archive --format=zip --prefix=calmora-link-audit/ -o "calmora-link-audit-${version}.zip" HEAD
echo "calmora-link-audit-${version}.zip"
