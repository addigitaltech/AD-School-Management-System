#!/usr/bin/env bash
# Fails if retired school branding appears in code, config, views, tests, user-facing docs or migrations.
# Allowed: archival change logs/plans and explicitly tagged legacy-compatibility lines.
set -uo pipefail
cd "$(dirname "$0")/.."
PATTERN='abu[ _-]?science|abusciencecollege|emmaculate|\bEACX?\b|ugbe[ _-]?akoko'
hits=$(grep -rInEi "$PATTERN" . \
  --exclude-dir=.git --exclude-dir=vendor --exclude-dir=node_modules --exclude-dir=build \
  --exclude-dir=superpowers --exclude-dir=architecture --exclude-dir=storage \
  --exclude=composer.lock --exclude=package-lock.json --exclude=branding-guard.sh \
  --exclude=CHANGES.md --exclude=SPEC.md --exclude=CHANGES_UPDATE_8.md \
  | grep -v 'brand-guard:allow' || true)
if [ -n "$hits" ]; then
  echo "Branding guard FAILED. Found references to another school:"; echo "$hits" | cut -c1-200; exit 1
fi
echo "Branding guard passed."
