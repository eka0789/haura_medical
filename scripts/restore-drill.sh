#!/usr/bin/env bash
set -euo pipefail

# ISO 22301 Automated Restore Drill Verification
# Verifies SHA-256 integrity, decrypts backup, and validates database structure in an isolated temp dir.

ENC_FILE="${1:?Usage: restore-drill.sh <path-to-backup.tar.gz.enc>}"

if [[ -z "${BACKUP_ENCRYPTION_KEY:-}" ]]; then
  echo "ERROR: BACKUP_ENCRYPTION_KEY environment variable is required." >&2
  exit 1
fi

if [[ -f "${ENC_FILE}.sha256" ]]; then
  sha256sum -c "${ENC_FILE}.sha256"
fi

DRILL_DIR="$(mktemp -d)"
trap 'rm -rf "$DRILL_DIR"' EXIT

ARCHIVE_FILE="$DRILL_DIR/restored.tar.gz"
openssl enc -d -aes-256-cbc -pbkdf2 -iter 100000 -in "$ENC_FILE" -out "$ARCHIVE_FILE" -pass env:BACKUP_ENCRYPTION_KEY
tar -xzf "$ARCHIVE_FILE" -C "$DRILL_DIR"

SQLITE_FILE="$(find "$DRILL_DIR" -name "*.sqlite" | head -n 1 || true)"
if [[ -n "$SQLITE_FILE" ]]; then
  INTEGRITY="$(sqlite3 "$SQLITE_FILE" "PRAGMA integrity_check;")"
  echo "SQLite integrity_check: $INTEGRITY"
  [[ "$INTEGRITY" == "ok" ]]
else
  SQL_FILE="$(find "$DRILL_DIR" -name "*.sql" | head -n 1 || true)"
  [[ -s "$SQL_FILE" ]]
  echo "SQL dump verified non-empty: $(wc -l < "$SQL_FILE") lines"
fi

echo "Restore drill PASSED at $(date -Iseconds)"
