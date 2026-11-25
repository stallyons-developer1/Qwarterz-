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

## Payments (Stripe)

1. Put the Stripe keys in `.env`: `STRIPE_KEY`, `STRIPE_SECRET`.
2. Create the products and monthly prices: `php artisan plans:setup-stripe`, then copy the printed `STRIPE_PRICE_*` lines into `.env`.
3. In the Stripe dashboard, add a webhook to `https://<your-domain>/stripe/webhook` with the `customer.subscription.*`, `customer.updated`, `customer.deleted` and `invoice.payment_action_required` events, and put its signing secret in `STRIPE_WEBHOOK_SECRET`. Locally: `stripe listen --forward-to 127.0.0.1:8000/stripe/webhook`.

Give a player a plan without paying (support or local testing): `php artisan plans:grant player@example.com ranked --days=30`.

## Realtime (Pusher)

Multiplayer, Group and Messaging use Pusher Channels through Laravel Echo.

1. Create a Channels app on pusher.com and put `PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET`, `PUSHER_APP_CLUSTER` in `.env` (leave `PUSHER_HOST` empty, `PUSHER_PORT=443`, `PUSHER_SCHEME=https`).
2. In the Pusher app settings, nothing else is needed (no client events are used).
3. Run the scheduler so old challenges expire and battles end at the time cap: `php artisan schedule:work` (or a cron calling `php artisan schedule:run` every minute).

Locally you can use any Pusher-compatible server instead (for example Laravel Reverb or Soketi in a separate project): set `PUSHER_HOST`, `PUSHER_PORT` and `PUSHER_SCHEME=http` to point at it.

Note: `php artisan serve` handles one request at a time, so testing with several browsers is slow; one server per browser (different ports) works fine.

