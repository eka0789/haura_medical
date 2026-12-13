#!/usr/bin/env bash
set -euo pipefail

# ISO 22301 Encrypted Database Backup Script (3-2-1 Strategy)
# Supports SQLite, PostgreSQL, and MySQL with AES-256-CBC + PBKDF2 + SHA-256 checksum.

BACKUP_DIR="${BACKUP_DIR:-./storage/backups}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
DB_CONNECTION="${DB_CONNECTION:-sqlite}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
mkdir -p "$BACKUP_DIR"

if [[ -z "${BACKUP_ENCRYPTION_KEY:-}" ]]; then
  echo "ERROR: BACKUP_ENCRYPTION_KEY environment variable is required." >&2
  exit 1
fi

RAW_FILE="$BACKUP_DIR/simrs_${DB_CONNECTION}_${TIMESTAMP}.sql"
if [[ "$DB_CONNECTION" == "sqlite" ]]; then
  SQLITE_PATH="${DB_DATABASE:-./database/database.sqlite}"
  RAW_FILE="$BACKUP_DIR/simrs_sqlite_${TIMESTAMP}.sqlite"
  sqlite3 "$SQLITE_PATH" ".backup '$RAW_FILE'"
elif [[ "$DB_CONNECTION" == "pgsql" ]]; then
  PGPASSWORD="${DB_PASSWORD:?DB_PASSWORD required}" pg_dump -h "${DB_HOST:-127.0.0.1}" -U "${DB_USERNAME:-simrs}" "${DB_DATABASE:-simrs}" > "$RAW_FILE"
elif [[ "$DB_CONNECTION" == "mysql" ]]; then
  MYSQL_PWD="${DB_PASSWORD:?DB_PASSWORD required}" mysqldump -h "${DB_HOST:-127.0.0.1}" -u "${DB_USERNAME:-simrs}" --single-transaction "${DB_DATABASE:-simrs}" > "$RAW_FILE"
else
  echo "ERROR: Unsupported DB_CONNECTION=$DB_CONNECTION" >&2
  exit 1
fi

ARCHIVE_FILE="${RAW_FILE}.tar.gz"
ENC_FILE="${ARCHIVE_FILE}.enc"
tar -czf "$ARCHIVE_FILE" -C "$(dirname "$RAW_FILE")" "$(basename "$RAW_FILE")"
rm -f "$RAW_FILE"

openssl enc -aes-256-cbc -salt -pbkdf2 -iter 100000 -in "$ARCHIVE_FILE" -out "$ENC_FILE" -pass env:BACKUP_ENCRYPTION_KEY
rm -f "$ARCHIVE_FILE"

sha256sum "$ENC_FILE" > "${ENC_FILE}.sha256"
find "$BACKUP_DIR" -name "simrs_*.enc*" -mtime "+$RETENTION_DAYS" -delete

echo "Backup completed: $ENC_FILE"
