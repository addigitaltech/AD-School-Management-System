#!/usr/bin/env bash
# Restores an encrypted backup made by scripts/db-backup.sh into a TARGET database. It OVERWRITES the target's tables.
# It refuses to run unless you explicitly confirm, and refuses if the target looks like the source/production database.
#
#   RESTORE_TARGET_URL=<connection string of an EMPTY staging or replacement database> \
#   BACKUP_ARCHIVE_PASSPHRASE=<the passphrase used for the backup> \
#   CONFIRM_OVERWRITE_TARGET=yes \
#   [PRODUCTION_DB_HOST=<production database host, extra safety>] \
#   scripts/db-restore.sh path/to/school-db-YYYYMMDDTHHMMSSZ.dump.gpg
set -euo pipefail

FILE="${1:?Usage: db-restore.sh <backup-file.dump.gpg>}"
: "${RESTORE_TARGET_URL:?Set RESTORE_TARGET_URL to the database to restore INTO}"
: "${BACKUP_ARCHIVE_PASSPHRASE:?Set BACKUP_ARCHIVE_PASSPHRASE}"
[ "${CONFIRM_OVERWRITE_TARGET:-}" = "yes" ] || { echo "Refusing: set CONFIRM_OVERWRITE_TARGET=yes to confirm that the target will be overwritten." >&2; exit 1; }
[ -f "$FILE" ] || { echo "Backup file not found: $FILE" >&2; exit 1; }
for tool in pg_restore gpg psql; do command -v "$tool" >/dev/null || { echo "Missing required tool: $tool" >&2; exit 1; }; done

host_of() { printf '%s' "$1" | sed -E 's#^[a-zA-Z0-9+.-]+://([^@/]*@)?([^:/?]+).*#\2#'; }
TARGET_HOST="$(host_of "$RESTORE_TARGET_URL")"

if [ -n "${BACKUP_SOURCE_URL:-}" ] && [ "$BACKUP_SOURCE_URL" = "$RESTORE_TARGET_URL" ]; then
  echo "Refusing: the restore target is the same as BACKUP_SOURCE_URL." >&2; exit 1
fi
if [ -n "${PRODUCTION_DB_HOST:-}" ] && [ "$TARGET_HOST" = "$PRODUCTION_DB_HOST" ]; then
  echo "Refusing: the restore target host matches PRODUCTION_DB_HOST." >&2; exit 1
fi

if [ -f "$FILE.sha256" ]; then
  ( cd "$(dirname "$FILE")" && sha256sum --check --quiet "$(basename "$FILE").sha256" ) || { echo "Checksum mismatch: the backup file is damaged." >&2; exit 1; }
  echo "Checksum verified."
fi

umask 077
TMP="$(mktemp)"
trap 'rm -f "$TMP"' EXIT
printf '%s' "$BACKUP_ARCHIVE_PASSPHRASE" | gpg --batch --yes --quiet --pinentry-mode loopback --passphrase-fd 0 --decrypt --output "$TMP" "$FILE" \
  || { echo "Could not decrypt the backup (wrong passphrase or damaged file)." >&2; exit 1; }

echo "Restoring into host: $TARGET_HOST"
pg_restore --clean --if-exists --no-owner --no-privileges --exit-on-error --dbname="$RESTORE_TARGET_URL" "$TMP"

echo "Restore finished. Row counts for a quick sanity check:"
psql "$RESTORE_TARGET_URL" -At -c "select 'tables', count(*) from pg_tables where schemaname='public'"
for table in users students teachers results migrations; do
  psql "$RESTORE_TARGET_URL" -At -c "select '$table', count(*) from \"$table\"" 2>/dev/null || echo "$table: (table not found)"
done
