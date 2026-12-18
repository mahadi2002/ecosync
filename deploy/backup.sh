#!/usr/bin/env bash
# Nightly database backup (CR-001): a compressed dump kept 14 days on the VM. Copy them off the
# VM too (Oracle Object Storage, Always Free): see site/SERVER.md, "Backups".
set -euo pipefail
OUT=/var/backups/ecosync
mkdir -p "$OUT"
mysqldump --single-transaction --routines ecosync | gzip > "$OUT/ecosync-$(date +%F).sql.gz"
find "$OUT" -name 'ecosync-*.sql.gz' -mtime +14 -delete
echo "$(date -Is) backup ok: $(ls -1 "$OUT" | wc -l) files"
