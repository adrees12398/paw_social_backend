# PawSocial Backend (Laravel 11 Modular Monolith)

The REST API (`/api/v1`), database schema, background workers, and moderation controls for PawSocial. See [ADR 0002](../docs/adr/0002-laravel-backend.md) for architecture rationale.

## Stack
- **PHP 8.3+** & **Laravel 11** (`src/Modules/*`)
- **Laravel Sanctum 4** bearer authentication (`uuidMorphs` tokens)
- **PostgreSQL 16** (UUID primary keys, UTC timestamps, extensible `species_taxonomy`, `admin_audit_logs`)
- **Redis 7** queues (`ProcessUploadedMediaJob`, `CleanupPostMediaJob`) & rate limiters
- **S3-compatible object storage** (MinIO locally, AWS S3 / R2 in production)

## Quick Start with Docker
```bash
cp .env.example .env
docker compose up -d
docker compose exec api composer install
docker compose exec api php artisan key:generate
docker compose exec api php artisan migrate --seed
```

The API listens on `http://localhost:8000` (health check at `/up` and `/api/v1/health`) and MinIO console is at `http://localhost:9001`.

## Local PHP Setup (Without Docker)
```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve --port=8000
php artisan queue:work redis
```

## Running Tests
```bash
php artisan test
```

## PostgreSQL Backup & Restore
```bash
# Daily logical backup
pg_dump -Fc -h localhost -U pawsocial -d pawsocial > pawsocial_$(date +%Y%m%d).dump

# Restore to target database
pg_restore -h localhost -U pawsocial -d pawsocial --clean --if-exists pawsocial_YYYYMMDD.dump
```

## Deploying to cPanel Shared Hosting
1. Verify your cPanel server runs **PHP 8.3+** (`MultiPHP Manager` in cPanel) with `pdo_mysql` (or `pdo_pgsql`), `mbstring`, `openssl`, `fileinfo`, and `tokenizer` enabled.
2. Upload the `backend/` folder **above** `public_html` (for example `/home/<cpanel_user>/pawsocial-api`) and point your API domain/subdomain (`api.yourdomain.com`) Document Root to `/home/<cpanel_user>/pawsocial-api/public` (`public/.htaccess` preserves Bearer `Authorization` headers).
3. Copy `.env.cpanel.example` to `.env`, set `APP_URL`, database credentials (`DB_CONNECTION=mysql` unless your cPanel host offers PostgreSQL), and S3/R2 storage keys.
4. In cPanel Terminal (or SSH):
   ```bash
   cd ~/pawsocial-api
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force --seed
   php artisan config:cache
   php artisan route:cache
   chmod -R 775 storage bootstrap/cache
   ```
5. In cPanel **Cron Jobs**, add a 1-minute job to process media uploads and cleanup queues without Redis:
   ```text
   * * * * * cd /home/<cpanel_user>/pawsocial-api && /usr/local/bin/php artisan queue:work database --stop-when-empty --tries=3 >> /dev/null 2>&1
   ```
