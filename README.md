# WarePro WMS

Warehouse management for the Rudy Project pilot at 88 Prestige Brands.
The plan and its review are in `../docs/warepro-review.md`.

Stack: Laravel 13 (PHP 8.4), MariaDB, Redis (cache, sessions, queues via Horizon),
Vue 3 + Vuetify 4 single-page app, installable as a PWA.

## Local setup

```sh
composer install
npm install
cp .env.example .env        # then fill in DB_USERNAME / DB_PASSWORD
php artisan key:generate
php artisan migrate --seed  # demo customer and a sign-in user (see DatabaseSeeder)
npm run build
php artisan serve           # http://localhost:8000
```

For frontend work, run `npm run dev` alongside `php artisan serve`.
Run queues with `php artisan horizon`.

## Tests

```sh
./vendor/bin/pest
```

Tests use in-memory SQLite, so they never touch a MariaDB schema.

## Multi-customer data

Every table holding a customer's data starts with `$table->forCustomer()` in its migration,
and its model uses `App\Models\Concerns\BelongsToCustomer`. That scope:

- limits every query to the signed-in user's customer;
- stamps new rows with that customer and refuses to save a row under another;
- throws `MissingCustomerContext` if customer data is touched with no customer set
  (in jobs and commands, wrap work in `app(CurrentCustomer::class)->runAs($id, ...)`).

MariaDB has no row-level security, so this scope is the only isolation layer.
`tests/Arch/ArchitectureTest.php` fails if a model in `App\Models` skips it, and
`tests/Feature/Tenancy/CustomerIsolationTest.php` checks it end to end.

## Access and audit

- Permissions are defined in `App\Enums\Permission` (a permission exists because code checks it);
  `warepro:sync-permissions` writes new ones to the database. Roles, and which permissions each
  role holds, are per-customer data edited on the Roles screen. Code checks permissions, never role names.
- Approval rules (who approves each action, auto-approve limits, time limits) are per-customer data.
  `App\Support\Approvals\ApprovalEngine` applies them, refuses an action with no active rule, and
  enforces separation of duties.
- `audit_logs` is append-only: the model refuses edits and a MariaDB trigger blocks `UPDATE`/`DELETE`.
- The stock ledger design for review is in `../docs/stock-ledger-design.md`.

## PWA

`vite-plugin-pwa` builds `sw.js` and `manifest.webmanifest` into `public/build/`;
`routes/web.php` serves both from the site root so the worker controls every page.
App files are precached; API responses are never cached, so stock figures stay live.
New versions are offered with a "Reload" prompt rather than applied mid-task.

## Production

```sh
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan warepro:sync-permissions  # adds new permissions from the code catalog
php artisan optimize        # caches config, routes, views and events
php artisan horizon:terminate  # after deploy, so workers load the new code
```

Server: enable OPcache (with `opcache.validate_timestamps=0` in production) and serve over HTTPS,
which browsers require for service workers and camera scanning on anything but localhost.
`Model::shouldBeStrict()` (lazy-loading and attribute checks) is on everywhere except production.
