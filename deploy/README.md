# riahgh — Live Deployment Engine

Instant, secure Git deployment for the **riahgh** storefront.

## What's included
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

## Data preserved on every deploy
Because `.gitignore` excludes runtime files, deploys **never** overwrite:
- `deploy/config.php`
- `storage/admin.json`, `storage/orders.json`, `storage/messages.json`, `storage/wholesale.json`
- `assets/img/products/uploads/*`
- `assets/img/popup/*`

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
