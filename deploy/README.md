# riahgh — Live Deployment Engine

Instant, secure Git deployment for the **riahgh** storefront.

## What's included
- **Studio Admin → Deploy** (`/admin/deploy.php`) — one-click deployment from the dashboard.
  - Downloads the latest `main` commit archive from GitHub (no SSH, Git client or cPanel access needed).
  - Validates the archive and syncs code files into the live storefront.
  - Preserves runtime configs, database files, logs, order JSON and uploaded media.
  - Records the live version in `storage/deploy-state.json`, logs each deploy to `storage/deploy.log`, and uses `storage/deploy.lock` to prevent overlapping deploys.
  - Requires the `Deploy` permission, which is enabled for Super Admins by default.
- **`deploy/webhook.php`** — Verified HMAC-SHA256 webhook receiver (GitHub `X-Hub-Signature-256` & GitLab `X-Gitlab-Token`).
  - Fails closed if `deploy/config.php` is missing or unconfigured.
  - Constant-time signature verification (`hash_equals`).
  - Branch filter (only deploys pushes to the configured branch, e.g. `main`).
  - Exclusive file lock (`storage/deploy.lock`) prevents overlapping deploys.
  - Safe `proc_open` argument array (no shell injection).
  - Post-deploy `php -l` syntax check on changed PHP files.
  - Logs every deploy to `storage/deploy.log`.
- **`deploy/config.example.php`** — Template config (copy to `deploy/config.php` on the live server; never committed).
- **`deploy/deploy.sh`** — Manual CLI / cron deploy script for SSH or cPanel hosts.
- **`deploy/.htaccess`** — Blocks web access to everything in `deploy/` except `webhook.php`.
- **`.github/workflows/ci.yml`** — GitHub Actions syntax & JSON checks on every push/PR to `main`.

## Backups, restore & data wipe
Studio Admin → **Data & Backups** (`/admin/data.php`) manages store data safety.
- **Create backup** — downloads nothing, writes a portable ZIP into `storage/backups/` containing all database tables (`database.json`), uploaded media, `data/*.json` seed snapshots, runtime configs and legacy data files. Newest 20 archives are kept.
- **Download / upload** — download a backup through the authenticated admin (never a public URL), or upload a valid riagh backup ZIP to restore on another server.
- **Restore** — choose exactly which tables, media and (optionally) runtime config files to restore. Admin accounts are unchecked by default so current logins stay active. A safety backup is always created first.
- **Data wipe** — granular wipes for orders, inbox enquiries, customer accounts, products & product images, storefront content reset, promo codes, SMS/Paystack logs, or a full factory data reset. Each wipe requires typing `WIPE`, saves a safety backup first, and removes legacy JSONL files so wiped records are not re-seeded.
- Backups are web-blocked (`storage/backups/.htaccess`) and gitignored; they contain order data, password hashes and runtime secrets. Operations are logged to `storage/backup.log` and serialized with `storage/backup.lock`.
- Requires the **Data & Backups** permission (Super Admins have access automatically).

## Data preserved on every deploy
Because `.gitignore` excludes runtime files, deploys **never** overwrite:
- `deploy/config.php`
- `storage/db.config.php`, `storage/sms.config.php`, `storage/paystack.config.php`
- `storage/admin.json`, `storage/orders.json`, `storage/messages.json`, `storage/wholesale.json`
- `storage/*.log`, `storage/*.sqlite*`, `storage/*.sql` and `storage/*.json`
- `storage/backups/*` (backup archives & pre-restore/pre-wipe safety snapshots)
- `assets/img/products/uploads/*`
- `assets/img/popup/*`, `assets/img/hero/*`

The dashboard deploy engine (`app/deploy.php`) follows the same preservation rules and also skips `.git`, `.well-known`, `cgi-bin`, `_autoindex`, `.htpasswd`, `.ftpquota`, `php.ini` and `.user.ini`.

## Go-live setup (5 minutes)

### 1. Clone repo on the live server
```bash
git clone <YOUR_REPO_URL> /path/to/public_html
```
Ensure the web server user can read/write `storage/`, `data/`, `assets/img/products/uploads/`, and `assets/img/popup/`.

### 2. Create `deploy/config.php` on the server
```bash
cp deploy/config.example.php deploy/config.php
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```
Paste that random 64-character secret into `deploy/config.php` as `'secret'`.

### 3. Add the webhook in GitHub (or GitLab)
- **Payload URL:** `https://your-domain.com/deploy/webhook.php`
- **Content type:** `application/json`
- **Secret:** the exact same 64-char secret from `deploy/config.php`
- **Event:** *Just the push event*

Every push to `main` now pulls cleanly to the live site automatically.

### Alternative: SSH / Cron deploy
If your host disables `proc_open` or prefers SSH:
```bash
bash deploy/deploy.sh main
```
