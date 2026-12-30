# Home Mess System

Mobile-first private household accounting using **Laravel 13, MySQL, Blade and Vanilla JavaScript**.

Core capabilities: secure permanent Admin / Member login and a rotating Mess Manager, shared Lunch/Dinner menus, guest half-weight meals,
Bazar and automatic credits, Common Bazar Fund, signed monthly Meal balances,
private House Billing, Development Fund, month closing, final member settlements,
and permission-filtered PDF/Excel reports.

## Architecture

- DB facade / Query Builder; no Eloquent models or service/repository layer.
- No Laravel schema migrations. Versioned SQL: database/sql/001_initial_schema.sql for new databases; database/sql/002_separate_manager.sql for existing installations.
- 21-table MySQL structure. Never wipe financial history.
- Static CSS/JS; no Vite/Node build required for the app.
- PWA installation supported with HTTPS; no offline writes or private HTML cache.

## Local setup — Windows WAMP

1. Select PHP 8.3+ and a compatible MySQL/MariaDB server.
2. Clone repository branch ahasan or switch an existing checkout to it.
3. Install PHP dependencies with Composer.
4. Copy .env.example to .env and enter your local DB credentials.
5. Only when APP_KEY is blank, run: php artisan key:generate
6. Only for a **brand-new empty DB**, import database/sql/001_initial_schema.sql.
   Existing Home Mess database? Do **NOT** reimport it; follow the Manager upgrade below.
7. Only if there is no Admin account: php artisan mess:create-admin
8. Access http://localhost/home-mess-system/ with WAMP root rewrite enabled.

The local root index.php/.htaccess is a WAMP folder convenience; production must
point its website document root directly to Laravel public/.

## Manager permissions and upgrade

- Admin: permanent owner; member configuration, menu catalog/weights, House Billing, Development Fund administration, opening balances, closing/reopening and exit settlements. Admin also retains normal operational access.
- Current Mess Manager: daily Meal and Bazar operations (including common-fund shopping), member deposits and open-month meal recalculation. No access to admin-only configuration or another member's private House account.
- Active member: existing daily Meal entry and own Bazar entry/edit using member money, with existing read access. Any active member can claim the singleton manager assignment without changing the Admin role.
- Manager handover/claim changes only the manager assignment, and is audited.

**Existing database upgrade:** During a maintenance window, back up the DB and prevent application traffic while updating. Open database/sql/002_separate_manager.sql, replace the placeholder with the confirmed permanent owner's existing active username, and execute it in the existing DB using phpMyAdmin. Confirm the result is OK and verify the owner is the sole admin. The script preserves the legacy active manager as the initial assignment. Do not import 001 on an existing DB. Deploy all changed PHP/Blade files together (including bootstrap/app.php and the new middleware), then clear the application's route and view caches before reopening. Do not run an old deployment that changes users.role after this upgrade.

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
