#!/usr/bin/env bash
# Fails if another school's branding appears in code, config, views, tests or user-facing docs.
# Allowed: legacy migrations (history), archival change logs, and lines tagged "brand-guard:allow".
set -uo pipefail
cd "$(dirname "$0")/.."
PATTERN='abu[ _-]?science|abusciencecollege|emmaculate|\bEAC\b|ugbe akoko'
hits=$(grep -rInEi "$PATTERN" . \
  --exclude-dir=.git --exclude-dir=vendor --exclude-dir=node_modules --exclude-dir=build \
  --exclude-dir=migrations --exclude-dir=superpowers --exclude-dir=architecture --exclude-dir=storage \
  --exclude=composer.lock --exclude=package-lock.json --exclude=branding-guard.sh \
  --exclude=CHANGES.md --exclude=SPEC.md --exclude=CHANGES_UPDATE_8.md \
  | grep -v 'brand-guard:allow' || true)
if [ -n "$hits" ]; then
  echo "Branding guard FAILED. Found references to another school:"; echo "$hits" | cut -c1-200; exit 1
fi
echo "Branding guard passed."
