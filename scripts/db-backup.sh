#!/usr/bin/env bash
# Encrypted logical backup of the school's PostgreSQL database (read-only: it only READS the source).
# Needs pg_dump of the same or newer major version than the server (Neon: check the project's Postgres version) and gpg.
#
#   BACKUP_SOURCE_URL=<Neon DIRECT connection string, ideally a read-only role> \
#   BACKUP_ARCHIVE_PASSPHRASE=<16+ characters> \
#   scripts/db-backup.sh
#
# Optional: BACKUP_OUT_DIR (default ./backups). To upload to R2, set BACKUP_UPLOAD_BUCKET, BACKUP_UPLOAD_ENDPOINT and the
# standard AWS_ACCESS_KEY_ID / AWS_SECRET_ACCESS_KEY (an R2 token limited to the backup bucket); the aws CLI must be installed.
set -euo pipefail

: "${BACKUP_SOURCE_URL:?Set BACKUP_SOURCE_URL to the database connection string}"
: "${BACKUP_ARCHIVE_PASSPHRASE:?Set BACKUP_ARCHIVE_PASSPHRASE (16+ characters)}"
if [ "${#BACKUP_ARCHIVE_PASSPHRASE}" -lt 16 ]; then echo "BACKUP_ARCHIVE_PASSPHRASE must be at least 16 characters." >&2; exit 1; fi
for tool in pg_dump gpg sha256sum; do command -v "$tool" >/dev/null || { echo "Missing required tool: $tool" >&2; exit 1; }; done

umask 077
OUT_DIR="${BACKUP_OUT_DIR:-./backups}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
RAW="$OUT_DIR/school-db-$STAMP.dump"
ENC="$RAW.gpg"
mkdir -p "$OUT_DIR"
cleanup() { rm -f "$RAW"; }
trap cleanup EXIT

echo "Dumping database (connection details are not printed)..."
pg_dump --format=custom --no-owner --no-privileges --dbname="$BACKUP_SOURCE_URL" --file="$RAW"

echo "Encrypting with AES-256..."
printf '%s' "$BACKUP_ARCHIVE_PASSPHRASE" | gpg --batch --yes --quiet --pinentry-mode loopback --passphrase-fd 0 \
  --symmetric --cipher-algo AES256 --s2k-mode 3 --s2k-count 65011712 --output "$ENC" "$RAW"
( cd "$OUT_DIR" && sha256sum "$(basename "$ENC")" > "$(basename "$ENC").sha256" )

if [ -n "${BACKUP_UPLOAD_BUCKET:-}" ] && [ -n "${BACKUP_UPLOAD_ENDPOINT:-}" ]; then
  command -v aws >/dev/null || { echo "aws CLI is required for upload." >&2; exit 1; }
  aws s3 cp "$ENC" "s3://$BACKUP_UPLOAD_BUCKET/db-backups/$(basename "$ENC")" --endpoint-url "$BACKUP_UPLOAD_ENDPOINT" --only-show-errors
  aws s3 cp "$ENC.sha256" "s3://$BACKUP_UPLOAD_BUCKET/db-backups/$(basename "$ENC").sha256" --endpoint-url "$BACKUP_UPLOAD_ENDPOINT" --only-show-errors
  echo "Uploaded to the backup bucket under db-backups/."
fi

echo "Backup written: $ENC"
