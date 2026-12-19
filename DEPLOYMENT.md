# Deploying WarePro

## Every update

From the app folder on the server:

```
./deploy.sh
```

It pulls the code, installs packages without development tools, builds the screens, applies database
changes, caches settings, routes and views, and restarts the background workers. The site shows a short
maintenance page while it runs.

## One-time server setup

These belong to the server rather than the code, so the hosting provider or server admin sets them once.

### 1. PHP OPcache (the biggest speed gain)

In the PHP-FPM `php.ini` (often `/etc/php/8.4/fpm/conf.d/10-opcache.ini`):

```
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0
```

With `validate_timestamps=0`, PHP does not notice new code on its own: restart PHP-FPM after each
deploy (`sudo systemctl reload php8.4-fpm`), or add that line to the end of `deploy.sh`.

### 2. Web server compression and caching

Nginx, inside the site's `server { }` block:

```
gzip on;
gzip_types text/css application/javascript application/json image/svg+xml application/manifest+json;

# Built files carry a content hash in their name, so browsers may keep them for a year.
location /build/assets/ {
    expires 1y;
    add_header Cache-Control "public, immutable";
}
```

Excel exports of a whole warehouse can take up to two minutes, so let PHP answer that long
(inside the `location ~ \.php$` block):

```
fastcgi_read_timeout 120s;
```

Do not add long caching for `/sw.js` or `/manifest.webmanifest`; the app serves those itself with
no-cache so updates reach installed apps.

### 3. Background workers (Horizon)

Queued work runs in Horizon. Keep it running with Supervisor, e.g. `/etc/supervisor/conf.d/warepro-horizon.conf`:

```
[program:warepro-horizon]
command=php /path/to/app/artisan horizon
user=the-site-user
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/path/to/app/storage/logs/horizon.log
```

Then `sudo supervisorctl reread && sudo supervisorctl update`.

### 4. Scheduled tasks

The nightly ledger check (which emails each company's settings managers if it fails) and the
15-minute overdue-approval reminder run from Laravel's scheduler. Add to the site user's crontab (`crontab -e`):

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

### 5. `.env` for production

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://wms.bizlabitsolutions.com
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SCHEDULE_TIMEZONE=Asia/Manila
```

`SCHEDULE_TIMEZONE` makes the scheduled times above local time; without it they are UTC, so
the 02:15 ledger check would run at 10:15 in Manila.

Emails (approval waiting, approved or rejected, stock dispatched, ledger check failed) are queued,
so they go out only while Horizon runs. They need a mail account, for example Brevo's SMTP relay:

```
MAIL_MAILER=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=your-brevo-login
MAIL_PASSWORD=your-brevo-smtp-key
MAIL_FROM_ADDRESS=wms@bizlabitsolutions.com
MAIL_FROM_NAME=WarePro
```

The sender address must be verified in Brevo. Each company can turn workflow emails off in
Settings; the ledger alert is always sent.

Leave `SANCTUM_STATEFUL_DOMAINS` unset (or set it to the site's domain), or sign-in fails with
"Unauthenticated."
