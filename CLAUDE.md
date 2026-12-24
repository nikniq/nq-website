# nq-website

Laravel 13 games portal for nikniq.com: catalogue of games hosted on subdomains, favourites, and a central store of every player's scores and activity reported by the games over an OAuth-style SSO API. Replaces the games side of the older `nikniq.com` repo.

## Commands

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed          # demo@example.com / password (admin) + starter catalogue
php artisan serve                   # web root is public_html, not public
php artisan test                    # in-memory sqlite via phpunit.xml
./vendor/bin/pint                   # code style
```

Deployment: `deploy.sh` runs on the server (pull, composer if lockfile moved, migrate, optional seeder, optimize). `cx.sh [--fix | --mail addr | --seed-games | --admin list|grant|revoke|create|password email]` is a server-side setup checker (plain `./cx.sh` in a terminal shows a menu; `--check` or non-interactive runs report only); `--admin` wraps `php artisan portal:admin` and skips the checks that reads config through tinker; it needs no settings file. `--mail` sends a test message and a rendered sign-up email. `--seed-games` runs `GamesSeeder`; a plain run warns when catalogue rows differ from `GamesSeeder::GAMES`.

## Layout

- Web root is `public_html/` (`bootstrap/app.php` calls `usePublicPath`; Vite's `publicDirectory` is set too, but views need no build: CSS is plain `public_html/css/site.css`, linked with a `?v=filemtime` cache-buster).
- `routes/web.php`: catalogue, auth, dashboard, profile, `/sso/authorize` (needs `auth`), admin under `/admin` with `admin.` names.
- `routes/api.php`: `/api/sso/token` (client-authenticated), then `player`-middleware routes (`/api/sso/me|logout|favourite`, `/api/games/{slug}/events`), plus public `/api/games` and `/api/games/{slug}/leaderboard`.
- `app/Services/GameStatsService.php` is the only writer of `game_events` and `player_game_stats`; call `record()` rather than touching those tables.
- `config/portal.php` holds the name, token/code lifetimes, `play_events`, leaderboard and batch limits.

## Domain notes

- A `Game` row is both the catalogue entry and the SSO client (`client_id`, hashed `client_secret`, `redirect_uris` allow-list, `is_public` for PKCE-only clients). Route binding is by `slug`.
- `SsoCode` is one-time (`used_at`), 5 minutes. `PlayerToken` is a sha256-hashed bearer token, 30 days, revocable from `/profile` or `POST /api/sso/logout`. The `player` middleware sets `player`, `game` and `playerToken` request attributes.
- The SSO is standard OAuth 2.0 + OpenID Connect (`App\Support\Oidc`): discovery at `/.well-known/openid-configuration`, `/api/oauth/{userinfo,revoke,jwks}`, scopes openid/profile/email (stored on `sso_codes`/`player_tokens`; null scope = legacy SDK, all claims), RS256 ID tokens signed with `OIDC_PRIVATE_KEY` or `storage/app/oidc-private.pem` (generated on first use, gitignored). `prompt=none` gives `login_required` to guests; `nikniq.js` uses it for silent sign-in. `provider=google` sends guests straight to Google (when enabled) and back via `url.intended`; discovery lists `nikniq_login_providers`; the SDK has `signIn({provider:'google'})`, `providers()` and `mountSignIn(el)`. Issuer is `APP_URL`.
- The events endpoint rejects a token issued for a different game (403). Batches are capped at `portal.max_batch`.
- `GET /games/{slug}/play` records a `launch` event for signed-in users before redirecting; `launch` is not in `play_events` so it does not count as a play.
- Catalogue search is `App\Support\GameSearch` (PHP over the enabled games, so it matches translated descriptions/genres): all words by default, `"phrase"`, `-word`, `genre:`, `name:`, `is:featured|calm|new|favourite`, typo tolerance, relevance ranking; `?in=name` and `?match=any` come from the Advanced search panel. The layout JS mirrors the rules for instant filtering and fetches suggestions from `games.suggest` (`/games/suggest`) on first focus. The API catalogue still uses `Game::scopeSearch`.
- `Game::isNew()` (added in the last 30 days, not the first import) drives the New badge and `is:new`. Catalogue filters live in `Game::scopeFilter` (genre, featured, dementia, sort) and are shared by `GamesController@index` and the API catalogue; `Game::genres()` feeds the chips. `games.is_dementia` is seeder-owned (sixth element of `GamesSeeder::GAMES`).
- `GameStatsService::ranksFor` computes every rank for a player in one query (use it instead of looping `rankFor`); `recentGamesFor` feeds the Continue playing row; `Game::related` picks same-genre then featured games.
- `HallOfFameController` scores players 3/2/1 for top-three finishes per enabled game; `users.is_public` gates `/players/{id}` and hall-of-fame listing. Calm mode is `html[data-calm="1"]`, persisted in localStorage like the theme. The theme button cycles system (no `data-theme`, follows the device) → light → dark; dark form fields use `--input`.
- `public_html/js/nikniq.js` is the browser SDK games embed (PKCE sign-in, token in localStorage, batched `report()`); `/developers` documents it. Keep its API stable: games on other subdomains load it directly. Account deletion relies on the `cascadeOnDelete` foreign keys from users.
- Progress and recommendations: `App\Services\ProgressService` (read-only over game_events/player_game_stats) gives streaks, active days, games explored, milestones, the skills profile and recommendations. `App\Support\Skills::GAMES` maps every seeded game to skills (memory, logic, strategy, reflexes, spatial, focus; weights 1–3), and a test requires an entry per game. The profile weighs plays (diminishing after ~20) and leaderboard percentile; it is labelled "just for fun, not a medical or cognitive test". `dailyPick()` gives a game of the day (same for all guests, per-player for users, favouring untried/stale games, favourite genres and the weakest skill), shown via `games/_daily.blade.php` on the catalogue and dashboard.
- Favourites are a `user_id`/`game_id` pivot (`favourites`); toggled on the web via `POST /games/{slug}/favourite` and from games via `POST|DELETE /api/sso/favourite`.
- Sign-up is email-first (`Auth\RegisterController`): create password-less user, mail `App\Mail\VerifyEmail` (temporary signed route `register.verify`), the link logs in and sends to `register.password`. Users with `password = null` and no provider cannot log in; the login error offers a resend. The layout nags signed-in password-less users.
- Passkeys: `App\Support\WebAuthn` (no package, attestation `none`, ES256/RS256 via openssl; the browser's `getPublicKey()`/`getAuthenticatorData()` avoid CBOR), `Auth\PasskeyController`, `passkeys` table, `public_html/js/passkeys.js` (login button + autofill via conditional mediation; add/remove on `/profile#passkeys`). RP id and origin come from `APP_URL`; challenges are one-time in the session; sign counts must increase. Discoverable credentials, user handle `nq-user-{id}`.
- Password reset is `Auth\PasswordResetController` on Laravel's password broker (`password.*` routes); unfinished sign-ups get `VerifyEmail` again instead.
- Header links come from `$navLinks` in the layout (inline `@php(...)` only: a multi-line `@php ... @endphp` block in that file gets swallowed by the earlier inline ones). On phones they move into the `<details class="menu">` panel. Branded error pages (403/419/429/500/503) live in `resources/views/errors` on a standalone `minimal` template (no DB/session). Missing pages redirect to `/?missing=1` because unmatched routes have no session for a flash.
- Thumbnails render through `games/_picture.blade.php`: `Game::webpUrl()` finds a `.webp` sibling of a local jpg/png; pass `eager => true` for above-the-fold images.
- Visual design lives in the `/* ===== Design ===== */` block in `public_html/css/site.css` (it overrides earlier rules); the layout keeps only inline JS. Fonts (self-hosted, OFL, `public_html/fonts`): body text is Atkinson Hyperlegible Next (chosen for legibility; preloaded), headings/brand/card titles Plus Jakarta Sans. Base size 17px; small text is floored at .8rem; links inside running text are underlined (Readability block at the end of site.css). The catalogue shows a swipeable showcase carousel (`.showcase`, scroll-snap, arrows, dots, 6s autoplay off in calm/reduced motion) of up to 8 games with art, featured first, when no search/filter/sort is active; cards put the title under the art with one Play button.
- Screenshots: `games.screenshots` (admin textarea + upload) plus any images in `public_html/images/games/{slug}/` (`Game::screenshotUrls()`); `games/_shotgrid.blade.php` renders a grid (large-first mosaic in the featured hero from `galleryUrls()`, even grid of screenshots on game pages with `even => true`); clicking a tile opens the full-screen viewer with the thumbnail rail (side on desktop, below on phones), keys and swipe. `scripts/capture-screenshots.cjs` (Playwright) captures `shot-N.jpg` from the live games.
- SEO: the layout reads `title`, `description`, `image`, `og_type` and `jsonld` sections; set them per view. Mobile (≤640px) uses a compact two-column card grid defined in the layout CSS.
- Google sign-in lives in `Auth\SocialLoginController` (Socialite), enabled by `GOOGLE_OAUTH_ENABLED`. OAuth-only users have `password = null`; `User::hasPassword()` gates the login form, unlinking, and the current-password check. Tests mock `Socialite::shouldReceive('driver')` (see `tests/Feature/GoogleLoginTest.php`).
- Google Analytics: `portal.ga_measurement_id`, rendered by the layout in production only (`portal.ga_always` forces it).
- Seeded catalogue fields are refreshed on every `GamesSeeder` run; credentials and flags are insert-only. Hostnames in `GamesSeeder::GAMES` were verified live (e.g. `spaceinvaders`, `missilecommand`, `candy`, `lawyermemory`, `packman`); changing a host there also moves that game's `redirect_uris` on the next seed.
- `/sitemap.xml` is `SitemapController`, cached under `sitemap.xml`; the `Game` model forgets it on save/delete. `bootstrap/app.php` turns `NotFoundHttpException` on HTML GETs without a file extension into a redirect to `games.index`; API, assets and non-GET keep a 404.
- News articles live in the repo, not the database: metadata in `App\Support\News::ARTICLES` (newest first), body in `resources/views/news/articles/{slug}.blade.php`. `/news` and `/news/{slug}` are `NewsController`; the sitemap lists them.
- Game-page how-to-play notes are `App\Support\HowToPlay::TIPS`, keyed by slug; a test requires an entry for every game in `GamesSeeder::GAMES`.
- `/admin/reports` (`Admin\ReportController`, `App\Services\ReportService`): KPIs vs the previous period, daily column charts (`admin/reports/_bars.blade.php`, HTML bars coloured by `--chart` in site.css, hover tooltip, table fallback), per-game and top-player tables, CSV via `/admin/reports/export?report=games|daily&days=7|30|90`. Read-only queries; it never writes stats.
- Users soft-delete (`SoftDeletes`, `deleted_reason`): `/admin/players` can suspend (`User::suspend()` revokes tokens and DB sessions), restore, or hard delete (`forceDelete`, typed-email confirm); never self or the last admin. Suspended emails are blocked from login, sign-up and Google (`User::isSuspendedEmail`) and hidden from leaderboards/hall of fame/reports. Self-service account deletion is always a hard delete.
- Billing (`config/billing.php`, `App\Services\BillingService`, `App\Services\Stripe` = plain HTTP, no SDK): `/pricing` (Free vs Plus, monthly/yearly), `POST /billing/checkout` → Stripe Checkout, `/billing/success` syncs the session, `POST /billing/portal` → Stripe Billing Portal, webhook `POST /api/stripe/webhook` (signature-verified). `subscriptions` + `payments` (sales ledger, `user_id` nulls on delete) tables; `users.plus_until` caches the live subscription for `User::isPlus()` (Plus badge on leaderboards/hall/player page). Account deletion and suspension cancel Stripe subscriptions. Billing is off ("Coming soon") until `STRIPE_SECRET` and a price id are set. `/admin/sales` shows setup status, MRR, revenue, payments, subscriptions, CSV.
- `/admin/players/{id}` (`Admin\PlayerController@show`): edit name/email/verified/public, per-player usage charts, "What they see" dashboard preview, game sign-ins (revoke all), suspend/delete, account log. "View site as" impersonates non-admins (`session('impersonator_id')`); `RestrictImpersonation` (web group) makes it read-only and blocks SSO/play; `POST /impersonate/stop` returns. `App\Support\Audit::log()` writes `audit_logs` (logins and failures via auth event listeners in `AppServiceProvider`, plus every admin player action; `subject_label` keeps the email after deletion); `/admin/logs` charts and filters it. `users.last_login_at/ip`.
- Admin is the `users.is_admin` flag (`EnsureUserIsAdmin`, alias `admin`). The client secret is shown once after create/rotate via the `client_secret` flash.

## Conventions

- Public or unauthenticated POST endpoints get `throttle` middleware in the route file.
- Form validation for admin lives in `app/Http/Requests/GameRequest.php`; textarea/CSV fields are normalised in `gameAttributes()`.
- Migrations are additive; never edit a shipped migration.
- Seeders are idempotent (`firstOrCreate` by slug) so `--seed` on the server never clobbers admin edits.

## Languages

- Site languages are `portal.locales` (en, ja, fr, de, es). `SetLocale` (web group) picks `?lang=xx` (remembered in a `lang` cookie), then the cookie, then Accept-Language, then English. The layout emits hreflang alternates and a footer/menu switcher.
- UI strings use `__('English text')`; translations are `lang/{code}.json` keyed by the English text, plus `lang/{code}/validation.php` etc. After adding or changing a string run `php scripts/lang-keys.php --missing` and add it to every language file; `LocaleTest` fails if any key is missing.
- Translated content: `lang/{code}/games.php` (slug => description, used only while the DB text equals the seeded English, so admin edits win), `genres.php`, `howto.php` (same shape as `HowToPlay::TIPS`), `news.php` (slug => title/summary); article bodies in `news/articles/{code}/{slug}`, pages in `pages/{code}/{privacy,terms,developers}` (English fallback). `LocalizedContentTest` requires full coverage: add a translation when adding a game, tip or article.
- Not translated: admin pages, API messages, game names.
- JSON-LD in Blade must write `'@@context'`: Laravel 13 compiles `@context` as a directive (`JsonLdTest` guards this).
