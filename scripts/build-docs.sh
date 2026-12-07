#!/usr/bin/env bash
# Build the PDNS Console documentation site (MkDocs Material).
#
# Usage:
#   scripts/build-docs.sh              # build into ./site
#   scripts/build-docs.sh <target>     # build, then sync into <target>
#
# The live documentation is served from the website's public/docs
# directory, so a maintainer deploying docs would run:
#
#   scripts/build-docs.sh /var/www/pdnsconsole.com/public/docs
#
# Uses /opt/mkdocs-venv/bin/mkdocs when present (the maintainer's
# toolchain), otherwise falls back to a mkdocs found on PATH.
set -euo pipefail
cd "$(dirname "$0")/.."

if [ -x /opt/mkdocs-venv/bin/mkdocs ]; then
  MKDOCS=/opt/mkdocs-venv/bin/mkdocs
else
  MKDOCS="$(command -v mkdocs)"
fi

"$MKDOCS" build

if [ $# -ge 1 ]; then
  mkdir -p "$1"
  rsync -a --delete site/ "$1/"
  echo "Docs synced to $1"
fi
