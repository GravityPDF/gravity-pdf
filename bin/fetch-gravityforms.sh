#!/usr/bin/env bash

# Downloads the pinned Gravity Forms release to tmp/gravityforms.zip and prints the path.
# With --extract, also unzips it to vendor/gravity/gravityforms, which tools/wp-env/e2e.json mounts.
set -euo pipefail

# Add new variables / override existing if .env file exists
if [[ -f ".env" ]]; then
    set -a
    source .env
    set +a
fi

# Pinned, since `wp gf install` only offers the latest release
GF_VERSION="3.2.3.1"

bash tools/ci/fetch-gravityforms.sh "$GF_VERSION" tmp >&2

if [[ "${1:-}" == "--extract" ]]; then
    rm -rf vendor/gravity/gravityforms
    mkdir -p vendor/gravity
    unzip -q tmp/gravityforms.zip -d vendor/gravity
fi

echo "tmp/gravityforms.zip"
