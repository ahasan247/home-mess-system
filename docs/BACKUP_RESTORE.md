# Secure database backup / restore

Home Mess uses financial ledgers and must preserve every month.

## Backup database — no migrations, no data changes

From the repository root:

~~~bash
php scripts/backup-db.php
~~~

It reads the private .env, uses a protected temporary MySQL credentials file,
runs mysqldump with --single-transaction and writes a timestamped compressed
archive inside storage/app/private/db-backups (outside the public document root).

An optional private backup directory may be supplied as the first argument.

Requires: Composer dependencies, PHP CLI with proc_open and zlib, and
mysqldump/mariadb-dump executable.

On Windows/WAMP if mysqldump is not on PATH:

~~~powershell
$env:MYSQLDUMP_BIN="C:\wamp64\bin\mysql\YOUR_VERSION\bin\mysqldump.exe"
php scripts/backup-db.php
~~~

Keep your archives away from public/, GitHub, email, and public file sharing.

## Restore — only into a NEW EMPTY database

1. Provision a fresh database with zero tables/views.
2. Update the local/private .env to that database.
3. Transfer the .sql.gz backup privately outside public/.
4. Supply its path and exact database name:

~~~bash
php scripts/restore-db.php /private/home-mess-20270131.sql.gz --confirm-empty-db=EMPTY_DB_NAME
~~~

Before importing, the script checks information_schema.tables and refuses
nonempty databases. It never deletes/overwrites the original database.
If a restore fails midway, discard that new recovery database and retry using
another empty database; do not modify the live accounting database.

After the import, keep the restored APP_KEY (from a separate secure secret
backup), and verify the recovered accounts and month-end balances manually
before switching the site.

## Backup retention

alwaysdata Free provider-managed daily backups have a **rolling three-day**
retention: https://help.alwaysdata.com/en/docs/web-hosting/backups/

Suggested operational practice: offsite encrypted copies at least weekly,
a monthly archive for 12+ months, and recent daily backups when entries are
frequent. Monitor the 1 GB Free-plan storage quota. Hosting-provider backups
should never be the only copy of a financial ledger.

A backup is not a license to run destructive SQL on production.
