# Technical decisions

Every technical decision, with one line on why. Add new ones as they are made, with the prompt that
made them. If a decision changes, edit it here and say what replaced it.

## Set before the build started

- **Plain PHP and MariaDB, no framework.** The game is small and meant to last; plain PHP keeps every
  request easy to follow and cheap to run, with nothing to upgrade but PHP itself.
- **Composer for a few proven libraries only.** Every dependency is code to trust and update, so each
  one has to earn its place.
- **Two repos: public code, private content.** The code can be shown to anyone, while the story and the
  slur filter list stay private.
- **GitHub Actions on the public repo only.** The content repo holds writing, not code, so it has
  nothing to build or test there.
- **Brevo for email.** It sends account email, like password resets, from the game's own domain.
- **freecountrygame.com, with dev.freecountrygame.com for testing.** Jim tries every change on the dev
  site before players see it.
- **One balance file for every game number.** Tuning the game means editing one file, never hunting
  through code.
- **Art loaded by name.** Swapping placeholder art for finished art is a file swap with no code change.
- **Self-hosted fonts.** No requests to font services, so no tracking and no outside server to wait on.
- **Secrets only on the server.** A leaked repo can never leak a password.

## Phase 1, prompt 1: repos and skeleton

### Platform

- **Target PHP 8.3.** It is the server's default PHP (8.3.6). Composer is pinned to PHP 8.3.6 so the
  lock file always installs there. CI also runs PHP 8.4, so an upgrade holds no surprises.
- **MariaDB 10.11.** It is what the server runs. CI tests against the same version.
- **Text is utf8mb4 with the utf8mb4_uca1400_ai_ci collation.** Full Unicode, and the newest MariaDB
  sorting rules.

### Code

- **PHPUnit 12 and PHPStan 2 at level max with strict rules, and no baseline.** Problems get fixed, not
  filed away.
- **Templates in templates/, not in src/ or public/.** They are plain PHP and are never served directly.
  PHPStan checks them too.
- **The config loader lives in src/Config/.** config/ holds only data files: the example, the balance
  file and the routes.
- **The real config is a PHP file outside the project, found through the FREECOUNTRY_CONFIG
  environment variable.** The loader refuses a config file inside the project, so secrets cannot be
  committed by mistake. Every key is required, unknown keys are errors, and production requires secure
  cookies.
- **A small router with exact paths and named parameters.** No trailing-slash guessing, so every
  address has one form.
- **The PHP built-in server for local work (bin/serve).** Nothing else to install to try the game.

### Security

- **CSRF tokens are a secret per session, masked differently each time they are printed.** Masking
  defeats attacks that read secrets from compressed pages. Every POST is checked in one place, before
  any page code runs.
- **PHP's own sessions, started only when needed.** Pages that need no session set no cookie. The
  cookie is named `fc`, or `__Host-fc` over HTTPS, which browsers lock to this exact site.
- **A strict Content-Security-Policy with no inline code.** Only the site's own scripts, styles, fonts
  and images can load, which blocks most injected code.
- **Security headers for pages are sent by PHP.** The server config will add HSTS and the same headers
  for static files when the server is set up, in a later prompt.
- **Errors are logged with a short reference code and players see a plain error page.** Players never
  see error details, and the code finds the full error in the log.

### Data

- **Migrations are numbered SQL files that only go forward.** Each runs once, in order, inside a lock.
  The runner remembers each file's checksum and warns if one was edited after it ran. Rolling back means
  restoring a backup, so back up before migrating the live site.
- **The database session runs in UTC with strict SQL mode and real prepared statements.** Times are
  stored the same way everywhere, bad data is refused instead of trimmed, and values never mix with SQL.
- **Times are shown in game time (America/New_York) on a 24-hour clock.** One `GameClock` class does
  every conversion, so 0400 means 0400 Eastern everywhere.
- **Content is JSON with a manifest and a format version.** JSON is easy to edit by hand. The version
  lets the format change later without old files breaking quietly. Every file is checked when it loads
  and by bin/content-check.
- **Database tests need a database whose name ends in _test.** The tests empty it before each test, so
  a real database can never be pointed at by mistake.

### Look

- **Colors are CSS tokens checked by tests.** Every text pairing must pass WCAG AA (4.5:1) and every
  bar, border and focus ring must pass 3:1, or the build fails. The pairs are listed in
  docs/design.md.
- **Fonts come from the Fontsource packages (version 5), as woff2 files, latin and latin-ext only.**
  The fonts' own GitHub repos could not be reached from the build session. Fontsource republishes the
  same open-licensed fonts unchanged.
- **Art formats are tried in this order: avif, webp, png, jpg, svg.** Finished art wins over a
  placeholder SVG that was left behind. An unknown name shows the "missing" image and logs a warning.
- **The style guide exists only in development.** In production the address does not exist. Pages in
  development tell search engines not to index them.
- **No JavaScript framework.** One tiny script lets iOS show the pressed state on buttons. The game
  works without it.

### CI

- **GitHub Actions on ubuntu-24.04 with a MariaDB 10.11 service container.** Standard hosted runners
  only. Lint, PHPStan, the content check and PHPUnit run on every push and pull request.

## Phase 1, prompt 1 fixes: game design calls

- **No direct messages and no player-vs-player.** This is for player safety and fairness, with players
  as young as 13. Players talk only in public, on the radio net, and fight only the game's enemies.
- **Supplies are the only currency.** There is no money. Every price and reward is counted in
  supplies, so there is one number to read and one to balance.
- **The level cap is 10 for chapter one.** It rises with each chapter. The cap lives in the balance
  file as `player.max_level`.
