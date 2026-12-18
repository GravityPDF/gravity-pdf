#!/usr/bin/env bash

GF_LICENSE="${GF_LICENSE:=$1}"

# Add new variables / override existing if .env file exists
if [ -f ".env" ]; then
    set -a
    source .env
    set +a
fi

GF_ZIP=$(GF_LICENSE="$GF_LICENSE" bash ./bin/fetch-gravityforms.sh) || exit 1

# Install in both development + test environments
npm run wp-env run cli wp plugin install /var/www/html/wp-content/plugins/gravity-pdf/$GF_ZIP -- -- --activate --force
npm run wp-env run tests-cli wp plugin install /var/www/html/wp-content/plugins/gravity-pdf/$GF_ZIP -- -- --activate --force
rm -f "$GF_ZIP"

# Install add-ons in the test environment
npm run wp-env run tests-cli wp gf install gravityformspolls -- --key=$GF_LICENSE --activate --force
npm run wp-env run tests-cli wp gf install gravityformsquiz -- --key=$GF_LICENSE --activate --force
npm run wp-env run tests-cli wp gf install gravityformssurvey -- --key=$GF_LICENSE --activate --force
