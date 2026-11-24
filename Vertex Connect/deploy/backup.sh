#!/usr/bin/env bash
# Run with a MySQL client defaults file (0600) containing a dedicated backup user's credentials.
set -euo pipefail
umask 077
: "${VC_BACKUP_DIR:?set private backup directory}"
: "${VC_MYSQL_DEFAULTS:?set path to private MySQL defaults file}"
: "${VC_DB_NAME:?set database name}"
mkdir -p "$VC_BACKUP_DIR"
stamp=$(date -u +%Y%m%dT%H%M%SZ)
file="$VC_BACKUP_DIR/vertex-connect-$stamp.sql.gz"
trap 'rm -f "$file.tmp"' EXIT
mysqldump --defaults-extra-file="$VC_MYSQL_DEFAULTS" --single-transaction --no-tablespaces "$VC_DB_NAME" vc_settings vc_chats vc_messages vc_events vc_sync_runs vc_operators vc_notification_devices vc_notification_receipts | gzip -c > "$file.tmp"
gzip -t "$file.tmp"
mv "$file.tmp" "$file"
sha256sum "$file" > "$file.sha256"
printf 'Backup created: %s\n' "$file"
