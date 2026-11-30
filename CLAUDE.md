# Qwarterz — notes for Claude

Client project: **Qwarterz.com** (full, paid features). A calming color-sphere puzzle: gather spheres of the same color into their Quarter; the center Quarter must end empty. The free **Breeze** edition (breezeqwarterz.com) is a separate Laravel project: `C:\Users\USER\Desktop\STY\breezeqwarterz` (its own CLAUDE.md).

- Spec: `feedback/Qwarterz spec.pdf` · Plan: `milestones.md` (M0–M14, tick boxes as you go) · Client questions + defaults: `feedback/questions.md` (Q1–Q19)
- Keep the **Continuity** section at the bottom current (see "How to keep context").

## Working rules (from the user — always follow)

- Reply to the user in **Roman Urdu**, short and clear. Docs meant for the client are in simple English.
- **Never `git push`** unless the user says "push karo" in that message. Commit locally after each milestone/fix.
- Git author is repo-local: `stallyons-developer1 <stallyons.tester@gmail.com>` (Vercel blocks other authors). Check before committing.
- Install only what is needed, in the milestone that needs it.
- `feedback/` is gitignored and is the shared inbox: put screenshots/previews for the user there; read what the user drops there.
- Browser checks: headless Chrome **always with `--mute-audio`** — game sound must never play on the user's laptop.
- Secrets live only in `.env` (gitignored). Never write keys into tracked files, CLAUDE.md or memory.
- Stop only processes you started (match by command line/port). Never kill all `php.exe`.

## Stack

Laravel 12 (PHP 8.3, XAMPP) · MySQL db `qwarterz` · Blade + Vite + Tailwind 4 · vanilla JS ES modules (no SPA) · Fortify (auth, own Blade views) · Cashier (Stripe) · Pusher + Laravel Echo + pusher-js · PHPUnit + `node:test`.

## Commands

```bash
composer dev                         # server + queue + vite (or: php artisan serve / npm run dev)
php artisan test                     # PHP tests (sqlite in-memory)
npm test                             # JS engine tests
vendor/bin/pint app tests config routes database
npm run build
node tests/fixtures/engine/generate.mjs   # regenerate shared engine fixtures ONLY when game rules change on purpose
php artisan plans:grant user@x.com ranked --days=30   # free plan (support / local testing)
php artisan plans:setup-stripe       # create Stripe products+prices, prints STRIPE_PRICE_* for .env
php artisan battles:tidy             # expire challenges, end battles at the cap (scheduled every minute)
```

## Architecture map

- **Game engine** — `resources/js/game/engine.js` (+ `rng.js`) and its PHP mirror `app/Game/Game.php` (+ `Rng.php`, `Level.php`). They must give identical results: shared fixtures `tests/fixtures/engine/cases.json`, tested by `tests/js/engine.test.js` and `tests/Unit/Game/GameTest.php`. Change one → change both → regenerate fixtures.
  - Rules: slide moves the whole touching run along a row/column and bumps spheres ahead (needs free squares ahead); spin only for a 2+ run fully inside the center (180° reverses, 360° visual); swap trades two outer Quarters (base colors stay). +300 per newly matched Quarter row, +100 if within the level window (7/12/21/30 s) since the previous match. Scramble = random shuffle with empty center (proven solvable on all 4 levels).
  - `Game::$scrambleUsing` is a **test-only** seam (near-solved boards in tests).
- **Result checks** — `app/Game/ResultCheck.php`: the server replays every move log (Solo, battles); timing must be possible. Client progress is display-only.
- **Front end** — `resources/js/game/play.js` (`PlayController`, hooks `onMove/onWin/onGiveUp`, used by Solo and battles) · `ui/board-view.js` (render/animations) · `battle.js` (battle page) · `palette.js` · `messages.js` · `audio/audio.js` (Web Audio music, SFX, device-TTS affirmations with radio static) · `settings.js` · `live.js` (Echo: challenges, online presence, DMs) · `pages/*.js` · `ui/toast.js`, `ui/invite.js`.
- **No editions any more** (removed 2026-11-30): no `Edition` class, `paid-edition` middleware, `breeze_domains` or `battles.edition` (dropped by migration `2026_11_30_160000`). Presence channel is `online`. Breeze Qwarterz shares the Pusher app with prefixed channels (`breeze.`), so the names never clash.
- **Plans/features** — `config/qwarterz.php` (`plans`, `battles`, backgrounds); `User::canUse($feature)`; Gate `use`; middleware `feature:X` (shows upsell page).
- **Rankings** — `app/Rankings/Rating.php` (Elo, K=32, start 1200, applied once per ranked duel; `battle_players.rating_change`), `app/Rankings/Leaderboard.php`, `RankingController` (`/rankings`).
- **Battles** (Multiplayer duel + Group) — `app/Battles/BattleService.php` (all rules), `BattleController`, `LobbyController`, models `Battle`/`BattlePlayer`/`Message`, events `BattleUpdated`/`ChallengeUpdated`/`MessagePosted` (`ShouldBroadcastNow`, sent via `Realtime::send`), `routes/channels.php`.
- **Solo/accounts** — `PlayController`, `SoloGameController`, `SoloGame`; Fortify views in `resources/views/auth`; profile/history; `Support/Avatar` (GD), `Support/Countries` (intl), `Support/Profanity` (+ `config/profanity.php`).
- **Dash Contests** — `app/Contests/ContestService.php` (all rules: create with secret seeds, checkout/confirm/markPaid/refund, `tidy` = begin (cancel+refund under `min_players`) / finish (expire open boards, rank, prizes) / retry failed refunds, startGame/submitGame with `ResultCheck::replay`, `rank` = solved desc → time asc → points desc → completed_at → id; a prize needs ≥1 solved board). Payments behind `ContestPayments` (`StripeContestPayments` = Cashier `checkoutCharge` + session retrieve + refund; tests bind `Tests\Support\FakeContestPayments`). Webhook backup: `app/Listeners/ConfirmContestPayment.php` (Cashier `WebhookReceived`, auto-discovered). Models `Contest` (seeds `$hidden`, amounts in cents, `Contest::money()`), `ContestEntry` (pending/paid/refunded/expired, payout pending/paid), `ContestGame`. `contests:tidy` scheduled every minute. Player pages `ContestController` (`/contests`, `/contests/rules`, `/contests/{id}`, enter → Stripe, `/paid?session_id=`, `/games/{n}` + start/result JSON) + `resources/js/game/contest.js` (board revealed on Start, uses `PlayController`). Admin `Admin\ContestController` (create in the admin's browser time zone, entries, cancel+refund, mark payout paid). Config `qwarterz.contests`. `<x-local-time :at>` shows UTC times in the viewer's zone (app.js).
- **Ads** — `Ad` model (pending/approved/rejected/paused, impressions, clicks; `servable()` = approved + owner has an active `advertiser` subscription + not banned; `Ad::showTo($viewer)` = not `no_ads`; `Ad::serve()` picks a random one and counts the impression). `<x-ad-slot>` on home + Solo levels (impression on render); Solo win/give-up dialogs load one via `GET /ads/slot` when they open (`config.adUrl`, `PlayController::loadAd` in play.js). Clicks go through `/ads/{ad}/click`. Advertiser page `/ads` (`feature:upload_ads`, max 10 ads, `Support/AdImage` scales to fit 1200×600 with GD). Admin review `/admin/ads` (approve, reject with reason, pause). The upsell page now names the plan that has the feature.
- **Content (editable)** — `App\Support\Content` (table `contents` key → JSON, missing key = default from code; read once per request via `Cache::memo()`): `affirmations` + `failure_messages` (defaults in `config/content.php`, moved out of JS), `profanity_words` (default `config/profanity.php`, `Profanity` reads it), `hidden_backgrounds`, `uploaded_backgrounds`, `music_track`. `App\Support\Backgrounds` merges built-in + uploaded (GD: max 2560 wide + 320×200 thumb), at least one stays visible. Pages get `window.QZ.content` {affirmations, failureMessages, musicUrl} and `window.QZ.backgrounds` (key → URL); `audio.js` loops `musicUrl` (`startTrack`) instead of generated music when set. Admin `/admin/content` (`Admin\ContentController`).
- **Reports** — `Report` model (`reports` table, copy of the message body, open/resolved, resolution deleted/banned/dismissed; `resolve()` closes all open reports of that message). `POST /messages/{message}/report` (recipient of a DM or a player in that battle; not your own). JS `ui/report.js` adds "Report" to other people's lines in DMs and battle chat. Admin `/admin/reports`: delete message, ban sender (+ delete, logs out), dismiss.
- **Admin** — `users.is_admin` / `banned_at` / `ban_reason`; `php artisan admin:make email [--remove]`; middleware `admin` (`EnsureAdmin`, 404 for non-admins) and `LogoutBanned` (appended to the `web` group: banned → logged out, JSON 403); Fortify `authenticateUsing` refuses banned logins. Controllers in `app/Http/Controllers/Admin/`, views `resources/views/admin/*` wrapped in `<x-admin title>` (nav shows a section once its route exists: `admin.contests.index`, `admin.ads.index`, `admin.reports.index`, `admin.content.index`); `<x-admin-pager>`; `.qz-btn.is-danger`. Banned players are hidden from leaderboards and can't be challenged.

## Gotchas learned

- `php artisan serve` is single-threaded: multi-browser tests need one server per browser (e.g. 8123/8124/8125) and generous waits.
- Bash heredocs mangle backslashes (PHP namespaces): write patch scripts with the Write tool into the scratchpad and run `python -I`, or use Edit.
- Don't use `toOthers()` on broadcasts — Echo's `X-Socket-ID` made updates silently disappear.
- Game/site CSS lives in `@layer components` so Tailwind utilities in Blade can override it.
- Don't read `env()` outside config files (breaks with `config:cache`).
- Local realtime uses the real Pusher app (cluster ap2) from `.env`. Offline alternative: any Pusher-compatible server via `PUSHER_HOST/PORT/SCHEME`.
- XAMPP MySQL rejects a second NOT NULL `timestamp` column without a default: use `dateTime` for required dates (`starts_at`, `ends_at`, `started_at`).
- Stripe Checkout's card fields and Pay button live in cross-origin iframes; headless typing into them is unreliable. Check Stripe code through the API instead (scratchpad scripts: test-mode PaymentIntent with `pm_card_visa` + our refund; retrieve a real session). The user can do a manual card-4242 test.
- Uploaded files (avatars, ad banners) get URLs from `APP_URL` (`http://127.0.0.1:8000`): for screenshots that show uploads run the server on port 8000 (`BASE=http://127.0.0.1:8000 node .claude/tools/m11shots.mjs <dir>`).
- Home/Solo pages now query the `ads` table, so page tests need `RefreshDatabase`.
- Stripe Adaptive Pricing shows local currency (e.g. PKR) on Checkout from Pakistan; amounts are set in USD.
- Local e2e players (local DB only): `e2e-a|b|c@example.com`, password `a-good-password-123`, Ranked plan granted. `e2e-a` is also an admin; `spam-bot@example.com` is a banned demo player.

## Testing approach

- PHP feature tests use `RefreshDatabase` (sqlite memory), `Event::fake([...])` for broadcasts, `plans:grant` to give plans, `$this->travel()` for time, `Game::$scrambleUsing` for solvable boards (reset in `tearDown`).
- Browser checks: scripts in `.claude/tools/` (gitignored). `cdp.mjs` = tiny Chrome DevTools driver (Node 22 WebSocket, headless Chrome `C:/Program Files/Google/Chrome/Application/chrome.exe`, **`--mute-audio`**); `duel.mjs` (2 browsers), `group.mjs` (3 browsers), `m9shots.mjs` (screenshots) are examples. Run: `node .claude/tools/<script>.mjs <work-dir>` — profiles/screenshots go to `<work-dir>` (use the session scratchpad; delete `prof-*` dirs for fresh logins). Start servers first: `php artisan serve --port=8123` (+8124/8125 for extra browsers); stop only those PIDs afterwards.
- Copy screenshots worth showing into `feedback/screens-mN/`.

## Remaining milestones

M10, M11, M13 are built (see Architecture); M12 = the separate breezeqwarterz project. Left: **M14** QA, legal pages, production setup, final spec pass, push. Start it only when the user names it.

## Decisions / defaults (until the client answers `feedback/questions.md`)

Q1 Intermediate = 3×3 Quarters · Q2 a row = one Quarter row, scores once, bonus timed from the previous match · Q3 rows and columns slide, no wrap · Q4 180° reverses, 360° visual only · Q5 swap = 1 move, unlimited, not with the center · Q6 best = lowest time · Q7 duel: first solver wins, giving up loses, 15-min cap → most points (equal = draw) · Q8 group: first solver wins, others get 60 s, 20-min cap, ranked 1st–last, not nationally ranked · Q11 Stripe only · Q12 SMS via the phone's own app (`sms:` link) · Q13 generated music + device voice · Q14 brand files taken from the PDF (need high-res) · Q15 NASA/ESA images with credit · Q16 guests play Solo, nothing saved · Q18 hosting: VPS recommended over Vercel. Q10 ranking: Elo rating from ranked duels + best Solo time per level, national (player's country, US default) and worldwide, Ranked-plan players only. Q9 contests: most boards solved → lowest total time → points → first finished; prize needs ≥1 solved board; admin pays prizes by hand; refund all under the minimum; legal check flagged to the client. Q17 ads: image banner + title + link, home / Solo levels / Solo result screens, admin approval. Pending: Q19 full affirmation list (the admin can now add it in Admin → Content).

## How to keep context

- Update **Continuity** below every ~5 user prompts and at the end of every milestone (a local hook in `.claude/settings.local.json` reminds every 5th prompt).
- At the same time refresh the memory files (`~/.claude/projects/.../memory/`): project overview + any new feedback or decisions. Facts that the repo already records belong here, not in memory.

## Continuity

_Last updated: 2026-11-30_

- **Done:** M0–M11 and M13, one local commit each (M9 = `b601d71`, M13 part 1 = `dc8745f`, M10 = `160c413`, M11 = `1fba9ae`, M13 part 2 = the commit after). 115 PHP + 15 JS tests pass. Nothing pushed. All boxes ticked except M12 and M14.
- **Latest session (2026-11-30, after compaction):** the user approved M10, M11, M13; all three are built. Real Stripe test mode checked for contests (Checkout page, session lookup, refund). Local demo data: contests ids 1–3; e2e-c has the Advertiser plan with 2 ads; e2e-a is admin; one open demo report. Screenshots: `feedback/screens-m10/`, `screens-m11/`, `screens-m13/` (scripts in `.claude/tools/`).
- **Deploy (in progress, 2026-11-30):** staging = `https://sty3.sty-dev.com/qwarterz/public` on the company dev server, cPanel `sty3`, SSH `ssh sty3@172.96.189.224` (the domain is behind Cloudflare; use the IP). GitHub: `origin` = `https://github.com/stallyons-developer1/Qwarterz-.git`, local `master` pushed as `main` (the user asked for the push). Code made sub-folder safe (`Support/Path::route`, `window.QZ.base`, trusted proxies, forced https) + root `.htaccess` + `deploy.sh` (from wyngtips) in commit `7c63f57`. Done on the server: deploy key `~/.ssh/id_ed25519_qwarterz` + `~/.ssh/config` host `github-qwarterz` (the user must add the public key as a read-only Deploy key on the repo); MySQL `sty3_qwarterz` db+user (password only in the server .env); staging .env waiting at `~/.qwarterz.env` (mode 600, Stripe test + Pusher keys, `SESSION_PATH=/qwarterz/public`, `SESSION_COOKIE=qwarterz_session`, mail=log, queue=sync); Stripe test webhook `we_1UhQPkEResil8KIg59264yDo` → `/qwarterz/public/stripe/webhook` (secret only in the server .env). **LIVE since 2026-11-30:** the user added the deploy key; cloned to `~/public_html/qwarterz` (origin `git@github-qwarterz:stallyons-developer1/Qwarterz-.git`), `.env` in place (LF line endings! a CRLF .env made deploy.sh skip `key:generate`), Mailtrap SMTP copied from wyngtips' .env (the user asked), `.htaccess.local` = PHP 8.3 handler, `deploy.sh` ran (composer, migrate, npm build), cron line for `qwarterz/artisan schedule:run` added (wyngtips line kept). Guest check passed (home, Solo, play, contests, plans, register; no JS errors). Route cache removed on the server: with cached routes Laravel 12 gives 405 on `/` in a sub-folder; commit `635ad33` changes deploy.sh to cache config/events/views only (pushed on the user's "push karo" and pulled on the server). If `/` ever answers 405 again: `php artisan route:clear`. Auto mode refused creating an admin account with a generated password: the user registers on the site (verify link lands in Mailtrap) and then `php artisan admin:make email` is run. Future deploys: push to GitHub `main` (only on "push karo"), then `ssh sty3@172.96.189.224` + `cd ~/public_html/qwarterz && PATH=$HOME/.local/bin:$PATH ./deploy.sh` (run `git pull` first when deploy.sh itself changed).
- **M12 (2026-11-30):** the user asked for Breeze as a **separate Laravel project** inside STY → `C:\Users\USER\Desktop\STY\breezeqwarterz` (own git repo, branch `main`, initial commit `66d2d58`, own CLAUDE.md with all details). Split from Qwarterz `b386fb8`; paid code removed; Breeze plane + footer + mascot; Pusher channels prefixed `breeze.`; own DB `breeze_qwarterz`. 80 PHP + 15 JS tests. Screenshots `feedback/screens-m12/`. The Breeze edition code still inside Qwarterz (`Edition`, `breeze_domains`, `isBreeze()` branches) is now unused: remove it only if the user agrees.
- **Local 2-browser duels:** with real Pusher, progress/chat look lost locally in BOTH projects because `php artisan serve` (Windows, one connection at a time) makes battle requests take 20–60 s. Not a code bug (auth, online list, challenges and server→browser battle events verified). Check real duels on staging.
- **Edition code removed (2026-11-30, the user asked):** commit `fa849ab`, pushed on "push karo" and deployed to staging (migration dropped `battles.edition`; presence channel `online`). 108 PHP + 15 JS tests.
- **Staging now (2026-11-30):** Qwarterz https://sty3.sty-dev.com/qwarterz/public and Breeze https://sty3.sty-dev.com/breezeqwarterz/public are both live (cron lines for both). The user chose the admin login `admin@gmail.com` for both sites (password given in chat, not recorded here); on Qwarterz it also has a free 30-day Ranked plan for testing. Admin login, dashboard and Pusher (`presence-online` / `presence-breeze.online`) checked in a muted browser.
- **Next:** a real 2-player duel on staging (needs a second account on each site), the user's Stripe 4242 test, then M14.
- **User instruction:** only work the milestones the user has named; if they narrow scope mid-task, stop there.
- **Open items:** `STRIPE_WEBHOOK_SECRET` empty (needs `stripe listen` locally / dashboard webhook in production) · client answers Q1–Q19 · high-res brand files · full affirmation list · real mail driver (now `log`) · hosting decision.
- **For the user:** screenshots in `feedback/screens-m2`, `screens-m3-m5`, `screens-m6-m8`, `screens-m9`; audio preview `feedback/m4-audio/`.
