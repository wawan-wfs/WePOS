#!/usr/bin/env bash
set -euo pipefail

# Run from backend/ on a Linux builder with GNU tar. Keep the output outside backend/.
archive="${1:?Usage: bash scripts/package-backend.sh ../deploy.tar.gz}"

test -f artisan
test -f public/build/manifest.json
test -f vendor/autoload.php

# Package only application code and installed runtime dependencies. Runtime
# storage and environment files belong to the target, not the CI workspace.
tar -czf "$archive" \
  --exclude='./bootstrap/cache/*.php' \
  -C "$PWD" \
  ./app ./bootstrap ./config ./database/migrations ./database/seeders \
  ./public ./resources/views ./resources/sql/warehouse ./routes ./scripts ./vendor \
  ./artisan ./composer.json ./composer.lock ./.env.example

listing="$(tar -tzf "$archive")"
grep -Fxq './public/build/manifest.json' <<<"$listing"
grep -Fxq './vendor/autoload.php' <<<"$listing"
for sql in locations inbound inbound-lines stock ledger; do
  grep -Fxq "./resources/sql/warehouse/$sql.sql" <<<"$listing"
done
if grep -Eq '^\./(\.env($|\.[^/]+$)|bootstrap/cache/[^/]+\.php$|storage/|database/[^/]+\.sqlite)' <<<"$(sed '/^\.\/\.env\.example$/d' <<<"$listing")"; then
  echo "Runtime state must not be included in the backend archive" >&2
  exit 1
fi
