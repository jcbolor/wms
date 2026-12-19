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

## What's in the pilot

| Area | Screens |
| --- | --- |
| Overview | Dashboard (work waiting per stage), Approvals inbox, Reports with Excel export |
| Inbound | Receiving (count, blind independent check, QC rejects to quarantine), Put-away by scanning the bin |
| Inventory | Bin transfers, Adjustments and status changes, blind Cycle counts with recount |
| Outbound | Stock requests: approval, bin allocation (FIFO or FEFO), pick list, packing with blind verification, dispatch, proof of delivery; Returns with disposition |
| Master data | Products & SKUs with pack levels and barcodes, Warehouses & bins, Excel import (SKUs, bins, opening balances) |
| Administration | Users, Roles & permissions, Approval rules, Audit log, Settings (operations, units, stores, reasons) |

Every stock change goes through `App\Support\Stock\StockPoster` into the append-only ledger
(see `../docs/stock-ledger-design.md`). Every request that needs approval implements
`App\Contracts\Approvable` and goes through `App\Support\Approvals\ApprovalWorkflow`;
an action with no active approval rule is refused.

Handheld scanners work in keyboard mode: scan fields resolve pack barcodes, SKU codes and bin codes
through `/api/scan`. On phones, the camera button in a scan field reads barcodes too (HTTPS only).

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

## Production server

Everything below runs on the server, from the app folder:

```sh
cd ~/htdocs/wms.bizlabitsolutions.com
```

### Quick reference

| When | Command |
| --- | --- |
| Every update after new code is pushed | `./deploy.sh` |
| Create the accounts and approval rules (safe to run again) | `php artisan db:seed --force` |
| **Demo:** accounts, approval rules and demo data in one go | `php artisan db:seed --class=DemoSeeder --force` |
| Clear all stock and data (before go-live, or to redo the demo) | `php artisan warepro:reset-data` |
| Turn on phone notifications (once) | `php artisan webpush:vapid` then `./deploy.sh` |
| Add or reset an administrator | `php artisan warepro:create-admin` |
| Check that stock figures add up | `php artisan warepro:verify-ledger` |
| Rebuild stock figures if the check reports drift | `php artisan warepro:rebuild-balances` |
| See the app's settings at a glance | `php artisan about` |

To redo the demo: `php artisan warepro:reset-data`, then `php artisan db:seed --class=DemoSeeder --force`.

On production the app refuses `migrate:fresh`, `migrate:refresh`, `migrate:reset`,
`migrate:rollback` and `db:wipe` on purpose, so the live database can't be wiped by accident.
Use `warepro:reset-data` instead: it keeps accounts, roles, approval rules, settings and the audit log.

### Every update

```sh
./deploy.sh
```

It shows a short maintenance page, pulls the code, installs packages, builds the screens, applies
database changes, caches settings and restarts the background workers. If a step fails, it stops and
the site comes back on the previous code.

### First-time setup (once)

1. **Settings file.** Copy `.env.example` to `.env` and set at least:

   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://wms.bizlabitsolutions.com
   DB_DATABASE=...
   DB_USERNAME=...
   DB_PASSWORD=...
   SCHEDULE_TIMEZONE=Asia/Manila
   ```

   Then run `php artisan key:generate` (first time only: it signs people out if run again).
   Leave `SANCTUM_STATEFUL_DOMAINS` unset, or sign-in fails with "Unauthenticated."
   `SCHEDULE_TIMEZONE` makes the nightly tasks run at night Manila time instead of UTC.

2. **Install:** `./deploy.sh`

3. **Accounts and approval rules:** `php artisan db:seed --force` creates the company, its roles, five
   team accounts (each with the password `password`) and a starter approval rule for every action
   (Warehouse Manager approves; change them on the Approval rules page). For a demo, use
   `php artisan db:seed --class=DemoSeeder --force` instead: the same, plus demo data.
   Change the passwords before real use (each person can, under their name at the top right →
   Change password).

   | Account | Role |
   | --- | --- |
   | admin@warepro.com | Administrator |
   | manager@warepro.com | Warehouse Manager |
   | leader@warepro.com | Team Leader |
   | staff@warepro.com | Warehouse Staff |
   | requestor@warepro.com | Requestor |

   Running it again is safe: existing accounts keep their passwords and existing rules are not changed.

4. **Scheduled tasks.** In CloudPanel: the site → **Cron Jobs** → **Add Cron Job**, schedule
   `* * * * *` (every minute), command:

   ```
   cd /home/bizlabitsolutions-wms/htdocs/wms.bizlabitsolutions.com && /usr/bin/php8.4 artisan schedule:run >> /dev/null 2>&1
   ```

   It runs the nightly ledger check (02:15) and the 15-minute overdue-approval reminders. Keep it at
   every minute: the scheduler decides itself what is due.

5. **Background worker (Horizon).** Emails and phone notifications are sent by Horizon. Add a second
   cron job, also `* * * * *`:

   ```
   cd /home/bizlabitsolutions-wms/htdocs/wms.bizlabitsolutions.com && flock -n storage/framework/horizon.lock /usr/bin/php8.4 artisan horizon >> storage/logs/horizon.log 2>&1
   ```

   Every minute it starts Horizon if it is not running; `flock` makes sure there is never a second copy.
   So Horizon comes back by itself after a crash, a server reboot, or `./deploy.sh` (which restarts it
   to load new code). No sudo needed. A minute after saving, check it:

   ```sh
   php artisan horizon:status   # should say: Horizon is running
   ```

   Both commands must start with `cd`, with `/usr/bin/php8.4` right before `artisan`. If Horizon stays
   inactive, `tail -20 storage/logs/horizon.log` shows why.

6. **Web server: let the app serve its service worker (required).** CloudPanel's nginx answers every
   `.js` address itself, so `/sw.js` (which the app builds and serves) gets a 404, and the installable
   app, its offline cache, update prompts and **push notifications** cannot work. In CloudPanel: the site
   → **Vhost**, and inside the `server { }` block for port 443 add:

   ```nginx
   location = /sw.js {
       rewrite ^ /index.php last;
   }
   location = /push-handler.js {
       expires off;
       add_header Cache-Control "no-cache";
   }
   ```

   Save, then check it from any computer:

   ```sh
   curl -sI https://wms.bizlabitsolutions.com/sw.js | head -3   # must show 200 and application/javascript
   ```

   Phones that opened WarePro before this pick it up after the app is closed and reopened.

7. **Speed (server admin, once).** PHP OPcache, in the PHP-FPM `php.ini`:

   ```
   opcache.enable=1
   opcache.memory_consumption=256
   opcache.interned_strings_buffer=32
   opcache.max_accelerated_files=20000
   opcache.validate_timestamps=0
   ```

   With `validate_timestamps=0`, reload PHP-FPM after each deploy (`sudo systemctl reload php8.4-fpm`).
   In the Nginx `server { }` block:

   ```
   gzip on;
   gzip_types text/css application/javascript application/json image/svg+xml application/manifest+json;

   location /build/assets/ {
       expires 1y;
       add_header Cache-Control "public, immutable";
   }
   ```

   and inside `location ~ \.php$`: `fastcgi_read_timeout 120s;` (large Excel exports take up to two minutes).
   Do not add long caching for `/sw.js` or `/manifest.webmanifest`. HTTPS is required for the installable
   app and for camera scanning.

### Demo data

```sh
php artisan db:seed --class=DemoSeeder --force
```

This creates any missing accounts and approval rules, then the demo data. It only adds demo data to a
company with no stock yet, so if there is any, run `php artisan warepro:reset-data` first. If the
accounts and rules already exist, `php artisan warepro:demo-data` adds just the demo data.

Fills the company with a month of believable activity: a Manila warehouse with 36 bins, 6 stores,
3 suppliers, 23 Rudy Project SKUs with stock and costs, deliveries, store orders through delivery
(one short delivery settled and resent), transfers, an adjustment, a cycle count and a return. It is
built through the app's own screens' logic, signed in as the team accounts, so reports, dashboards
and the audit log look like real use. Each account then has work waiting today:

| Sign in as | Waiting for them |
| --- | --- |
| manager@warepro.com | approvals: a store order, a damage adjustment, a transfer, a return |
| leader@warepro.com | a delivery to recount, a box to verify, a cycle count |
| staff@warepro.com | a delivery to count, stock on the dock to put away, an order to pick, a cycle count |
| requestor@warepro.com | a delivery to confirm, an order waiting for stock |
| admin@warepro.com | everything, plus reports and settings |

`warepro:demo-data` needs the team accounts and approval rules (step 3) and only runs on a company
with no stock yet. Workflow emails are not sent while it runs.

### Going live: clear the demo data

```sh
php artisan warepro:reset-data
```

Permanently deletes the company's stock, documents, products, warehouses, bins, stores and
suppliers, so real work starts on a clean slate. It asks you to type the company code (88PB) first.
Accounts, roles, approval rules, settings and the audit log are kept, and document numbers start
again at 1 (with the prefixes set in Settings). To keep products, warehouses, bins, stores and suppliers and clear only stock and
documents, add `--keep-master-data`.

Then load the real master data under Master data → Import (SKUs, bins, opening balances).
To redo a demo: `warepro:reset-data`, then `warepro:demo-data`.

The stock ledger normally refuses deletes; this command lifts that lock only while it deletes and
always puts it back, then runs the ledger check.

### Phone and desktop notifications (push)

Free, with no third-party account: the browser's own push service delivers them. Set up once:

```sh
php artisan webpush:vapid
./deploy.sh
```

It also needs the web server step for `/sw.js` (step 6). The first command writes
`VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY` into `.env`. Run it **only once**:
new keys disconnect every device that already turned notifications on. Back up those two lines with
the rest of `.env`. Pushes are sent by Horizon (step 5), like emails.

WarePro offers notifications right after each sign-in, and the first time the installed app is
opened; "Turn on" then shows the browser's own question. People can also switch them on or off any
time: their name at the top right → **Turn on notifications**.
The sign-in screen has an **Install WarePro on this device** button where installing is possible. On iPhone and iPad, first install WarePro to the home screen
(Safari → Share → Add to Home Screen, iOS 16.4 or newer), then turn it on from the installed app.
Signing out turns notifications off on that device.

What gets pushed, only to people whose role does that work, and never to the person who did the
previous step:

- approvals waiting, overdue, approved or rejected, stock on its way, ledger check failed
  (the same events as the emails, sent whether or not email is set up);
- floor work: a delivery to count or recount, stock on the dock to put away, a transfer to carry
  out, a request to pick, pack or dispatch, a box to verify, a count or recount, a return to decide.

Tapping a notification opens the page to act on.

### Email (Brevo)

Until mail is set up, emails are only written to `storage/logs/laravel.log`. To send through Brevo's
SMTP relay, set in `.env` (the sender must be verified in Brevo):

```
MAIL_MAILER=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=your-brevo-smtp-login
MAIL_PASSWORD=your-brevo-smtp-key
MAIL_FROM_ADDRESS=wms@bizlabitsolutions.com
MAIL_FROM_NAME=WarePro
```

then `php artisan config:cache && php artisan horizon:terminate`. Emails go to approvers when
something waits for them, to requesters when their request is decided or dispatched, to the
escalation role when an approval is overdue, and to settings managers if the nightly ledger check
fails. A company can turn workflow emails off under Settings.

### Accounts and checks

- `php artisan warepro:create-admin` adds an administrator, or resets one's password. The password is
  typed at the prompt.
- `php artisan warepro:verify-ledger` checks every stock movement balances and every stock figure
  matches the ledger. If it reports drift, `php artisan warepro:rebuild-balances` recalculates the figures.
- Errors are logged in `storage/logs/laravel.log`. `php artisan horizon:status` shows whether the
  background worker runs; `php artisan queue:failed` lists emails that failed to send.

`Model::shouldBeStrict()` (lazy-loading and attribute checks) is on everywhere except production.
