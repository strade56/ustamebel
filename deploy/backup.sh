#!/bin/sh
# Zaxira (ARCH-24): baza har soatda, yuklangan fayllar kuniga bir marta. `backup` konteyneri ichida ishlaydi.
#   sh /backup.sh        — hozir bitta zaxira
#   sh /backup.sh loop   — doimiy (compose shuni ishlatadi)
# shortcut: fayllar har kuni to‘liq arxivlanadi, hajm o‘nlab GB ga yetsa restic/rclone sync ga o‘tish kerak
set -eu
umask 077
export PGHOST=pgsql PGUSER="$POSTGRES_USER" PGPASSWORD="$POSTGRES_PASSWORD" PGDATABASE="$POSTGRES_DB"

if [ "${1:-}" = loop ]; then
    while :; do
        # Alohida jarayon: xato bo‘lsa sikl to‘xtamaydi, belgi eskiradi va system:check xabar beradi
        if sh /backup.sh; then sleep 3600; else echo "ZAXIRA XATO, 5 daqiqadan keyin qayta" >&2; sleep 300; fi
    done
fi

mkdir -p /backups/db /backups/files
chmod 755 /backups # belgini scheduler (www-data) ko‘radi; db/ va files/ yopiq
tmp="/backups/.tmp.$$"

# Avval baza, keyin fayllar: bazada bor fayl arxivda ham bo‘ladi
pg_dump -Fc -f "$tmp"
pg_restore -f /dev/null "$tmp" # to‘liq o‘qib chiqadi: uzilgan yoki buzilgan dump shu yerda yiqiladi
dump="/backups/db/$(date -u +%Y%m%dT%H%M%SZ).dump"
mv "$tmp" "$dump"

files="/backups/files/$(date -u +%Y%m%d).tar.gz"
if [ ! -f "$files" ]; then
    tar -czf "$tmp" -C /storage app
    gzip -t "$tmp"
    mv "$tmp" "$files"
fi

# Eskilari faqat yangisi muvaffaqiyatli bo‘lgandan keyin o‘chadi: baza 14 kun, fayllar 7 kun
find /backups/db -name '*.dump' -mtime +14 -delete
find /backups/files -name '*.tar.gz' -mtime +7 -delete
find /backups -maxdepth 1 -name '.tmp.*' -mmin +180 -delete
touch /backups/last-success
chmod 644 /backups/last-success
echo "zaxira tayyor: $dump, $files"
