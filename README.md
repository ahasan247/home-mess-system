# Home Mess System

Mobile-first private household accounting using **Laravel 13, MySQL, Blade and Vanilla JavaScript**.

Core capabilities: secure Admin/Member login, shared Lunch/Dinner menus, guest half-weight meals,
Bazar and automatic credits, Common Bazar Fund, signed monthly Meal balances,
private House Billing, Development Fund, month closing, final member settlements,
and permission-filtered PDF/Excel reports.

## Architecture

- DB facade / Query Builder; no Eloquent models or service/repository layer.
- No Laravel schema migrations. Versioned SQL: database/sql/001_initial_schema.sql.
- Existing 20-table MySQL structure. Never wipe financial history.
- Static CSS/JS; no Vite/Node build required for the app.
- PWA installation supported with HTTPS; no offline writes or private HTML cache.

## Local setup — Windows WAMP

1. Select PHP 8.3+ and a compatible MySQL/MariaDB server.
2. Clone repository branch ahasan or switch an existing checkout to it.
3. Install PHP dependencies with Composer.
4. Copy .env.example to .env and enter your local DB credentials.
5. Only when APP_KEY is blank, run: php artisan key:generate
6. Only for a **brand-new empty DB**, import database/sql/001_initial_schema.sql.
   Existing Home Mess database? Do **NOT** reimport it.
7. Only if there is no Admin account: php artisan mess:create-admin
8. Access http://localhost/home-mess-system/ with WAMP root rewrite enabled.

The local root index.php/.htaccess is a WAMP folder convenience; production must
point its website document root directly to Laravel public/.

## Runbooks

- [alwaysdata deployment](docs/DEPLOYMENT_ALWAYSDATA.md)
- [database backup / safe restore](docs/BACKUP_RESTORE.md)
- [installing the PWA](docs/PWA_INSTALL.md)

Useful operational commands:

~~~bash
php scripts/backup-db.php
php scripts/restore-db.php /private/backup.sql.gz --confirm-empty-db=NAME_OF_EMPTY_DB
bash scripts/deploy.sh
~~~

**Security**: Commit no .env, SQL data dump, Admin credentials or private member data.
Backups are not automatically retained for twelve months: keep your own offsite copies.
Existing framework example test files were not modified or executed during this implementation.
