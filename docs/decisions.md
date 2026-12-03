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
- **The style guide exists only in development.** In production the address does not exist. (Phase 1,
  prompt 1 also told search engines not to index development pages. Prompt 2 dropped that: the dev
  site is public.)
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

## Phase 1, prompt 2: the dev site on the server

### Hosting

- **The game gets its own PHP-FPM pool, user, socket, database, config, logs and sessions.** Nothing is
  shared with the other sites on the server, so a problem in one can't reach the other.
- **Two users: one runs the game, one deploys it.** The run user reads the code and the config and
  writes only sessions, temp files and logs. The deploy user owns the code, holds the deploy keys and
  runs git and Composer, and can't read the config. A file-write bug in the game can't become running
  code, and a broken PHP process can't reach the keys.
- **Every name the dev site uses on the server marks it as the dev site's.** The live game can get its
  own user, pool, database and config beside it later without renaming anything.
- **Read-only deploy keys, one per repo.** The private halves never leave the server.
- **The database password is made on the server and written straight into the config.** It is never
  printed, never on a command line, and in no repo. The game has no other secret yet.
- **The config sits outside every web root and checkout, readable only by the run user.**
- **Sessions live in the game's own folder and systemd-tmpfiles cleans it daily.** A session file goes
  after 7 days without use. PHP's own cleanup is off, because it runs only when visitors arrive. Prompt 3
  can change the lifetime when accounts arrive.
- **Tighter PHP limits than the server default for this pool.** 1M posts, no uploads, no shell
  functions, errors logged and never shown.
- **Composer comes from Ubuntu's package and runs as the deploy user with --no-dev.** The game has no
  runtime packages, so on the server Composer only builds the autoloader.

### Deploys

- **Releases with an atomic switch.** Each deploy exports both repos with `git archive` into a new
  release folder, so no .git folder is ever served. A `current` link is switched with one rename. nginx
  resolves the link once per request, so every request runs in one release, and OPcache never serves
  stale code.
- **The private content is exported into each release, and `content.path` may be relative to it.** Code
  and content switch and roll back together. An absolute path through the `current` link could mix
  them for up to two minutes, because PHP caches where links point.
- **Root only orchestrates.** Jim runs `sudo freecountry-deploy dev`. Each step runs as the
  least-privileged user that can do it. No sudoers change, and Claude Code can't deploy.
- **A database dump before any migration runs, the newest 10 kept.** A quick undo for a bad migration.
- **Every migration must keep working with the previous release's code.** Then a code rollback is
  always safe, and rollback is one command.
- **A health check after every switch.** If the site doesn't answer 200, the deploy switches back on its
  own.
- **The deploy script is checked by shellcheck in CI.**

### Web

- **HTTPS on all three names, with HTTP sent to HTTPS and www sent to the bare domain in one hop.**
- **HSTS for one week, with no includeSubDomains and no preload.** Easy to back out while the setup is
  new. It can grow once the live site is settled.
- **nginx sends the same security headers as the game, plus HSTS, on everything it serves itself.** A
  test keeps the header snippet equal to `SecurityHeaders::all()`.
- **Only the front controller runs PHP.** The web root is public/, so nothing outside it can be reached.
  Hidden files and any .php address get 404. The bare domain runs no PHP at all.
- **Caching:** asset addresses with `?v=` are cached for a year and never change. Assets without it get
  a week. The holding page is `no-cache`. Game pages stay `no-store`, sent by PHP.
- **Access logs leave out query strings,** so tokens in links (invites, resets) never land in a log.
- **No http2 for now.** On the server's nginx it is set per listening address, so turning it on here
  would change every other site.
- **No IPv6 (AAAA) records for the game yet.** Jim handles IPv6 separately.

### The holding page

- **freecountrygame.com shows a static holding page until launch.** Plain HTML and CSS in
  public/holding/, with the game's fonts and colors and no outside requests. It is served from the dev
  release, so it deploys with the game. Unknown addresses show it with a 404 status.

### The dev site

- **The dev site is public and open to search engines.** No password and no noindex. Sign-up there will
  be invite-only. It runs in development mode, so the style guide is there.
- **Visitors never see error details, even in development.** PHP's display_errors is off for the pool,
  and the game shows only a reference code.
- **A "Force a test error" button on the style guide, behind `app.test_error_button`.** It proves on the
  public site that a crash shows only a reference code. It is off by default, it is a POST with a CSRF
  token so crawlers can't set it off, and production refuses the setting.

### Process

- **Claude Code merges when Jim says the review passed.** With a merge commit, pinned to the reviewed
  commit, and then it confirms main is green.
