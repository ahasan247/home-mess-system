# alwaysdata Free deployment — Home Mess System

## Hosting requirements

This guide is for personal use on alwaysdata Free. The official plan provides
a *.alwaysdata.net address, SSH, PHP, MariaDB/MySQL, approximately 1 GB disk and
256 MB RAM. Confirm limits in the panel before use. Its automatic daily backups
have only **three days' retention** on the Free plan.

Official references:

- https://www.alwaysdata.com/en/
- https://help.alwaysdata.com/en/docs/web-hosting/sites/add-a-site/
- https://help.alwaysdata.com/en/docs/web-hosting/languages/php/configuration/
- https://help.alwaysdata.com/en/docs/web-hosting/databases/mariadb/
- https://help.alwaysdata.com/en/docs/web-hosting/backups/

## Step 1 — Hosting and database

1. Open an alwaysdata Free account and configure an SSH/SFTP user.
2. Set environment PHP version to **8.3 or newer**, for both site and SSH CLI.
3. Ensure required PHP extensions: pdo_mysql, mbstring, openssl, xml, curl, zip, fileinfo.
4. Create a MariaDB/MySQL database and user. Record real host, name and password privately.
5. Avoid background queue workers, Node builds and unnecessary cron jobs on this small Free plan.

## Step 2 — Repository and Composer

From the SSH terminal (use the exact SSH host shown in the alwaysdata panel):

~~~bash
ssh YOUR_ACCOUNT@ssh-YOUR_ACCOUNT.alwaysdata.net
cd ~
git clone --branch ahasan git@github.com:ahasan247/home-mess-system.git
cd home-mess-system
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
cp .env.production.example .env
~~~

Use a **read-only GitHub deploy key** when the repository is Private.
Never switch repository visibility to Public just to deploy finance code.

Edit .env with actual values, not placeholder strings. The production template
already sets APP_DEBUG=false, APP_ENV=production, SESSION_SECURE_COOKIE=true,
file session/cache and sync queue. Use:

- APP_URL=https://YOUR_ACCOUNT.alwaysdata.net
- DB_CONNECTION=mysql
- DB_HOST=mysql-YOUR_ACCOUNT.alwaysdata.net (confirm actual host)
- DB_DATABASE=your real database
- DB_USERNAME=your real database user
- DB_PASSWORD=your real private password
- APP_TIMEZONE=Asia/Dhaka

Generate an APP_KEY **only once on initial setup**, before real encrypted data:

~~~bash
php artisan key:generate
chmod -R u+rwX storage bootstrap/cache
~~~

Do not rotate a live APP_KEY casually; preserve it securely in a separate secret backup.

## Step 3 — Schema/data: select ONE deployment path

**Path A — brand-new empty database:** import the sanitized, versioned SQL:

~~~bash
mysql -h YOUR_DB_HOST -u YOUR_DB_USER -p YOUR_DB_NAME < database/sql/001_initial_schema.sql
php artisan mess:create-admin
~~~

The script creates twenty tables, default menu items and January 2027, but no users,
password hashes, financial transactions or balances.

**Path B — retain your real local data:** back up the existing local home_mess database:

~~~powershell
php scripts/backup-db.php
~~~

Transfer the generated .sql.gz privately to alwaysdata and set .env to a NEW EMPTY
remote database. Restore with:

~~~bash
php scripts/restore-db.php /private/your-backup.sql.gz --confirm-empty-db=YOUR_REAL_DB_NAME
~~~

This restores the existing Admin and records as well; do not create a second Admin.
The restore **refuses any non-empty target database**.

Never run migrations, db:wipe, migrate:fresh or import initial schema into a
database that already contains financial records.

## Step 4 — Secure PHP document root

In the alwaysdata Admin Panel, go to **Web → Sites**, add/edit a PHP site and set
the **site root directory** to:

~~~text
/home/YOUR_ACCOUNT/home-mess-system/public
~~~

Do not point the production document root to /home/YOUR_ACCOUNT/home-mess-system.
The correct public/index.php is part of the repository. Private .env, vendor/,
storage/, SQL files and backups must never be web-accessible.

Choose the HTTPS site URL (an alwaysdata.net address on the Free plan).
Do not use plain HTTP on a phone: PWA installation requires HTTPS.

## Step 5 — Finish initial setup

~~~bash
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
~~~

Open https://YOUR_ACCOUNT.alwaysdata.net/ and sign in with the Admin account.
The app uses Blade and plain JavaScript; no npm install, Node server or Vite build
is needed to serve these screens.

## Step 6 — Manual safe code updates

~~~bash
cd ~/home-mess-system
bash scripts/deploy.sh
~~~

This makes a database dump **before** going into maintenance, fast-forwards the
ahasan branch, refreshes production dependencies and Laravel caches, then exits
maintenance mode. It does not run tests or migrations.

If the PHP or database CLI is unavailable on hosting, resolve that requirement
before relying on the automatic backup/deploy script; use the hosting panel
for backups as a fallback.

## Security, retention, rollback

- Do not commit .env, backups, credentials, receipts or hashed-password dumps.
- Keep APP_DEBUG=false and HTTPS cookies secure.
- Keep an off-site encrypted backup collection with periodic recovery checks.
- Host-managed Free backups are NOT twelve-month archives (only three days).
- When rolling back code, save another backup and use a reviewed previous Git
  commit. NEVER blindly restore old database state over newer financial postings.
- If schema changes are ever needed, create reviewed, versioned SQL patches only.

See BACKUP_RESTORE.md and PWA_INSTALL.md.
