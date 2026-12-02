# RIYANSH LIVING — Production cPanel Deployment Guide

**Marketplace Brand:** RIYANSH LIVING (`HOME DECOR • WOODEN CRAFTS • HANDMADE`)  
**Owner:** RIYANSH TECH SOLUTIONS (Riyansh Tech Solution Shop — Praveen Singh, 14 Ahirkhedi, Hawabangla, Indore, +91 9203861341)

## 1. Prerequisites on cPanel
- PHP 8.2+ or 8.3 with extensions: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `gd`, `curl`
- MySQL / MariaDB Database created in **cPanel > MySQL Databases**
- Build assets locally (or via Git CI) before uploading:
  ```bash
  npm ci
  npm run build
  ```

## 2. File Structure & Document Root
- Upload the entire project directory to `/home/<cpanel_user>/riyanshliving` (or directly into `public_html` if using root `.htaccess`).
- **Recommended:** Point your domain's **Document Root** in cPanel Domains to `/home/<cpanel_user>/riyanshliving/public`.
- If you must deploy inside `public_html`, the included root `.htaccess` forwards requests into `public/`.

## 3. Environment Configuration (`.env`)
Copy `.env.example` / configure `.env` for production:
```env
APP_NAME="RIYANSH LIVING"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com
APP_TIMEZONE=Asia/Kolkata

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_cpanel_db
DB_USERNAME=your_cpanel_user
DB_PASSWORD=your_strong_password

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database

MAIL_MAILER=smtp
MAIL_HOST=mail.yourdomain.com
MAIL_PORT=465
MAIL_USERNAME=no-reply@yourdomain.com
MAIL_PASSWORD=your_mail_password
MAIL_FROM_ADDRESS="no-reply@yourdomain.com"
MAIL_FROM_NAME="RIYANSH LIVING"

CASHFREE_APP_ID=CF_LIVE_xxxxxxxx
CASHFREE_SECRET_KEY=cfsk_ma_prod_xxxxxxxxxxxxxxxx
CASHFREE_WEBHOOK_SECRET=
CASHFREE_ENV=production
CASHFREE_API_VERSION=2025-01-01
VITE_CASHFREE_ENV="${CASHFREE_ENV}"
```

## 4. Database Initialization & Storage Link
Run via cPanel Terminal / SSH:
```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## 5. cPanel Cron Jobs (Scheduler & Queues)
In **cPanel > Cron Jobs**, configure:
1. **Laravel Scheduler (runs `subscriptions:process-lifecycle` hourly in `Asia/Kolkata`):**
   ```cron
   * * * * * cd /home/<cpanel_user>/riyanshliving && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
2. **Queue Worker (if supervisor is unavailable on shared cPanel):**
   ```cron
   * * * * * cd /home/<cpanel_user>/riyanshliving && /usr/local/bin/php artisan queue:work --stop-when-empty --tries=3 >> /dev/null 2>&1
   ```

## 6. Cashfree Payment Gateway Webhook Setup
In Cashfree Merchant Dashboard > Developers > Payment Gateway > Webhooks, add:
- **URL:** `https://yourdomain.com/api/v1/webhooks/cashfree`
- **API Version:** `2025-01-01`
- **Events:** `PAYMENT_SUCCESS_WEBHOOK`, `PAYMENT_FAILED_WEBHOOK`, `PAYMENT_USER_DROPPED_WEBHOOK`
- **Secret:** Uses `CASHFREE_SECRET_KEY` (or optional `CASHFREE_WEBHOOK_SECRET` override) in `.env`
