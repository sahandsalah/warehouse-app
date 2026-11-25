# Backup and restore

## What is backed up, and when

Every night at **02:00 Baghdad time** the scheduler runs `php artisan warehouse:backup`. That needs the one cron
line from [DEPLOY.md](DEPLOY.md) step 9.

| What | Where (inside `BACKUP_PATH`) | Kept |
|---|---|---|
| The whole database (users, transactions, stock, audit log…) | `database/warehouse-YYYYmmdd-HHMMSS.sql.gz` | newest `BACKUP_KEEP_DAYS` (default 30) |
| Receipt photos | `receipts/YYYY/MM/*.jpg` (a mirror) | all; only new photos are copied each night |

- `BACKUP_PATH` defaults to `storage/app/backups`. On the server use `/var/backups/warehouse`.
- Each backup is recorded in the audit log as "Daily backup made", with the file size and the number of new photos.
  If a backup fails, it goes to `storage/logs/laravel.log` and the command exits with an error.
- Run a backup by hand at any time: `php artisan warehouse:backup`. Do this before every update.

> **Keep a copy off the server.** A backup on the same machine doesn't help if the machine is lost.
> Once a week, at least, copy `BACKUP_PATH` somewhere else, for example:
> `rsync -a /var/backups/warehouse/ user@other-machine:/backups/warehouse/`,
> or download it with WinSCP to an office PC or USB drive.

## How to check a backup is good (do this once a month)

```bash
ls -lh /var/backups/warehouse/database | tail -3      # a new file every day, size not 0
gunzip -t /var/backups/warehouse/database/<newest>.sql.gz && echo "file OK"
```

## Restore

Restoring **replaces** the current data with the backup's. First take a backup of the current state, even a broken one.

```bash
cd /var/www/warehouse
sudo -u www-data php artisan warehouse:backup        # safety copy of "now"
php artisan down                                      # users see a maintenance page
```

### 1. Database

```bash
mysql -u root -p -e "DROP DATABASE warehouse; CREATE DATABASE warehouse CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES ON warehouse.* TO 'warehouse'@'localhost';"
gunzip -c /var/backups/warehouse/database/warehouse-YYYYmmdd-HHMMSS.sql.gz | mysql -u root -p warehouse
php artisan migrate --force        # only if the code is newer than the backup
```

### 2. Receipt photos

```bash
rsync -a /var/backups/warehouse/receipts/ /var/www/warehouse/storage/app/private/receipts/
chown -R www-data:www-data /var/www/warehouse/storage/app/private/receipts
```

The mirror can hold extra photos, for example from drafts deleted later. That's harmless: the database only
points to the photos it needs.

### 3. Back online

```bash
sudo -u www-data php artisan config:cache
php artisan up
```

Log in, open **Stock** and a few **transactions with photos**, and check that the numbers and photos are there.

## Restore on the office PC (Windows / XAMPP)

PowerShell, in the project folder. Use 7-Zip or similar to unpack the `.sql.gz` to `.sql` first.

```powershell
C:\xampp\mysql\bin\mysql.exe -uroot -e "DROP DATABASE IF EXISTS warehouse_app; CREATE DATABASE warehouse_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content warehouse-YYYYmmdd-HHMMSS.sql -Raw | C:\xampp\mysql\bin\mysql.exe -uroot warehouse_app
```

Then copy the `receipts` folder to `storage\app\private\receipts`.

## Tested

During Phase 6, a backup was taken from a copy of the real data and restored into an empty database. Every table
had the same number of rows, and the transaction lines had an identical checksum. The only difference was the
"backup made" audit entry itself, which is written after the dump.
