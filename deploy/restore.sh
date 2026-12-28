#!/bin/sh
# Dumpni YANGI bazaga tiklaydi, ishlayotgan bazaga tegmaydi (deploy/README.md, "Tiklash").
#   sh /restore.sh [dump fayli]   — fayl berilmasa eng yangisi
set -eu
export PGHOST=pgsql PGUSER="$POSTGRES_USER" PGPASSWORD="$POSTGRES_PASSWORD"

dump=${1:-$(ls /backups/db/*.dump | tail -n 1)}
new="restore_$(date -u +%Y%m%d_%H%M%S)"
createdb "$new"
if ! pg_restore --single-transaction --no-owner -d "$new" "$dump"; then
    echo "TIKLANMADI: $dump (bo‘sh baza qoldi: $new)" >&2
    exit 1
fi
psql -d "$new" -Atc "select 'users', count(*) from users union all select 'orders', count(*) from orders union all select 'ledger_entries', count(*) from ledger_entries"
echo "Tiklangan baza: $new ($dump)"
