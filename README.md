# Qwarterz

Calming color-sphere puzzle game. Gather spheres of the same color into their Quarter.
One codebase serves **Qwarterz.com** (full version) and **breezeqwarterz.com** (free Breeze edition).

The plan lives in [`milestones.md`](milestones.md).

## Requirements

- PHP 8.2+ (8.3 used) with `pdo_mysql`, `mbstring`, `openssl`, `intl`, `gd`, `zip`
- Composer 2
- Node 20+ (22 used)
- MySQL 8 / MariaDB 10.4+

## Local setup

```bash
composer install
cp .env.example .env          # then set DB_* values
php artisan key:generate
php artisan migrate
php artisan storage:link      # profile pictures
npm install
```

Emails (verification, password reset) go to `storage/logs/laravel.log` locally (`MAIL_MAILER=log`).

Create the database first, for example: `CREATE DATABASE qwarterz CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`

## Run

```bash
composer dev                  # Laravel server + queue worker + Vite, all at once
```

Or run them separately: `php artisan serve` and `npm run dev`. Open http://127.0.0.1:8000.

## Editions

The edition is picked from the domain (`BREEZE_DOMAINS` in `.env`).
To force one locally, set `EDITION=breeze` or `EDITION=qwarterz`.

## Tests

```bash
php artisan test              # PHP (PHPUnit)
npm test                      # JS game engine (node:test, no extra packages)
```
