# PostPilot

**Scheduled publishing for Discord & X — built with plain Laravel.**

PostPilot lets you write a post once and have it delivered to Discord channels (via webhooks) and your X account (via the X API) now, once at a future time, or on a recurring interval with an optional random offset. Every delivery attempt is queued, retried, and logged.

No Node.js, no Vite, no front-end build step, and no AI-agent package — just Laravel 13, Blade, SQLite, and Laravel's database queue and scheduler.

---

## Features

- **Accounts** — register, sign in with "remember me", sign out (session-backed, login throttled).
- **Connections**
  - Discord: paste a channel webhook URL. Only official `discord.com` / `discordapp.com` webhook URLs are accepted.
  - X (Twitter): paste an OAuth 2.0 **user-context access token**; tweets are posted to `https://api.x.com/2/tweets`.
  - Credentials are encrypted at rest with `APP_KEY` and shown only as a masked suffix.
  - Connections can be enabled/disabled or removed without breaking existing logs.
- **Composer**
  - Plain-text content with a live character counter; platform limits are enforced before saving (X: 280, Discord: 2000, mixed targets use the strictest limit).
  - Discord embed appearance can be configured per post (optional title, color, HTTPS image URL, footer) with an in-form live preview; Discord receives the same values as a rich embed while X remains plain text.
  - Pick one or more connections.
  - Schedule modes: **Now** (queue immediately once), **Once** (one future time), **Recurring** (every N minutes/hours/days, optional random offset in seconds, optional max runs).
  - Times are entered in the browser's local timezone and converted to UTC for storage.
- **Scheduled delivery**
  - `posts:dispatch` runs every minute, claims due posts inside a locked transaction, creates one delivery per active connection, and advances the schedule.
  - One-time posts are marked `completed` after their run; recurring posts repeat until `max_runs` is reached (or forever when left blank).
  - Paused posts are skipped by the scheduler and can be resumed later (`next_run_at` catches up to "now" if it slipped into the past).
  - "Run now" publishes immediately to active connections without changing the schedule.
- **Queue worker with retries**
  - Each delivery is a queued job (`DeliverPost`): timeout 45s, 3 attempts, backoff of 30s then 180s.
  - Success and failure responses (HTTP status, response body, error message) are stored on the delivery row.
  - After the final failed attempt the delivery is marked `failed`.
  - Jobs abort cleanly if the connection was disabled/removed or the post was paused before processing.
- **Delivery log** — filter by status (`delivered`, `queued`, `failed`) and platform, inspect response bodies and error messages.
- **Design** — neo-brutalist UI adapted from [AOKI Market](https://github.com/gathanega/aokimarket.id) (Bricolage Grotesque + Hanken Grotesk, thick borders, hard offset shadows, dotted paper background, light/dark theme toggle).

---

## How it works

```
Browser (Blade forms)
   │  schedule / run now
   ▼
posts / connections / deliveries  (SQLite)
   ▲
   │ every minute (Laravel scheduler)
posts:dispatch ──► PostRunner ──► creates queued Delivery rows
                                        │
                                        ▼  DeliverPost job (database queue)
                                  queue:work
                                        │
                          ┌─────────────┴─────────────┐
                          ▼                           ▼
                 DiscordPublisher               XPublisher
             POST webhook URL               POST api.x.com/2/tweets
             { embeds, allowed_mentions }  Bearer token + { text }
                          │                           │
                          └──────────► delivery result stored
                                       (delivered / failed / retrying)
```

- **Database**: SQLite (`database/database.sqlite`).
- **Queue**: `database` (jobs table) — a persistent worker is required.
- **Scheduler**: `routes/console.php` schedules `posts:dispatch` every minute with `withoutOverlapping()`.
- **Sessions & cache**: `database`.
- **Timezone**: the app stores and schedules everything in UTC; the compose form converts local time to UTC in the browser.

---

## Requirements

- PHP **8.3+** (tested on 8.4) with `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `curl`, `fileinfo`, `zip`, `bcmath`, `pcntl` (the last two are useful for workers).
- Composer 2.
- No Node.js or npm needed.

---

## Run locally

```powershell
# from the project folder
composer install
Copy-Item .env.example .env        # already present in this workspace
php artisan key:generate
New-Item -ItemType File -Force database\database.sqlite
php artisan migrate
```

Start the app and its two background workers in **three terminals**:

```powershell
# 1) Web server  → http://localhost:8000
php artisan serve

# 2) Queue worker (delivers posts, handles retries)
php artisan queue:work database --tries=3

# 3) Scheduler (ticks every minute and runs posts:dispatch)
php artisan schedule:work
```

Open <http://localhost:8000>, create an account, add a connection, and schedule a post.

> **Tip:** `php artisan schedule:work` is fine for local development. In production use a cron entry calling `schedule:run` every minute (see below).
>
> To process a single pending job without leaving a worker running: `php artisan queue:work database --once`.

### Useful commands

| Command | Purpose |
| --- | --- |
| `php artisan posts:dispatch` | Manually run one scheduler tick. |
| `php artisan schedule:list` | Confirm `posts:dispatch` is scheduled every minute. |
| `php artisan queue:work database --tries=3` | Start the delivery worker. |
| `php artisan queue:restart` | Gracefully restart workers after deploying code. |
| `php artisan migrate:fresh` | Reset the local database. |
| `php artisan test` | Run the test suite (66 tests, in-memory SQLite, HTTP faked). |

### Getting credentials

**Discord webhook**

1. Open your Discord server → *Server Settings → Integrations → Webhooks → New Webhook*.
2. Choose the channel, then *Copy Webhook URL*.
3. Paste it as `https://discord.com/api/webhooks/<id>/<token>` into PostPilot.

The message is posted as JSON `{ "content": "...", "allowed_mentions": { "parse": [] } }` so `@everyone` / role mentions in post text do not ping anyone. Content is limited to 2000 characters.

**X (Twitter) access token**

1. Create an app in the X developer portal with read/write permissions.
2. Generate an **OAuth 2.0 user-context access token** (not an app-only bearer token) for the account that should publish.
3. Paste the token into PostPilot; it is sent as `Authorization: Bearer <token>` to `https://api.x.com/2/tweets` with `{ "text": "..." }`. Content is limited to 280 characters.

Access tokens can expire or be revoked — if that happens, deliveries fail and the API error is shown in the delivery log; add a fresh connection token to recover.

**Local Windows note (cURL error 60):** if a real delivery fails with `cURL error 60: SSL certificate ... unable to get local issuer certificate`, PHP's `curl.cainfo` / `openssl.cafile` in `php.ini` is not pointing at a CA bundle. Download [cacert.pem](https://curl.se/ca/cacert.pem) and set both settings to its full path, then restart the worker. Linux servers and the Docker image do not have this problem.

---

## Deploy online

### Option A — Docker Compose (recommended for a quick VPS deployment)

The repository contains a `Dockerfile`, `deploy/entrypoint.sh`, and `docker-compose.yml` with three services sharing one SQLite volume:

| Service | Command | Role |
| --- | --- | --- |
| `web` | `web` | Runs migrations, serves the app on port 8000 (`php artisan serve`). |
| `worker` | `worker` | Long-running `queue:work database` with retries and backoff. |
| `scheduler` | `scheduler` | Calls `php artisan schedule:run` every 60 seconds. |

```bash
# On the server, inside the project folder
cp .env.example .env
php artisan key:generate --show     # or run key:generate if PHP is installed locally and copy the value

# docker-compose.yml reads APP_KEY and optional APP_URL / APP_PORT from .env
# Required line in .env used by compose:
#   APP_KEY=base64:...
#   APP_URL=https://postpilot.example.com
#   APP_PORT=8000
docker compose up -d --build
docker compose logs -f web
```

Then put a reverse proxy with HTTPS in front of `127.0.0.1:8000` (Caddy, Nginx, or Traefik). For example with Caddy on the host:

```
postpilot.example.com {
    reverse_proxy 127.0.0.1:8000
}
```

Notes:

- The named volumes `postpilot-db` and `postpilot-storage` persist `/var/lib/postpilot/database.sqlite` and `storage/`. Mounting only the data directory (not `database/`) keeps image-bundled migrations visible on later deployments.
- `web` runs `php artisan migrate --force` on every start; `worker` and `scheduler` wait until migrations are available.
- Keep **one** worker process (`worker` service) — SQLite handles a single queue worker well; add a queue service like Redis if you need to scale workers.
- Back up the SQLite volume regularly: `docker run --rm -v postpilot-db:/data -v $(pwd):/backup alpine cp /data/database.sqlite /backup/`.

### Option B — VPS with Nginx + PHP-FPM + Supervisor + Cron (Ubuntu 22.04/24.04)

1. **Install packages** (adjust the PHP version to the one available, e.g. 8.4 or 8.3):

   ```bash
   sudo apt update && sudo apt upgrade -y
   sudo apt install -y nginx git unzip curl supervisor sqlite3 \
       php8.4-fpm php8.4-cli php8.4-sqlite3 php8.4-mbstring php8.4-xml \
       php8.4-curl php8.4-zip php8.4-bcmath
   # Composer:
   curl -sS https://getcomposer.org/installer | php
   sudo mv composer.phar /usr/local/bin/composer
   ```

2. **Upload / clone the project** to `/var/www/postpilot` and configure it:

   ```bash
   cd /var/www/postpilot
   composer install --no-dev --optimize-autoloader --no-interaction
   cp .env.example .env
   php artisan key:generate
   touch database/database.sqlite
   ```

   Edit `.env`:

   ```dotenv
   APP_NAME=PostPilot
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://postpilot.example.com
   APP_KEY=base64:...            # generated above

   DB_CONNECTION=sqlite
   DB_DATABASE=/var/www/postpilot/database/database.sqlite

   SESSION_DRIVER=database
   CACHE_STORE=database
   QUEUE_CONNECTION=database

   LOG_CHANNEL=daily
   LOG_LEVEL=warning
   ```

3. **Permissions and migrations**:

   ```bash
   sudo chown -R www-data:www-data storage bootstrap/cache database
   sudo -u www-data php artisan migrate --force
   sudo -u www-data php artisan config:cache
   sudo -u www-data php artisan route:cache
   sudo -u www-data php artisan view:cache
   ```

4. **Nginx** — copy `deploy/nginx.conf` to `/etc/nginx/sites-available/postpilot`, edit `server_name` and the `fastcgi_pass` socket version, then:

   ```bash
   sudo ln -s /etc/nginx/sites-available/postpilot /etc/nginx/sites-enabled/postpilot
   sudo nginx -t && sudo systemctl reload nginx
   sudo apt install -y certbot python3-certbot-nginx
   sudo certbot --nginx -d postpilot.example.com
   ```

5. **Queue worker (Supervisor)** — copy `deploy/supervisor.conf` to `/etc/supervisor/conf.d/postpilot.conf`, adjust the path if needed, then:

   ```bash
   sudo supervisorctl reread
   sudo supervisorctl update
   sudo supervisorctl status postpilot-worker:*
   ```

6. **Scheduler (cron)** — add one cron entry for `www-data`:

   ```bash
   sudo crontab -u www-data -e
   ```

   ```cron
   * * * * * cd /var/www/postpilot && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
   ```

7. **Deploying updates**:

   ```bash
   cd /var/www/postpilot
   git pull
   composer install --no-dev --optimize-autoloader --no-interaction
   sudo -u www-data php artisan migrate --force
   sudo -u www-data php artisan config:cache
   sudo -u www-data php artisan route:cache
   sudo -u www-data php artisan view:cache
   sudo -u www-data php artisan queue:restart
   ```

### Option C — Vercel (serverless, Hobby plan) + Neon Postgres + Vercel Schedules

The repository is ready to deploy as a single PHP serverless function with a managed Postgres database and Vercel's built-in scheduler. Files involved: `api/index.php`, `api/php.ini`, `vercel.json`, `.vercelignore`.

```bash
# once, from the project folder
vercel project create aokipostpilot   # skip if the project already exists
vercel link --yes --project aokipostpilot
vercel install neon                   # Marketplace Neon integration (Free plan) -> adds DATABASE_URL
vercel env pull .env.vercel.tmp --environment=production   # optional: read DATABASE_URL from it
```

Set these environment variables on the Vercel project (Production, and optionally Preview/Development):

| Variable | Value |
| --- | --- |
| `APP_NAME` | `PostPilot` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | `php artisan key:generate --show` output (keep it stable — rotating it breaks saved connections) |
| `APP_URL` | `https://aokipostpilot.vercel.app` (or your production domain) |
| `APP_LOCALE` | `en` |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | Neon connection string (`DATABASE_URL`, the pooled one) |
| `DB_SSLMODE` | `require` |
| `QUEUE_CONNECTION` | `sync` |
| `SESSION_DRIVER` | `cookie` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_SAME_SITE` | `lax` |
| `CACHE_STORE` | `database` |
| `LOG_CHANNEL` | `stderr` |
| `LOG_LEVEL` | `warning` |
| `CRON_SECRET` | random string (16+ chars), e.g. `php -r "echo bin2hex(random_bytes(24));"` |

```bash
vercel env add NAME --environment production --environment preview --environment development --value "..." --force --no-sensitive --yes
vercel deploy --prod
```

How it works on Vercel:

- `api/index.php` is the single entrypoint (`vercel-php@0.8.0`, PHP 8.4). It redirects Laravel's writable storage (compiled views, logs, framework files) to `/tmp`, bootstraps Laravel, and handles the request itself.
- `vercel.json` rewrites every non-static path (including `/`) to `/api/index.php`. Static files under `public/` (`css/app.css`, `favicon.ico`, `robots.txt`) are served from Vercel's CDN. `public/index.php` and `public/.htaccess` are excluded from the Vercel upload via `.vercelignore` so they can never be served as source code; the stylesheet is also available through Laravel as a fallback.
- The `vercel` Composer script (run by the runtime during the build) runs `php artisan migrate --force`, so the Neon schema is created/updated on every deploy.
- `vercel.json` declares a **Vercel Schedule** named `postpilot-tick` (`*/15 * * * *`) that sends `POST /cron/tick` with `Authorization: Bearer <CRON_SECRET>`. `CronController` verifies the token in constant time (CSRF is skipped for `cron/*`) and calls `PostRunner::dispatchDuePosts()`. You can trigger it manually with `curl -X POST -H "Authorization: Bearer $CRON_SECRET" https://aokipostpilot.vercel.app/cron/tick`.
- With `QUEUE_CONNECTION=sync` deliveries run inline inside the tick (or **Run now**) request — no queue worker needed. A failed delivery is recorded as `failed` without aborting the remaining deliveries or returning a 500.
- Sessions are encrypted cookies, the cache uses the existing `cache` table, and all state lives in Neon Postgres, so every function invocation is stateless.

Hobby plan limits and caveats:

- Vercel Schedules on Hobby run at most **once every 15 minutes** (with some jitter), so a due post is published within roughly 15–20 minutes of its `next_run_at`. Use Docker or a VPS (Options A/B) if you need per-minute precision.
- Functions are capped at 60 seconds (`maxDuration` in `vercel.json`); a tick delivers whatever fits in that window and the next tick picks up the rest.
- There is no retry/backoff on Vercel: `sync` queue jobs get one attempt. Check **Deliveries** for errors and use **Run now** to send again.

> Local note: `vercel link` creates a `.env.local` file. Laravel loads `.env.local` instead of `.env` when `APP_ENV=local`, which makes `php artisan serve` fail with "No application encryption key has been specified". Delete `.env.local` before running locally, and pass a different filename to `vercel env pull` / `vercel build` (e.g. `.env.vercel.tmp`).

### Production checklist

- `APP_ENV=production`, `APP_DEBUG=false`, and a unique `APP_KEY` — changing `APP_KEY` after saving connections makes their encrypted credentials unreadable, so store connections again if you rotate it.
- Serve over HTTPS only; session cookies are marked secure automatically when `SESSION_SECURE_COOKIE=true` (or set it explicitly behind a TLS-terminating proxy).
- Keep `database/database.sqlite`, `storage/`, and `bootstrap/cache/` writable by the web/worker user (Docker/VPS deployments).
- Run both the worker and the scheduler on Docker/VPS — without the worker, deliveries stay `queued`; without the scheduler, posts never become due. On Vercel the schedule and `sync` queue replace both (see Option C).
- Back up the SQLite database (e.g. `sqlite3 database/database.sqlite ".backup 'backup.sqlite'"` on a cron) or rely on Neon's backups/point-in-time restore on Vercel.
- On Docker/VPS, failed X/Discord deliveries are retried automatically 3 times before being marked `failed`; check **Deliveries** for details. On Vercel they are marked `failed` after one attempt.

---

## Testing

```bash
php artisan test
```

The test suite uses an in-memory SQLite database and `Http::fake()` — no real Discord or X requests are made. It covers:

- registration, login/logout, guest/auth redirects, dashboard rendering;
- connection validation (including webhook host/path rules), encryption at rest, masking, ownership;
- post scheduling (once/immediate/recurring, future validation, interval/offset/max-runs rules, platform character limits), pause/resume/run-now, ownership, pagination;
- `posts:dispatch` due-post selection, locked claiming, schedule advancement, recurring offset window, max-runs completion, skipping paused/future posts;
- `DeliverPost` success and failure paths, retries/failure marking, disabled/deleted connections and paused posts;
- Discord and X publisher payloads, auth headers, and API error handling;
- delivery log scoping and filtering;
- the Vercel cron endpoint (bearer-token auth, due-post dispatch), the stylesheet fallback route, and sync-queue failure isolation.

---

## Project structure

```
app/
  Console/Commands/DispatchDuePosts.php    `posts:dispatch`
  Http/Controllers/                        Auth, Dashboard, Post, Connection, Delivery, Cron
  Jobs/DeliverPost.php                     queued delivery job (tries=3, backoff [30,180])
  Models/                                  User, Connection, Post, Delivery
  Services/PostRunner.php                  claim due posts, create deliveries, advance schedule
  Services/Publishers/                     DiscordPublisher, XPublisher, PublisherManager
api/index.php, api/php.ini                 Vercel serverless entrypoint and PHP overrides
database/migrations/                       users, cache, jobs, connections, posts, pivot, deliveries
resources/views/                           layouts, auth, dashboard, posts, connections, deliveries
public/css/app.css                         self-contained design system (no build step)
routes/web.php, routes/console.php         routes, `POST /cron/tick`, scheduled `posts:dispatch`
deploy/                                    entrypoint, nginx.conf, supervisor.conf
Dockerfile, docker-compose.yml             container deployment (web + worker + scheduler)
vercel.json, .vercelignore                 Vercel rewrites, 15-minute Schedule, upload ignores
tests/                                     Feature and Unit tests
```

### Data model

- `connections` — `user_id`, `name`, `platform` (`discord` | `x`), encrypted `credentials`, `is_active`.
- `posts` - `user_id`, `content`, optional `discord_embed` appearance (title, hex color, HTTPS image URL, footer), `status` (`active` | `paused` | `completed`), `schedule_type` (`once` | `recurring`), `scheduled_at`, `interval_seconds`, `random_offset_seconds`, `max_runs`, `runs_count`, `next_run_at`, `last_run_at`.
- `connection_post` — pivot between posts and connections.
- `deliveries` - `post_id`, nullable `connection_id`, platform/connection-name/content/Discord-embed snapshots, `status` (`queued` | `delivered` | `failed`), `attempts`, `response_code`, `response_body`, `error_message`, `scheduled_for`, `delivered_at`.

---

## Security notes

- Webhook URLs are restricted to HTTPS on `discord.com`, `discordapp.com`, `ptb.discord.com`, and `canary.discord.com`, with paths matching `/api/(vN/)?webhooks/<numeric id>/<token>`.
- X tokens are only ever sent to `https://api.x.com/2/tweets`; Discord payloads never send credentials anywhere else and disable mention parsing.
- Every post, connection, delivery, and bulk action is scoped to the authenticated user (`user_id` checks / `403` for other users' records).
- No third-party AI or agent package is used; the application is standard Laravel + Blade.
