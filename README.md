# riahgh

Small-batch gut, skin and feminine care storefront crafted in Accra — flat-file PHP, vanilla CSS/JS, self-hosted fonts, built-in Studio Admin, and secure Git webhook deployment.

## Structure
- `/` — Public storefront pages (`index.php`, `shop.php`, `product.php`, `cart.php`, `checkout.php`, `story.php`, `where-to-buy.php`, `wholesale.php`, `contact.php`, `faq.php`, `policies.php`)
- `/app/` — Core bootstrap, helpers, icon registry, and shared view partials
- `/admin/` — Studio Admin dashboard (orders, products with multiple image upload, inbox, first-time visitor popup editor, settings)
- `/data/` — Flat-file JSON catalogue, collections, FAQs, stockists, popup & site settings
- `/deploy/` — Secure HMAC-SHA256 webhook auto-deploy engine (`webhook.php`, `deploy.sh`, setup guide in `deploy/README.md`)
- `/admin/deploy.php` — One-click dashboard deploy engine (latest `main` from GitHub, runtime data preserved)
- `/admin/data.php` — Backup, restore & data-wipe dashboard (portable ZIP backups, safety snapshots, selective wipes)
- `/admin/pipeline.php` — Product Pipeline: Telegram bot settings + review/approve/reject product submissions sent through the bot
- `/telegram-webhook.php`, `/app/telegram.php` — Telegram bot webhook & product upload pipeline (details + photos → admin approval → catalogue)
- `/storage/` — Gitignored runtime logs & hashed admin credentials
- `/storage/backups/` — Web-blocked backup archives (not committed)

## Local development
```bash
php -S 127.0.0.1:8000
```
- Storefront: `http://127.0.0.1:8000/`
- Admin: `http://127.0.0.1:8000/admin/` (prompts first-time account setup)
