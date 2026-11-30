# Qwarterz — notes for Claude

Client project: **Qwarterz.com** (full, paid features) and **breezeqwarterz.com** (Breeze edition: free, no ranking/ads/payments), one Laravel codebase. A calming color-sphere puzzle: gather spheres of the same color into their Quarter; the center Quarter must end empty.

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
- **Editions** — `app/Support/Edition.php` (by domain, or `EDITION` env); Breeze free features in `config('qwarterz.breeze_free_features')`; battles have an `edition` column; presence channel `online.{edition}`.
- **Plans/features** — `config/qwarterz.php` (`plans`, `battles`, backgrounds); `User::canUse($feature)`; Gate `use`; middleware `feature:X` (shows upsell page) and `paid-edition`.
- **Rankings** — `app/Rankings/Rating.php` (Elo, K=32, start 1200, applied once per ranked duel; `battle_players.rating_change`), `app/Rankings/Leaderboard.php`, `RankingController` (`/rankings`).
- **Battles** (Multiplayer duel + Group) — `app/Battles/BattleService.php` (all rules), `BattleController`, `LobbyController`, models `Battle`/`BattlePlayer`/`Message`, events `BattleUpdated`/`ChallengeUpdated`/`MessagePosted` (`ShouldBroadcastNow`, sent via `Realtime::send`), `routes/channels.php`.
- **Solo/accounts** — `PlayController`, `SoloGameController`, `SoloGame`; Fortify views in `resources/views/auth`; profile/history; `Support/Avatar` (GD), `Support/Countries` (intl), `Support/Profanity` (+ `config/profanity.php`).

## Gotchas learned

- `php artisan serve` is single-threaded: multi-browser tests need one server per browser (e.g. 8123/8124/8125) and generous waits.
- Bash heredocs mangle backslashes (PHP namespaces): write patch scripts with the Write tool into the scratchpad and run `python -I`, or use Edit.
- Don't use `toOthers()` on broadcasts — Echo's `X-Socket-ID` made updates silently disappear.
- `Edition` is cached per request; in tests switch sites with `TestCase::useEdition()`.
- Game/site CSS lives in `@layer components` so Tailwind utilities in Blade can override it.
- Don't read `env()` outside config files (breaks with `config:cache`).
- Local realtime uses the real Pusher app (cluster ap2) from `.env`. Offline alternative: any Pusher-compatible server via `PUSHER_HOST/PORT/SCHEME`.
- Local e2e players (local DB only): `e2e-a|b|c@example.com`, password `a-good-password-123`, Ranked plan granted.

## Decisions / defaults (until the client answers `feedback/questions.md`)

Q1 Intermediate = 3×3 Quarters · Q2 a row = one Quarter row, scores once, bonus timed from the previous match · Q3 rows and columns slide, no wrap · Q4 180° reverses, 360° visual only · Q5 swap = 1 move, unlimited, not with the center · Q6 best = lowest time · Q7 duel: first solver wins, giving up loses, 15-min cap → most points (equal = draw) · Q8 group: first solver wins, others get 60 s, 20-min cap, ranked 1st–last, not nationally ranked · Q11 Stripe only · Q12 SMS via the phone's own app (`sms:` link) · Q13 generated music + device voice · Q14 brand files taken from the PDF (need high-res) · Q15 NASA/ESA images with credit · Q16 guests play Solo, nothing saved · Q18 hosting: VPS recommended over Vercel. Q10 ranking: Elo rating from ranked duels + best Solo time per level, national (player's country, US default) and worldwide, Ranked-plan players only. Pending: Q9 contests (M10), Q17 ads (M11), Q19 full affirmation list.

## How to keep context

- Update **Continuity** below every ~5 user prompts and at the end of every milestone (a local hook in `.claude/settings.local.json` reminds every 5th prompt).
- At the same time refresh the memory files (`~/.claude/projects/.../memory/`): project overview + any new feedback or decisions. Facts that the repo already records belong here, not in memory.

## Continuity

_Last updated: 2026-11-30_

- **Done:** M0–M9, one local commit each. 84 PHP + 15 JS tests pass. Nothing pushed.
- **Latest session:** Stripe products/prices created in test mode (`plans:setup-stripe`), price IDs in `.env`, test Checkout session works. M9 National Rankings: Elo rating from ranked duels (`app/Rankings/Rating.php`, applied in `BattleService::finalize`), boards in `app/Rankings/Leaderboard.php` (rating + best Solo time per level, national/worldwide, Ranked-plan players only), `/rankings` page (Qwarterz only), rank card on profile, rating change in duel results.
- **User instruction:** do ONE milestone at a time when told; M10, M11, M13 are on hold until the user says to start them (said 2026-11-30: "abhi sirf M9").
- **Next:** wait for the user. Remaining: M10 Dash Contests, M11 Ads, M12 Breeze branding, M13 Admin, M14 QA/launch.
- **Open items:** `STRIPE_WEBHOOK_SECRET` empty (needs `stripe listen` locally / dashboard webhook in production) · client answers Q1–Q19 · high-res brand files · full affirmation list · real mail driver (now `log`) · hosting decision.
- **For the user:** screenshots in `feedback/screens-m2`, `screens-m3-m5`, `screens-m6-m8`, `screens-m9`; audio preview `feedback/m4-audio/`.
