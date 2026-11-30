# Qwarterz — Milestones

Source spec: `feedback/Qwarterz spec.pdf` (8 pages).
Goal: when every milestone below is done, the product matches the spec.

**Two sites, one codebase**
- **Qwarterz.com**: full version with subscriptions, ranking, ads and Dash Contests.
- **breezeqwarterz.com** (Breeze edition): all free, no ranking, no ads.

---

## Tech stack

Packages are installed in the milestone that needs them, not up front.

| Area | Choice |
|---|---|
| Backend | Laravel 12 (PHP 8.3), MySQL |
| Frontend | Blade + Vite + Tailwind (Laravel defaults), vanilla JS ES modules for the game (no SPA framework) |
| Auth | Laravel Fortify (backend only, our own Blade views) |
| Realtime | Pusher + Laravel Echo (`pusher-js`) |
| Payments | Stripe via Laravel Cashier |
| Queue / jobs | Laravel `database` queue driver |
| Tests | PHPUnit (ships with Laravel) + Node's built-in `node:test` for JS (no extra install) |
| Profanity filter | Our own word list (no package) |

---

## Game rules (how we read the spec)

Items marked **(Qn)** are assumptions. Each has a matching question in `feedback/questions.md`.

- **Board:** a 3×3 grid of Quarters. The 8 outer Quarters are colored, and the center Quarter is **Empty**.
  Each Quarter is N×N squares, so the board is 3N×3N.

  | Level | Quarter size (N) | Board | Spheres (8 × N²) | Row-bonus window |
  |---|---|---|---|---|
  | Beginner | 2×2 | 6×6 | 32 | 7 s |
  | Intermediate | 3×3 **(Q1)** | 9×9 | 72 | 12 s |
  | Advanced | 5×5 | 15×15 | 200 | 21 s |
  | World Renown | 7×7 | 21×21 | 392 | 30 s |

- **Base Color:** each Quarter has a fixed base color, marked before the game (framed or highlighted Quarters).
  The 8 base colors are picked at random from the calming palette each game, with no bright, intense red.
- **Scramble:** at the start of each game the computer shuffles all spheres across the 8 Quarters, and the center starts empty. A computer check confirmed that on all 4 levels the moves can reach every arrangement, so every shuffled board can be solved.
- **Win:** every Quarter holds only spheres of its own base color, and the Empty center is completely empty.
- **Slide Row:** hold the first or last sphere of a row until the option appears, then push or pull it. The whole run of spheres moves into the empty squares, and spheres bump and push their neighbors.
  - Sliding over several empty squares counts as 1 move.
  - Columns slide too, since the spec shows up and down arrows. **(Q3)**
- **Spin Row:** only offered for a row that is in the Empty center. 180° reverses the order of the row. **(Q4)** Spin = 1 move, so spin + slide = 2 moves.
- **Swap:** press Swap, then tap 2 Quarters. Their spheres trade places and the base colors stay put. Unlimited swaps, 1 move each. **(Q5)**
- **Scoring:**
  - Each matched row = **+300**. A matched row is a full row inside a Quarter in its base color. **(Q2)**
  - **+100 bonus** (animated) if that row is matched within the level's time window. **(Q2)**
- **Timer:** counts up. The player's best is their **lowest time** for each level ("Beat your lowest score"). **(Q6)**
- **Anti-cheat:** the server picks the scramble seed, the client sends its move log, and the server replays it in PHP to check the result. Only checked results count for ranking, multiplayer and contests.

---

## M0 — Project setup
- [x] `git init`, with the repo-local author set to `stallyons-developer1 <stallyons.tester@gmail.com>`
- [x] Add `feedback/` to `.gitignore` (the spec PDF lives there)
- [x] Install Laravel 12 in the repo root; set up MySQL `.env` and the app key; run the default migrations
- [x] Vite + Tailwind build works; base layout (dark, space theme placeholder)
- [x] Add an **Edition** config (`qwarterz` / `breeze`) chosen by domain, so every later feature can check it
- [x] Add a README with local run steps

**Done when:** `php artisan serve` + `npm run dev` show the base page, the first commit is made, and `feedback/` is ignored.

## M1 — Game engine (logic only, no UI)
- [x] JS engine module: board model, levels (N = 2, 3, 5, 7), base colors and the empty center
- [x] Seeded RNG and a solvable scramble
- [x] Moves: Slide (rows and columns, bump/push, multi-square), Spin (180°/360°), Swap Quarters, plus the move counter
- [x] Matched-row detection, scoring (+300) and timed bonus (+100 within 7/12/21/30 s), and win detection
- [x] PHP mirror of the engine, used for server replay and validation
- [x] Shared JSON test fixtures so the JS and PHP engines give the same result; unit tests on both sides

**Done when:** all 4 levels can be scrambled, played by move log and solved in tests, and JS and PHP agree on every fixture.

## M2 — Board UI and controls
- [x] Board renders for all 4 levels and fits on desktop and mobile (21×21 included)
- [x] Spheres are 3D neon, glowing balls with a floating "jiggle"
- [x] The wireframe grid is mostly invisible but shows where spheres can go, including in the center
- [x] The board is slightly transparent over the background
- [x] Pregame marking: base-color frames or highlights on each Quarter
- [x] Hold the end piece until the option appears (**Slide Row** / **Spin Row**), then drag to push or pull; works with touch and mouse
- [x] Spin animation (180°/360°); Swap button, then tap 2 Quarters, with a swap animation
- [x] HUD: count-up timer, moves, points, and the "+300" / "+100 bonus" animations
- [x] Short how-to instructions shown beside the board
- [x] Win screen; on fail or quit, a random **failure message** from the spec list
- [x] Undo is not in the spec, so it is not added

**Done when:** a full Solo game is playable in the browser on all 4 levels, on phone and desktop.

## M3 — Look and feel
- [x] Calming color palette taken from the spec swatches; colors are random per game; bright red is excluded
- [x] Space or nebula backgrounds that rotate at random each course, or can be picked by the player **(Q15)**
- [x] Intro or home screen: spinning color wheel, "Spin to Begin"
- [x] Qwarterz logo (light and dark), favicon, mascot (Jay the eagle), "Powered By" logo **(Q14)**
- [x] Home, level select and mode select screens

**Done when:** the whole app has the final visual style from the spec.

## M4 — Sound, music and voice
- [x] Sound effects for: moving pieces, selecting a mode, spinning a row, sliding a row (plus win and bonus)
- [x] Calm background music for meditation
- [x] Background voice speaking **all** affirmation phrases from the spec, with a radio-chatter "static" effect **(Q13)**
- [x] Separate mute and volume controls for sound effects, music and voice; saved per player

**Done when:** all audio plays during the game and every channel can be muted or adjusted.

## M5 — Accounts and Solo mode
- [x] Register, login, logout, password reset and email verification (Fortify + Blade)
- [x] Profile: display name, country, avatar, audio settings
- [x] Solo: the server issues a seed, the game is played, and the move log is submitted and checked
- [x] Game history and personal best (lowest time) per level
- [x] Guest play for Solo without saving results **(Q16)**

**Done when:** a logged-in player's Solo results are checked, saved, and shown in history and personal bests.

## M6 — Payments and subscriptions (Stripe)
- [x] Install Laravel Cashier (Stripe); set up products and prices in Stripe (`php artisan plans:setup-stripe` creates them once Stripe test keys are in `.env`)
- [x] Plans:
  - **Ranked** $4.99/mo: national ranking + Multiplayer + Group + Messaging
  - **No Ads** $6.99/mo
  - **Advertiser** $11.99/mo: can upload ads
- [x] Stripe Checkout, Billing Portal (cancel or change), Stripe webhooks
- [x] Feature gates (middleware or policies) per plan, turned off on the Breeze edition
- [x] Stripe only; Square is not included **(Q11)**

**Done when:** test-mode subscriptions unlock and lock the right features from start through cancel.

## M7 — Realtime, Multiplayer and Messaging
- [x] Install broadcasting with Pusher, plus Laravel Echo
- [x] Online players list (presence channel), so players can see who is active and challenge them
- [x] Challenge, accept and decline flow; both players get the **same board** (same seed)
- [x] Live opponent progress (points, matched rows, finished); result screen **(Q7)**
- [x] Multiplayer results are **ranked**
- [x] Messaging: 1-to-1 and in-game chat, subscribers only, with the profanity filter
- [x] Invite friends by SMS from inside the site **(Q12)**

**Done when:** two subscribed players can find each other, play the same board live, chat, and get a ranked result.

## M8 — Group mode
- [x] Group lobby: create or join, 3 to 21 players
- [x] Every player gets the same board; a live leaderboard shows during the game
- [x] Winner is whoever has the highest points or solves the entire board first **(Q8)**
- [x] Final ranking of all players from 1st to last
- [x] Group chat (subscribers only, no profanity)
- [x] Group results are **not** ranked nationally

**Done when:** a group of 3 or more can play one board together and see the full 1st-to-last ranking.

## M9 — National Rankings
- [x] Ranking for subscribers only ($4.99/mo), fed by Multiplayer and Solo results **(Q10)**
- [x] Leaderboards per level, with national (country) and overall views
- [x] Rank shown on the player's profile

**Done when:** rankings update automatically from checked games and show only subscribed players.

## M10 — Dash Contests
- [x] Contest: a 3-game stretch, any level; the admin creates contests
- [x] $25 entry fee paid through Stripe; the contest starts only with **10 or more players**, otherwise entries are refunded automatically
- [x] Winner rule: first to finish / points / lowest time across the 3 games **(Q9)**
- [x] Prizes: 1st $100, 2nd $50, 3rd $50; payouts handled by the admin **(Q9)**
- [x] Contest rules page and contest history

**Done when:** a test contest runs from entry payment through 3 games and results to winners recorded for payout.

## M11 — Ads
- [x] Advertiser ($11.99/mo) uploads an ad (image + link + title) **(Q17)**
- [x] Admin approves or rejects ads before they go live
- [x] Ad slots shown on Qwarterz.com only, hidden for **No Ads** subscribers and on Breeze
- [x] Basic impression and click counts for the advertiser

**Done when:** an approved ad shows to regular players and never to No-Ads subscribers or on Breeze.

## M12 — Breeze edition (breezeqwarterz.com)
- [x] A separate Laravel project (`STY/breezeqwarterz`, like BreezeWyngTips): everything free, no ranking, no ads, no payments
- [x] Modes: Solo, Multiplayer + Messaging (see other active players to challenge), Group
- [x] Breeze plane logo in the upper-left corner **(Q14)**
- [x] Footer links: all Breeze game sites, flybreeze.com, Qwarterz.com **(Q14)**
- [x] "Powered By" logo + mascot

**Done when:** opening the Breeze domain gives the free version with Breeze branding, and no paid features appear.

## M13 — Admin panel
Not described in the spec, but needed to run ads, contests and moderation.
- [x] Admin role and a simple Blade admin area
- [x] Users (view, ban), subscriptions (view)
- [x] Ads approval, Dash Contest management (create, results, mark payouts paid)
- [x] Content: affirmation phrases, failure messages, backgrounds, music, profanity word list
- [x] Chat reports and moderation

**Done when:** the client can run day-to-day operations without a developer.

## M14 — QA, launch and handover
- [ ] Cross-browser and device testing (iOS Safari, Android Chrome, desktop); performance check on 21×21
- [ ] Security: rate limits, CSRF, validation, and the anti-cheat replay on every scored game
- [ ] Legal pages: Terms, Privacy, Subscription terms, Contest rules **(Q9)**
- [ ] Production setup: hosting, domains, SSL, queue worker, scheduler, Stripe live keys, Pusher live app **(Q18)**
- [ ] Final full pass against the spec PDF, checking every line
- [ ] Push to the git remote, only when told "push karo"

**Done when:** both sites are live, every spec item is checked off, and the client signs off.
