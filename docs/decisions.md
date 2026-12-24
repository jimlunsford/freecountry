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
  committed by mistake. Every key is required and production requires secure cookies. (Prompt 1 also
  made unknown keys errors. Prompt 3 dropped that: see below.)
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
- **Read-only deploy keys, one per repo.** The private halves never leave the server. They were added in
  GitHub's web page, because the build session's GitHub access refused the deploy keys API.
- **The database password is made on the server and written straight into the config.** It is never
  printed, never on a command line, and in no repo. The game has no other secret yet.
- **The config sits outside every web root and checkout, readable only by the run user.**
- **Sessions live in the game's own folder and systemd-tmpfiles cleans it daily.** A session file goes
  after 7 days without use. PHP's own cleanup is off, because it runs only when visitors arrive. Prompt 3
  kept the 7 days: the remember-me token, not the session, carries a 30-day login.
- **Tighter PHP limits than the server default for this pool.** 1M posts, no uploads, no shell
  functions, errors logged and never shown.
- **Composer comes from Ubuntu's package and runs as the deploy user with --no-dev.** (Prompt 3 added
  PHPMailer, the first runtime package, so a deploy now downloads it, from a local cache after the
  first time.)
- **Composer was installed with needrestart in list mode (`NEEDRESTART_MODE=l`).** On the server,
  needrestart runs in automatic mode from the apt hook, so a plain install could have restarted nginx,
  PHP-FPM or MariaDB under the other sites. List mode only reports what would need a restart. Nothing
  restarted.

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
- **The pre-migration dumps and the deploy keys stay out of the nightly backup, on purpose.** The
  nightly job already dumps the live database itself, so the local dumps would only be a second copy of
  player data. A lost deploy key is replaced in a minute, and a copy of one in a backup is one more place
  it could leak from.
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

## Phase 1, prompt 3: accounts

### Email

- **PHPMailer 7 sends email, over Brevo's SMTP relay.** It is the most used PHP mail library, maintained
  for over 20 years, and it is one package with no dependencies of its own. Symfony Mailer is as good
  but brings a dozen Symfony packages. PHPMailer handles SMTP, TLS, login, encoding and the plain text
  plus HTML message, which is all the game needs.
- **Port 465, encrypted from the first byte.** Any other port must offer STARTTLS or nothing is sent,
  so the SMTP login never crosses the network in the clear. The `X-Mailer` header is left out, and the
  server greets Brevo with the site's own name.
- **Every email is plain text plus a simple HTML version, from the same lines.** The HTML uses the
  game's colors, taken from the CSS tokens, with inline styles because email clients ignore stylesheets.
  No images, no remote files, no tracking pixels and no tracked links. Every link is also written out in
  full, for mail apps that show only text.
- **Brevo adds its own open and click tracking, and it stays on.** Brevo puts a hidden image in the
  HTML version of every email and sends its links through Brevo's servers first. Its per-contact
  tracking consent setting, set to not track unknown contacts, did not remove either one from email
  sent over SMTP. Brevo's API can mark each email as not tracked, but moving to the API is not worth it
  for account email. Jim decided to leave it. The Privacy page says what Brevo counts. The plain text
  version keeps the game's own links.
- **Brevo also adds a List-Unsubscribe header to every email.** Gmail may show an Unsubscribe link next
  to the sender. A player who taps it may stop getting account email, resets included, until the
  address is unblocked in Brevo. Only Brevo's Enterprise plan can swap it for a List-Help header.
- **From is `Free Country <noreply@freecountrygame.com>` and Reply-To is support@freecountrygame.com on
  every email.** Replies reach a person.
- **Emails are queued and sent after the page is out.** A page that sends an email takes no longer than
  one that doesn't, so timing can't tell anyone whether an address has an account. A failed send is
  logged without the address.
- **Links in emails start with the new `app.url` setting, never the address the request came in on.**
  A forged Host header can't point a reset link at someone else's site.
- **`mail.transport` "log" writes emails to the log instead of sending them.** Tests and local runs use
  it. Production refuses it.
- **The SMTP login and key are typed into deploy/freecountry-mail-setup on the server.** It reads the
  key hidden, checks it against Brevo before saving, backs up the config, writes the key in and never
  prints it. The key reaches PHP only on standard input, never on a command line or in the
  environment. The PHP runs as the game's run user, which owns the config, so root never runs code
  from the config. The script is in this repo so it is reviewed and checked by ShellCheck like the
  deploy script, and it works for the live site later. A test keeps its list of config keys equal to
  the game's.

### Sign-up

- **Sign-up keeps its answers in the session and writes nothing to the database until the last step.**
  So a player who stops partway, or gives an age under 13, leaves nothing behind, and an invite code is
  spent only when the account is made. The password is hashed at its step, so only the hash waits in
  the session.
- **Invite codes are 12 characters of Crockford's base 32, like 7KQ2-M9XD-3RTA.** 60 random bits, no
  letters that look like 1 or 0, and typing is forgiving. Only a hash of each code is stored, so codes
  are shown once, when they are made.
- **A taken email gets the same "check your email" page as a new one.** The owner gets a short note
  instead, at most three a day.
- **Passwords: at least 12 characters, at most 256, any characters, no composition rules.** The upper
  limit only bounds the work of hashing.
- **Passwords are checked against Pwned Passwords, with padding on.** Only the first five characters of
  the SHA-1 hash leave the server, and padded answers hide which prefix was asked about from anyone
  watching the size of the reply. If the service can't be reached, the local list is the only check and
  the miss is logged.
- **The local list is the 30,000 most common passwords from zxcvbn (MIT), stored as hashes.** The repo
  holds no readable list, and some of those words are offensive. The check also refuses a listed word
  with only digits or symbols added, like "password123!".
- **Passwords are hashed with Argon2id at 19 MiB, 2 passes, 1 thread.** OWASP's lighter recommended
  setting: strong, and light enough that a burst of logins can't crowd out the server's other sites. A
  login for an unknown email checks a dummy hash, so it takes as long as a real one.
- **Names are compared in a folded form.** Capitals don't matter, and lookalike forms (a full-width
  "Ｓａｍ") count as the same name. Names are stored in Unicode's composed form.
- **The slur and reserved name filters see through separators and number swaps.** "s.a.m.p.l.e" and
  "s4mple" match "sample".
- **The age question asks for the birth month and year only.** A player is counted as 12 until the end
  of their 13th birthday month, because the day is unknown. That errs toward keeping a 12-year-old out.
  The age step's footer leaves out "Ages 13 and up", so the page doesn't hint at the answer.
- **Under 13 stores nothing in the database.** The browser gets a session flag and a 30-day cookie
  with nothing personal in it, so it can't simply try again. Clearing cookies gets around it, as with
  any site; storing more to stop that would mean keeping data about a child.
- **The background is stored as one of seven fixed ids.** The bonuses come in later phases.

### Links in emails

- **Tokens are 32 random bytes. Only their SHA-256 hash is stored, and each works once.** Verification
  links last 24 hours, reset links 1 hour.
- **Opening a link shows a page with one button. The button does the work.** Mail scanners that open
  every link can't use one up, and the token leaves the address bar at once, so it isn't left in the
  browser's history.
- **Confirming an email doesn't log the player in.** A forwarded link can't hand someone the account.
  Resetting a password also confirms the email, because it proves the inbox is theirs.
- **Resend and reset are rate limited.** Verification emails: one a minute and five a day per account.
  Reset emails: three an hour per address and ten requests an hour per network. Wrong invite codes:
  ten an hour per network.

### Login

- **The login throttle is borrowed from Bonumark Stream 0.8.7, tagged in the code.** Failures count per
  account from one network (5 free) and per network across all accounts (20 free) over an hour. Past
  that, each try waits a delay that doubles from 1 second up to 15 minutes. There is never a hard
  lockout, and nothing slows an account down from a network that hasn't failed. A refused try checks no
  password. IPv6 addresses count by their /64 network. Emails and addresses are stored only as hashes,
  for a day.
- **A login gets a new session ID and a new CSRF secret.**
- **Staying logged in uses a selector and validator token in its own cookie** (`__Host-fc_remember`:
  Secure, HttpOnly, SameSite=Lax). Only a hash of the validator is stored. The token is replaced every
  time it logs a device back in, and at most once an hour during a visit, so the 30 days always count
  from the latest visit without a database write on every page.
- **A replaced token used again means it was copied.** Every token for that player ends and every
  session logs out. A token replaced in the last 60 seconds still works without alarm, because two
  pages opened at once both carry the old one.
- **"Log out everywhere" works through a counter on the player.** Each session remembers the counter
  from its login. A password change or reset, or a stolen token, raises it, and every older session is
  logged out on its next page. PHP's session files can't be listed by player, so this is the only way
  to end them all.
- **"Keep me logged in" is ticked by default.** It is a phone game played once a day.

### The site

- **The landing page is the front page for visitors. A logged-in player goes straight to /town.**
- **Tabs whose screens aren't built show "Soon" and aren't links.** Today only Town is built.
- **Config: keys the code doesn't know are now allowed.** Every key is still required, so a misspelled
  key still stops the app, as a missing key. Allowing extra keys lets a new key go into the config
  before the release that reads it, and lets a rollback to an older release start. (This prompt's own
  release still needs its keys first, because the release before it refuses extra keys.)
- **nginx rate-limits POSTs to the account forms: 20 a minute per address, with a burst of 20.** A
  person never meets it. A script flooding the forms gets 429 before PHP does any work. It lives only in
  the game's own nginx files.

### Command line

- **`bin/invite` makes and lists invite codes, and `bin/admin` grants or revokes the admin flag.** On
  the server they run as the game's run user through sudo, because only that user can read the config.

## Phase 1, prompt 3 fixes: after the release check

### Links in emails

- **A used verification link is kept until it would have expired, and opening it again says the email
  is already confirmed.** In the release check, a mail scanner opened the link and pressed its button
  39 seconds after the email arrived, so the player saw "Link expired" and thought sign-up had failed.
  Now the page says "Your email is already confirmed. Log in." with a Log in button. A link that never
  existed, was replaced by a newer one or has truly expired still says it expired.
- **A used link never logs anyone in and never confirms anything again.** It only chooses which page
  to show. Anyone holding the link, a scanner included, learns no more than that the email is confirmed.
- **Used links live in their own table, used_verification_tokens.** Pressing the button moves the
  token's hash there in the same transaction, with its original expiry. A flag on the old table would
  be unsafe: the previous release doesn't know the flag, so after a rollback a used link would work
  again. With a separate table, a rollback simply forgets used links, as before. Used rows past their
  expiry are cleared whenever another link is used.
- **Reset links aren't kept.** Using one means typing a new password, which a scanner can't do.

### Command line

- **`bin/player delete EMAIL` deletes a player and everything tied to them, in one transaction.** It
  shows the player it found and deletes only after someone types yes. Tied to a player: their row,
  their verification links (used ones too), reset links and remember-me tokens, every login attempt
  made with their email, and the rate-limit counts kept against their email. The code deletes from
  each table by name instead of trusting the foreign keys' cascade, so it can report exact counts. A
  new table keyed to a player must be added to PlayerDeletion, and a new rate-limit scope keyed by
  email to `Accounts::EMAIL_LIMIT_SCOPES`.
- **It deletes only the player it showed.** If the player's email changed or the player went away
  while the question waited, nothing is deleted.
- **The invite code they used stays spent.** Its link to the account is cleared, and `bin/invite list`
  shows "(account deleted)". A code that came back to life would be a surprise.
- **Counts kept only per network stay.** They belong to no one player and age out within two days.
  Deleting the player's login attempts does lower that network's own failure count, which is fine for
  a deliberate admin action.
- **The log records the player's id and what was removed, never the email address or the name.** The
  terminal shows the email, so the person running the command can check it is the right account.
- **A deleted player's sessions end on their next page.** A session holds only the player's id, and
  that id no longer finds a player. MariaDB doesn't reuse ids.
- **A deleted email and name are free to sign up again.**

## Phase 2, prompt 1: content and the town

### Phase 2 targets (decided Dec 3, 2026)

Prompts 2 and 3 build to these. Each number goes in config/balance.php when the code that uses it is
built.

- **A day of play takes 10 to 15 minutes: 15 patrols a day, fights of 3 to 5 rounds.**
- **Quiet pays half, Patrol pays normal, Hunt pays double.** Hunt's better chance of enemy gear comes
  with gear in Phase 3.
- **Difficulty.** A careful player who heals when hurt ends the day in the aid station about 1 day in 5
  on Patrol, and about every other day if hunting a lot. Most losses come from pushing on with low
  health. A fight simulator in the tests proves the odds (prompt 2).
- **Healing.** Natural healing takes a player from empty to full in about 4 hours. A full heal at the
  aid station costs about what 2 Patrol wins bring in. Everyone is at full health at 0400.
- **Events.** About 1 patrol in 5 is an event instead of a fight, a bit more on Quiet and a bit less on
  Hunt. An event can cost health or carried supplies but never drops a player below 1 health. Some
  events turn into a fight, which works like any other fight.
- **Enemies: the eight Columbus enemies.** Scouts show up mostly on Quiet, heavies mostly on Hunt.
  Phase 3 adds the other 16.
- **Starikov's loudspeaker: one line per game day, the same for everyone, changing at 0400.** The order
  is shuffled, and no line repeats until all 30 have played.
- **Harlan's standing orders: one at a time, changing at 0400.** Phase 4 briefings add milestone orders
  on top.

### Content

- **Content format 2: an event choice may leave out `"text"` and may add `"sometimes"`.** Writing Batch
  1 has choices whose only result is a number or a fight, with no line after it, and choices that
  usually end one way and sometimes another, each with its own line. Two optional fields on a choice
  hold both. Nothing else in the format changed. docs/content-format.md has the details.
- **The format number went from 1 to 2.** Each release reads only its own format, so old code refuses
  new content instead of misreading it. Merge the content pull request first, then the code, then
  deploy. A deploy between the two merges stops at the content check and the site keeps running the
  release before.
- **An event with no choice in the batch gets one choice.** A straight fight gets "fight", labeled
  "Fight" (Jim's call in review). Every other one gets "move-on", labeled "Move on".
- **Each enemy has a name for use inside a line, `"name_in_line"`, in its content file:** "the recon
  scout", "the halcón". The game fills `{enemy}` with it and capitalizes it at the start of a line
  ("The halcón"), so a name never shows capitalized in the middle of a sentence. The content check
  requires it for every enemy. Prompt 2 does the filling in.
- **The in-line name joined format 2 instead of making a format 3.** Format 2 had not been released
  yet, so no release reads format 2 without it.
- **bin/content-check also checks what the game reads.** After the format, it checks that every file and
  line list the game reads is there, that events/ matches config/events.php both ways, and that lines
  use only the placeholders the game fills in. The deploy runs it on the private content, which has no
  CI of its own, so content the game can't read never goes live. src/Content/ContentContract.php lists
  what the game reads.
- **The game logic is recorded by id in config/enemies.php and config/events.php.** Each enemy's faction
  and role, and what each event choice does. They hold no story text and no numbers: sizes are "small"
  or "medium", and every size and chance is a named number in config/balance.php. src/Game/Catalog
  reads both files and refuses anything it doesn't understand. Prompt 2 wires them into patrols.
- **A choice either always ends one way, or usually ends one way and sometimes another.** One balance
  number, `events.sometimes_percent`, is the chance of the "sometimes" result for every two-way choice.
  A result is a list of effects (gain or lose supplies or health, by size) or a fight with a named
  enemy, which is the whole result. An empty result means nothing happens.
- **content-sample/ has a placeholder file for every id the game reads.** The game runs on it alone. A
  test checks that the logic and content-sample/ name the same ids.
- **The story's characters are reserved player names.** Their full names, ranked names and unusual
  surnames are blocked anywhere in a name. A full name that sits inside a longer common name is blocked
  only as whole words, in each spelling a name can hold. Common surnames on their own stay open.

### The game day and the 0400 reset

- **A player's day lives in one row of player_state:** the game day, patrols left, health, supplies
  carried, the out-until-0400 lock, and the level (stored now, used in Phase 3). The row is made the
  first time the game sees the player, with full health, a full day of patrols and the starting
  supplies.
- **A game day is named by the Eastern date it starts on at 0400.** 0300 on Dec 4 still belongs to game
  day Dec 3. GameClock works it out, so the reset stays at 0400 through daylight saving time: the game
  day that starts the day before the clocks spring forward lasts 23 hours, and the one that starts the
  day before they fall back lasts 25.
- **The reset happens when the game next sees the player, not on a schedule.** The first time the game
  sees a player in a new game day, their day rolls over: patrols refill, health goes to full and the
  lock lifts. Carried supplies stay carried. A player who skips days rolls over once, to today. One
  conditional UPDATE does it, so two pages opening at once roll the day over once.
- **No cron job or timer.** This replaces the plan's "plain cron job" for the reset. Nothing has to
  happen on schedule yet, and a reset that runs when the player shows up can't miss a night. Add a job
  only when something must happen on schedule.
- **Stored values are capped at the balance file's limits when read.** Lowering full health, patrols
  per day or the level cap never shows a player more than full before their next new day.
- **Dev jumps move only the jumping player's day, through a day offset.** The offset is stored, so the
  real 0400 still rolls their day over too. "Back to the clock's day" clears it. Only the dev tools set
  it.
- **Deleting a player deletes their player_state row.** `bin/player delete` counts it.

### The town

- **The loudspeaker line and the standing order come from the game day itself.** Each list plays in a
  shuffled order with no stored state: the day number picks a run through the list and a place in it,
  and each run is shuffled from a SHA-256 seed, so every server shows the same line. No line repeats
  within a run, and a run never starts with the line that ended the one before. Each list has its own
  order. Adding or removing lines changes the order from that day on.
- **The lines follow the player's own game day.** Everyone sees the same line, except an admin who has
  jumped ahead with the dev tools, who sees the next day's.
- **The town's heading is Town, under the player's name and background.** Below the feed: the status
  strip (health and patrols as meters with their numbers, supplies carried, the countdown), Harlan's
  standing order, Starikov's loudspeaker line, then the actions. Patrol and Aid station say "Soon" until
  prompts 2 and 3 build them, and the Scavenger until Phase 3. There is no boss button yet.
- **The countdown works without JavaScript.** The server prints the time left to the next 0400, and
  screen readers hear it in words. app.js ticks it each second, counted from when the page loaded, so
  a wrong phone clock doesn't matter, and reloads the page just after 0400 to show the new day.
- **The Town tab was already marked available in Phase 1.** Nothing changed there.

### Dev test tools

- **/dev/tools exists only in development, and only for admins.** In production the route isn't
  registered and the town has no link to it; a test proves both. Anyone else gets the plain 404 page,
  so the page doesn't show that it exists.
- **The tools:** jump to the next 0400, set health, give supplies, set patrols left, set the level, lock
  or clear the out-until-0400 lock, and go back to the clock's day after a jump. Each checks its value
  against the balance file's limits.
- **Every use is logged, refused ones too,** with the player's id, the tool, the value and the result.

### Tests

- **Database tests collect PHP's reference cycles after every request and every test.** Each app the
  test browser builds, and each finished test, sits in a reference cycle, so PHP closed its database
  connection only when its cycle collector happened to run. The suite could pass MariaDB's default
  limit of 151 connections. Now it peaks at 3.

## Phase 2, prompt 2: patrol and fights

### Patrols

- **A patrol is a fight or an event, decided when it starts.** First the risk's event chance: Quiet 25,
  Patrol 20 and Hunt 15 percent. Otherwise an enemy: a role by the risk's role weights, a side by the
  faction weights (half Russia, half El Corredor), then one enemy of that role and side, each as likely
  as the next. If a side ever has no enemy of a role, any enemy of the role can come. Every event is as
  likely as the next.
- **The role weights:** Quiet 55 scouts, 25 riflemen, 15 specialists and 5 heavies. Patrol 22, 36, 28
  and 14. Hunt 5, 15, 30 and 50. Patrol's were tuned with the day simulator, so a careful Patrol player
  loses about 1 day in 5.
- **A patrol uses one of the day's 15 when it starts, whatever it runs into.** A fight that an event
  turns into is part of the same patrol.
- **Pay:** Quiet 50, Patrol 100 and Hunt 200 percent of the enemy's XP and supplies, rounded to the
  nearest whole number, halves up. Supplies found in events are paid the same way. Losses are never
  scaled: an event's lost supplies and health are the same at every risk.
- **Events:** supplies small 5 and medium 12. Health small 10 and medium 25 percent of full health. A
  two-way choice ends its "sometimes" way 25 percent of the time. Lost health never drops a player below
  1, and lost supplies come out of carried supplies and never go below 0. An event that turns into a
  fight starts it at once, at the patrol's risk, and the win pays at that risk.
- **No patrol starts while a fight is open or an event waits for its choice,** nor while out until 0400,
  with no patrols left, or with no health.
- **XP is stored in player_state now** (migration 0012). Levels come in Phase 3.

### Fights: the formulas in plain words

The numbers are in config/balance.php, under `player`, `combat` and `enemies`.

- **Stats.** The player has 100 health, Attack 12 and Defense 6. Phase 3 adds levels, gear and the
  background on top. Each enemy role has its own numbers, and every enemy of a role uses them:

  | Role | Health | Attack | Defense | XP a win | Supplies a win |
  | --- | ---: | ---: | ---: | ---: | ---: |
  | Scout | 24 | 8 | 2 | 10 | 30 |
  | Rifleman | 30 | 13 | 3 | 15 | 45 |
  | Specialist | 32 | 15 | 4 | 20 | 55 |
  | Heavy | 36 | 20 | 5 | 30 | 70 |

  XP and supplies are a win's pay on Patrol.
- **A round** is the player's move, then the enemy's answer, unless the move ended the fight.
- **The chance to hit** starts at 75 percent when Attack equals Defense. Each point of the shooter's
  Attack above the target's Defense adds 2, and each point below takes 2 off. An aimed shot adds 30. It
  never goes below 40 or above 95 percent, so every shot can hit or miss. The player hits a rifleman 93
  percent of the time. A heavy hits the player 95 percent of the time, or 83 behind cover.
- **A hit's damage** is the shooter's Attack, times a random swing from 75 to 125 percent, times
  20 / (20 + the target's Defense), rounded to the nearest whole number, halves up. A hit always does
  at least 1. An aimed shot does 50 percent more. The player's even swing does 10 to a rifleman. A
  heavy's even swing does 15 to the player, or 11 behind cover.
- **Attack** shoots once.
- **Aim** shoots nothing. The next Attack gets +30 to hit and does 50 percent more. Any other move loses
  the bonus.
- **Take cover** adds 10 Defense against the enemy's answer that round. Decision 46, in the Phase 3
  close-out, replaced this: cover adds 45 Defense and steadies the next Attack.
- **Bandage** heals 15, up to full, for 20 carried supplies. The button shows the cost. With fewer than
  20 carried it heals nothing, the empty-bandage line shows, and the enemy still answers. It can't be
  played at full health.
- **Fall back** gets away 60 percent of the time: the fight ends with no XP and the patrol counts.
  Otherwise the enemy gets a hit that can't miss, at its normal damage, and the fight goes on.
- **Fight it out** plays Attack every round until the fight ends, then shows the whole log. It never
  bandages or falls back. A waiting aimed shot goes into its first Attack.
- **The low-health line** shows in the round health drops under 30 percent of full, which is under 30
  health.
- **A win** pays the enemy's XP and supplies at the patrol's risk. **A loss** leaves the player at 0
  health, takes every carried supply, and locks them out until 0400. **Falling back** pays nothing.

### Fights on the server

- **Each player's latest patrol is one row in the patrols table** (migration 0011): the risk, the
  status, the event and choice, the fight as JSON, and what it changed. The fight's log holds line names
  and numbers, never words, so the words always come from the content.
- **A move counts once.** Every patrol action runs in one transaction that locks the player's
  player_state row, then their patrols row. Every form carries the patrol's serial, and a move's form
  the round too. A form for anything but the patrol and round as they stand now is refused and changes
  nothing, so a double tap, a resent form or a second tab can't play a round twice. The screen then says
  what happened and shows where things stand.
- **Nothing the player sends sets an outcome.** A form names a risk, a choice or a move. The dice decide
  the rest.
- **All randomness comes from one Dice object.** The game uses a secure random source. Tests script
  each roll, and the simulators use a seeded generator (xoshiro256**), so a run repeats exactly. Rolls
  come in a fixed order, documented in src/Game/Combat/Combat.php.
- **A reload never rolls again.** The page reads the stored fight. Which line of a list shows is picked
  from a seed rolled once when the fight starts, so a reload shows the same words. Changing a list in
  the content can change which line shows, never a number.
- **An open fight survives 0400, health and all.** At the reset, health goes to full unless a fight is
  open. Patrols refill and the lock lifts as usual, but the fight must be finished before the next
  patrol, so waiting for the reset never dodges a loss. A fight lost after 0400 locks the player out
  until the next 0400. The dev tools' jump works the same way.
- **Deleting a player deletes their patrols row.** `bin/player delete` counts it.
- **Both migrations keep the release before working.** It never reads the patrols table, and the new
  xp column has a default, so its INSERT still works.

### The content the fights read

- **{enemy} is capitalized where a sentence starts:** at the start of a line, or after a full stop,
  question mark or exclamation mark.
- **Each line list may use only the placeholders the game fills in for it.** A placeholder a list
  doesn't get would show to players as written, braces and all, so bin/content-check refuses it.
  docs/content-format.md lists what each list gets. Events and the town's lines get none. The aid
  station's lists get theirs in prompt 3, and until then are checked only against the known names.
  content-sample/ and the content repo both pass, so no content change was needed.
- **A choice with no text shows only its numbers.** The format allows it, and Writing Batch 1 has them.
  A choice that changes nothing says "Nothing changed."

### Healing prices

- **The aid station costs 1 supply a point of health,** so a full heal is 100 supplies, about 2 Patrol
  wins (48 supplies a win on average). Natural healing takes 240 minutes from empty to full. Prompt 3
  builds both. The day simulator already pays the aid station's price.

### The simulators

`bin/simulate` runs both, with the numbers in config/balance.php, and prints Markdown tables and the
targets. `bin/simulate --help` lists its options. The same seed gives the same results. It exits 1 when
a target misses. The tests run both with seeds 1 and 2, 1,000 fights an enemy and 3,000 days a player.

- **The fight simulator** fights each enemy from full health with Fight it out and no supplies. Each
  risk's row weighs each enemy by how often a patrol at that risk meets it.
- **The day simulator** plays a careful player's day: 15 patrols in one sitting, no natural healing (the
  worst case), starting at full health with 50 supplies. Before each patrol, under half health, they heal
  to full at the aid station if their carried supplies cover it. In a fight they Bandage when under the
  low-health line and carrying 20, but never twice in a row, and otherwise Attack. They never fall back.
  At an event they pick a choice at random. The day ends at a lost fight.
- **The players:** the Patrol player picks Patrol every time. The hunter picks Hunt, with a Patrol
  every 5th patrol: 12 Hunts in 15. The Quiet player is there to compare with.
- **Bandage never twice in a row** keeps the careful player from bandaging forever against a heavy that
  hits for more than a bandage heals.

Results, from `bin/simulate` (seed 1, 5,000 fights an enemy, 10,000 days a player). Prompt 3 changed the
day simulator, so its day results replace the ones here. The fight results still stand.

| Enemy | Role | Win rate | Rounds | Health lost | XP a win: Q, P, H | Supplies a win: Q, P, H |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| recon-scout | Scout | 100.0% | 2.91 | 9.3 | 5, 10, 20 | 15, 30, 60 |
| motor-rifleman | Rifleman | 100.0% | 3.51 | 22.5 | 8, 15, 30 | 23, 45, 90 |
| dog-team | Specialist | 100.0% | 4.08 | 33.1 | 10, 20, 40 | 28, 55, 110 |
| vdv-paratrooper | Heavy | 98.8% | 4.69 | 54.1 | 15, 30, 60 | 35, 70, 140 |
| halcon | Scout | 100.0% | 2.88 | 9.1 | 5, 10, 20 | 15, 30, 60 |
| sicario | Rifleman | 100.0% | 3.52 | 22.7 | 8, 15, 30 | 23, 45, 90 |
| enforcer | Specialist | 100.0% | 4.07 | 32.9 | 10, 20, 40 | 28, 55, 110 |
| monstruo-crew | Heavy | 98.9% | 4.67 | 53.9 | 15, 30, 60 | 35, 70, 140 |

| Risk | Win rate | Rounds | Health lost | XP a win | Supplies a win |
| --- | ---: | ---: | ---: | ---: | ---: |
| Quiet | 99.9% | 3.32 | 18.4 | 7.0 | 19.9 |
| Patrol | 99.8% | 3.70 | 27.0 | 17.4 | 48.0 |
| Hunt | 99.4% | 4.24 | 40.8 | 47.4 | 119.4 |

| Player | Picks | Days lost | Patrols | Wins | XP | Supplies earned | Aid station heals | Bandages |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | Quiet every time | 18.1% | 14.0 | 10.9 | 77 | 224 | 2.5 | 1.7 |
| Patrol player | Patrol every time | 19.3% | 13.7 | 11.2 | 192 | 542 | 3.8 | 2.3 |
| Hunter | Hunt, with a Patrol every 5th | 47.4% | 11.3 | 9.4 | 385 | 993 | 4.3 | 3.8 |

Patrols to Bandages are averages for one day.

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet | 3 to 5 | 3.32 | Yes |
| Rounds a fight, Patrol | 3 to 5 | 3.70 | Yes |
| Rounds a fight, Hunt | 3 to 5 | 4.24 | Yes |
| Pay against Patrol | Quiet half, Hunt double | Quiet 51%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 19.3% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 47.4% | Yes |

- **The margins:** rounds 3 to 5 at every risk; a full heal 1.6 to 2.4 Patrol wins; days lost 15 to 25
  percent on Patrol and 40 to 60 percent for the hunter; Quiet and Hunt pay within 1 of half and double
  for every enemy, for rounding. src/Game/Simulation/Targets.php holds them.
- **Nearly every fight is won from full health.** Days are lost to fights started hurt: a careful
  player heals only under half health, and only when their carried supplies cover it. So most losses
  come from pushing on with low health, as the targets say.
- **For prompt 3's balance pass: Quiet is safer per fight, not per day.** A careful Quiet player loses
  about as many days as a Patrol player (18 against 19 percent). Quiet pays half, but the aid station
  costs the same, so a Quiet player can afford fewer heals. The pay target reads Quiet 51% because half
  of an odd amount rounds up.

### Screens

- **The patrol screen** picks a risk, each with its meaning in plain words. With no patrol allowed, it
  says why and the way back is the town.
- **The fight screen:** the enemy's card (name, role, card line and placeholder portrait), both health
  bars with numbers, the last round's lines, the moves as big buttons with Fight it out set apart, and
  the whole log under them once it holds more than the last round. Every move posts one form, which
  works without JavaScript.
- **The result screen:** the headline, what changed as numbers, then the next patrol (when allowed) and
  the town. A loss offers the Aid station, which goes to the town until prompt 3 builds it.
- **The Patrol tab and the town's Patrol button are live.** The town's button shows the patrols left.
- **Placeholder art:** enemy-<id> for each of the eight enemies and scene-event. The enemy's picture is
  the fight's portrait. It fills the scene card's feed, so it is 16:9 like a scene, not square like a
  speaker's portrait. All nine are upgrade candidates in docs/design.md.

### Tests

- **Fights are tested roll by roll.** ScriptedDice (tests/Support) rolls the numbers a test lists and
  fails on a roll outside the asked range or one more than the script holds, so a test that no longer
  matches the rules fails instead of quietly playing out differently.
- **The flow tests play whole requests** with the sample content: the pick screen, a fight, a reload, a
  resent move, a win, a loss and its lock, falling back, an event, and the dev tools' jump with a fight
  open.

## Phase 2, prompt 3: the aid station, healing, the stash and the balance pass

### Decided Dec 4, 2026

- **Quiet is safer per day, not just per fight.** A careful Quiet player ends about 1 day in 10 in the
  aid station, half the Patrol rate. Get there by softening Quiet's fights. Quiet still pays half, and
  the loss rule stays the same everywhere.
- **Spending in town draws on the stash.** The aid station takes carried supplies first, then stashed
  ones, automatically. The stash has Stash all, stash an amount, and take out an amount, so a player can
  carry bandage money on patrol and risk it.

The balance pass below met the first one without softening Quiet's fights. It says why.

### Natural healing

- **health_at is the healing clock.** It holds when health last changed. Every read adds the health that
  has come back since, at healing.natural_minutes_to_full: 240 minutes from empty to full, a point every
  144 seconds at 100 health. No scheduled job, the same as the 0400 reset.
- **Reading stores nothing.** The next save stores the health that came back and moves the clock on by
  the time those whole points took, so the part of a point still on its way is kept.
- **Any change to health starts the clock again** from that save: a hit, a Bandage, an event, a heal or
  a dev tool.
- **None while a fight is open, and none while out until 0400.** The clock starts again at the next
  save: the fight's last move, or the reset. A fight starts with the health that came back before it,
  stored when it starts, and an event that turns into a fight stores it too.
- **0400 is unchanged:** everyone to full, except a player with an open fight, whose health stays.
- Every screen reads health through PlayerStates, so every screen shows it as it stands now.

### The aid station

- **One button heals to full, or as far as the supplies reach,** at healing.aid_station_supplies_per_health
  (1 supply a point). It pays from carried supplies first, then from the stash. Before the tap the screen
  shows the health back, the cost and where the supplies come from. A partial heal says how far the
  supplies reach, and its button says Heal instead of Heal to full.
- **No heal while a fight or an event is open, while out until 0400, at full health, or when the
  supplies carried and stashed buy no health.** The button is off and says why. Out until 0400, the
  screen shows Reyes's line for it, the reason and the countdown.
- **One transaction, locked like a patrol:** the player's day, then their patrol. The form carries the
  supplies the page showed, carried and stashed, and the cost. A form for other supplies is refused and
  charges nothing, so a double tap heals and charges once. A heal never costs more than the page showed.
  It can cost less: health may have come back on its own since the page loaded.
- **A resent form is checked before what it asks.** The second tap of a double tap finds the supplies
  already spent. It adds no notice, so the station shows the heal the first tap bought.
- **Reyes's line is the first moment that fits:** just healed, out until 0400, back after a loss, full
  health, short of supplies, hurt. The healed line and the heal's numbers show once, on the page after
  the heal. A reload shows the station.
- **Back after a loss:** the reset marks the game day a player out until 0400 comes back
  (player_state.returned_on). Their first aid station visit that day spends the mark. Reyes's after_reset
  line shows then if health is still full from 0400. A player already hurt again hears the line for
  the heal on offer instead.
- **The town's Aid station button and the loss screen's open it.** The town's button shows the heal on
  offer, like "+60 health for 60 supplies", or why there is none.
- Every heal writes one log line with its numbers, for balance checks. No names, no emails.

### The stash

- **player_state.stashed holds it,** beside supplies, which is what the player carries. Both are
  INT UNSIGNED, and no move puts more in one place than the column holds.
- **Stash all, stash an amount, take an amount out.** An amount is a whole number, 1 or more, up to 18
  digits. Spaces around it are fine; signs, points and anything else are refused with a reason. Never
  more than the player has, never below 0.
- **Only in town:** refused while a fight or an event is open. It works while out until 0400, since the
  safehouse is in town.
- **A loss takes only carried supplies.** The stash is safe.
- **The same rules as the aid station:** one transaction, the same locks, and a form that carries the
  supplies the page showed. A resent form moves nothing. The second tap of a double tap adds no notice,
  so the page shows what the first tap did.
- **Stash all is on the town screen too,** under the status strip, as one tap that comes back to the
  town. docs/design.md now says so. Stash all posts where to come back to, town or safehouse; anything
  else comes back to the safehouse.
- **The Safehouse tab is live.** For now it holds only the stash. The radio net and the rest come in
  Phase 5. Its two lines of text are screen chrome about how the stash works: the content has no scene
  line for it.
- **The status strip shows supplies carried and supplies stashed** on every screen that has it.
- Every move writes one log line.

### The database

- **Migration 0013** adds player_state.stashed (0), health_at (the time of the migration) and returned_on
  (empty). The previous release's code never names them, so it keeps working after the migration.

### Dev tools

- **Set your stash** sets stashed supplies.
- **Let time pass** moves the healing clock back 1 to 240 minutes, so natural healing shows without the
  wait. It says when no health came back and why: health is full, a fight is open, or the player is out
  until 0400.
- The dev tools page shows natural healing as On, Paused or Full.

### The balance pass

The day simulator now plays the careful player of the Dec 4 decisions, day after day:

- **Supplies carry over from day to day,** as in the game. The first day starts with the starting
  supplies, 50, and an empty stash.
- **Back in town before each patrol,** under half health, they heal at the aid station: to full, or as
  far as their supplies reach, carried first, then the stash. Then they keep a bandage reserve on hand:
  2 Bandages' worth, 40 supplies. They stash what they carry above it and take out what they are short,
  and do the same at the end of the day.
- In a fight they Bandage under the low-health line, never twice in a row, and never fall back. At an
  event they take any choice. A lost fight ends the day and takes what they carry.
- **Two patterns.** One sitting: all 15 patrols with no natural healing, the worst case, which the
  targets use. Two sittings: patrols 1 to 8, then 9 to 15 after 240 minutes away, when natural healing
  tops up.
- **Each player's run rolls its own dice from the seed,** so `bin/simulate --seed=1` gives the numbers
  the tests check with seed 1.

**No balance number changed.** Every target holds with the numbers prompt 2 set:

- **Quiet met its target without softening.** Prompt 2's simulator started every day with 50 carried
  supplies and healed only when those covered a full heal, so a Quiet player, on half pay, often pushed
  on hurt. Quiet lost 18% of days then. Now supplies carry over and the stash keeps them safe from a
  loss, so a careful Quiet player can always pay the aid station, and loses about 8% of days: 1 in 13,
  a little under half the Patrol rate. Softened fights would push Quiet further under 1 in 10, so
  Quiet's fights stay as they are.
- **Patrol and Hunt barely moved:** 18% and 47% of days lost, against 19% and 47% in prompt 2.
- Over 80,000 days a player (seeds 11 to 14, 20,000 days each), one sitting: Quiet 7.9%, Patrol 19.2%,
  hunter 47.9%. Two sittings: Quiet 7.3%, Patrol 17.9%, hunter 45.2%.
- "Starter" in config/balance.php now marks only the numbers no target checks: Aim, Take cover, Fall
  back and the starting supplies. The Phase 3 close-out took Take cover off the list.

Results, from `bin/simulate` (seed 1, 5,000 fights an enemy, 10,000 days a player). Each enemy's fight
results are as in prompt 2: no fight number changed.

| Risk | Win rate | Rounds | Health lost | XP a win | Supplies a win |
| --- | ---: | ---: | ---: | ---: | ---: |
| Quiet | 99.9% | 3.32 | 18.4 | 7.0 | 19.9 |
| Patrol | 99.8% | 3.70 | 27.0 | 17.4 | 48.0 |
| Hunt | 99.4% | 4.24 | 40.8 | 47.4 | 119.4 |

One sitting, all 15 patrols with no natural healing. Every number but Days lost is an average for one
day.

| Player | Picks | Days lost | Patrols | Wins | XP | Aid station heals | Bandages |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | Quiet every time | 7.8% | 14.5 | 11.4 | 80 | 2.8 | 1.1 |
| Patrol player | Patrol every time | 18.2% | 13.8 | 11.3 | 194 | 3.9 | 2.2 |
| Hunter | Hunt, with a Patrol every 5th | 47.4% | 11.3 | 9.4 | 385 | 4.3 | 3.6 |

| Player | Earned | Aid station | Bandages | Lost | Carried at day's end | Stash growth |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 235 | 175 | 22 | 1 | 37 | 37 |
| Patrol player | 547 | 252 | 44 | 1 | 33 | 250 |
| Hunter | 993 | 296 | 72 | 3 | 21 | 623 |

Two sittings, patrols 1 to 8, then 9 to 15 after 240 minutes away:

| Player | Picks | Days lost | Patrols | Wins | XP | Aid station heals | Bandages |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | Quiet every time | 7.2% | 14.5 | 11.5 | 81 | 2.3 | 1.0 |
| Patrol player | Patrol every time | 17.4% | 13.8 | 11.4 | 196 | 3.4 | 2.0 |
| Hunter | Hunt, with a Patrol every 5th | 46.3% | 11.4 | 9.5 | 389 | 3.9 | 3.5 |

| Player | Earned | Aid station | Bandages | Lost | Carried at day's end | Stash growth |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 236 | 145 | 20 | 1 | 37 | 70 |
| Patrol player | 550 | 220 | 41 | 1 | 33 | 288 |
| Hunter | 1,003 | 268 | 70 | 3 | 21 | 663 |

Earned is from wins and events, before anything is spent. Lost is what events and lost fights took.

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet | 3 to 5 | 3.32 | Yes |
| Rounds a fight, Patrol | 3 to 5 | 3.70 | Yes |
| Rounds a fight, Hunt | 3 to 5 | 4.24 | Yes |
| Pay against Patrol | Quiet half, Hunt double | Quiet 51%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | 7.8% | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 18.2% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 47.4% | Yes |

- **The margins:** days lost 7 to 13 percent for Quiet, new, beside Patrol's 15 to 25 and the hunter's
  40 to 60, all with one sitting. The rest are as in prompt 2. src/Game/Simulation/Targets.php holds
  them.
- **The tests play 5,000 days a player now, up from 3,000,** with seeds 1 and 2. Quiet's margin is the
  narrowest, and more days keep a seed's result close to the true rate.
- **For Phase 3's prices, the stash grows about 37 supplies a day playing Quiet, 250 on Patrol and 620
  hunting,** in one sitting, and about 70, 290 and 660 in two. Quiet's grows slowly: it pays half, but
  its fights still cost nearly as much at the aid station as they earn. A careful player ends each day
  carrying the 40-supply reserve, or nothing after a loss.

### Screens

- **The aid station** (templates/aid-station.php): the walk-in line, the status strip, Reyes in a voice
  panel, then the heal on offer or the heal just done, as result stats with a line on where the supplies
  came from. Actions: Heal to full, Patrol unless out until 0400, and Town.
- **The safehouse** (templates/safehouse.php): two lines on how the stash works, the status strip, Stash
  some and Take some out, then Stash all and Town.
- **The town:** Stash all under the status strip, and the Aid station button opens the station.
- **Placeholder art:** scene-aid-station, scene-safehouse and portrait-reyes. All three are upgrade
  candidates in docs/design.md.

### Tests

- **Natural healing:** the rate, the cap at full, nothing stored by a read, the part of a point kept
  through a save, none in a fight or while out, across 0400, and letting time pass.
- **The aid station:** the price, carried then stash, a partial heal, every refusal, a double tap, a form
  for other supplies, a heal that would cost more than shown, Reyes's lines, and the screens.
- **The stash:** Stash all, an amount, take out, the limits, the column's limit, refusals during an open
  fight or event, a double tap, a stale form, and the screens.
- **A loss leaves the stash alone.** The simulator targets, Quiet's included, and supplies that add up
  from day to day.

## Phase 2: close-out

- **Phase 2 (Core loop) is done, Dec 4, 2026.** It shipped in three prompts: content and the town
  (pull request #5), patrol and fights (#6), and the aid station, healing, the stash and the balance
  pass (#7). Jim played a full day on dev with main at 189b413.
- **Every simulator target holds.** The latest results are under Phase 2, prompt 3.
- **Quiet met its 1 day in 10 target without softening its fights,** because the stash lets a careful
  player afford to heal.

## Phase 3: summary

- **Phase 3 (Gear and growth) is done, Dec 5, 2026.** It took four pull requests: levels and growth
  (#9), gear, drops and the other 16 enemies (#10), Dutch's shop and the balance pass (#11), and the
  close-out, with Take cover (#12). The sections below have each one's decisions. The close-out's
  results are the latest.
- **What was built:** XP and levels to 10, with the level-up banner. A level adds health, Attack and
  Defense, and enemies grow with the player's level. Background bonuses, with each background's card at
  sign-up. Gear in five tiers: weapons and armor, kit in two or three grades, a 10-item pack and the gear
  screen. Drops, and all six factions on patrol. Dutch's shop: his own gear, a captured piece a day, and
  a buyer for the pack. And a Take cover worth taking.
- **The targets:** a careful player in Dutch's gear and the best kit for their level (decision 44), who
  takes cover when it pays (decision 46), loses about 1 day in 10 on Quiet, 1 in 5 on Patrol and 1 in 2
  hunting, at every level, with no level harder than level 1. Fights run 3 to 5 rounds, and a full heal
  costs about 2 Patrol wins. A Patrol player reaches level 10 around day 25, a hunter in about half the
  time, and a Quiet player in about 2 months. Each tier's gear is affordable around the day its level
  comes, on every risk. Drops: about one a tier on Patrol, three hunting, almost none on Quiet. No
  background is the obvious pick.
- **Where they landed,** from bin/simulate (seed 1) after the close-out. Every target holds:
  - Days lost at level 1: Quiet 7.8%, Patrol 17.7% and hunting 43.2%. Over 40,000 days a player: 8.5%,
    17.7% and 43.8%. At every level: 6.5% to 7.8%, 15.1% to 17.7% and 39.0% to 43.2%, and no level
    harder than level 1.
  - Fights: 3.32 to 3.53 rounds on Quiet, 3.65 to 3.89 on Patrol and 4.10 to 4.39 hunting. A full heal:
    2.09 Patrol wins, and 2.08 at level 10.
  - Pace: a Patrol player reaches level 2 on day 1.1, level 4 on day 5.8 and level 10 on day 24.8. A
    hunter takes 50.2% of the Patrol time. A Quiet day earns 48.7% of a Patrol day's XP, and level 10
    comes on day 50.4.
  - Gear: each tier's weapon and armor is worn within 0.7 days of its level, and the best kit within 1.5,
    on every risk. Dutch's gear takes 75%, 86% and 67% of what a Quiet, Patrol and hunting career keeps
    and sells. The captured piece costs 4.1 to 13.8 days of Patrol savings.
  - Drops: 1.09 a tier on Patrol, one every 4.8 days, 3.02 a tier hunting and 0.25 on Quiet.
  - Backgrounds: days lost from fewest to most within 0.8, 3.0 and 3.8 points on Quiet, Patrol and Hunt
    (limits 3, 4 and 7), XP a day within 2.4% and supplies kept within 22.7% (limits 8% and 25%).

## Phase 3, prompt 1: levels and growth

### Phase 3 decisions (Dec 4, 2026)

Prompts 2 and 3 build to these. Each number goes in config/balance.php when the code that uses it is
built.

- **Level pace: a fast start, then a slower finish.** A careful Patrol player reaches level 2 on day one,
  level 4 by the end of the first week and level 10 around day 25, leaving the last days of Columbus for
  the bosses. A hunter gets there in about half the time.
- **Quiet pays half per day.** A careful player's full day on Quiet earns about half a Patrol day's XP
  (it was about 41%), so freeing Columbus on Quiet takes about 2 months. Quiet stays the safe road, about
  1 day in 10.
- **A level adds health plus a small bump to Attack and Defense, automatically.** Gear adds more on top.
  The best gear matters about as much as level.
- **Enemies grow with the player's level, but slower than the player does.** The Phase 2 targets hold
  for a careful player wearing the gear Dutch sells at their level. Hunt keeps the real challenge.
- **Gear comes in five tiers across Columbus.** Dutch gets a new weapon and armor every 2 levels: levels
  1, 3, 5, 7 and 9. Drops come in the same tiers with faction names and are a little better than
  Dutch's. Kit items (scope, trauma kit, plate carrier insert, radio) come in two or three grades.
- **Gear keeps pace.** A careful player can afford each new tier, weapon and armor, around the day they
  reach its level, on every risk. Quiet's supply pay is tuned so a Quiet player can afford gear on
  Quiet's slower schedule. Exact prices come from the simulator.
- **Drops are rare.** On Patrol about one per tier (one every five days or so), about three per tier on
  Hunt, almost none on Quiet. Dutch stays the main way to gear up, and extra gear sells to him for
  supplies.
- **Faction mix in Columbus.** About two-thirds of fights are Russia and El Corredor, and one-third are
  the other four factions (China, North Korea, Iran's cells, La Llave). Each outsider faction turns up
  about once a day on Patrol.
- **Gear names tell the story.** Early gear is what a Columbus local has, climbing to captured and
  military gear. Drops carry their faction's real designations. No brand names anywhere.
- **Background bonuses are small tweaks,** and no background should be the obvious pick. Mechanic:
  better trades with Dutch. Nurse: heals more at the aid station. Hunter: more supplies. Cop: spots
  ambushes. Veteran: hits harder. Farmer: more health. Firefighter: takes a little less damage.
  Decision 43 replaced the cop's: they see trouble first, and in some fights move first. See Phase 3,
  prompt 1 fixes.

### Content: format 3

- **gear/ is a new content type,** for gear names and card lines. There is one file for each key in
  config/gear.php: Dutch's weapons, Dutch's armor, each kind of kit, and each faction's drops. A file
  lists its items in config/gear.php's order, each with an id, a name and a card. A card on the file
  serves every item without its own: the batch gives each faction one drop card line. content.json says
  format 3, and a folder without gear/ is refused.
- **The background cards needed no format change.** dialogue/backgrounds.json holds each background's
  card under the background's id, and its bonus in plain words under `<id>_bonus`.
- **New lists:** dialogue/dutch.json for Dutch's garage lines, dialogue/level-up.json (`banner`),
  dialogue/safehouse.json (`walk_in`), and aid-station.json's `patrol_open` and `partial_heal`. The 16
  new enemies have dialogue files like the eight.
- **Placeholders:** Dutch's `buy` and `cant_afford` lines take {cost}, and `sell` takes {supplies}. The
  partial heal takes {heal} and {cost}. Every other new list takes none. bin/content-check allows each
  list only its own placeholders.
- **config/gear.php is a stand-in for gear logic.** It names each gear file's item ids, in order, and
  nothing else, so bin/content-check can match gear/ against the game. Phase 3, prompt 2 replaces it
  with real gear: slots, tiers, level requirements, prices and drops.
- **The 16 new enemies are in config/enemies.php** with the faction and role the batch gives each. The
  four new factions weigh 0 in patrol.factions, so patrols still meet only Russia and El Corredor until
  prompt 2 sets the mix.
- **content-sample/ has a placeholder for every new id and list,** and the tests check that the logic
  and content-sample/ name the same ids. docs/content-format.md has the format; the content repo's
  FORMAT.md is a copy of it.

### Levels

- **The XP table is levels.xp:** 0, 100, 400, 1,000, 1,600, 2,200, 2,850, 3,500, 4,150 and 4,800 for
  levels 1 to 10. player.max_level stays the cap. Past it XP keeps counting, so nothing is lost when a
  later chapter raises the cap.
- **A level adds levels.health (10), levels.attack (1) and levels.defense (1).** Full health rises, and
  current health rises by the same amount. A level-up is not a full heal.
- **The base is lower:** player.attack 5 and player.defense 3. With tier 1 gear (7 and 3) a level 1
  player has Phase 2's 12 and 6, so the Phase 2 targets hold at level 1.
- **The stored level follows the XP.** player_state.level is brought in line with the XP the first time
  the game sees a player, on any page, quietly. Existing players keep their XP and get the level it
  earns, with no banner, and their health rises with their full health. Two pages opened at once grow it
  once.
- **A win that crosses a mark levels the player up on the spot,** in the same transaction as the win.
  The patrol stores the level before and after (patrols.level_from and level_to) for the result screen.
  A win that crosses two marks is one level-up, to the higher level. A fight that came from an event is
  a patrol fight, so it levels up the same way. With today's numbers no win can cross two marks: a win
  pays at most 60 XP, and the smallest gap is 100.

### The level-up banner

- **It shows on the result screen of the win that crossed a mark:** the words "Level up", the new level,
  one line from level-up.json, and what the level added, each a number with its sign: health (with the
  farmer's share), Attack and Defense. Only that win's result has it.
- **It shows the level's growth, not gear.** At levels 3, 5, 7 and 9 the gear stand-in also moves the
  player to Dutch's next tier, which adds 1 more Attack and 1 more Defense. From prompt 2 gear comes from
  Dutch, not from the level, so the banner counts only what the level adds.
- **The lines rotate.** The line is (player id + new level) modulo the number of lines, so each level-up
  takes the next line, from a place that depends on the player. A win that crossed as many marks as
  there are lines would land back on the line before it, so it takes the line before that instead. With
  8 lines, two level-ups in a row never share a line.
- **The win's result says how close the next level is:** "290 XP to level 3.", or "Top level. Your XP
  keeps counting." The status strip shows the level with an XP bar to the next one.

### Enemy growth

- **The fixes below replaced this prompt's enemy growth** with one table of percents for every role.
  This prompt gave each role a step for every level the player has above 1: health, Attack and
  Defense. Gear comes every 2 levels and the steps came every level, so the level before each new tier
  ran harder than level 1.
- **A fight builds the enemy at the player's level when it starts and keeps those numbers.**
- **XP and supplies a win stay flat at every level.** That was the simplest way to hit the targets: the
  XP table sets the pace, and flat supplies keep a full heal at about 2 Patrol wins at every level.
- **"Slower than the player" is about the fight, not each number.** An enemy's Attack works against the
  player's Defense and full health together, and both grow, so enemy Attack has to climb faster than
  the player's numbers for a hit to keep its share of health. Days lost still drift down a little as
  levels climb: the player pulls ahead.

### What grows with level and what stays flat

- **XP a win:** flat. Quiet now pays 60% of the XP (risks.quiet.xp_percent) and still 50% of the
  supplies (pay_percent), so a Quiet day earns about half a Patrol day's XP. Prompt 3 tunes the supply
  side.
- **Supplies a win:** flat. The hunter gets 10% more.
- **Bandage:** heals 15% of full health (combat.bandage_heal_percent), 15 at level 1 and 29 at level 10.
  It still costs a flat 20 supplies, because supplies a win stay flat.
- **Event supplies:** flat, like a win's.
- **Event health:** already a share of full health. No change.
- **The aid station:** a heal from empty to full costs healing.aid_station_full_heal, 100 supplies, at
  every level, and a part heal its share, rounded up. A full heal still costs about 2 Patrol wins at
  every level. It replaces aid_station_supplies_per_health.
- **Natural healing and the low-health line:** already shares of full health. No change.

### The gear stand-in and the gear budget

- **gear.tiers holds the budget:** for each of the five tiers, the level it comes in at, the Attack the
  weapon adds and the Defense the armor adds. Tier 5 adds 11 and 7, 18 together, the same as the levels
  from 1 to 10 add (9 and 9).
- **Until prompt 2, every player fights as if wearing Dutch's tier for their level.** One place decides
  what a player wears: GearStandIn::loadout(), which PlayerRules::stats() calls. Prompt 2 swaps it for
  the gear the player actually has on. The simulators use the same budget.
- **Between tiers the difficulty climbed, then dropped, until the fixes below.** Gear comes every 2
  levels and enemies grew by the same step every level, so the level before a new tier was the hardest
  and the level with it the easiest: 25.5% of days lost on Patrol at level 2, 17.4% at level 3. Enemy
  growth now follows the tiers level by level, and no level runs harder than level 1. Each tier adds 1
  Attack and 1 Defense to the one before. Prompt 3's prices decide when a player can buy each tier; the
  stand-in assumes the day they reach its level.
- **No gear is not playable.** At levels 5 and 10 a player with no weapon and no armor loses almost
  every day (table below). Prompt 2 must give every player tier 1 gear, existing players included.

### Background bonuses

Each is a small named number in config/balance.php's backgrounds section.

| Background | Bonus | Number | Where it works |
| --- | --- | ---: | --- |
| Mechanic | Better trades with Dutch | 10% | Recorded now. Prompt 3 wires it into Dutch's prices. |
| Nurse | The aid station heals more for the same supplies | 20% | A full heal costs a nurse 84 supplies instead of 100. |
| Hunter | More supplies from every win | 10% | Wins only, at every risk. |
| Cop | Moves first (decision 43) | 15% | In 15% of fights, patrol fights and fights from events alike, the cop moves first: the enemy doesn't act in round one. It's rolled when the fight starts and kept with it. The cop's line follows the contact line. |
| Veteran | Hits harder | 2% | Every hit's damage. |
| Farmer | More full health | 2% | At every level: 102 at level 1, 194 at level 10. |
| Firefighter | Takes a little less damage | 2% | Every hit on them. |

- **The fight bonuses are the smallest** because a fight edge cuts days lost fast: 10% more damage would
  cut them by about 2 in 5.
- **The cop's first bonus came up too rarely.** It spotted ambushes: when an event's "sometimes" result
  was a fight, a cop dodged it 75% of the time and got the "usually" result instead. Few choices have a
  fight as their "sometimes" result, so it fired about once every 12 or 13 days on Quiet and every 17
  on Patrol. Decision 43 replaced it in the fixes below.
- **Sign-up shows each background's card from the content,** then its bonus in plain words, also from
  the content.

### The three missing lines

- **The safehouse opens with its walk-in line,** before the two lines on how the stash works. With more
  than one line in the list, it picks one a game day.
- **Reyes's patrol_open line** shows while a fight or an event is open. It replaces Phase 2's plain
  notice; the button still says why.
- **Reyes's partial_heal line** shows when the supplies pay for only part of the missing health: with
  the heal on offer, and again after a heal like that. It replaces Phase 2's "Your supplies reach"
  sentence. Out until 0400, the notice with the countdown stays.

### Dev tools

- **Set your level** sets XP to the level's mark and applies its growth, with no banner.
- **Set your XP** sets XP, and the level follows with its growth, with no banner. To see the banner, set
  XP just under a mark and win a fight.
- The page shows Attack, Defense and the gear tier as well.

### The database

- **Migration 0014** adds patrols.level_from and level_to, both empty unless a win crossed a mark. The
  previous release never names them, and its inserts leave them empty, so a rollback keeps working.

### The simulators

- **The day simulator plays every level from 1 to 10,** wearing the tier for the level, against enemies
  grown to it, on Quiet, Patrol and Hunt, and for each background at levels 1, 5 and 10.
- **The career simulator plays a careful player day after day from level 1,** up to 365 days. A win that
  crosses a mark levels them up on the spot, and they wear the tier for their level. It reports the
  day each level is reached.
- **The targets and margins** are in src/Game/Simulation/Targets.php. SimulatorTest holds them with
  fixed seeds:
  - At every level, wearing the tier: days lost 4% to 13% on Quiet, 13% to 25% on Patrol and 36% to 60%
    for the hunter, with the Phase 2 margins at level 1. Fights of 3 to 5 rounds. This prompt had
    widened the hard side to 14%, 28% and 63%; the fixes below put it back to Phase 2's.
  - No level above 1 harder than level 1: days lost on each risk at most level 1's plus 2 points.
  - Level 10 a little easier than level 1, but not much: days lost lower, by less than 40%.
  - Patrol: level 2 by day 1.3 on average, level 4 by day 7, level 10 between days 22 and 28.
  - Hunt: level 10 in 40% to 60% of the Patrol time.
  - Quiet: a day's XP 45% to 55% of a Patrol day's, level 10 between days 45 and 75.
  - A full heal 1.6 to 2.4 Patrol wins at levels 1, 5 and 10.
  - Backgrounds: from fewest days lost to most, at most 3 points on Quiet, 4 on Patrol and 7 for the
    hunter. The most XP a day at most 8% over the least. The most supplies kept a day at most 25% over
    the least, on Patrol and for the hunter.

### Results

From `bin/simulate` (seed 1), with the fixes below: the new enemy growth and the cop's first move. The
player wears Dutch's tier for their level. Enemies are health, Attack and Defense against a player of
that level.

| Level | XP | Health | Attack | Defense | Tier | Scout | Rifleman | Specialist | Heavy |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 0 | 100 | 12 | 6 | 1 | 24, 8, 2 | 30, 13, 3 | 32, 15, 4 | 36, 20, 5 |
| 2 | 100 | 110 | 13 | 7 | 1 | 28, 9, 2 | 35, 14, 3 | 37, 17, 4 | 41, 22, 5 |
| 3 | 400 | 120 | 15 | 9 | 2 | 31, 11, 2 | 39, 18, 3 | 42, 20, 4 | 47, 27, 5 |
| 4 | 1,000 | 130 | 16 | 10 | 2 | 34, 12, 2 | 43, 20, 3 | 45, 23, 4 | 51, 30, 5 |
| 5 | 1,600 | 140 | 18 | 12 | 3 | 37, 14, 2 | 47, 22, 3 | 50, 26, 4 | 56, 35, 5 |
| 6 | 2,200 | 150 | 19 | 13 | 3 | 39, 16, 2 | 49, 25, 3 | 52, 29, 4 | 59, 39, 5 |
| 7 | 2,850 | 160 | 21 | 15 | 4 | 42, 18, 2 | 53, 28, 3 | 57, 33, 4 | 64, 44, 5 |
| 8 | 3,500 | 170 | 22 | 16 | 4 | 46, 19, 2 | 57, 31, 3 | 61, 36, 4 | 69, 48, 5 |
| 9 | 4,150 | 180 | 24 | 18 | 5 | 50, 21, 2 | 62, 34, 3 | 66, 40, 4 | 75, 53, 5 |
| 10 | 4,800 | 190 | 25 | 19 | 5 | 53, 23, 2 | 66, 37, 3 | 70, 43, 4 | 79, 57, 5 |

Enemy growth: against a player of each level, every enemy's health and Attack as a percent of its level
1 numbers. Defense stays. Then the gear budget.

| Level | Health | Attack |
| ---: | ---: | ---: |
| 1 | 100% | 100% |
| 2 | 115% | 111% |
| 3 | 131% | 135% |
| 4 | 142% | 150% |
| 5 | 155% | 173% |
| 6 | 164% | 194% |
| 7 | 177% | 219% |
| 8 | 191% | 238% |
| 9 | 207% | 264% |
| 10 | 220% | 285% |

| Tier | From level | Weapon Attack | Armor Defense |
| ---: | ---: | ---: | ---: |
| 1 | 1 | 7 | 3 |
| 2 | 3 | 8 | 4 |
| 3 | 5 | 9 | 5 |
| 4 | 7 | 10 | 6 |
| 5 | 9 | 11 | 7 |

The careers: 200 a player, from level 1. The day each level is reached, on average. Day 1 is the first
day.

| Player | XP a day | Days lost | Level 2 | Level 3 | Level 4 | Level 5 | Level 6 | Level 7 | Level 8 | Level 9 | Level 10 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 95 | 6.7% | 1.6 | 4.8 | 11.1 | 17.4 | 23.8 | 30.6 | 37.4 | 44.2 | 51.0 |
| Patrol player | 197 | 16.6% | 1.1 | 2.6 | 5.6 | 8.7 | 11.7 | 15.0 | 18.3 | 21.6 | 24.9 |
| Hunter | 400 | 43.3% | 1.1 | 1.5 | 3.0 | 4.7 | 6.1 | 7.8 | 9.4 | 11.0 | 12.6 |

The days by level: 3,000 days a player at each level, in one sitting. Supplies kept is what a day
earned, less what heals, Bandages, events and losses took.

| Level | Tier | Days lost: Q, P, H | XP a day: Q, P, H | Supplies kept a day: Q, P, H | Rounds: Q, P, H |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 1 | 8.2%, 18.1%, 47.2% | 94, 195, 385 | 37, 250, 621 | 3.41, 3.85, 4.42 |
| 2 | 1 | 6.5%, 15.8%, 44.4% | 96, 197, 396 | 25, 237, 630 | 3.63, 4.08, 4.61 |
| 3 | 2 | 6.6%, 17.2%, 44.0% | 95, 197, 401 | 21, 233, 639 | 3.51, 3.93, 4.42 |
| 4 | 2 | 6.0%, 16.5%, 44.0% | 96, 197, 398 | 11, 216, 623 | 3.60, 4.05, 4.52 |
| 5 | 3 | 6.1%, 15.5%, 42.6% | 96, 197, 403 | 23, 236, 645 | 3.51, 3.93, 4.39 |
| 6 | 3 | 5.8%, 17.1%, 44.4% | 96, 197, 398 | 20, 235, 634 | 3.48, 3.89, 4.39 |
| 7 | 4 | 5.8%, 15.3%, 41.1% | 96, 199, 411 | 25, 244, 661 | 3.41, 3.82, 4.32 |
| 8 | 4 | 6.2%, 17.2%, 45.2% | 96, 195, 398 | 16, 227, 626 | 3.54, 3.93, 4.44 |
| 9 | 5 | 6.3%, 17.1%, 41.4% | 96, 195, 408 | 22, 234, 649 | 3.52, 3.92, 4.41 |
| 10 | 5 | 6.1%, 15.5%, 42.6% | 95, 198, 403 | 14, 229, 635 | 3.57, 3.99, 4.50 |

Each risk's fights at every level, each enemy weighed by how often a patrol at that risk meets it.
Health lost is a share of full health.

| Level | Win rate: Q, P, H | Rounds: Q, P, H | Health lost: Q, P, H | Supplies a win: Q, P, H |
| ---: | ---: | ---: | ---: | ---: |
| 1 | 100.0%, 99.9%, 99.6% | 3.32, 3.70, 4.23 | 18.4%, 27.0%, 40.7% | 19.9, 48.0, 119.4 |
| 2 | 100.0%, 99.9%, 99.7% | 3.52, 3.90, 4.40 | 19.2%, 27.9%, 41.4% | 19.9, 48.0, 119.4 |
| 3 | 100.0%, 100.0%, 99.9% | 3.40, 3.75, 4.21 | 19.5%, 28.1%, 40.8% | 19.9, 48.0, 119.5 |
| 4 | 100.0%, 100.0%, 99.9% | 3.49, 3.85, 4.29 | 20.3%, 29.4%, 42.0% | 19.9, 48.0, 119.5 |
| 5 | 100.0%, 100.0%, 99.9% | 3.41, 3.76, 4.20 | 19.4%, 28.0%, 40.8% | 19.9, 48.0, 119.5 |
| 6 | 100.0%, 100.0%, 99.9% | 3.38, 3.72, 4.17 | 19.7%, 28.2%, 40.9% | 19.9, 48.0, 119.5 |
| 7 | 100.0%, 100.0%, 99.8% | 3.31, 3.65, 4.11 | 19.1%, 27.5%, 40.1% | 19.9, 48.0, 119.5 |
| 8 | 100.0%, 100.0%, 99.9% | 3.43, 3.77, 4.23 | 19.8%, 28.6%, 41.6% | 19.9, 48.0, 119.5 |
| 9 | 100.0%, 100.0%, 99.9% | 3.41, 3.75, 4.21 | 19.5%, 28.0%, 41.0% | 19.9, 48.0, 119.5 |
| 10 | 100.0%, 100.0%, 99.9% | 3.48, 3.82, 4.27 | 20.3%, 28.8%, 41.5% | 19.9, 48.0, 119.5 |

The backgrounds: 3,000 days a player at each of levels 1, 5 and 10, added up. The day simulator never
visits Dutch, so the mechanic's row is the game with no bonus. Moved first is fights the cop moved first
in, a day.

| Background | Days lost: Q, P, H | XP a day: Q, P, H | Supplies kept a day: Q, P, H | Moved first: Q, P, H |
| --- | ---: | ---: | ---: | ---: |
| Mechanic | 6.8%, 16.4%, 44.2% | 95, 197, 397 | 25, 238, 634 | 0.00, 0.00, 0.00 |
| Nurse | 6.9%, 16.4%, 44.2% | 95, 197, 397 | 55, 282, 685 | 0.00, 0.00, 0.00 |
| Hunter | 6.9%, 16.4%, 44.2% | 95, 197, 397 | 50, 296, 736 | 0.00, 0.00, 0.00 |
| Cop | 5.8%, 15.7%, 40.7% | 96, 197, 411 | 39, 258, 677 | 1.75, 1.76, 1.56 |
| Veteran | 6.2%, 15.5%, 41.9% | 96, 197, 406 | 31, 248, 655 | 0.00, 0.00, 0.00 |
| Farmer | 6.0%, 15.6%, 41.5% | 96, 198, 407 | 29, 246, 656 | 0.00, 0.00, 0.00 |
| Firefighter | 5.6%, 14.5%, 40.9% | 96, 200, 409 | 30, 249, 661 | 0.00, 0.00, 0.00 |

No gear at all, at levels 5 and 10. No target checks it.

| Level | Health | Attack | Defense | Days lost: Q, P, H | XP a day: Q, P, H |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 5 | 140 | 9 | 7 | 100.0%, 100.0%, 100.0% | 13, 18, 22 |
| 10 | 190 | 14 | 12 | 100.0%, 99.9%, 100.0% | 17, 31, 38 |

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet, every level | 3 to 5 | 3.31 to 3.52 | Yes |
| Rounds a fight, Patrol, every level | 3 to 5 | 3.65 to 3.90 | Yes |
| Rounds a fight, Hunt, every level | 3 to 5 | 4.11 to 4.40 | Yes |
| Supplies against Patrol | Quiet half, Hunt double | Quiet 51%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| A full heal, in Patrol wins, level 10 | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | 8.2% | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 18.1% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 47.2% | Yes |
| Days lost, Quiet player, every level | 4.0% to 13.0%, and 7.0% to 13.0% at level 1 | 5.8% (level 6) to 8.2% (level 1) | Yes |
| No level harder than level 1, Quiet player | At most 10.2% (level 1 plus 2 points) | Highest 6.6% (level 3) | Yes |
| Days lost, Patrol player, every level | 13.0% to 25.0%, and 15.0% to 25.0% at level 1 | 15.3% (level 7) to 18.1% (level 1) | Yes |
| No level harder than level 1, Patrol player | At most 20.1% (level 1 plus 2 points) | Highest 17.2% (level 8) | Yes |
| Days lost, Hunter, every level | 36.0% to 60.0%, and 40.0% to 60.0% at level 1 | 41.1% (level 7) to 47.2% (level 1) | Yes |
| No level harder than level 1, Hunter | At most 49.2% (level 1 plus 2 points) | Highest 45.2% (level 8) | Yes |
| Patrol player, level 2 | Day 1 (at most 1.3) | day 1.1 | Yes |
| Patrol player, level 4 | By day 7 | day 5.6 | Yes |
| Patrol player, level 10 | Around day 25 (22 to 28) | day 24.9 | Yes |
| Hunter, level 10, against Patrol | About half the time (40.0% to 60.0%) | 50.6% | Yes |
| Quiet player, XP a day against Patrol | About half (45.0% to 55.0%) | 48.2% | Yes |
| Quiet player, level 10 | About 2 months (day 45 to 75) | day 51.0 | Yes |
| Backgrounds, days lost, Quiet player | Fewest to most, at most 3.0 points | 1.3 points | Yes |
| Backgrounds, XP a day, Quiet player | Most at most 8.0% over least | 0.9% | Yes |
| Backgrounds, days lost, Patrol player | Fewest to most, at most 4.0 points | 1.9 points | Yes |
| Backgrounds, XP a day, Patrol player | Most at most 8.0% over least | 1.5% | Yes |
| Backgrounds, supplies kept a day, Patrol player | Most at most 25.0% over least | 24.4% | Yes |
| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | 3.4 points | Yes |
| Backgrounds, XP a day, Hunter | Most at most 8.0% over least | 3.5% | Yes |
| Backgrounds, supplies kept a day, Hunter | Most at most 25.0% over least | 16.1% | Yes |

- **Level 1 plays as Phase 2 did,** except Quiet's XP: 94 a day, up from 80, from Quiet's XP split.
  The small changes in days lost from Phase 2's table are sampling: bin/simulate now plays 3,000 days a
  player by default, down from 10,000, and 2,000 fights an enemy, down from 5,000, because it also plays
  every level, every background and the careers. It takes about a minute.
- **The pace holds:** Patrol reaches level 10 on day 24.9, the hunter on day 12.6 and Quiet on day 51.0.
  A Quiet day earns 48.2% of a Patrol day's XP.
- **The fight bonuses lose the fewest days:** the firefighter, the veteran, the farmer and the cop, 0.7
  to 1.9 points under the rest on Patrol. The nurse and the hunter keep the most supplies, which prompt 3's
  prices will turn into gear sooner. No background is far ahead on everything.

### Screens

- **The status strip** shows the level with an XP bar to the next level, under health.
- **The win result** shows the XP to the next level, and the level-up banner when the win crossed a mark.
- **Sign-up** shows each background's card and its bonus.
- **The safehouse** opens with its walk-in line. **The aid station** uses Reyes's two new lines.
- **The style guide** shows the level meter at the top level and the level-up banner.
- **The banner's olive edge** is a new non-text pair, `color-player` next to `color-surface`, 8.19:1.

### Tests

- **Levels:** the XP table, the level from XP, the cap at 10 with XP still counting, and each level's
  growth.
- **Level-ups:** current health rising by the growth, one level-up for a win that crosses two marks, no
  banner for levels earned before this deploy, and the banner, its line and its numbers on the result
  screen. The line rotation.
- **Enemy growth by level,** and the enemy keeping its numbers for the fight.
- **The gear stand-in** and the gear budget.
- **Each background bonus.** The cop's ambush check is gone: the fixes below test the cop's first move
  instead.
- **The simulator targets at every level, and the career pace.**
- **The content check** for every new list, the gear files and their placeholders.

## Phase 3, prompt 1 fixes: no level harder than level 1, and the cop moves first

Two fixes before pull request #9 and content #4 merge. The tables under Phase 3, prompt 1's Results are
the new ones.

### No level harder than level 1

- **The problem.** Gear steps every 2 levels, and each role's enemies grew by the same step every level,
  so the level just before each new tier ran harder than level 1. Level 2 lost 11.3% of days on Quiet,
  25.5% on Patrol and 59.0% on Hunt, against 8.2%, 18.1% and 47.2% at level 1, and levels 4 and 6 were
  close behind. A careful Patrol player reaches level 2 on day one, so new players got the hardest days
  in the game. The level windows had been widened on the hard side to let it pass.
- **The fix: one table of percents.** enemy_growth gives each level from 2 to player.max_level two
  numbers: the percent of its level 1 health and Attack that every enemy has against a player of that
  level, rounded to the nearest whole number, halves up. One table serves every role. Defense, XP and
  supplies stay at their level 1 numbers. Each level's two numbers were tuned with the simulator. The
  game refuses a table that skips a level, stops short of player.max_level or lets a number drop.
- **Why a table of percents.** Each level gets the growth it needs, so the table follows the gear steps
  one level at a time instead of through a formula. A percent keeps each role's place at every level:
  a heavy stays the hardest, by the same proportion. A role's level 1 numbers stay in one place, the
  enemies section, and every level follows them.
- **What didn't work:**
  - **Enemy growth that steps with the tiers:** a small step every level and a bigger one when a tier
    comes in. Straight-line steps couldn't hold both ends. Steps small enough for the early levels left
    level 10 too easy: about 34% of days lost on Hunt, under the 36% floor, and about 11% on Patrol,
    under 13%. The player's toughness grows faster than a straight line, so the enemies fall behind by
    the top levels.
  - **Tier steps that grow with each tier:** big enough to keep level 10 in its window, they put level 2
    and the top levels above level 1 again.
  - **A bigger level step between tiers,** for the player instead of the enemies. Not tried: the level-up
    banner shows what each level adds, and uneven steps, like 2 Attack at one level and none at the next,
    would look like a mistake.
- **Why enemy Attack climbs faster than the player's numbers.** Each hit on the player takes Attack x 20
  / (20 + Defense) of their health, so their health and Defense multiply each other. By level 10 a
  player has 1.9 times the health and 19 Defense instead of 6, so an enemy needs about 2.85 times its
  level 1 Attack for a hit to take the same share of health. The table's Attack reaches 285% at level
  10, with bigger steps at the tier levels (3, 5, 7 and 9), where gear adds 1 more Attack and 1 more
  Defense. Health reaches 220%, a little more than the player's Attack grows, so fights stay at 3 to 5
  rounds.
- **The heavies decide most lost days, and small changes move them.** A heavy's chance to hit is at the
  95% cap from level 1, so only its damage grows, and one point of a heavy's Attack moves days lost by
  about a sixth.
- **The enemy numbers grow faster, but the fight grows slower.** Days lost drift down a little as levels
  climb: the player pulls ahead, as the Phase 3 decisions ask.
- **The level windows are back to Phase 2's on the hard side.** At every level from 2 to 10, days lost
  are at most 13% on Quiet, 25% on Patrol and 60% for the hunter. The easy side stays wider, 4%, 13% and
  36%, for the pull-ahead.
- **A new target: no level harder than level 1.** At every level from 2 to 10, days lost on each risk
  are at most level 1's plus 2 points (Targets::LEVEL_ONE_MARGIN). That's the room left for sampling
  noise with 3,000 days a level. bin/simulate and SimulatorTest both check it.
- **Everything else holds:** fights of 3 to 5 rounds at every level, a full heal at about 2 Patrol wins,
  tier 5 gear adding what the levels add, and the pace. Patrol reaches level 2 on day 1.1, level 4 on
  day 5.6 and level 10 on day 24.9.

Days lost by level, before and after the fix, in one sitting (seed 1, 3,000 days a player at each
level):

| Level | Before: Q, P, H | After: Q, P, H |
| ---: | ---: | ---: |
| 1 | 8.2%, 18.1%, 47.2% | 8.2%, 18.1%, 47.2% |
| 2 | 11.3%, 25.5%, 59.0% | 6.5%, 15.8%, 44.4% |
| 3 | 6.9%, 17.4%, 46.6% | 6.6%, 17.2%, 44.0% |
| 4 | 10.6%, 24.3%, 55.3% | 6.0%, 16.5%, 44.0% |
| 5 | 7.8%, 18.4%, 46.3% | 6.1%, 15.5%, 42.6% |
| 6 | 9.8%, 23.8%, 53.2% | 5.8%, 17.1%, 44.4% |
| 7 | 7.9%, 17.5%, 46.2% | 5.8%, 15.3%, 41.1% |
| 8 | 8.4%, 20.1%, 47.4% | 6.2%, 17.2%, 45.2% |
| 9 | 6.1%, 15.0%, 39.8% | 6.3%, 17.1%, 41.4% |
| 10 | 7.0%, 16.1%, 40.5% | 6.1%, 15.5%, 42.6% |

The hardest level after level 1 is now level 3 on Quiet (6.6%) and level 8 on Patrol (17.2%) and Hunt
(45.2%), each under level 1.

### Decision 43 (Dec 4, 2026): the cop sees trouble first

- **It replaces the ambush dodge.** In backgrounds.cop.first_move_percent of fights, the cop moves first:
  the enemy doesn't act in round one, whatever the cop's move. An Attack, an Aim or a Bandage gets no
  answer, and Take cover takes no hit. A fall back gets away without a roll, because only the enemy's
  hit stops one.
- **Every fight counts,** patrol fights and fights that start from events alike.
- **It's decided when the fight starts, with the shared dice, and stored with the fight,** so a reload
  never rolls it again. The roll comes right after the seed, and only for a player who can move first,
  so no one else's dice change. A fight stored before this deploy has no first_move and reads as no.
- **The log shows the cop's line at the start of round one,** right after the contact line: the new
  cop_first list in dialogue/combat-log.json. It may use {enemy} and {hp}, like most lines, and needs
  neither.
- **The line itself isn't stored, only the first move.** The page adds the cop's line to the log it
  shows (Fight::shownLog()). The previous release refuses a stored log line it doesn't know, so a
  stored cop line would break the patrol pages of any cop who moved first after a rollback. It ignores
  the stored first move instead, so after a rollback an open fight simply loses it.
- **The share is 15%, about 1 fight in 7.** That's about 1.75 fights a day on Quiet and on Patrol, and
  1.56 for the hunter, at levels 1, 5 and 10. At 1 in 4 the cop lost the fewest days of any background,
  by a clear margin on Hunt: 38.0% against the firefighter's 40.9%. At 15% the cop lands with the
  veteran and the firefighter. Averaged over seeds 1 to 3, the cop loses 5.9%, 15.5% and 40.4% of
  days, the firefighter 5.8%, 14.7% and 40.5%, and the veteran 6.1%, 15.6% and 41.9%.
- **spot_percent and the event-dodge code are gone.** An event's "sometimes" fight comes to a cop as to
  anyone else, and the cop may move first in it. The patrol log line says whether the player moved
  first (first_move), in place of spotted.

### Tests

- **The enemy growth table:** each level's percents from the balance file, the rounding, the last level
  holding above the table, and the refusals: a gap, a drop, a number out of range, and a table that
  stops short of player.max_level.
- **The cop's first move:** the roll after the seed, only for a cop, the cop's line after the contact
  line and never stored, the enemy waiting in round one for every move, a fall back getting away, Fight
  it out, the first move kept through a reload and a stored fight, and a fight stored before this
  deploy.
- **On the server:** a cop's patrol fight and a fight from an event, the reload, the enemy waiting in
  round one, and the cop's line on the fight page.
- **The simulator targets** with the restored windows and the new level check.

## Phase 3, prompt 2: gear, drops and the other 16 enemies

Real gear replaces the gear stand-in: three slots, a pack of 10, the gear screen and drops from wins.
All six factions are on patrol. The content pull request capitalizes the gear names. Merge it first.

### Content fixes

- **Every gear name starts with a capital letter.** Eleven drop names started with a small letter. The
  content pull request fixes them, and bin/content-check now refuses a gear name that starts with a
  small letter. A digit or a caliber's dot is fine.
- **Two of El Corredor's weapons lose the explanation in brackets** after their names. Their ids stay.
- docs/content-format.md and the content repo's FORMAT.md say both.

### Gear: where each number lives

- **config/gear.php gives each item its slot and its tier or kit grade.** The prompt asked it for each
  item's level and numbers too. CLAUDE.md puts every game number in config/balance.php, so the gear
  section there gives each tier and each kit grade its level and numbers, and an item takes them from
  its tier or grade. So an item's level is always its tier's level: 1, 3, 5, 7 or 9.
- **The Armory** (src/Game/Gear/Armory.php) builds all 81 items with their numbers when the game loads:
  Dutch's 5 weapons and 5 armor, 11 kit grades, and 60 drops, a weapon and an armor at every tier for
  each of the six sides. It refuses gear.php or the gear numbers when anything is missing, doubled or
  out of range, and names every problem: a tier without Dutch's weapon, a side without its tier 3 armor,
  a kit grade with no item, a level above player.max_level.
- **The numbers:**
  - gear.tiers is unchanged from prompt 1. Dutch's weapon adds 7, 8, 9, 10 and 11 Attack at tiers 1 to
    5, and his armor 3, 4, 5, 6 and 7 Defense.
  - gear.drop_bonus is 1: a drop adds 1 more than Dutch's piece at its tier. It's the smallest whole step.
  - gear.kit gives each kit grade its level and what it adds to its move. See Kit, below.
  - gear.pack_size is 10.
  - gear.drop_one_in is the drop chance at each risk. See Drops, below.
- **No wearing above your level.** The Wear button says "Level 9 needed", and the server refuses it too.
- **Gear never breaks, and a loss never takes it.** A loss still takes only carried supplies.

### The stand-in goes

- **GearStandIn is gone.** PlayerRules::stats() takes what the player wears, read from player_gear with
  the player's day. A player wearing Dutch's tier for their level has exactly the stand-in's numbers. A
  test checks every level from 1 to 10, so prompt 1's tables hold.
- **Starting gear and the deploy grant are one rule.** The first time the game reads a player's day and
  finds no weapon or no armor worn, it gives them Dutch's piece for their level's tier, worn. A new
  player gets tier 1. An existing player gets the tier the stand-in gave them the first time the game
  sees them after the deploy, so nobody is weaker.
- **Why not in the migration.** The tier comes from the level, and the level from XP through levels.xp in
  config/balance.php, which SQL can't read. In code there is one rule for new and existing players, and
  the numbers stay in one place. A player who never comes back is never granted anything, and needs
  nothing.
- **Two pages at once grant one weapon and one armor.** The grant inserts against the unique key on
  (player_id, worn), so a second insert for the same slot changes nothing.
- **It only fills an empty slot.** A player who wears a weapon keeps it. Nothing empties a weapon or armor
  slot: a swap puts the old piece in the pack, and worn gear can't be left.
- **An item id config/gear.php no longer has is left out** of what the player owns, not an error, so a
  later change to gear.php can't break anyone's pages.

### Kit

One kit item at a time, in the kit slot, which starts empty. Each kind works through one move. Each
grade's level and number are in gear.kit.

| Kit | Levels | Adds | What it does |
| --- | --- | --- | --- |
| Scope | 1, 5, 9 | 50, 75, 90 | Adds to an aimed shot's extra damage, combat.aim_damage_percent (50%). With a scope 2, an aimed shot does 125% more. |
| Trauma kit | 1, 5, 9 | 1, 2, 3 | Adds to a Bandage's heal, in percent of full health, on top of combat.bandage_heal_percent (15%). |
| Plate carrier insert | 3, 7 | 5, 10 | Adds to the Defense Take cover gives, combat.cover_defense (10). |
| Radio | 1, 5, 9 | 5, 10, 15 | Adds percentage points to every risk's event chance. Patrol's 20% becomes 25%, 30% or 35%. Never above 100%. |

- **Every gear level is a tier's level.** Three grades come in at levels 1, 5 and 9, and the inserts at 3
  and 7, so nothing new turns up at an even level.
- **The grades are starters,** sized so a scope 2 or a trauma kit 2 at level 5 is worth about a drop to a
  careful Patrol player. Prompt 3 prices kit and decides whether the targets assume it.

### The pack

- **It holds gear.pack_size, 10 items,** besides what the player wears. The gear screen counts it: "3/10".
- **A swap never changes the count:** the worn piece goes in the pack, and the pack piece comes out.
  Wearing kit into the empty kit slot takes one item out of the pack.
- **Leaving a pack item is for good,** after a confirm. Worn gear can only be swapped, never left.

### Drops

- **The chance:** one win in gear.drop_one_in at the patrol's risk: 500 on Quiet, 55 on Patrol and 7 on
  Hunt, or 0.2%, 1.8% and 14.3% of wins. Every win on a patrol counts, a fight from an event too. A loss
  or a fall back never drops.
- **The item:** the beaten enemy's side's weapon or armor, at even odds, at the tier for the player's
  level after the win. A win that levels a player into a new tier drops the new tier.
- **The roll** comes after the win's rewards and level-up, in the same transaction, with the shared dice:
  one roll for the chance and one for the slot. The dev tools' next-win drop skips the chance roll.
- **The patrol keeps the drop** (patrols.drop_item and drop_status). It waits until the player wears it,
  packs it or leaves it. Until then no new patrol starts ("Wear, pack or leave your drop first."), and
  the patrol screen's button leads back to it. A tap on Next patrol can't lose a drop, and only each
  player's latest patrol is stored, so one drop waits at a time.
- **The result screen shows it** in a drop panel: the name, the side's card line, the slot, the level,
  what it adds and what wearing it would change, with Wear it, Pack it and Leave it.
- **With a full pack** the panel says so and lists the pack, each item with Leave. Leaving one, after the
  confirm, comes back to the result with room. Pack it is off ("Pack is full"), and so is Wear it when
  the slot has a piece, because that piece needs the room. Leave it always works. Nothing is lost unless
  the player picks it.
- **A drop of an item config/gear.php no longer has never holds up a patrol,** because the result screen
  can't show it.

### Locks and stale forms

- **Each gear action is one transaction** that locks the player's day, then their latest patrol, then
  their gear. Patrols and the town lock in the same order, so no two actions can wait on each other.
- **Every gear form carries what the page showed:** the item's row id and item id, the row id of what the
  slot wears, or none, and for a drop the patrol's serial and the drop's item. If anything changed,
  nothing moves, and the page shows where things stand: "That page was out of date". So a resent form, a
  double tap or a second tab can't copy, lose or wear an item twice.
- **Gear waits while a fight or an event is open,** so a fight is fought in the gear it started in. The
  buttons say why: "Fight in progress" or "Choice waiting".
- **A form naming another player's gear** is refused as out of date.

### All six factions on patrol

- **patrol.factions:** Russia 4, El Corredor 4, China 1, North Korea 1, Iran's cells 1 and La Llave 1.
  Russia and El Corredor each get a third of fights, two thirds together. The other four get a twelfth
  each. A careful Patrol player fights about 11.5 times a day, so each of the four turns up about once a
  day.
- **The mix changes who a player fights and what drops, never how hard.** Every side has one enemy of
  each role with the role's numbers, so the 16 new enemies fight like the eight, and the days tables
  don't move.
- **The 16 have placeholder portraits** named by id, like enemy-pathfinder. docs/design.md lists them as
  upgrade candidates.

### The gear screen

- **Who you are:** the player's portrait by background (placeholder art), their name, their background,
  and the level with its XP bar.
- **Stats:** health, Attack and Defense, each with its parts: "5 base, +7 gear". Gear adds no health.
- **Equipped:** weapon, armor and kit. Swap opens the slot's swap screen: what's worn, then each pack item
  for the slot with what wearing it would change, as numbers, before the player taps Wear it. Kit of
  another kind shows both moves: what the old kit takes away and what the new one adds.
- **Pack:** each item's name, card line, slot, level and what it adds, with Wear and Leave. Leave asks
  first.
- **Your record:** fights won, counted from this deploy. The database keeps only each player's latest
  patrol, so earlier wins can't be counted.
- **The Gear tab is available.** Only Map still says "Soon".

### Dev tools

- **Give yourself an item:** any item, by id, into the pack, at any level, while the pack has room.
- **Make your next win drop gear:** the next win drops, from the beaten side, at the level's tier. Then
  it's off again. It's player_state.drop_next_win, which only the dev tools set.
- **Empty your pack:** leaves every pack item behind. What you wear stays.
- The page shows what you wear and whether your next win drops.

### The database

- **Migration 0015** adds:
  - player_gear: one row an item, with worn holding the slot, or NULL for the pack. The unique key on
    (player_id, worn) allows one worn item a slot. Deleting a player deletes their gear.
  - patrols.drop_item and drop_status, empty unless a win dropped gear.
  - player_state.fights_won and drop_next_win.
- **A rollback keeps working.** The previous release reads none of it, and its inserts leave the new
  columns at their defaults. Its stand-in gives the numbers Dutch's tier gives, so only a drop's or a
  kit's bonus goes missing until the redeploy. A drop left waiting through a rollback stays on the
  patrol's row, which the previous release's patrols reuse. After the redeploy it shows on the result
  screen if that patrol is a win. If not, it's lost, and it blocks nothing: a drop only holds up a patrol
  on a win.

### The simulators

- **The careful player wears Dutch's weapon and armor for their level, with no kit,** in every table and
  target, as the stand-in did. Every prompt 1 table holds.
- **bin/simulate gear** plays 3,000 days a player at levels 1, 5 and 10: once in Dutch's tier with no
  kit, then once for each change: a drop weapon, a drop armor, both, and each kit grade the level can
  wear. With a scope the player aims when aiming, then shooting, ends the fight after fewer enemy
  attacks, on average, than shooting now (src/Game/Simulation/AimPlan.php). They never take cover.
  Decision 46 replaced the aim plan with a fight plan that also takes cover when it pays.
- **The career simulator counts drops per tier.** Every win adds its drop chance, so the counts are
  averages without rolling. A tier's count runs while the player's level is in it. Tier 5 counts only
  until level 10, where a career ends.
- **New targets,** in src/Game/Simulation/Targets.php. SimulatorTest holds them with fixed seeds:
  - Drops a tier, Patrol player: 0.7 to 1.4, averaged over tiers 1 to 4.
  - Drops a day, Patrol player: 0.15 to 0.25, one every 4 to 7 days.
  - Drops a tier, hunter: 2.2 to 4.0.
  - Drops a tier, Quiet player: at most 0.5.
- **SimulatorTest also checks the gear effects** at level 5 on Patrol: a drop weapon and armor together
  cut days lost by more than 4 points, a scope 2 and a trauma kit 2 each by more than 2, an insert
  changes nothing for the careful player, and a radio costs XP.

### Results

From `bin/simulate` (seed 1). Every table in Phase 3, prompt 1's Results holds unchanged, apart from the
fights by risk, below, and the two rounds targets read from it. They moved by a hundredth or two: the
table now weighs all 24 enemies, each fought 2,000 times. The 16 new enemies' fights at level 1 match
their roles' within sampling.

The gear: what Dutch's weapon adds to Attack and his armor to Defense at each tier, and a drop at the
tier, which adds 1 more. Each item needs its tier's level.

| Tier | Level | Dutch's weapon | Dutch's armor | Drop weapon | Drop armor |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 1 | +7 Attack | +3 Defense | +8 Attack | +4 Defense |
| 2 | 3 | +8 Attack | +4 Defense | +9 Attack | +5 Defense |
| 3 | 5 | +9 Attack | +5 Defense | +10 Attack | +6 Defense |
| 4 | 7 | +10 Attack | +6 Defense | +11 Attack | +7 Defense |
| 5 | 9 | +11 Attack | +7 Defense | +12 Attack | +8 Defense |

Every item, by id, from config/gear.php. The names are in the content.

| Slot | Level 1 | Level 3 | Level 5 | Level 7 | Level 9 |
| --- | --- | --- | --- | --- | --- |
| Dutch's weapon | farm-shotgun | deer-rifle | patrol-carbine | captured-akm | m4-carbine |
| Dutch's armor | canvas-work-coat | leather-riding-jacket | soft-vest | steel-plate-carrier | army-plate-carrier |
| Scope | red-dot-sight | | hunting-scope | | combat-optic |
| Trauma kit | first-aid-kit | | trauma-kit | | ifak |
| Plate carrier insert | | steel-insert | | ceramic-insert | |
| Radio | walkie-talkie | | scanner-radio | | prc-152 |

The drops, by id: each side's weapon and armor at tiers 1 to 5, levels 1, 3, 5, 7 and 9.

| Side | Weapons | Armor |
| --- | --- | --- |
| Russia | makarov-pm, aks-74u, ak-74m, ak-12, pkm | gorka-suit, 6b5-vest, 6b23-vest, 6b45-vest, 6b43-vest |
| El Corredor | 38-super, sawed-off-shotgun, cuerno-de-chivo, erre-quince, 50-caliber | corredor-jacket, corredor-chest-rig, corredor-soft-vest, corredor-plate-carrier, corredor-heavy-plate-carrier |
| China | qsz-92, qcw-05, type-95, qbz-191, qjy-88 | type-07-uniform, pla-chest-rig, pla-soft-vest, pla-plate-carrier, pla-heavy-plate-carrier |
| North Korea | baekdusan, type-49, type-58, type-88, type-73 | kpa-uniform, kpa-chest-rig, kpa-soft-vest, kpa-plate-carrier, raider-plate-carrier |
| Iran's cells | tondar, kl-762, masaf, nakhjir, am50-sayyad | insurgent-jacket, insurgent-chest-rig, insurgent-soft-vest, insurgent-plate-carrier, insurgent-heavy-plate-carrier |
| La Llave | m9, breaching-shotgun, m16a2, m14, m249 | la-llave-jacket, la-llave-chest-rig, la-llave-soft-vest, la-llave-plate-carrier, breachers-armor |

The drop pace: what a career finds in each tier, on average, while the player's level is in it. 200
careers a player, from level 1.

| Player | Tier 1 | Tier 2 | Tier 3 | Tier 4 | Tier 5 | In all | A day | Days between |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 0.10 | 0.29 | 0.30 | 0.31 | 0.17 | 1.17 | 0.023 | 43.7 |
| Patrol player | 0.41 | 1.26 | 1.32 | 1.37 | 0.81 | 5.18 | 0.208 | 4.8 |
| Hunter | 1.11 | 3.52 | 3.66 | 3.82 | 2.63 | 14.75 | 1.173 | 0.9 |

- **Tier 1 is short.** A Patrol player reaches level 3 on day 2.6, so tier 1 brings 0.41 drops. Tiers 2 to
  4 bring about 1.3 each. Tier 5 counts only level 9.
- **Patrol:** one drop every 4.8 days. **Hunt:** about one a day. **Quiet:** about one every 44 days,
  about one a career.

What gear does to days lost: 3,000 days a player at each level, one change at a time. Change is days lost
against the first row, in points.

Level 1:

| Gear | Days lost: Q, P, H | Change: Q, P, H | XP a day: Q, P, H |
| --- | ---: | ---: | ---: |
| Dutch's tier 1, no kit | 8.2%, 18.1%, 47.2% | +0.0, +0.0, +0.0 | 94, 195, 385 |
| Drop weapon, +1 Attack | 4.6%, 12.2%, 34.8% | -3.7, -6.0, -12.4 | 97, 203, 431 |
| Drop armor, +1 Defense | 6.5%, 15.4%, 38.9% | -1.7, -2.7, -8.3 | 95, 198, 418 |
| Drop weapon and armor | 3.3%, 9.7%, 26.8% | -4.9, -8.5, -20.5 | 97, 206, 459 |
| Scope 1: aimed shot +50% damage | 6.0%, 15.7%, 39.9% | -2.3, -2.4, -7.4 | 95, 198, 412 |
| Trauma kit 1: Bandage +1% of full health | 7.3%, 16.8%, 44.2% | -0.9, -1.3, -3.0 | 95, 197, 396 |
| Radio 1: +5% events | 8.4%, 17.1%, 46.4% | +0.1, -1.0, -0.8 | 90, 186, 369 |

Level 5:

| Gear | Days lost: Q, P, H | Change: Q, P, H | XP a day: Q, P, H |
| --- | ---: | ---: | ---: |
| Dutch's tier 3, no kit | 6.1%, 15.5%, 42.6% | +0.0, +0.0, +0.0 | 96, 197, 403 |
| Drop weapon, +1 Attack | 4.5%, 10.7%, 34.9% | -1.6, -4.8, -7.8 | 97, 204, 429 |
| Drop armor, +1 Defense | 5.0%, 12.0%, 37.7% | -1.1, -3.5, -4.9 | 96, 203, 420 |
| Drop weapon and armor | 3.8%, 8.2%, 27.3% | -2.3, -7.3, -15.4 | 98, 208, 454 |
| Scope 1: aimed shot +50% damage | 6.5%, 15.6%, 42.6% | +0.4, +0.1, +0.0 | 95, 197, 405 |
| Scope 2: aimed shot +75% damage | 4.8%, 11.2%, 31.1% | -1.3, -4.4, -11.6 | 96, 203, 444 |
| Trauma kit 1: Bandage +1% of full health | 5.6%, 14.6%, 39.8% | -0.5, -1.0, -2.8 | 96, 198, 415 |
| Trauma kit 2: Bandage +2% of full health | 4.6%, 11.0%, 33.7% | -1.5, -4.5, -8.9 | 97, 204, 436 |
| Plate carrier insert 1: Take cover +5 Defense | 6.1%, 15.5%, 42.6% | +0.0, +0.0, +0.0 | 96, 197, 403 |
| Radio 1: +5% events | 6.0%, 16.8%, 42.3% | -0.2, +1.2, -0.3 | 91, 186, 385 |
| Radio 2: +10% events | 5.1%, 13.9%, 39.3% | -1.0, -1.6, -3.4 | 87, 179, 371 |

Level 10:

| Gear | Days lost: Q, P, H | Change: Q, P, H | XP a day: Q, P, H |
| --- | ---: | ---: | ---: |
| Dutch's tier 5, no kit | 6.1%, 15.5%, 42.6% | +0.0, +0.0, +0.0 | 95, 198, 403 |
| Drop weapon, +1 Attack | 4.9%, 12.9%, 34.0% | -1.2, -2.6, -8.6 | 96, 201, 436 |
| Drop armor, +1 Defense | 5.1%, 12.6%, 37.1% | -1.0, -2.8, -5.5 | 96, 202, 421 |
| Drop weapon and armor | 3.5%, 9.6%, 30.7% | -2.6, -5.9, -11.9 | 97, 206, 444 |
| Scope 1: aimed shot +50% damage | 5.8%, 15.0%, 40.7% | -0.3, -0.4, -1.9 | 96, 198, 409 |
| Scope 2: aimed shot +75% damage | 4.2%, 11.8%, 29.8% | -1.9, -3.7, -12.8 | 96, 202, 443 |
| Scope 3: aimed shot +90% damage | 3.2%, 9.0%, 24.4% | -2.9, -6.5, -18.2 | 97, 205, 460 |
| Trauma kit 1: Bandage +1% of full health | 5.5%, 15.2%, 41.5% | -0.6, -0.3, -1.1 | 96, 199, 409 |
| Trauma kit 2: Bandage +2% of full health | 4.7%, 13.0%, 34.9% | -1.4, -2.5, -7.7 | 97, 201, 429 |
| Trauma kit 3: Bandage +3% of full health | 3.8%, 10.9%, 29.7% | -2.3, -4.6, -12.9 | 97, 203, 447 |
| Plate carrier insert 1: Take cover +5 Defense | 6.1%, 15.5%, 42.6% | +0.0, +0.0, +0.0 | 95, 198, 403 |
| Plate carrier insert 2: Take cover +10 Defense | 6.1%, 15.5%, 42.6% | +0.0, +0.0, +0.0 | 95, 198, 403 |
| Radio 1: +5% events | 5.3%, 15.0%, 39.5% | -0.8, -0.4, -3.1 | 91, 188, 393 |
| Radio 2: +10% events | 5.8%, 13.5%, 38.3% | -0.3, -2.0, -4.3 | 86, 179, 376 |
| Radio 3: +15% events | 5.2%, 13.3%, 35.2% | -0.9, -2.2, -7.4 | 81, 170, 362 |

What the tables say, for prompt 3:

- **Drops are strong.** One point of Attack is a twelfth of a level 1 player's, so a drop weapon cuts a
  Patrol player's days lost from 18.1% to 12.2% at level 1. Weapon and armor together nearly halve them.
  By level 10 a point counts for less: 5.9 points for both. A Patrol player finds about one piece a
  tier, and wearing it puts them under the targets' floor for the rest of the tier: 10.7% at level 5
  with a drop weapon, against a floor of 13%. 1 is the smallest whole step. Prompt 3's balance pass
  decides whether that's the edge drops should have.
- **Scopes and trauma kits of grade 2 and 3 take 4 to 6.5 points** off a Patrol player's days lost at
  their levels: about what a drop does at level 5, and more than a drop at level 10. A scope 1 stops
  paying by level 5, where enemies have grown and aiming rarely saves a round.
- **The insert never pays the careful player,** who never takes cover. It changes Take cover only. If
  Take cover is to matter, prompt 3 can make it worth playing, or give the insert another job.
- **The radio trades XP for safety.** More events mean fewer fights: a Patrol day's XP drops by about 5%
  to 14%, and days lost by up to about 2 points. At level 5 a radio 1 looks a little worse on Patrol (+1.2), which is
  within sampling.
- **The faction mix moved nothing,** as planned: every side fights alike by role.

Every target, with the drop pace added. All hold.

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet, every level | 3 to 5 | 3.31 to 3.52 | Yes |
| Rounds a fight, Patrol, every level | 3 to 5 | 3.65 to 3.89 | Yes |
| Rounds a fight, Hunt, every level | 3 to 5 | 4.10 to 4.39 | Yes |
| Supplies against Patrol | Quiet half, Hunt double | Quiet 51%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| A full heal, in Patrol wins, level 10 | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | 8.2% | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 18.1% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 47.2% | Yes |
| Days lost, Quiet player, every level | 4.0% to 13.0%, and 7.0% to 13.0% at level 1 | 5.8% (level 6) to 8.2% (level 1) | Yes |
| No level harder than level 1, Quiet player | At most 10.2% (level 1 plus 2 points) | Highest 6.6% (level 3) | Yes |
| Days lost, Patrol player, every level | 13.0% to 25.0%, and 15.0% to 25.0% at level 1 | 15.3% (level 7) to 18.1% (level 1) | Yes |
| No level harder than level 1, Patrol player | At most 20.1% (level 1 plus 2 points) | Highest 17.2% (level 8) | Yes |
| Days lost, Hunter, every level | 36.0% to 60.0%, and 40.0% to 60.0% at level 1 | 41.1% (level 7) to 47.2% (level 1) | Yes |
| No level harder than level 1, Hunter | At most 49.2% (level 1 plus 2 points) | Highest 45.2% (level 8) | Yes |
| Patrol player, level 2 | Day 1 (at most 1.3) | day 1.1 | Yes |
| Patrol player, level 4 | By day 7 | day 5.6 | Yes |
| Patrol player, level 10 | Around day 25 (22 to 28) | day 24.9 | Yes |
| Hunter, level 10, against Patrol | About half the time (40.0% to 60.0%) | 50.6% | Yes |
| Quiet player, XP a day against Patrol | About half (45.0% to 55.0%) | 48.2% | Yes |
| Quiet player, level 10 | About 2 months (day 45 to 75) | day 51.0 | Yes |
| Drops a tier, Patrol player | About 1 (0.7 to 1.4) | 1.09 | Yes |
| Drops a day, Patrol player | One every 5 days or so (0.15 to 0.25) | 0.208 (one every 4.8 days) | Yes |
| Drops a tier, Hunter | About 3 (2.2 to 4.0) | 3.03 | Yes |
| Drops a tier, Quiet player | Almost none (at most 0.5) | 0.25 | Yes |
| Backgrounds, days lost, Quiet player | Fewest to most, at most 3.0 points | 1.3 points | Yes |
| Backgrounds, XP a day, Quiet player | Most at most 8.0% over least | 0.9% | Yes |
| Backgrounds, days lost, Patrol player | Fewest to most, at most 4.0 points | 1.9 points | Yes |
| Backgrounds, XP a day, Patrol player | Most at most 8.0% over least | 1.5% | Yes |
| Backgrounds, supplies kept a day, Patrol player | Most at most 25.0% over least | 24.4% | Yes |
| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | 3.4 points | Yes |
| Backgrounds, XP a day, Hunter | Most at most 8.0% over least | 3.5% | Yes |
| Backgrounds, supplies kept a day, Hunter | Most at most 25.0% over least | 16.1% | Yes |

Each risk's fights at every level, with all 24 enemies, each weighed by how often a patrol at that risk
meets it. Health lost is a share of full health.

| Level | Win rate: Q, P, H | Rounds: Q, P, H | Health lost: Q, P, H | Supplies a win: Q, P, H |
| ---: | ---: | ---: | ---: | ---: |
| 1 | 100.0%, 99.9%, 99.6% | 3.32, 3.69, 4.23 | 18.4%, 26.9%, 40.6% | 19.9, 48.0, 119.4 |
| 2 | 100.0%, 99.9%, 99.7% | 3.52, 3.89, 4.39 | 19.2%, 27.9%, 41.3% | 19.9, 48.0, 119.4 |
| 3 | 100.0%, 100.0%, 99.9% | 3.40, 3.75, 4.21 | 19.5%, 28.1%, 40.7% | 19.9, 48.0, 119.5 |
| 4 | 100.0%, 100.0%, 99.9% | 3.49, 3.85, 4.29 | 20.3%, 29.3%, 41.9% | 19.9, 48.0, 119.5 |
| 5 | 100.0%, 100.0%, 99.9% | 3.40, 3.75, 4.20 | 19.4%, 28.0%, 40.8% | 19.9, 48.0, 119.5 |
| 6 | 100.0%, 100.0%, 99.9% | 3.38, 3.72, 4.17 | 19.7%, 28.1%, 40.9% | 19.9, 48.0, 119.5 |
| 7 | 100.0%, 100.0%, 99.9% | 3.31, 3.65, 4.10 | 19.1%, 27.4%, 40.0% | 19.9, 48.0, 119.5 |
| 8 | 100.0%, 100.0%, 99.9% | 3.42, 3.76, 4.23 | 19.8%, 28.5%, 41.6% | 19.9, 48.0, 119.5 |
| 9 | 100.0%, 100.0%, 99.9% | 3.41, 3.75, 4.21 | 19.5%, 28.0%, 40.9% | 19.9, 48.0, 119.5 |
| 10 | 100.0%, 100.0%, 99.9% | 3.47, 3.82, 4.27 | 20.2%, 28.8%, 41.4% | 19.9, 48.0, 119.5 |

### Screens

- **The Gear tab** (/gear), its swap screen (/gear/swap) and its leave confirm (/gear/leave).
- **A win's result** shows the drop panel. The patrol screen sends a player with a drop waiting back to it.
- **The style guide** shows a gear item with what wearing it would change, and the drop panel with a full
  pack.
- **The drop panel's gold edge** is a new non-text pair, `color-loot` next to `color-surface`, 8.95:1.
- **Interface lines in code.** The content has gear names and card lines, and nothing else for these
  screens. Headings, buttons, refusals and notes like "Your pack is empty. Gear you pack goes here." are
  plain interface wording in the templates and in GearRefusal. The pull request lists them.

### Tests

- **Gear rules:** every number from the balance file, the tier for each level, the kit grades, and every
  bad number named (GearRulesTest). Every item built with its numbers, Dutch's tier at each level equal
  to the stand-in's, and every mismatch between gear.php and the numbers named (ArmoryTest). What a
  player owns and wears (InventoryTest).
- **On the database** (PlayerGearTest): starting gear, the deploy grant at every level, the grant filling
  only an empty slot, wearing, swapping, kit, the level limit, leaving, the pack of 10, a resent or stale
  form, another player's gear, two tabs, a fight or an event open, drops for all six sides and each
  risk's roll, no drop on a loss or a fall back, the tier after a level-up, the dev tools, every drop
  choice, a full pack, a stale drop form, an unknown item's drop, and deleting a player.
- **Through whole requests** (GearFlowTest): the gear screen, a swap with its numbers, a kit swap, the
  level limit, the leave confirm, the drop on the result screen with a double tap, a full pack's make-room
  path, and the dev tools.
- **Each kit effect** in the fight engine (CombatTest), in a player's numbers (PlayerRulesTest) and in the
  event chance (PatrolRulesTest), and the words for each (GearTextTest).
- **The faction mix:** each side's share at every risk, and each outside side about once a Patrol day.
- **The art:** a portrait for each of the 24 enemies and each background.
- **The content check:** a gear name starting with a small letter is refused.
- **The simulators:** the drop pace targets and the gear effects, and every new table in bin/simulate.

## Phase 3, prompt 3: Dutch's shop and the balance pass

Dutch's shop opens in town: his own gear, one captured piece a day, and a buyer for what's in the pack.
The balance pass tunes every target to a careful player who buys Dutch's gear and the best kit for
their level. No content change: the content repo already has every line the shop shows.

### Decisions 44 and 45 (Dec 5, 2026)

- **Decision 44: the balance pass tunes to a careful player wearing Dutch's weapon, armor and kit for
  their level.** Drops stay a rare prize on top.
- **Decision 45: everything of Dutch's own is always on the shelf:** his weapons, armor and kit. Each day
  he adds one captured faction piece, drop quality, at the player's tier, for a high price. Everyone
  sees the same faction and slot that day, and it's gone at 0400.

- **A note on numbering.** The prompt named the mechanic's trades decision 43. Decision 43 is the cop's:
  the cop sees trouble first. The mechanic's number is backgrounds.mechanic.trade_percent, 10, recorded
  in prompt 1 and used now.

### The shop

- **Where:** the town's Scavenger button opens /shop, Dutch's garage, and is marked available.
- **Dutch's lines.** walk_in greets the player, and walk_in_mechanic greets a mechanic. After a trade he
  answers it: buy with {cost}, sell with {supplies}, and a buy he turns down with cant_afford ({cost}),
  level_locked or pack_full. new_stock heads the captured piece, and level_locked heads the items that
  need a higher level. The game day picks which line of a list shows, so a reload shows the same
  words. His answer shows once, on the page after the trade.
- **The shelf (decision 45):** all of Dutch's own, always: 5 weapons, 5 armor and 11 kit grades, each
  with its price and what wearing it would change. A number that gets better has a green up arrow (↑),
  and one that gets worse a red down arrow (↓), each with "better" or "worse" for screen readers, so
  color is never the only signal.
- **The page stays short.** The newest of each kind leads its panel, and the older stock folds away
  under it. Items above the player's level sit under Later, with no buttons: the next level's items
  show, and the rest fold under Further off. Folding uses details and summary, with no JavaScript. On a
  phone at level 5 this took the page from about 8,000 pixels tall to about 5,000.
- **Two buttons an item:** Buy, into the pack, and Buy and wear it. Worn, what comes off goes in the
  pack, and a kit with nothing worn in the kit slot needs no room. Buy and wear it leads when the item
  is better.
- **Dutch answers instead of a dead button.** When the player is short or the pack is full, the buttons
  still post and their notes say why. A tap gets Dutch's line and a plain alert. Only an open fight or
  event, or today's captured piece bought already, turns the buttons off. A form for an item above the
  player's level gets the level_locked line.
- **The captured piece (decision 45):** each game day, one side's weapon or armor at drop quality, at
  each player's own tier. The SHA-256 of "captured:" and the game day picks the side and the slot, so
  every player sees the same ones, no die is rolled, and a new one comes at 0400. Over the days, every
  side and both slots come up about as often as each other. It shows the new_stock line and its side's
  card line. It costs shop.captured_times, 4, times Dutch's price for its slot at its tier. A player
  can buy it once a game day: player_state.captured_on holds the day of the last one. A form from a
  day that has ended is refused: "That captured piece is gone."
- **Selling: the pack only.** Never what's worn, and never a drop still waiting on the result screen,
  which isn't the player's until they wear or pack it. Dutch pays shop.sell_percent, 30%, of his price
  for the item's tier or grade. A drop, the captured piece included, has the price of Dutch's piece for
  its slot at its tier, so the captured piece sells like any drop. What he pays goes to carried
  supplies.
- **Paying: carried first, then the stash,** as at the aid station. The message says where it came
  from: "Bought: X, for 250 supplies: 50 from what you carry, then 200 from your stash. Into your pack."
- **The mechanic pays 10% less and gets 10% more** (backgrounds.mechanic.trade_percent), each rounded to
  the nearest whole supply, halves up. The page shows both: "225 supplies (250 to others)". ShopRules
  refuses prices where Dutch would pay a mechanic as much as he charges them, so no trade makes
  supplies. Over a Patrol career the mechanic saves about 760 supplies, about 3 days of savings.
- **Out until 0400, the shop stays open.** The lock keeps a player off patrol and out of the aid
  station. Trading changes neither, and a player who is done for the day can still get ready for the
  next. Only an open fight or event closes the shop, as with gear.
- **Nothing happens twice, and no supply is made or lost.** Every buy and sale is one transaction that
  locks the player's day, then their patrol, then their gear, the order every gear action uses. Every
  form carries what its page showed. A buy carries the item, the price, the supplies carried and
  stashed, the pack's count, the game day, and for a buy worn, what was worn in the slot. A sale
  carries the item's row and id and the supplies carried. A form that doesn't match is refused, so a
  resent form, a double tap or a second tab can't buy twice, sell twice, or make or lose a supply. A
  double tap's second form adds no message: the page shows what the first did.
- **A sale can't overflow.** One that would put more than 4,294,967,295 supplies in hand is refused.
- **One log line a trade,** with its numbers, for balance checks. No names, no emails.
- **Interface words are in code.** The content has Dutch's lines and the gear names and card lines.
  Headings, buttons, notes and refusals are plain interface wording in templates/shop.php and
  ShopRefusal.
- **Placeholder art:** portrait-dutch and scene-garage, listed as upgrade candidates in docs/design.md.

### Prices

Every price is a named number in the shop section of config/balance.php: Dutch's weapon and armor at
each tier, each kit grade, the captured piece's multiple and what Dutch pays. The mechanic's prices
follow from them.

| Tier | Level | Weapon or armor | Mechanic pays | Captured piece | Mechanic pays | Dutch pays | Mechanic gets |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 1 | 100 | 90 | 400 | 360 | 30 | 33 |
| 2 | 3 | 250 | 225 | 1,000 | 900 | 75 | 83 |
| 3 | 5 | 600 | 540 | 2,400 | 2,160 | 180 | 198 |
| 4 | 7 | 700 | 630 | 2,800 | 2,520 | 210 | 231 |
| 5 | 9 | 850 | 765 | 3,400 | 3,060 | 255 | 281 |

Kit, by grade. The insert has two grades, at levels 3 and 7. The others have three, at levels 1, 5 and 9.

| Kit | Grade 1 | Grade 2 | Grade 3 | Dutch pays |
| --- | ---: | ---: | ---: | ---: |
| Scope | 50 | 350 | 550 | 15, 105, 165 |
| Trauma kit | 50 | 350 | 550 | 15, 105, 165 |
| Plate carrier insert | 200 | 450 | | 60, 135 |
| Radio | 50 | 350 | 550 | 15, 105, 165 |

How they were tuned, with careers that buy all their gear from Dutch (decision 44):

- **Each tier's weapon and armor around the level's day,** on every risk, Quiet included: at most 2 days
  after, on average. Every one is worn within 0.7 days.
- **The best kit within a few days of its level:** at most 3. Every grade is worn within 1.6 days.
- **Prices matter:** Dutch's gear takes at least half of what a careful player keeps and sells over a
  career. It takes 73% on Quiet, 86% on Patrol and 67% hunting.
- **The captured piece is a saving goal, not an every-tier buy:** at least 3 days of a careful Patrol
  player's savings at every tier from 2. It costs 4.1 to 13.9 days. Tier 1's costs 400, 1.6 days, but
  tier 1 lasts only until day 2.6, so the target starts at tier 2.
- **Tier 3 is the big step,** 250 to 600. A Patrol player reaches level 3 on day 2.6 and level 5 on day
  8.9, so tier 2's long stretch fills the savings. Tiers 4 and 5 share their savings with the insert 2
  and the scope 3.

### The balance pass

- **The careful player (src/Game/Simulation/CarefulGear.php)** wears Dutch's weapon and armor for their
  level and the best kit for it: the newest grade the level can wear, a scope first when two come in
  together. That's a scope 1 at levels 1 and 2, an insert 1 at 3 and 4, a scope 2 at 5 and 6, an insert
  2 at 7 and 8, and a scope 3 at 9 and 10. The fight, day and career simulators all wear it.
- **The career simulator plays the economy.** Back in town, after the aid station, the player shops at
  Dutch's: the tier's weapon, then its armor, then the best kit, each when it beats what they wear and
  leaves them 140 supplies, a full heal and their Bandages. They save for the next item before buying
  anything after it, pay from what they carry first, then the stash, and sell what comes off. With
  drops on, they wear a drop that beats what they wear and sell what comes off, or sell the drop.
- **Careers without drops drive every target (decision 44).** Careers with drops are reported beside
  them. The drop pace counts each win's chance, so it has no dice in it either way.
- **The insert now adds Defense in every round, like armor:** 1 at level 3 and 2 at level 7. Before, it
  added to Take cover, which the careful player never uses, so it did nothing for them. A point of
  Defense is the smallest whole step, the same a drop armor adds. Now it's the best kit at levels 3
  and 4 on every risk, and at level 7 on Quiet and Patrol. Take cover keeps
  combat.cover_defense, 10. Decision 46 raised it to 45.
- **The kit, measured at every level.** Days lost, Quiet, Patrol and Hunt, 3,000 days each, wearing
  Dutch's tier and the newest grade of each kind the level can wear. The careful player's pick is in
  bold. It's the best for a careful Patrol player, or within a point of it, at every level. A hunter
  does about 3 points better with a scope 2 than an insert 2 at levels 7 and 8.

| Level | No kit | Scope | Trauma kit | Plate carrier insert | Radio |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 11.1, 25.5, 59.1 | **8.2, 19.5, 49.0** | 10.1, 23.5, 54.6 | | 10.8, 23.1, 56.5 |
| 2 | 8.8, 20.6, 51.6 | **7.3, 18.3, 46.6** | 7.9, 19.0, 45.6 | | 8.1, 20.2, 49.0 |
| 3 | 8.1, 20.3, 53.2 | 7.7, 20.8, 51.0 | 7.0, 19.6, 49.5 | **6.2, 16.9, 44.0** | 7.8, 20.0, 49.0 |
| 4 | 7.8, 21.6, 52.6 | 8.3, 21.1, 51.2 | 7.1, 18.5, 46.4 | **6.2, 16.9, 44.5** | 7.3, 19.9, 50.6 |
| 5 | 9.8, 23.6, 55.5 | **7.2, 17.2, 41.9** | 6.8, 19.2, 45.5 | 7.7, 19.5, 49.7 | 8.7, 20.6, 51.3 |
| 6 | 9.0, 21.5, 54.2 | **7.0, 16.7, 41.8** | 6.8, 18.0, 43.7 | 7.2, 17.5, 48.4 | 8.7, 19.8, 49.7 |
| 7 | 10.6, 23.7, 55.3 | 7.1, 18.6, 41.7 | 7.6, 17.8, 45.8 | **6.1, 16.8, 45.0** | 8.0, 21.0, 50.0 |
| 8 | 9.3, 22.3, 54.7 | 5.9, 15.8, 40.3 | 8.1, 19.1, 45.2 | **6.3, 16.7, 43.1** | 8.7, 20.0, 49.7 |
| 9 | 12.4, 25.7, 60.8 | **7.1, 16.9, 40.0** | 8.6, 19.5, 48.8 | 7.8, 20.3, 52.9 | 10.2, 21.4, 54.2 |
| 10 | 12.6, 27.7, 64.2 | **7.3, 16.7, 41.9** | 9.0, 21.7, 51.0 | 8.0, 21.9, 53.5 | 10.3, 23.9, 54.7 |

- **The retune.** Kit made the careful player stronger: a scope 1 alone took level 1 on Patrol from
  about 18% of days lost to under 16%, near the target's floor. So:
  - the scout's, the specialist's and the heavy's level 1 Attack rise by 1, to 9, 16 and 21. The
    rifleman's stays 13.
  - enemy growth's Attack is retuned, below. Health growth is unchanged.
- **Quiet pays 75% of Patrol's supplies, up from 50%,** and 60% of its XP, unchanged. A Quiet player
  levels at half Patrol's pace and still buys each tier on time. Quiet's XP a day stays about half of
  Patrol's: 49.0%. At 66% a Quiet player is already about a week late to a tier's gear, so prompt 2's
  50% couldn't hold. The sweep, careers on three seeds each:

| Quiet pay | Slowest tier gear, days late | Slowest kit, days late | Holds |
| ---: | ---: | ---: | --- |
| 66% | 7.1 to 7.5 | 8.1 to 10.2 | No |
| 68% | 4.8 to 5.4 | 6.8 to 7.0 | No |
| 70% | 1.1 to 1.3 | 2.5 to 2.7 | Yes, just |
| 72% | 0.7 to 0.9 | 1.8 to 2.1 | Yes |
| 75% | 0.3 to 0.5 | 1.4 to 1.7 | Yes, with room |

- **Targets that changed,** in src/Game/Simulation/Targets.php:
  - Supplies against Patrol: Hunt double. Quiet's supplies are no longer held to half: the price pace
    sets them.
  - New: each tier's weapon and armor at most 2 days after its level, the best kit at most 3, at least
    half of what a career keeps and sells spent at Dutch's, on every risk, and the captured piece at
    least 3 days of Patrol savings at every tier from 2.
  - Every level's days lost, with none harder than level 1, now wears the best kit.

### Results

From `bin/simulate` (seed 1). Every target holds.

Careers without drops, 200 a player, from level 1 with 50 supplies: XP a day, days lost, and the day each
level is reached.

| Player | XP a day | Days lost | Level 2 | Level 3 | Level 4 | Level 5 | Level 6 | Level 7 | Level 8 | Level 9 | Level 10 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 95 | 7.1% | 1.7 | 4.9 | 11.2 | 17.4 | 23.7 | 30.5 | 37.4 | 44.3 | 51.1 |
| Patrol player | 194 | 18.6% | 1.1 | 2.6 | 5.8 | 8.9 | 12.0 | 15.3 | 18.6 | 21.9 | 25.3 |
| Hunter | 401 | 42.2% | 1.1 | 1.6 | 3.1 | 4.6 | 6.2 | 7.7 | 9.3 | 11.0 | 12.6 |

Dutch's gear: the day each new tier's level is reached and the day its weapon and armor are first worn.

| Player | Tier | Level reached | Weapon worn | Armor worn | After: weapon, armor |
| --- | --- | ---: | ---: | ---: | ---: |
| Quiet player | 2 (level 3) | 4.9 | 4.9 | 5.2 | 0.1, 0.4 |
| Quiet player | 3 (level 5) | 17.4 | 17.5 | 17.5 | 0.1, 0.1 |
| Quiet player | 4 (level 7) | 30.5 | 30.6 | 30.6 | 0.1, 0.1 |
| Quiet player | 5 (level 9) | 44.3 | 44.3 | 44.3 | 0.1, 0.1 |
| Patrol player | 2 (level 3) | 2.6 | 2.7 | 3.3 | 0.1, 0.7 |
| Patrol player | 3 (level 5) | 8.9 | 8.9 | 9.1 | 0.0, 0.2 |
| Patrol player | 4 (level 7) | 15.3 | 15.3 | 15.4 | 0.1, 0.1 |
| Patrol player | 5 (level 9) | 21.9 | 22.0 | 22.1 | 0.1, 0.2 |
| Hunter | 2 (level 3) | 1.6 | 1.6 | 1.6 | 0.0, 0.0 |
| Hunter | 3 (level 5) | 4.6 | 4.7 | 4.7 | 0.0, 0.0 |
| Hunter | 4 (level 7) | 7.7 | 7.8 | 7.8 | 0.0, 0.0 |
| Hunter | 5 (level 9) | 11.0 | 11.0 | 11.0 | 0.0, 0.0 |

The best kit: days from each level where it changes to the day it's first worn.

| Player | Level 1: Scope 1 | Level 3: Insert 1 | Level 5: Scope 2 | Level 7: Insert 2 | Level 9: Scope 3 |
| --- | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 1.6 | 1.2 | 0.2 | 0.1 | 0.1 |
| Patrol player | 1.2 | 1.3 | 1.1 | 0.5 | 0.9 |
| Hunter | 1.0 | 0.2 | 0.0 | 0.0 | 0.0 |

Supplies a career. Kept is what the days earned, less heals, Bandages, events and losses. Spent is the
share of what they kept and sold that went to Dutch.

| Player | Kept a day | Kept | Spent at Dutch's | Dutch paid | Items bought | Spent |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 147 | 7,508 | 6,400 | 1,305 | 13.0 | 72.6% |
| Patrol player | 244 | 6,165 | 6,386 | 1,302 | 13.0 | 85.5% |
| Hunter | 662 | 8,326 | 6,400 | 1,305 | 13.0 | 66.5% |
| Patrol player, mechanic | 248 | 6,250 | 5,760 | 1,438 | 13.0 | 74.9% |

The captured piece in days of what a careful player keeps.

| Tier | Price | Quiet | Patrol | Hunt |
| ---: | ---: | ---: | ---: | ---: |
| 1 | 400 | 2.7 | 1.6 | 0.6 |
| 2 | 1,000 | 6.8 | 4.1 | 1.5 |
| 3 | 2,400 | 16.3 | 9.8 | 3.6 |
| 4 | 2,800 | 19.0 | 11.5 | 4.2 |
| 5 | 3,400 | 23.1 | 13.9 | 5.1 |

Careers with drops, as in the game. They wear a drop that beats what they wear and sell the rest. A drop
cuts a career's days lost and what it spends at Dutch's, and the hunter gets more from Dutch than they
spend there.

| Player | Days lost | Level 10 | Drops worn | Drops sold | Items bought | Spent at Dutch's | Dutch paid |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 6.7% | 50.8 | 1.0 | 0.1 | 12.2 | 5,823 | 1,323 |
| Patrol player | 16.1% | 24.9 | 4.0 | 1.3 | 9.5 | 4,114 | 1,480 |
| Hunter | 34.6% | 11.8 | 7.4 | 7.6 | 7.0 | 2,529 | 2,660 |

The drop pace is about what it was in prompt 2: 1.10 a tier and one every 4.9 days on Patrol (1.09 and
4.8 then), 3.01 a tier hunting (3.03) and 0.25 on Quiet (0.25).

Growth: every enemy's health and Attack against a player of each level, in percent of its level 1
numbers. Defense, XP and supplies stay.

| Level | Health | Attack before | Attack now |
| ---: | ---: | ---: | ---: |
| 2 | 115 | 111 | 108 |
| 3 | 131 | 135 | 134 |
| 4 | 142 | 150 | 149 |
| 5 | 155 | 173 | 178 |
| 6 | 164 | 194 | 197 |
| 7 | 177 | 219 | 226 |
| 8 | 191 | 238 | 240 |
| 9 | 207 | 264 | 278 |
| 10 | 220 | 285 | 300 |

Every level: 3,000 days a player at each level, in Dutch's tier and the best kit. No level is harder
than level 1 on any risk.

| Level | Tier | Kit | Days lost: Q, P, H | XP a day: Q, P, H | Supplies kept a day: Q, P, H | Rounds: Q, P, H |
| ---: | ---: | --- | ---: | ---: | ---: | ---: |
| 1 | 1 | Scope 1 | 8.2%, 19.5%, 49.0% | 94, 194, 382 | 154, 260, 641 | 3.28, 3.67, 4.09 |
| 2 | 1 | Scope 1 | 7.3%, 18.3%, 46.6% | 94, 194, 387 | 146, 250, 637 | 3.50, 3.90, 4.35 |
| 3 | 2 | Insert 1 | 6.2%, 16.9%, 44.0% | 96, 195, 398 | 146, 245, 640 | 3.50, 3.90, 4.41 |
| 4 | 2 | Insert 1 | 6.2%, 16.9%, 44.5% | 96, 197, 394 | 139, 234, 624 | 3.59, 4.02, 4.51 |
| 5 | 3 | Scope 2 | 7.2%, 17.2%, 41.9% | 94, 197, 407 | 155, 263, 690 | 3.14, 3.53, 3.93 |
| 6 | 3 | Scope 2 | 7.0%, 16.7%, 41.8% | 94, 196, 403 | 152, 258, 682 | 3.12, 3.52, 3.91 |
| 7 | 4 | Insert 2 | 6.1%, 16.8%, 45.0% | 96, 197, 399 | 141, 237, 636 | 3.41, 3.83, 4.33 |
| 8 | 4 | Insert 2 | 6.3%, 16.7%, 43.1% | 96, 196, 403 | 134, 232, 640 | 3.52, 3.94, 4.44 |
| 9 | 5 | Scope 3 | 7.1%, 16.9%, 40.0% | 95, 196, 413 | 161, 271, 709 | 3.00, 3.38, 3.78 |
| 10 | 5 | Scope 3 | 7.3%, 16.7%, 41.9% | 95, 195, 406 | 152, 264, 691 | 3.07, 3.44, 3.81 |

What a drop does to days lost, on the new baseline: Dutch's tier and the best kit. 3,000 days a player.
Change is in points.

| Level | Baseline: Q, P, H | Drop weapon | Drop armor | Both |
| ---: | ---: | ---: | ---: | ---: |
| 1 | 8.2%, 19.5%, 49.0% | -1.6, -4.4, -10.8 | -1.6, -3.2, -7.2 | -4.0, -9.1, -17.8 |
| 5 | 7.2%, 17.2%, 41.9% | -0.9, -4.1, -5.4 | -1.4, -2.2, -6.7 | -2.9, -6.4, -10.4 |
| 10 | 7.3%, 16.7%, 41.9% | -1.0, -2.2, -5.0 | -1.5, -2.2, -4.9 | -2.3, -4.3, -7.9 |

- **A drop is still a real prize.** Both pieces take 9.1 points off a Patrol player's days lost at level
  1, against 8.5 in prompt 2. Higher up they do a little less than before, because the baseline now has
  the best kit: 6.4 points at level 5 against 7.3, and 4.3 at level 10 against 5.9.
- **With no kit,** a careful Patrol player loses 6.0, 6.4 and 11.0 points more at levels 1, 5 and 10.
  bin/simulate gear has every grade.

Every target. All hold.

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet, every level | 3 to 5 | 3.31 to 3.52 | Yes |
| Rounds a fight, Patrol, every level | 3 to 5 | 3.65 to 3.89 | Yes |
| Rounds a fight, Hunt, every level | 3 to 5 | 4.10 to 4.39 | Yes |
| Supplies against Patrol | Hunt double, Quiet set by the price pace | Quiet 76%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.09 (100 supplies, 48.0 a win) | Yes |
| A full heal, in Patrol wins, level 10 | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | 8.2% | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 19.5% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 49.0% | Yes |
| Days lost, Quiet player, every level | 4.0% to 13.0%, and 7.0% to 13.0% at level 1 | 6.1% (level 7) to 8.2% (level 1) | Yes |
| No level harder than level 1, Quiet player | At most 10.2% (level 1 plus 2 points) | Highest 7.3% (level 10) | Yes |
| Days lost, Patrol player, every level | 13.0% to 25.0%, and 15.0% to 25.0% at level 1 | 16.7% (level 6) to 19.5% (level 1) | Yes |
| No level harder than level 1, Patrol player | At most 21.5% (level 1 plus 2 points) | Highest 18.3% (level 2) | Yes |
| Days lost, Hunter, every level | 36.0% to 60.0%, and 40.0% to 60.0% at level 1 | 40.0% (level 9) to 49.0% (level 1) | Yes |
| No level harder than level 1, Hunter | At most 51.0% (level 1 plus 2 points) | Highest 46.6% (level 2) | Yes |
| Patrol player, level 2 | Day 1 (at most 1.3) | day 1.1 | Yes |
| Patrol player, level 4 | By day 7 | day 5.8 | Yes |
| Patrol player, level 10 | Around day 25 (22 to 28) | day 25.3 | Yes |
| Hunter, level 10, against Patrol | About half the time (40.0% to 60.0%) | 49.7% | Yes |
| Quiet player, XP a day against Patrol | About half (45.0% to 55.0%) | 49.0% | Yes |
| Quiet player, level 10 | About 2 months (day 45 to 75) | day 51.1 | Yes |
| Dutch's weapon and armor, Quiet player | Around the level's day (at most 2 days after) | 0.4 days at most (tier 2 armor) | Yes |
| Best kit, Quiet player | Within a few days of its level (at most 3) | 1.6 days at most (level 1) | Yes |
| Spent at Dutch's, Quiet player | At least 50.0% of what they keep and sell | 72.6% | Yes |
| Dutch's weapon and armor, Patrol player | Around the level's day (at most 2 days after) | 0.7 days at most (tier 2 armor) | Yes |
| Best kit, Patrol player | Within a few days of its level (at most 3) | 1.3 days at most (level 3) | Yes |
| Spent at Dutch's, Patrol player | At least 50.0% of what they keep and sell | 85.5% | Yes |
| Dutch's weapon and armor, Hunter | Around the level's day (at most 2 days after) | 0.0 days at most (tier 3 weapon) | Yes |
| Best kit, Hunter | Within a few days of its level (at most 3) | 1.0 days at most (level 1) | Yes |
| Spent at Dutch's, Hunter | At least 50.0% of what they keep and sell | 66.5% | Yes |
| The captured piece, in days of Patrol savings | A real saving goal (at least 3 days at every tier from 2) | 4.1 to 13.9 days | Yes |
| Drops a tier, Patrol player | About 1 (0.7 to 1.4) | 1.10 | Yes |
| Drops a day, Patrol player | One every 5 days or so (0.15 to 0.25) | 0.205 (one every 4.9 days) | Yes |
| Drops a tier, Hunter | About 3 (2.2 to 4.0) | 3.01 | Yes |
| Drops a tier, Quiet player | Almost none (at most 0.5) | 0.25 | Yes |
| Backgrounds, days lost, Quiet player | Fewest to most, at most 3.0 points | 1.2 points | Yes |
| Backgrounds, XP a day, Quiet player | Most at most 8.0% over least | 0.5% | Yes |
| Backgrounds, days lost, Patrol player | Fewest to most, at most 4.0 points | 2.0 points | Yes |
| Backgrounds, XP a day, Patrol player | Most at most 8.0% over least | 1.2% | Yes |
| Backgrounds, supplies kept a day, Patrol player | Most at most 25.0% over least | 22.0% | Yes |
| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | 3.7 points | Yes |
| Backgrounds, XP a day, Hunter | Most at most 8.0% over least | 3.5% | Yes |
| Backgrounds, supplies kept a day, Hunter | Most at most 25.0% over least | 15.2% | Yes |

### Two small fixes

- **Kit comes off.** Worn kit has a Take off button on the gear screen that puts it in the pack, when the
  pack has room. With a full pack the button is off and says so. Weapons and armor still only swap: an
  empty weapon or armor slot gets Dutch's piece for the level at the next page, which would hand out
  free gear.
- **Fights won still counts from the prompt 2 deploy,** and the gear screen gets no note. The live site
  is still the holding page, so only testers have accounts, and every player from launch on has a full
  count. A note would explain a gap no player will see.

### The database

- **Migration 0016** adds player_state.captured_on, the game day the player last bought the captured
  piece, or NULL. The next game day no longer matches it, so nothing clears at 0400.
- **A rollback keeps working.** The previous release doesn't read captured_on, and its inserts leave it
  NULL. Everything else the shop changes lives in columns that already exist.

### Screens

- **Dutch's garage** (/shop): his line, the captured piece, Weapons, Armor and Kit, Later, and Sell from
  your pack. docs/screenshots/shop-phone.png shows it for a mechanic at level 5.
- **The town:** Scavenger opens the shop, so every town button works. Only the Map tab still says
  "Soon".
- **The gear screen:** worn kit has Take off.
- **Arrows:** every shelf item, the swap screen and a win's drop show what wearing the item would
  change, with an arrow and a word beside each number.

### Tests

- **Prices** (ShopRulesTest): every tier and grade, the captured piece, what Dutch pays, the mechanic
  both ways, no trade that makes supplies, and every bad number named.
- **The captured piece** (CapturedPieceTest): the same for everyone, the same side and slot at every tier,
  and every side and slot turning up over a year.
- **On the database** (ShopTest): buying into the pack and worn, paying carried first, the level lock,
  short by one and exactly enough, a full pack, the mechanic both ways, the captured piece the same for
  two players, once a game day, gone at 0400, selling only pack items and never a waiting drop, another
  player's gear, a sale over the limit, resent forms, two tabs, every field of a stale form, a fight or
  an event open, and trading while out until 0400.
- **Through whole requests** (ShopFlowTest): the page with Dutch's lines, the captured piece and the
  Later list, a mechanic's lines and prices, the arrows, every message and answer, a double tap, a
  fight open, and logged out.
- **Taking off kit** (PlayerGearTest, GearFlowTest): into the pack, a full pack, only worn kit, a resent
  form, a fight open, and logged out.
- **The content check:** every one of Dutch's lists is required, and each takes only its own
  placeholders.
- **The simulators** (SimulatorTest, CarefulGearTest): every target, the price pace on every risk, the
  careful player's gear, drops in place of purchases, and a drop and every kit cutting days lost.

## Phase 3: close-out

Take cover now pays: it blocks most of the enemy's hit and steadies the next Attack (decision 46). The
careful player takes cover when it pays, every Phase 3 target holds, and Phase 3 is done. No content
change: the log uses the cover and attack lines the content already has.

### Decision 46 (Dec 5, 2026): Take cover

Prompt 3's balance pass found that Take cover never paid. The player gave up a shot, the enemy still hit,
and the fight ran a round longer. Decision 46 makes cover set up the next shot:

- **Take cover blocks most of the enemy's hit that round.** Its Defense is a named number,
  combat.cover_defense, raised from 10 to 45.
- **It also steadies the player's next Attack:** combat.steady_hit_bonus adds 15 to the chance to hit,
  and combat.steady_damage_percent does 10 percent more damage. Each is smaller than Aim's, 30 and 50.
  CombatRules refuses a balance file where either isn't.
- **The steady bonus is lost if the next move isn't Attack.** Fight it out's first Attack counts as an
  Attack, as it does for an aimed shot.
- **Aim and cover don't stack.** A new setup replaces the old one: Take cover after Aim leaves a steady
  shot, and Aim after cover an aimed one.
- **The fight screen shows a steady shot the way it shows an aimed one.** Attack's note says "Steady
  shot", as it says "Aimed shot" after Aim. The Take cover button says "Blocks most of a hit, steadies
  next attack". It said "Less damage this round".
- **The log uses the lines it has.** The enemy's answer to cover logs cover_hit, or enemy_miss when it
  misses. A steady shot logs attack_hit or attack_miss, like any Attack. No new line.
- **Aim is the risky setup and cover the safe one.** Aim takes the enemy's answer in full for a big
  bonus. Cover blocks most of the answer for a small one, and pays most when the player is hurt.

### The fight engine

- **src/Game/Combat/Setup.php names what the last move set up:** nothing, an aimed shot or a steady one.
  A fight holds one setup where it held the aimed flag, so two setups can't stack.
- **A fight is stored with two flags, aimed and steady.** The release before reads aimed and skips
  steady, so a rollback keeps working: a steady shot it plays is a plain one. A fight stored before
  this release has no steady flag and isn't steady. A stored fight that is both aimed and steady is
  refused.
- **A scope adds only to an aimed shot.** The steady shot's bonus is its own.

### Cover's numbers

- **45 Defense.** In the careful player's gear at each level, a hit that lands under cover does 36 to 47
  percent of its damage. Most enemies' chance to hit falls from 79 to 95 percent to 40, the floor. A
  heavy at level 9 still hits 65 percent of the time, and at level 10, 73. All told, cover blocks 64 to
  85 percent of what the answer would do. At 40, a hit that lands would do just over half its damage at
  the top levels for a player with 3 more Defense. CombatRulesTest holds 45 at every level, against
  every role, in the careful player's gear and with 3 more Defense: a hit that lands does under half its
  damage, never lands more often, and cover blocks more than three fifths of the answer.
- **The steady shot: 15 more to hit and 10 percent more damage.** Most of a careful player's shots hit
  90 to 95 percent of the time already, and 95 is the cap, so the damage does the work. With no extra
  damage, the careful player almost never took cover. At 20 percent, cover took over: at level 1 on
  Patrol they took cover in 82 percent of fights, nearly stopped aiming, and lost 13.6 percent of days,
  under Patrol's floor. At 10, cover stays the smaller, safe setup, and Aim the big one.

### The careful player's fight plan

- **src/Game/Simulation/FightPlan.php replaces the aim plan,** and is worked out the same way: once for a
  fight's numbers, from the bottom up, every swing weighed the same.
- **It counts health, not the enemy's attacks.** The aim plan picked the move that left the fewest enemy
  attacks to come. Cover changes how much an attack hurts, not how many come, so a count of attacks
  can't see what cover buys. For every health of the player's and the enemy's, and each setup, the
  fight plan works out the health the player can expect to have left when the fight ends, and picks the
  move worth the most. Ties go to Attack.
- **A loss counts as full health below nothing** (FightPlan::LOSS_PERCENT, 100), because it ends the day
  and takes what they carry. So the careful player gives up a little health on average to stay out of a
  loss. At 200 they took cover more often, and Quiet's level 1 came down further toward its floor.
- **So cover comes when they are hurt.** The lower their health, the more one hit can end the fight, and
  the more blocking most of it is worth.
- **The rest of the careful player is as before.** They bandage under the low-health line, never twice in
  a row, and now never once set up, because a Bandage would lose the setup. They aim only with a scope,
  never fall back, and ignore the cop's first move in the plan, as the aim plan did.
- **Checked against play.** For one fight's numbers, the plan's expected health left matched 200,000
  simulated fights to within 0.02.

### How often the careful player takes cover, and what it saves

From `bin/simulate levels --days=12000` (seed 1): 12,000 days a player at each level, in Dutch's tier and
the best kit. Without cover is the same player who never takes cover. Saved is in points. Fights is the
share of fights they take cover in. Under half and half or more are how often they take cover when they
pick a move, Bandages aside. Health is their average health when they take cover, in percent of full.

| Level | Days lost: Q, P, H | Without cover | Saved | Fights | Under half | Half or more | Health |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 8.5%, 17.6%, 43.9% | 9.4%, 20.0%, 48.0% | +0.9, +2.3, +4.1 | 21.3%, 34.7%, 40.7% | 16.5%, 18.9%, 19.0% | 6.1%, 9.1%, 9.7% | 58, 58, 54 |
| 2 | 7.7%, 15.7%, 41.8% | 8.8%, 17.6%, 45.3% | +1.1, +1.9, +3.6 | 14.6%, 25.5%, 33.9% | 10.5%, 12.9%, 15.3% | 3.4%, 5.7%, 7.2% | 55, 55, 51 |
| 3 | 7.3%, 15.8%, 39.9% | 7.8%, 16.4%, 43.9% | +0.5, +0.6, +3.9 | 22.1%, 26.8%, 29.2% | 10.0%, 11.3%, 12.5% | 5.9%, 6.2%, 5.7% | 65, 60, 53 |
| 4 | 6.8%, 14.8%, 40.1% | 7.6%, 16.8%, 44.2% | +0.8, +2.0, +4.1 | 26.8%, 34.5%, 37.9% | 12.1%, 13.5%, 14.8% | 6.9%, 7.9%, 7.9% | 64, 60, 54 |
| 5 | 7.0%, 16.2%, 39.9% | 7.6%, 16.0%, 41.3% | +0.6, -0.3, +1.4 | 11.9%, 19.3%, 20.5% | 6.4%, 6.8%, 5.0% | 3.4%, 5.3%, 5.6% | 61, 62, 62 |
| 6 | 7.4%, 16.3%, 39.8% | 7.5%, 16.1%, 41.2% | +0.1, -0.2, +1.3 | 7.8%, 12.9%, 14.8% | 4.7%, 5.2%, 4.1% | 2.2%, 3.5%, 3.9% | 60, 60, 60 |
| 7 | 6.7%, 15.0%, 41.5% | 7.4%, 16.7%, 44.5% | +0.7, +1.7, +3.0 | 13.0%, 15.1%, 14.6% | 5.4%, 5.8%, 5.9% | 3.7%, 3.8%, 3.1% | 65, 61, 54 |
| 8 | 6.8%, 15.1%, 39.8% | 7.6%, 16.6%, 42.7% | +0.8, +1.5, +2.8 | 10.8%, 17.3%, 15.8% | 5.5%, 6.5%, 6.2% | 2.8%, 4.2%, 3.3% | 60, 60, 54 |
| 9 | 7.5%, 15.4%, 39.0% | 7.2%, 16.0%, 39.6% | -0.2, +0.5, +0.6 | 4.2%, 7.1%, 6.8% | 2.0%, 2.3%, 2.0% | 1.4%, 2.2%, 1.9% | 62, 62, 59 |
| 10 | 7.2%, 16.3%, 39.2% | 7.7%, 16.4%, 40.4% | +0.4, +0.1, +1.2 | 4.3%, 6.4%, 4.8% | 2.0%, 2.1%, 1.5% | 1.3%, 1.9%, 1.3% | 62, 62, 59 |

- **At level 1,** over 40,000 days a player (seeds 1 to 8), cover saves 1.0 point of days lost on Quiet
  (8.5% against 9.5%), 2.1 on Patrol (17.7% against 19.8%) and 4.4 hunting (43.8% against 48.1%). The
  careful player takes cover in 21% of Quiet fights, 35% on Patrol and 41% hunting.
- **They take cover two to three times as often when hurt:** at level 1, in 16 to 19 percent of their
  moves under half health, against 6 to 10 percent at half or more. On average they are at 54 to 58
  percent of full health when they do.
- **Where the kit is an insert** (levels 3, 4, 7 and 8), the careful player can't aim, so cover is their
  only setup: it saves up to 2 points on Patrol and 3 to 4 hunting.
- **Where the kit is a scope 2 or 3** (levels 5, 6, 9 and 10), an aimed shot does 125 or 140 percent
  more, so Aim is the better setup. They take cover in 4 to 21 percent of fights, and it saves next to
  nothing: under the noise of these runs on Quiet and Patrol, about a point hunting.
- **The kit pick still holds.** With cover, the insert is still the best kit at levels 3, 4 and 7 on every
  risk, and at level 8 it's within 0.3 points of a scope 2 on Patrol: 8,000 days a player, at each
  level, with each kind's newest grade.

### Quiet's mix

- **Quiet moves a point from scouts to heavies:** scout 54, rifleman 25, specialist 15, heavy 6, from 55,
  25, 15 and 5. With cover, Quiet's level 1 came down to 7.3% of days lost over 40,000 days, 0.3 points
  over the target's 7% floor, and 2 of 8 seeds of 5,000 days fell under it. Now it's 8.5%, and every
  seed lands between 8.1% and 8.8%.
- **Why not enemy growth:** growth starts at level 2, and every level above 1 was inside its window with
  room. Level 1's enemies are the roles' own numbers. Raising the specialist's level 1 Attack by 1 took
  Quiet's level 1 to 7.9%, but growth carries it to every level, and it made level 10 on Patrol harder
  than level 1. Raising the scout's Attack or health moved Quiet by a tenth of a point: Quiet's lost days
  come from its few heavies, not its scouts. One point of heavies is the smallest step, and it changes
  only Quiet. Quiet's XP a day stays 96.
- **Enemy growth is unchanged.** Every level's days lost stays inside its window, with none harder than
  level 1 and level 10 a little easier.

### Results

From `bin/simulate` (seed 1, 3,000 days a player at each level, 200 careers a player). Every target holds.

Days lost at level 1, one sitting, against prompt 3:

| Player | Prompt 3 | Now | Without cover, now |
| --- | ---: | ---: | ---: |
| Quiet player | 8.2% | 7.8% | 9.5% |
| Patrol player | 19.5% | 17.7% | 19.4% |
| Hunter | 49.0% | 43.2% | 48.0% |

Careers without drops, 200 a player: XP a day, days lost, and the day each level is reached.

| Player | XP a day | Days lost | Level 2 | Level 3 | Level 4 | Level 5 | Level 6 | Level 7 | Level 8 | Level 9 | Level 10 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 96 | 7.1% | 1.6 | 4.7 | 11.0 | 17.2 | 23.5 | 30.2 | 36.9 | 43.7 | 50.4 |
| Patrol player | 198 | 16.2% | 1.1 | 2.6 | 5.8 | 8.8 | 11.8 | 15.1 | 18.2 | 21.5 | 24.8 |
| Hunter | 403 | 42.4% | 1.2 | 1.5 | 3.1 | 4.6 | 6.1 | 7.7 | 9.3 | 10.8 | 12.5 |

Every level: 3,000 days a player at each level, in Dutch's tier and the best kit. No level is harder
than level 1 on any risk.

| Level | Tier | Kit | Days lost: Q, P, H | XP a day: Q, P, H | Supplies kept a day: Q, P, H | Rounds: Q, P, H |
| ---: | ---: | --- | ---: | ---: | ---: | ---: |
| 1 | 1 | Scope 1 | 7.8%, 17.7%, 43.2% | 96, 194, 402 | 151, 253, 661 | 3.54, 4.07, 4.61 |
| 2 | 1 | Scope 1 | 7.3%, 15.2%, 41.6% | 96, 197, 402 | 142, 248, 654 | 3.67, 4.17, 4.74 |
| 3 | 2 | Plate carrier insert 1 | 7.8%, 16.3%, 40.1% | 96, 197, 408 | 143, 246, 656 | 3.71, 4.15, 4.67 |
| 4 | 2 | Plate carrier insert 1 | 6.5%, 15.6%, 39.8% | 97, 199, 414 | 134, 235, 650 | 3.86, 4.32, 4.88 |
| 5 | 3 | Scope 2 | 6.8%, 16.1%, 41.1% | 97, 198, 409 | 152, 258, 682 | 3.27, 3.73, 4.15 |
| 6 | 3 | Scope 2 | 7.5%, 15.5%, 39.5% | 96, 197, 414 | 146, 253, 689 | 3.23, 3.65, 4.09 |
| 7 | 4 | Plate carrier insert 2 | 6.6%, 15.3%, 41.6% | 97, 197, 406 | 139, 238, 647 | 3.54, 3.94, 4.45 |
| 8 | 4 | Plate carrier insert 2 | 7.8%, 15.1%, 40.4% | 96, 199, 412 | 130, 234, 654 | 3.64, 4.09, 4.57 |
| 9 | 5 | Scope 3 | 7.2%, 16.3%, 40.3% | 96, 198, 410 | 158, 267, 695 | 3.06, 3.47, 3.87 |
| 10 | 5 | Scope 3 | 7.0%, 17.0%, 39.0% | 96, 197, 419 | 148, 256, 701 | 3.13, 3.54, 3.91 |

The rounds target counts plain fights, Fight it out from full health, as it has since Phase 2. The
careful player's own fights, with their Aim, cover and Bandages, run longer, because each of those
moves takes a round. They run 3.06 to 3.86 rounds on Quiet, 3.47 to 4.32 on Patrol and 3.87 to 4.88
hunting, at every level (the Rounds column above): inside 3 to 5 too.

Every target. All hold.

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet, every level | 3 to 5 | 3.32 to 3.53 | Yes |
| Rounds a fight, Patrol, every level | 3 to 5 | 3.65 to 3.89 | Yes |
| Rounds a fight, Hunt, every level | 3 to 5 | 4.10 to 4.39 | Yes |
| Supplies against Patrol | Hunt double, Quiet set by the price pace | Quiet 76%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.09 (100 supplies, 48.0 a win) | Yes |
| A full heal, in Patrol wins, level 10 | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | 7.8% | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 17.7% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 43.2% | Yes |
| Days lost, Quiet player, every level | 4.0% to 13.0%, and 7.0% to 13.0% at level 1 | 6.5% (level 4) to 7.8% (level 1) | Yes |
| No level harder than level 1, Quiet player | At most 9.8% (level 1 plus 2 points) | Highest 7.8% (level 3) | Yes |
| Days lost, Patrol player, every level | 13.0% to 25.0%, and 15.0% to 25.0% at level 1 | 15.1% (level 8) to 17.7% (level 1) | Yes |
| No level harder than level 1, Patrol player | At most 19.7% (level 1 plus 2 points) | Highest 17.0% (level 10) | Yes |
| Days lost, Hunter, every level | 36.0% to 60.0%, and 40.0% to 60.0% at level 1 | 39.0% (level 10) to 43.2% (level 1) | Yes |
| No level harder than level 1, Hunter | At most 45.2% (level 1 plus 2 points) | Highest 41.6% (level 2) | Yes |
| Patrol player, level 2 | Day 1 (at most 1.3) | day 1.1 | Yes |
| Patrol player, level 4 | By day 7 | day 5.8 | Yes |
| Patrol player, level 10 | Around day 25 (22 to 28) | day 24.8 | Yes |
| Hunter, level 10, against Patrol | About half the time (40.0% to 60.0%) | 50.2% | Yes |
| Quiet player, XP a day against Patrol | About half (45.0% to 55.0%) | 48.7% | Yes |
| Quiet player, level 10 | About 2 months (day 45 to 75) | day 50.4 | Yes |
| Dutch's weapon and armor, Quiet player | Around the level's day (at most 2 days after) | 0.5 days at most (tier 2 armor) | Yes |
| Best kit, Quiet player | Within a few days of its level (at most 3) | 1.5 days at most (level 1) | Yes |
| Spent at Dutch's, Quiet player | At least 50.0% of what they keep and sell | 75.2% | Yes |
| Dutch's weapon and armor, Patrol player | Around the level's day (at most 2 days after) | 0.7 days at most (tier 2 armor) | Yes |
| Best kit, Patrol player | Within a few days of its level (at most 3) | 1.4 days at most (level 3) | Yes |
| Spent at Dutch's, Patrol player | At least 50.0% of what they keep and sell | 86.2% | Yes |
| Dutch's weapon and armor, Hunter | Around the level's day (at most 2 days after) | 0.0 days at most (tier 5 weapon) | Yes |
| Best kit, Hunter | Within a few days of its level (at most 3) | 1.1 days at most (level 1) | Yes |
| Spent at Dutch's, Hunter | At least 50.0% of what they keep and sell | 67.3% | Yes |
| The captured piece, in days of Patrol savings | A real saving goal (at least 3 days at every tier from 2) | 4.1 to 13.8 days | Yes |
| Drops a tier, Patrol player | About 1 (0.7 to 1.4) | 1.09 | Yes |
| Drops a day, Patrol player | One every 5 days or so (0.15 to 0.25) | 0.209 (one every 4.8 days) | Yes |
| Drops a tier, Hunter | About 3 (2.2 to 4.0) | 3.02 | Yes |
| Drops a tier, Quiet player | Almost none (at most 0.5) | 0.25 | Yes |
| Backgrounds, days lost, Quiet player | Fewest to most, at most 3.0 points | 0.8 points | Yes |
| Backgrounds, XP a day, Quiet player | Most at most 8.0% over least | 0.6% | Yes |
| Backgrounds, days lost, Patrol player | Fewest to most, at most 4.0 points | 3.0 points | Yes |
| Backgrounds, XP a day, Patrol player | Most at most 8.0% over least | 1.6% | Yes |
| Backgrounds, supplies kept a day, Patrol player | Most at most 25.0% over least | 22.7% | Yes |
| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | 3.8 points | Yes |
| Backgrounds, XP a day, Hunter | Most at most 8.0% over least | 2.4% | Yes |
| Backgrounds, supplies kept a day, Hunter | Most at most 25.0% over least | 15.4% | Yes |

### Screens

- **The fight:** Attack's note says "Steady shot" after Take cover, and Take cover's button says "Blocks
  most of a hit, steadies next attack". docs/screenshots/fight-cover-phone.png shows a fight just after
  Take cover.

### Tests

- **The fight engine** (CombatTest): cover cuts the enemy's hit, under the cover line; it steadies the
  next Attack, and Fight it out's first Attack; a scope adds nothing to a steady shot; the steady bonus is
  lost after Bandage or Fall back; cover replaces an aim and Aim replaces a steady shot; a steady shot is
  kept with the fight; a fight stored before the steady shot isn't steady; and a stored fight both aimed
  and steady, or with a broken steady flag, is refused.
- **The numbers** (CombatRulesTest): each setup's bonus, the steady bonus smaller than Aim's, every bad
  number named, and cover at every level against every role.
- **Through whole requests** (PatrolFlowTest): Take cover shows the cover line with a lighter hit, and
  "Steady shot" on Attack. After the steady shot, Attack is plain again.
- **The simulators** (SimulatorTest, SimulateCommandTest): every target, the careful player taking cover
  at every level, cover cutting days lost at level 1 on Patrol and hunting, and taking cover more than
  half again as often when hurt, and the new cover table.

## Phase 4: summary

- **Phase 4 (Story) is done, Dec 6, 2026.** It took four pull requests: the story path (#13), bounties
  and the second wind (#14), the bosses (#15), and the close-out, with Fight it out off in boss fights
  (#16). Two pull requests in the content repo went with them: Writing Batch 3 and content format 4
  (jimlunsford/freecountry-content#6), and the three bounty lines and the tenth full board
  (jimlunsford/freecountry-content#7). The sections below have each one's decisions. The close-out's
  results are the latest.
- **What was built:** invasion night, with its guided fight. Harlan's briefings at levels 2, 4, 6 and
  8, with their supply drops, the current order and Harlan's corner. The 15 story events in five sets,
  each leaving an intel line. The safehouse board, with three jobs a day, and the second wind. The
  Bakalar and City Hall runs: their guards, the bosses' signature moves, the boss gear and the win
  scenes. The town after each boss, and freed Columbus, with holdouts on patrol. The story itself lives
  only in the content repo (decision 57).
- **The targets:** every Phase 3 target still holds. On Quiet and Patrol, each story set from the
  second is found before its step's level in nearly every career, and while a step waits, every patrol
  is a story event, three at most (decision 59). Each board job is done on 85% of the days it's up and
  the whole board on about 70% of days or more, on every risk, for small pay. Each boss run is won 40%
  to 60% of the time, with no background and with each, after about 2 days of trying on every risk
  (decision 48). Columbus is freed in about a month on Patrol, about two months on Quiet, and in about
  half Patrol's time hunting. A day in freed Columbus loses at most half as many days as one before City
  Hall, and earns within 10% of it (decisions 63 and 65). The bosses' numbers follow decision 66's
  rules, and a player who ignores the warnings wins at most half as many bakalar runs.
- **Where they landed,** from bin/simulate (seed 1) after the close-out. 76 of the 77 targets hold. The
  other is the Hunter's riflemen, scouts and events jobs, which no count brings to 85% (decision 60).
  They show as "Out of reach", and no target is missed:
  - Story: every set from the second is found in time in 100.0% of Quiet and Patrol careers. A wait
    lasts 0.20 days at most, unless a loss ends the day first.
  - The board: the lowest job in reach is done on 95.1% of Quiet days, 90.2% of Patrol days and 87.5%
    of Hunt days. The whole board is full on 95.8%, 91.7% and 74.4% of days, so a second wind comes
    every 10.4, 10.9 and 13.4 days. It pays 29.5, 28.9 and 26.5 supplies a day: 8.1%, 5.1% and 2.5% of
    what a day earns besides.
  - The runs: bakalar is won 47.6% of the time (47.6% to 57.9% by background), and city-hall 47.3%
    (47.3% to 55.3%). Ignoring the warnings wins 3.9% of bakalar runs. A boss takes 2.08 to 2.28 days
    of trying on average, on every risk.
  - Columbus is freed on day 27.1 on Patrol and day 51.5 on Quiet, and the Hunter takes 55.7% of
    Patrol's time.
  - Freed Columbus: days lost fall to 0.0%, 0.0% and 0.1% on Quiet, Patrol and Hunt, from 5.8%, 14.8%
    and 34.6% at level 10 before City Hall. XP a day lands at 90.3%, 96.4% and 109.2% of a day before,
    and supplies at 90.9%, 96.2% and 109.7%.
  - Phase 3's targets: days lost at level 1 are 7.8%, 17.7% and 43.2% on Quiet, Patrol and Hunt, as at
    the Phase 3 close-out. A Patrol player reaches level 10 on day 24.8, a hunter in 52.0% of that time,
    and a Quiet player on day 49.4. A career spends 53.4%, 65.0% and 54.9% of what it keeps and sells at
    Dutch's, less than in Phase 3 but over the 50% floor: Bakalar's weapon takes the place of Dutch's
    tier 5 weapon, and the board and the boss wins add to what a career keeps.

## Phase 4, prompt 1: the story path

Writing Batch 3 is saved in the content repo as content format 4. The game plays the start of the story:
invasion night with its guided fight, Harlan's briefings at levels 2, 4, 6 and 8, and the 15 story
events in five sets, each leaving an intel line. The story itself lives only in the content repo
(decision 57), so this section names ids, rules and numbers, never what the story says.

Merge the content pull request first, then this one, then deploy. Each release reads only its own
content format, so a deploy between the two merges stops at the content check and the site keeps running
the release before.

### Decisions 47 to 58 (Dec 5, 2026)

Rules for all of Phase 4, so prompts 2 and 3 build to them. Each number goes in config/balance.php when
the code that uses it is built.

- **Decision 47, briefings:** Harlan calls the player in at levels 2, 4, 6 and 8. The level 8 briefing
  opens Bakalar. City Hall opens at level 10, once Bakalar is beaten. For a careful Patrol player that's
  about days 1, 6, 12 and 18, with City Hall around day 25.
- **Decision 48, boss difficulty:** a careful player at the boss's level, in Dutch's weapon, armor and
  best kit for that level (decision 44), wins about 1 run in 2, guards included. A boss takes about 2
  days.
- **Decision 49, a boss run:** two guard fights, then the boss, back to back. Health carries through.
  Bandages work. There's no aid station between fights and no falling back. Lose any fight and the run
  is over, the usual loss.
- **Decision 50, what a run costs:** one patrol, any time of day. A loss is the usual loss (out until
  0400, carried supplies gone), so in practice it's one losing try a day.
- **Decision 51, boss gear:** a step ahead. The Bakalar boss's piece has tier 5 drop numbers and can be
  worn at level 8. The City Hall boss's piece is the best in Columbus, above any tier 5 drop. Every player
  who reaches the next fight has the piece, so the next fight is tuned with it on.
- **Decision 52, bounties:** three small jobs on the safehouse board at 0400. Each finishes on its own as
  the player patrols, and each can be finished in a day on every risk. They pay supplies only. XP stays
  with fights, so the level pace holds.
- **Decision 53, the second wind:** used after a loss, it puts the player back on their feet at half
  health and lifts the lock. Carried supplies stay lost. One a day. Earned every fifth day the player
  finishes all three bounties, and from each boss win. A player holds at most two. The balance targets
  are measured without it.
- **Decision 54, story events:** 15 story events in five sets of three. A set unlocks after invasion
  night, after the briefings at levels 2, 4 and 6, and after the Bakalar win. Sets come in order; within
  a set, any order. Each event turns up once, and all three of a set come before the next step: the next
  briefing, or City Hall for the last set. A story event takes the place of a normal event; it doesn't
  add events to the day. Every result ends with an intel line the briefings can count on.
- **Decision 55, invasion night:** about three minutes. Scene cards, a guided fight the player can't lose
  that asks for each move, two cards meeting Harlan, then the town.
- **Decision 56, after City Hall:** Columbus stays live. Mop-up patrols meet weaker holdouts, bounties
  keep running, the town shows freed, XP keeps counting, and a closing card points to the next town,
  marked as coming.
- **Decision 57, the story:** decided and written. It lives in the content repo only.
- **Decision 58, Writing Batch 3:** approved Dec 5, 2026, all four parts.

### Content: format 4

- **Scene cards are a second shape of story file.** story/ held passages: a title and paragraphs. A
  scene card file holds `"cards"` instead, shown one a screen. A card has paragraphs, a line for each of
  the seven backgrounds, or both, and may end with a short `"label"`. A file may end with Harlan's new
  `"order"`. The player sees only their own background's line. A file is a passage or cards, never both.
  Card titles are for the writers and stay out of the files.
- **An event may end with `"intel"`.** A story event needs one, and an event on patrol has none. It ends
  every result of the event, whatever the choice.
- **Everything else fits the folders as they were.** The guided fight's lines, the bosses, the second
  loudspeaker set, the freed town, the freed orders, the holdouts, the bounty board and the second wind
  are dialogue files. The boss gear is a gear file, gear/boss-gear.json.
- **One placeholder is new: `{count}`,** for the bounty jobs. Holdout lines take `{enemy}`, filled and
  capitalized as in the combat log. Story cards, story events, intel, the bosses' lines and every other
  new list take none. bin/content-check allows each list only its own.
- **Why this is the smallest change.** Two optional keys and one placeholder hold the whole batch.
  Passages, dialogue, events and gear read as they did, and no older file changed shape. The format
  number went from 3 to 4, so a release refuses content it can't read instead of misreading it.
- **bin/content-check knows the story.** Every file config/story.php names is required, with its shape:
  invasion night has at least four cards, the first with backgrounds; each briefing has at least two
  cards and an order, and a card of briefing 4 has backgrounds; only the briefings and the first boss win
  end with an order; the closing's last card has a label. events/ must match config/events.php and
  config/story.php together, the bounty board needs a list for every job, and the boss gear must match
  config/story.php. docs/content-format.md has the details.
- **content-sample/ has a placeholder for every new id and list,** in the same format, with no story in
  it, and the code still runs on content-sample/ alone. ContentContractTest checks that the logic and
  content-sample/ name the same ids.

### The story logic by id

config/story.php records the story path by id, with no text. StoryBook reads and checks it, and Catalog
loads it with the enemies, events and gear.

- **events:** story-1 to story-15, as the batch numbers them. Each has two choices, `first` and
  `second`, with the result from the batch's brackets, written the way config/events.php writes them:
  "always", or "usually" and then "sometimes"; supplies gained, small or medium; supplies lost, small;
  health lost, small; or a fight with an existing enemy by its id.
- **sets:** set-1 to set-5, three events each, in order.
- **invasion_night:** its cards file, the guided fight after card 3 against the recon scout, its lines
  file, and its five steps: Attack, Take cover, Bandage, Aim, then Attack again to finish.
- **briefings:** briefing-1 to briefing-4, in order. Their levels and drops are in the story section of
  config/balance.php.

Stand-ins, recorded so the content check can match the ids. Nothing plays them yet:

- **runs:** bakalar and city-hall, each with its two guards by their existing enemy ids, its boss
  (bakalar-boss, city-hall-boss), the id of its signature move (warned-strike, extra-guard) and the boss
  gear its win gives. Names only. Prompt 3 gives the bosses their numbers and builds the runs and the
  moves.
- **boss_gear:** bakalar-weapon, a weapon, and city-hall-armor, armor. Slots only. Prompt 3 gives them
  their numbers (decision 51).
- **closing,** and the after-bakalar, town-freed, orders-freed and holdout dialogue files: the content
  check requires them, and prompt 3 shows them.
- **bounties:** the 12 job ids, and **second_wind:** its dialogue file. Prompt 2 builds the board and the
  second wind.
- **The "Bakalar beaten" flag** is stored now, and only the dev tools set it. Prompt 3's run sets it.
- **story.simulated_bakalar_days:** in the career simulator, Bakalar falls 2 days after the level 8
  briefing (decision 48). Prompt 3 replaces it with the run.
- **The town's Bakalar button** shows "Soon" once the level 8 briefing opens it.
- **City Hall waits for set 5** the way a briefing waits for its set. The share already rises once the
  player has level 10 and set 5 is open. Prompt 3 enforces the wait.

### The database

migrations/0017_create_player_story.sql:

- **player_story,** one row a player, made when they first move through invasion night: the story's
  serial, the night's step and its guided fight, when the night was done, the briefings had, the
  "Bakalar beaten" flag, and the dev tools' "the next patrol is a story event".
- **player_story_events,** one row for each story event a player has found, in the order found.
- **patrols.story_event and patrols.story_serial** name the story event a patrol ran into.
- **The current order and the intel list aren't stored.** The current order is the latest briefing's,
  from the briefings had. The intel list is each found event's intel line, from the content, in the
  order found. Storing either would store it twice.
- **No row means the night isn't done.** Every new player, and every player from before this release,
  sees invasion night first, then starts at set 1. The briefings for levels they've already passed come
  in order, each after its set.
- **A rollback keeps working.** The release before never reads the new tables or columns, and its
  INSERTs leave them at their defaults. A story patrol stores event_id NULL, so the release before never
  asks the content for an event it doesn't know, and an open story event is stored as done with no
  choice. story_serial holds the patrol's serial, and the story event counts only under it, so a patrol
  the release before starts leaves the old values behind and they don't count. After a rollback an open
  story event ends unplayed, and it comes back on a later patrol.
- **Deleting a player deletes their story,** by cascade. bin/player delete counts both tables in what it
  removed.

### Invasion night

- **One screen a step:** a step for each card before the fight, one for the guided fight, and one for
  each card after it. The content has six cards and the fight comes after card 3, so the night has seven
  steps. The first card shows the player's background line. The last card's button, Report in, ends the
  night, opens set 1 and goes to the town. GET /invasion-night shows the step, POST /invasion-night is
  Next, and POST /invasion-night/move plays a move.
- **The guided fight runs on the real fight screen against the recon scout,** at the player's level, with
  the real log. It plays from a script and never rolls (GuidedFight), so it can't be lost. Each step shows
  the soldier's line above the moves and asks for one move: Attack, Take cover, Bandage, Aim, then Attack
  again to finish. The asked move's note says what it does. The other moves show with "Wait", and Fall
  back and Fight it out with "Not tonight". A form for any other move is refused: "Not yet. Play the move
  he asks for."
- **The script,** from the story section of config/balance.php: the first Attack takes 40% of the
  scout's health, and the scout answers for 20% of the player's full health. Take cover takes a 5% hit
  and steadies the next shot. The Bandage, from the soldier's kit, is free and puts the player back to
  full. The scout misses after the Bandage and after Aim, and the last Attack, an aimed shot, finishes
  it. The fight's health is its own, from full, and never drops below 1.
- **It pays nothing.** No XP, no supplies, no patrol, no win and no drop. It locks only the story and
  never touches the player's day.
- **Health, read for the prompt's "leaves the player at full health":** because the night never changes
  the player's day, a new player reports in at full health. A player from before Phase 4 keeps the
  health they had, hurt or not: the night neither heals nor hurts them. Listed for Jim.
- **Every action is one transaction that locks the player's story.** Every form carries the story's
  serial, Next its step and a move its round. A reload shows the same step, and a double tap, a resent
  form or a second tab changes nothing. A stale form says "That was already done. Here is where the night
  stands."
- **The night gate.** Until the night is done, the town and every game screen behind it go back to
  /invasion-night: the town, patrol, gear, the aid station, the shop, the safehouse and the briefings.
  config/routes.php wraps each of those routes in NightGate, which reads the story only on those routes.
  A GET gets a 302 and a POST a 303. A visitor who isn't logged in passes through to the page's own
  redirect to /login. Starting a patrol refuses too: "Invasion night comes first."

### Briefings

- **When one is due** (StoryRules::dueBriefing): the night is done, the player has the briefing's level,
  its set is found and the briefing before it is had. Only the next one in order can be due, so a player
  past several levels gets them one at a time, each after its set.
- **The town:** Harlan's standing order becomes a button, "Harlan wants to see you." While a fight or an
  event is open, the button is off and its note says why.
- **A patrol waits.** No patrol starts while a briefing is due: "Harlan wants to see you before you head
  out again." The patrol screen says so, and its button opens the briefing. A result that leaves a
  briefing due, like the one that finds the last event of its set at the level, offers it too: "Before
  the next patrol".
- **Opening it is what counts** (POST /briefing). It pays the briefing's drop into carried supplies,
  once, makes its order the current order, and counts the briefing as had. The drop stops at the most a
  player can carry. Opening runs in one transaction that locks the player's day, then their patrol, then
  their story, the order every action locks in. Its form carries the story's serial and the briefing's
  number, so nothing opens twice. It refuses while a fight or an event is open. A stale form says "That
  briefing isn't waiting for you. Here is where things stand."
- **Reading it pays nothing** (GET /briefing?number=N&card=K). One card a screen, with Next, and Skip,
  which goes straight to the last card. The last card shows the new order and the supply drop, so
  skipping never costs the drop: it was paid when the briefing opened.
- **The level 8 briefing** shows the player's background line on its card with backgrounds, and opens
  Bakalar. The town then shows a Bakalar button marked "Soon" until prompt 3 builds the run.
- **Harlan's corner, in the safehouse,** lists every briefing the player has had, each replayed from its
  first card: "Replay. No second drop." Under it, the intel list: every intel line the player has found,
  in the order they found them.

### Orders

- **The current order is the latest briefing's.** The town shows it under "Current order", above the
  standing order for the game day, which still rotates at 0400. The next briefing's order replaces it.
  Before the first briefing there is only the standing order. While a briefing is due, its button takes
  the standing order's place.

### Story events

- **The share rule** (decision 54). While the open set has events the player hasn't found, a patrol's
  event is a story event from it story.share_percent of the time, 75. Once the player has the level the
  next step waits on but not the set, it's story.waiting_share_percent, 100: every event is a story event
  until the set is found. A story event takes the place of a normal event, so a day has as many events as
  before.
- **The roll order:** the event roll, as before. Then, while story events are open, the share roll. Then
  the story event, each open one as likely as the next, or a normal event as before.
- **They play like events.** The choices are buttons, "sometimes" comes at events.sometimes_percent, a
  result never takes health below 1 or supplies below 0, a fight starts and pays at the patrol's risk,
  and the cop's first move applies. The same locks, serials and stale-form refusals as events.
- **Found when its choice is made,** whatever the choice and however its result ends, and only once:
  player_story_events has one row a player and event. Every result ends with the event's intel line, and
  the intel list keeps it.
- **Sets in order:** set 1 opens after invasion night, sets 2 to 4 after briefings 1 to 3, and set 5
  after briefing 4 and the "Bakalar beaten" flag. The step after each set waits for it: the next
  briefing, or City Hall after set 5.

### The share and the story pace

- **Why 75, rising to 100.** The open set takes most events, and one in four stays a normal event, so
  the 40 events on patrol still turn up while a set is open. Once the player has the level, every event
  is a story event, and the wait is as short as the events allow. Against the others tried (seed 1, 200
  careers a player): at 50, rising to 100, Patrol's briefing 2 waits in 14.5% of careers, missing the
  target below. At 100 throughout, Patrol never waits from briefing 2 on, but no normal event comes
  while a set is open, and the Hunter has a set open for most of the career. At 75 with no rise, the
  Hunter's waits grow from 1.1 to 1.5 days on average to 2.0 to 2.7, and the longest from 7.2 days to
  11.1.
- **The simulator's clock.** Time counts in days from the start of day 1, and each of the day's 15
  patrols takes an equal part of it, so patrol 8 of 15 on day 3 starts at 2.47. A set is complete at the
  patrol that finds its last event, and a level comes at the patrol whose win crosses its mark.
- **The careers play the story by the game's own rules** (StoryRules). Invasion night is done before the
  first patrol. Back in town, before the aid station, they open the briefing that is due and carry its
  drop. Bakalar falls 2 days after the level 8 briefing. A career that reaches level 10 before set 5 is
  found plays on, to see how long City Hall waits, and those days count toward nothing else.
- **The new target, "Story sets in time":** on Quiet and Patrol, each set from the second is found before
  its step's level in at least 95% of careers. Quiet: 100.0% at the worst step. Patrol: 97.5%.
- **What the target leaves out, for Jim to decide.** The prompt asks for every risk, and two cases can't
  get there under decision 54:
  - **Briefing 1 on Patrol and Hunt.** Level 2 comes on day 1.1, about 17 patrols in. At Patrol's 20%
    event chance that's about 3 events, and set 1 needs 3 story events. So 86% of Patrol careers and 99%
    of the Hunter's reach level 2 first, and briefing 1 waits 0.79 days on average on Patrol, 1.39
    hunting.
  - **The Hunter at every step.** Hunt has the fewest events, 15%, and the fastest levels, so the story
    trails the level: 37% to 99% of careers wait, 1.1 to 1.5 days on average, 7.2 at most.
  - **No share fixes them.** A story event never adds an event, so at 100 the open set takes every event
    and they are still too few.
  - **The wait is soft.** Nothing stops. The player keeps patrolling, every event is a story event until
    the set is found, and the briefing comes that much after the level.
  - **Two ways to close it, if Jim wants:** while a step waits, a story event could also take the place of
    a fight, at some share; or Hunt could get more events. The first bends decision 54, and the second
    changes the Phase 2 event chances.
- **The drops: 25, 50, 75 and 100 supplies,** for briefings 1 to 4, 250 a career. The biggest is under a
  Quiet player's day of keep (148). The careers carry them and count them as earned, and every price pace
  target holds. Spent at Dutch's: Quiet 73.3% (75.2% before), Patrol 84.0% (86.2%), Hunter 65.8%
  (67.3%). The captured piece costs 3.9 to 13.4 days of Patrol savings (4.1 to 13.8).
- **The careers moved a little against the Phase 3 tables.** The Hunter's XP a day went from 403 to 417
  and days lost from 42.4% to 40.7%. That's the dice, not the story: each event while a set is open rolls
  one more die, so every roll after it changes. Over seeds 1 to 4, the Hunter's careers ran 403 to 413
  XP a day before and 409 to 417 now, and lost 40.0% to 42.6% of days before and 40.0% to 42.7% now.
  With story events made rare (a share of 1), seed 1 gives 414 and 40.2%. With no drops, 419 and 38.7%.

### Results

From `bin/simulate` (seed 1, 3,000 days a player at each level, 200 careers a player). Every target
holds.

The story pace, in the careers. Set is the day the step's set was complete, Level the day its level
came, on average. Waits is how often the level came first, and Wait how long the step then waited for
its set, in days, on average and at most.

| Player | Step | Set | Level | Waits | Wait: average, most |
| --- | --- | ---: | ---: | ---: | ---: |
| Quiet player | Briefing 1, level 2 | 1.4 | 1.6 | 40.5% | 0.38, 1.40 |
| Quiet player | Briefing 2, level 4 | 2.8 | 11.0 | 0.0% | 0.00, 0.00 |
| Quiet player | Briefing 3, level 6 | 12.0 | 23.4 | 0.0% | 0.00, 0.00 |
| Quiet player | Briefing 4, level 8 | 24.6 | 36.9 | 0.0% | 0.00, 0.00 |
| Quiet player | City Hall, level 10 | 39.9 | 50.3 | 0.0% | 0.00, 0.00 |
| Patrol player | Briefing 1, level 2 | 1.7 | 1.1 | 86.0% | 0.79, 3.73 |
| Patrol player | Briefing 2, level 4 | 3.1 | 5.6 | 2.5% | 0.33, 0.60 |
| Patrol player | Briefing 3, level 6 | 7.0 | 11.7 | 0.0% | 0.00, 0.00 |
| Patrol player | Briefing 4, level 8 | 13.3 | 18.2 | 0.0% | 0.00, 0.00 |
| Patrol player | City Hall, level 10 | 21.7 | 24.8 | 0.5% | 0.07, 0.07 |
| Hunter | Briefing 1, level 2 | 2.2 | 1.1 | 99.0% | 1.39, 4.87 |
| Hunter | Briefing 2, level 4 | 4.0 | 3.0 | 78.5% | 1.44, 7.20 |
| Hunter | Briefing 3, level 6 | 6.1 | 5.9 | 57.5% | 1.20, 5.87 |
| Hunter | Briefing 4, level 8 | 8.6 | 9.1 | 37.0% | 1.10, 4.47 |
| Hunter | City Hall, level 10 | 13.2 | 12.1 | 82.5% | 1.53, 6.40 |

Careers without drops, 200 a player: XP a day, days lost, and the day each level is reached.

| Player | XP a day | Days lost | Level 2 | Level 3 | Level 4 | Level 5 | Level 6 | Level 7 | Level 8 | Level 9 | Level 10 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 97 | 6.9% | 1.6 | 4.7 | 11.0 | 17.2 | 23.4 | 30.1 | 36.9 | 43.5 | 50.3 |
| Patrol player | 197 | 16.1% | 1.1 | 2.4 | 5.6 | 8.6 | 11.7 | 15.0 | 18.2 | 21.6 | 24.8 |
| Hunter | 417 | 40.7% | 1.1 | 1.4 | 3.0 | 4.5 | 5.9 | 7.5 | 9.1 | 10.5 | 12.1 |

Supplies, a career, with Harlan's drops counted as earned.

| Player | Kept a day | Kept | Spent at Dutch's | Dutch paid | Items bought | Spent |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 148 | 7,427 | 6,400 | 1,305 | 13.0 | 73.3% |
| Patrol player | 254 | 6,310 | 6,400 | 1,305 | 13.0 | 84.0% |
| Hunter | 696 | 8,417 | 6,400 | 1,305 | 13.0 | 65.8% |
| Patrol player, mechanic | 259 | 6,342 | 5,760 | 1,438 | 13.0 | 74.0% |

Every level is as in the Phase 3 close-out: the level runs play no story, so they come out the same.

Every target. All hold.

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet, every level | 3 to 5 | 3.32 to 3.53 | Yes |
| Rounds a fight, Patrol, every level | 3 to 5 | 3.65 to 3.89 | Yes |
| Rounds a fight, Hunt, every level | 3 to 5 | 4.10 to 4.39 | Yes |
| Supplies against Patrol | Hunt double, Quiet set by the price pace | Quiet 76%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.09 (100 supplies, 48.0 a win) | Yes |
| A full heal, in Patrol wins, level 10 | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | 7.8% | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 17.7% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 43.2% | Yes |
| Days lost, Quiet player, every level | 4.0% to 13.0%, and 7.0% to 13.0% at level 1 | 6.5% (level 4) to 7.8% (level 1) | Yes |
| No level harder than level 1, Quiet player | At most 9.8% (level 1 plus 2 points) | Highest 7.8% (level 3) | Yes |
| Days lost, Patrol player, every level | 13.0% to 25.0%, and 15.0% to 25.0% at level 1 | 15.1% (level 8) to 17.7% (level 1) | Yes |
| No level harder than level 1, Patrol player | At most 19.7% (level 1 plus 2 points) | Highest 17.0% (level 10) | Yes |
| Days lost, Hunter, every level | 36.0% to 60.0%, and 40.0% to 60.0% at level 1 | 39.0% (level 10) to 43.2% (level 1) | Yes |
| No level harder than level 1, Hunter | At most 45.2% (level 1 plus 2 points) | Highest 41.6% (level 2) | Yes |
| Patrol player, level 2 | Day 1 (at most 1.3) | day 1.1 | Yes |
| Patrol player, level 4 | By day 7 | day 5.6 | Yes |
| Patrol player, level 10 | Around day 25 (22 to 28) | day 24.8 | Yes |
| Hunter, level 10, against Patrol | About half the time (40.0% to 60.0%) | 48.8% | Yes |
| Quiet player, XP a day against Patrol | About half (45.0% to 55.0%) | 49.0% | Yes |
| Quiet player, level 10 | About 2 months (day 45 to 75) | day 50.3 | Yes |
| Dutch's weapon and armor, Quiet player | Around the level's day (at most 2 days after) | 0.4 days at most (tier 2 armor) | Yes |
| Best kit, Quiet player | Within a few days of its level (at most 3) | 1.5 days at most (level 1) | Yes |
| Spent at Dutch's, Quiet player | At least 50.0% of what they keep and sell | 73.3% | Yes |
| Dutch's weapon and armor, Patrol player | Around the level's day (at most 2 days after) | 0.6 days at most (tier 2 armor) | Yes |
| Best kit, Patrol player | Within a few days of its level (at most 3) | 1.2 days at most (level 3) | Yes |
| Spent at Dutch's, Patrol player | At least 50.0% of what they keep and sell | 84.0% | Yes |
| Dutch's weapon and armor, Hunter | Around the level's day (at most 2 days after) | 0.0 days at most (tier 4 weapon) | Yes |
| Best kit, Hunter | Within a few days of its level (at most 3) | 1.1 days at most (level 1) | Yes |
| Spent at Dutch's, Hunter | At least 50.0% of what they keep and sell | 65.8% | Yes |
| The captured piece, in days of Patrol savings | A real saving goal (at least 3 days at every tier from 2) | 3.9 to 13.4 days | Yes |
| Drops a tier, Patrol player | About 1 (0.7 to 1.4) | 1.10 | Yes |
| Drops a day, Patrol player | One every 5 days or so (0.15 to 0.25) | 0.208 (one every 4.8 days) | Yes |
| Drops a tier, Hunter | About 3 (2.2 to 4.0) | 3.01 | Yes |
| Drops a tier, Quiet player | Almost none (at most 0.5) | 0.25 | Yes |
| Story sets in time, Quiet player | Each set from the second found before its level, nearly every career (at least 95.0%) | 100.0% at the worst step | Yes |
| Story sets in time, Patrol player | Each set from the second found before its level, nearly every career (at least 95.0%) | 97.5% at the worst step | Yes |
| Backgrounds, days lost, Quiet player | Fewest to most, at most 3.0 points | 0.8 points | Yes |
| Backgrounds, XP a day, Quiet player | Most at most 8.0% over least | 0.6% | Yes |
| Backgrounds, days lost, Patrol player | Fewest to most, at most 4.0 points | 3.0 points | Yes |
| Backgrounds, XP a day, Patrol player | Most at most 8.0% over least | 1.6% | Yes |
| Backgrounds, supplies kept a day, Patrol player | Most at most 25.0% over least | 22.7% | Yes |
| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | 3.8 points | Yes |
| Backgrounds, XP a day, Hunter | Most at most 8.0% over least | 2.4% | Yes |
| Backgrounds, supplies kept a day, Hunter | Most at most 25.0% over least | 15.4% | Yes |

### The dev tools

At /dev/tools, for admins, in development only, every use logged, as before. The story panel shows where
the admin's story stands: the night, the briefings had, the sets and events found, the open set and its
share, the briefing that is due, Bakalar, and the next-patrol switch.

- **Replay invasion night:** from its first card. Briefings and story events stay. The town sends the
  admin to it.
- **Set the story step:** invasion night done, briefings had (0 to 4) and sets found (0 to 5). No drop is
  paid. With the level tools, an admin reaches levels 4, 6 and 8 and gets each briefing after its set.
- **Make the next patrol a story event:** on or off. The next patrol runs into an open story event, with
  no event roll and no share roll, once.
- **Set or clear "Bakalar beaten":** a stand-in until prompt 3's run sets it.
- **Reset the story:** invasion night first, no briefings had and no story events found.

### Interface words in code

The content has the story cards, Harlan's orders, the soldier's lines and the intel. The rest is plain
interface wording in code: StoryRefusal, the patrol's Refusal, the controllers and the templates.

- The town and patrol: "Harlan wants to see you.", "Harlan wants to see you before you head out again.",
  "Before the next patrol", "Standing orders", "Current order", and the Bakalar button's "Soon".
- Invasion night: "Next", "Report in", "Wait", "Not tonight", "Now", "Free tonight", "Not yet. Play the
  move he asks for.", "Invasion night comes first." and "Invasion night is behind you."
- Briefings: "Next", "Skip", "To the order and the drop", "New order", "Supply drop", "Paid once, into
  what you carry, the first time you open the briefing." and the stale form's line.
- The safehouse: "Harlan's corner", "Replay. No second drop.", "Intel", "No briefings yet. Harlan calls
  you in at level 2." and "No intel yet. Story events on patrol leave it."

### Placeholder art

scene-night for invasion night's cards and scene-briefing for the briefings, listed in docs/design.md as
upgrade candidates. Their titles and alt text say only what the picture shows.

### Screens

On a phone, with content-sample/ and its placeholder lines, for a nurse:

- docs/screenshots/invasion-night-phone.png: invasion night's first card, with the background line.
- docs/screenshots/guided-fight-phone.png: the guided fight's first step. Attack is live, Aim, Take cover
  and Bandage wait, and Fall back and Fight it out say "Not tonight".
- docs/screenshots/town-briefing-phone.png: the town at level 2 with set 1 found: "Harlan wants to see
  you."
- docs/screenshots/briefing-phone.png: a briefing's last card, with the new order and the supply drop.
- docs/screenshots/town-orders-phone.png: the town at level 8, with the current order above the standing
  order, and Bakalar's button marked "Soon".
- docs/screenshots/harlans-corner-phone.png: the safehouse, with Harlan's corner and the intel list.
- docs/screenshots/story-event-phone.png: a story event's result, ending with its intel line.

### Tests

- **Content** (ContentContractTest, ContentLoaderTest, CatalogTest): the story logic names the ids the
  prompt gives; every story file the logic names is required; what each story file holds; each list gets
  only its own placeholders; scene cards load, and every kind of scene card mistake is reported; a
  story file is a passage or cards, never both; an event can end with an intel line; the story path
  loads, a folder with no story file has no story, and every story mistake is refused.
- **The rules** (StoryRulesTest, GuidedFightTest, PlayerStoryTest, PatrolRulesTest): briefing levels and
  drops from the balance file; nothing opens before invasion night; sets open in order, each after its
  step; a briefing is due at its level once its set is found, one at a time; the latest briefing gives
  the current order and the last opens Bakalar; the share rises while a step waits; bad story numbers
  are refused; the guided fight asks for each move in order with Attack twice, plays the same every
  time, plays only the move it asks for, can't be lost at any level or health, and grows the scout to
  the player's level; a story event takes the place of a normal event at the share, and the dev tools
  can make the patrol one.
- **The database** (StoryTest): invasion night plays once through its cards and the guided fight, pays
  nothing and leaves the player's day as it was; only the asked move plays, and a resent form changes
  nothing; no patrol before the night; briefings come at their level after their set, one at a time, in
  order; opening pays the drop once into carried supplies, never past the most a player can carry; the
  last briefing opens Bakalar; a briefing waits while a fight is open; a story event takes the place of
  a normal event and is found once; past the share the patrol runs into a normal event; story event
  choices work like any event's at the patrol's risk, with "sometimes" at the events' share, never below
  1 health or supplies below 0; set 5 waits for the "Bakalar beaten" flag; the dev tools make the next
  patrol a story event once; and a story patrol is stored so the release before can still read it.
- **Through whole requests** (StoryFlowTest): a new player is sent to invasion night from every game
  screen; the night plays through the guided fight to the town and pays nothing; a reload shows the same
  step and a resent form changes nothing; existing players start at invasion night and then at set 1;
  Harlan calls the player in and the briefing pays its drop once; the level 8 briefing shows the
  background line and opens Bakalar; Harlan's corner replays every briefing with no second drop and
  lists the intel; every story event result ends with its intel line; the result that finds a set offers
  the briefing; the dev tools set the story and every use is logged; and the story dev tools don't exist
  in production.
- **Deleting a player** (PlayerCommandTest): the story rows go with them, counted.
- **The simulators** (SimulatorTest, SimulateCommandTest): every target, the story pace on every risk,
  every set found in every career, the drops a career is paid, and the story table and paragraph.
- **`composer test` runs with no time limit.** Composer stops a script after 300 seconds. On main, CI's
  PHPUnit step took about 3m45s, this pull request adds to it, and on a slower machine the suite runs
  past 300 seconds, so `composer check` failed there with every test still passing. The script now
  calls `Composer\Config::disableProcessTimeout` first. CI's job still stops at 15 minutes.

## Phase 4, prompt 2: bounties and the second wind

The safehouse board (decision 52) and the second wind (decision 53), and decision 59, which changes how
a waiting step finds its set. The content came in prompt 1: dialogue/bounties.json and
dialogue/second-wind.json. After the review, decisions 60 and 61 changed four of those lines in the
content repo (jimlunsford/freecountry-content#7), which merges before this pull request.

### Decision 59 (Dec 5, 2026): a waiting step

- **The decision:** while a step waits for its set (a briefing, or City Hall for the last set), every
  patrol is a story event until the set is found. No roll for the event chance or the share. That's
  three patrols at most. It bends decision 54 only during a wait. The day still has 15 patrols.
- **Why:** prompt 1's report found that a briefing usually waits for its set. Level 2 comes about 17
  patrols in, with about 3 events, so briefing 1 waited in 86% of Patrol careers. The Hunter waited at
  every step, once for 7.2 days.
- **How it plays:** StoryRules::chance() marks a patrol as waiting when the player has the level the
  next step waits on and the open set has events left. PatrolRules::encounter() then makes the patrol
  one of those events, each as likely as the next, with no other roll, the way the dev tools' "next
  patrol" switch does. It plays like any story event: its choices, its fights and its intel line.
- **story.waiting_share_percent is gone** from config/balance.php. During a wait there is no share to
  roll. Outside one, story.share_percent, 75, works as before.
- **A wait is three patrols at most,** fewer when some of the set is found. It runs into the next day
  only when the day ends first: the patrols run out, or a loss puts the player out until 0400. That's
  how the Hunter's longest wait, for City Hall, comes to 1.00 days.
- **What it costs the Hunter:** a waiting patrol is an event, not a fight, so the Hunter fights a little
  less. With decision 59 alone, the Hunter's XP a day went from 417 to 402, and level 10 from day 12.1
  to 12.5. The Hunter still reaches level 10 in about half Patrol's time: 49.6% in the latest run,
  with the board and decisions 60 and 61. Quiet and Patrol barely wait, and barely moved.

The story pace, in the careers (seed 1, 200 careers a player), from the run after decisions 60 and
61. Set is the day the step's set was complete, Level the day its level came, on average. Waits is how
often the level came first, and Wait how long the step then waited for its set, in days, on average
and at most. Before is prompt 1's waits and wait, when the share rose to 100 during a wait.

| Player | Step | Set | Level | Waits | Wait: average, most | Before: waits, average, most |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| Quiet player | Briefing 1, level 2 | 1.3 | 1.6 | 46.0% | 0.11, 0.20 | 40.5%, 0.38, 1.40 |
| Quiet player | Briefing 2, level 4 | 2.7 | 11.0 | 0.0% | 0.00, 0.00 | 0.0%, 0.00, 0.00 |
| Quiet player | Briefing 3, level 6 | 12.1 | 23.4 | 0.0% | 0.00, 0.00 | 0.0%, 0.00, 0.00 |
| Quiet player | Briefing 4, level 8 | 24.5 | 36.9 | 0.0% | 0.00, 0.00 | 0.0%, 0.00, 0.00 |
| Quiet player | City Hall, level 10 | 40.1 | 50.4 | 0.0% | 0.00, 0.00 | 0.0%, 0.00, 0.00 |
| Patrol player | Briefing 1, level 2 | 1.1 | 1.1 | 89.0% | 0.15, 0.20 | 86.0%, 0.79, 3.73 |
| Patrol player | Briefing 2, level 4 | 2.6 | 5.7 | 0.0% | 0.00, 0.00 | 2.5%, 0.33, 0.60 |
| Patrol player | Briefing 3, level 6 | 7.1 | 11.7 | 0.0% | 0.00, 0.00 | 0.0%, 0.00, 0.00 |
| Patrol player | Briefing 4, level 8 | 13.1 | 18.2 | 0.0% | 0.00, 0.00 | 0.0%, 0.00, 0.00 |
| Patrol player | City Hall, level 10 | 21.6 | 24.8 | 0.0% | 0.00, 0.00 | 0.5%, 0.07, 0.07 |
| Hunter | Briefing 1, level 2 | 1.1 | 1.1 | 99.0% | 0.18, 0.20 | 99.0%, 1.39, 4.87 |
| Hunter | Briefing 2, level 4 | 2.6 | 3.0 | 47.5% | 0.10, 0.20 | 78.5%, 1.44, 7.20 |
| Hunter | Briefing 3, level 6 | 5.0 | 6.0 | 26.0% | 0.10, 0.20 | 57.5%, 1.20, 5.87 |
| Hunter | Briefing 4, level 8 | 8.1 | 9.2 | 22.0% | 0.13, 0.93 | 37.0%, 1.10, 4.47 |
| Hunter | City Hall, level 10 | 12.3 | 12.3 | 83.5% | 0.15, 1.00 | 82.5%, 1.53, 6.40 |

- **How long a wait lasts is what changed:** 0.20 days at most, three of the day's 15 patrols, unless a
  loss ends the day first. Briefing 1 still waits in nearly every Patrol and Hunt career, because level
  2 comes before three events can, but now for three patrols, not most of a day. The Hunter's longest
  waits, 0.93 and 1.00 days, are losses that ended the day partway through a wait.
- **How often a step waits moved less.** The Hunter waits less often for briefings 2 to 4, because each
  short wait opens the next set sooner. City Hall still waits in most Hunt careers, as before. Quiet's
  40.5% to 46.0% is the dice.
- **Every target still holds,** "Story sets in time" included: 100.0% on Quiet and on Patrol at the
  worst step (97.5% on Patrol before).

### Decision 60 (Dec 5, 2026): three bounty lines read at a count of 1

- **The decision:** Jim approved new lines for events, russia-wins and corredor-wins that read at a
  count of 1. They replace the old ones in the content repo's dialogue/bounties.json, and those three
  jobs ask for 1. It's the first of the two ways the first report offered (see "What still can't reach
  85%" below).
- **Why:** at the counts the old lines allowed, events couldn't finish on 85% of days on any risk, nor
  could russia-wins and corredor-wins on Hunt, and the Hunter's board was full on only 65.5% of days.
- **The content check:** a job that asks for 1 may leave {count} out of its lines. bin/content-check
  requires {count} only in the lines of a job that asks for more than 1. docs/content-format.md says
  so, and so does FORMAT.md in the content repo.
- **What it did:** events now finish on 95.6%, 87.4% and 76.9% of days on Quiet, Patrol and Hunt
  (82.1%, 69.7% and 54.7% before), and russia-wins and corredor-wins on 90.3% and 91.1% of Hunt days
  (75.7% and 75.4%). The whole board is full on 95.7%, 91.0% and 75.0% of days (89.2%, 84.4% and
  65.5%), so the Hunter's full board now holds. Only the Hunter's riflemen, scouts and events still
  miss.
- **The content merges first.** Main's content check takes the new lines, because it allows {count}
  in a job's lines without requiring it. Merged the other way round, the board would fill the old
  lines' {count} with 1 and read wrongly in the plural.

### Decision 61 (Dec 5, 2026): a second wind every tenth full board

- **The decision:** second_wind.full_boards goes from 5 to 10. It amends decision 53. Boss wins still
  give one each, and a player still holds two at most. Reyes's "earned from the board" line changes
  to match, in the content repo only.
- **The pace:** for a player who plays every day, a second wind every 10.5, 11.0 and 13.3 days on
  Quiet, Patrol and Hunt (5.6, 5.9 and 7.6 before, at every fifth). If a player used every one, they
  would save all of a Quiet player's lost days, 58.2% of a Patrol player's and 19.3% of a Hunter's
  (100.0%, 100.0% and 32.7% before).
- **The full board target** stays at about 70% of days or more. At every tenth full board, that's a
  second wind every 14.3 days or sooner: about every two weeks, not once a week. bin/simulate works the
  days out from the balance file.
- **Migration 0018's comment** still says every fifth. It's left as it is: the migration runner spots
  an edited migration by its checksum, and 0018 may already have run on dev. The number is in
  config/balance.php.

### The board

- **Twelve jobs, three a day.** config/story.php gives each job its kind and what it counts, by id. The
  bounties section of config/balance.php gives each its count and pay, and the board's size, 3.
  BoardRules reads both and refuses bad numbers, listing every problem.
- **The pick** (BoardPick) is a seeded shuffle of the game day, the way the town's lines are picked.
  Nothing is stored, and everyone has the same board. The days go in runs of four, and each job is up
  once a run, so each comes back within a week. No job is up two days running, across runs too. The
  shuffle sorts by SHA-256 keys, so it's the same on every server and PHP version. The board turns over
  with the game day, at 0400 Eastern.
- **What each kind counts, for the game day** (config/story.php's header says the same):
  - riflemen and scouts: wins over that role.
  - russia-wins and corredor-wins: wins over that faction. other-wins: a win over China, North Korea,
    the Iran cells or La Llave.
  - wins: any win.
  - events: patrols that end as an event, not a fight. Story events count. An event whose choice
    starts a fight ends as a fight, and counts as one.
  - no-bandage: a win in a fight with no Bandage used. A Bandage tapped with no supplies for it uses
    nothing, so it doesn't spoil the job.
  - aimed-shot and steady-shot: a hit landed with that setup. The fight's log shows which, read by
    decision 46's rules: Aim or Take cover sets up the next Attack, a new setup replaces the old one,
    an Attack spends it, and a Bandage or a try at Fall back loses it. A hit counts in a fight that's
    lost or fallen back from too.
  - no-fall-back: wins in fights where the player never tried Fall back, whether they got away or not.
  - stash: supplies stashed that day, from the town or the safehouse. Supplies taken out count against
    it until it's done, so moving the same supplies in and out finishes nothing. Paying from the stash
    at the aid station or at Dutch's doesn't count against it.
- **A fight counts when it ends:** won, lost or fallen back from. A fight from an event counts like any
  fight. The guided fight counts for nothing: it never touches the player's day or a patrol, so it
  never reaches the board.
- **Progress stays between 0 and the count,** and a done job stays done.
- **The pay:** once, when the job finishes, into carried supplies, up to the most a player can carry.
  No XP. A lost fight can finish an aimed-shot or steady-shot job. The loss takes carried supplies
  first, then the job pays, so the player keeps that pay.
- **0400 brings a new board.** Progress is kept by game day, and the day's first count deletes the rows
  of the days before, so unfinished jobs go away.
- **Counting is inside the action's own transaction and locks:** the player's day, their patrol, their
  story or gear when the action locks them, and the board last. A patrol counts when its event choice
  or its fight ends, and the stash when supplies move. The action's form checks already keep a double
  tap, a resent form or a second tab from playing twice, so nothing counts or pays twice.
- **Where it shows:** the screen where a job finishes shows it, with one of the done lines and its pay:
  the patrol's result, or the town or the safehouse after a stash move. The patrol stores what it did
  on the board (patrols.board_jobs, board_pay and board_wind), and its serial picks the done line, so a
  reload shows the same. A stash move's news comes through the flash, once.
- **Logs:** "Board job done" with the job and its pay, and "Board full" with the full-board days and
  what the second wind did. No names, no emails.

### The second wind

- **From the board:** player_board.full_boards counts the days the player finished all three jobs.
  Every tenth (second_wind.full_boards, decision 61) gives a second wind, with the "earned from the
  board" line. A player holds at most two (second_wind.most_held). A tenth full day while holding two
  gives nothing and shows the "holding two" line, and the count goes on: the next one comes after ten
  more full-board days.
- **From a boss:** Boards::windFromBoss() gives one with the "earned from a boss" line, or the "holding
  two" line. Prompt 3 calls it inside the boss win's transaction, after it locks the player's day and
  patrol. A dev tool fires it now.
- **Using one** (POST /second-wind): only while out until 0400 after a loss. Health goes to half of full
  health, rounded down and at least 1 (second_wind.health_percent, 50), and the lock lifts. Carried
  supplies stay lost. Like every other change to health, it restarts the healing clock. The next page
  shows the "used" line and the health.
- **One a game day:** player_board.second_wind_on holds the game day of the last one used. A second loss
  the same day shows the "already used today" line, even to a form from an old page.
- **The same locks and stale-form protection as the aid station:** one transaction that locks the
  player's day, then their patrol, then their board. The form carries the game day and the second winds
  the page showed. One that doesn't match uses nothing: "That page was out of date. Nothing was used.
  Here is where you stand." A double tap's second form finds the lock lifted and says nothing more, so
  the page shows what the first tap did.
- **The refusals, in order:** already used today, while out again; a form that doesn't match; a fight
  or an event still open; then not out, already used today, or none held.
- **Logs:** "Second wind used" with the health and the second winds left, and "Second wind from a
  boss".

### The screens

- **The safehouse** shows the board under its stash forms, and the town's button goes straight to it:
  its name, the day's board line, the three jobs with their count filled in, progress like "1 of 3",
  "Pays 10 supplies", and a Done mark beside a finished job. Under them: "1 of 3 done today. New jobs at
  0400 EST." Then the second wind: its name, its card, how many the player holds ("Held 1 of 2"), the
  full-board days, and "Every 10 full boards give one. 7 more to the next."
- **The town** has a button to the board, with the board's name and "1 of 3 jobs done today".
- **The second wind's panel,** on the loss result, the aid station and the town while the player is out
  until 0400: "You hold 1 of 2. One a day." and Use one, noted "Back on your feet at 70 health". Once one
  is used today, the "already used today" line takes the button's place. A player out with none held,
  who hasn't used one today, sees no panel.
- **The board's panels have the loot edge, the second wind's the player edge,** both from the tokens
  already checked. Done is a word on a badge, never color alone.

### The database

migrations/0018_create_player_board.sql:

- **player_board,** one row a player, made the first time the board counts something for them or a
  second wind changes: full_boards, second_winds, second_wind_on (the game day one was last used), and
  the dev tools' board for a day.
- **player_bounties,** one row for each of the day's jobs that has counted something: its progress, and
  done_at, when it finished and paid.
- **patrols.board_jobs, board_pay, board_wind and board_serial:** what a patrol did on the board, for
  its result. They count only while board_serial matches the patrol's serial, as story_event does.
- **A rollback keeps working.** The release before never reads the new tables or columns, and its
  INSERTs leave the columns at their defaults. A patrol it starts leaves the board columns behind under
  an older serial, so they never show on the wrong result. Nothing counts toward the board while it
  runs, and the next deploy picks up the full-board days and second winds where they were.
- **Deleting a player deletes their board and their job progress,** by cascade. PlayerDeletion lists
  both tables, and bin/player delete counts them in what it removed.

### The dev tools

At /dev/tools, for admins, in development only, every use logged, as before. The board panel shows the
admin's jobs and progress, the full-board days, the second winds held, whether one was used today, and
whether the board was set by hand.

- **Set today's board:** three different jobs. Progress starts again. At 0400 the day's own board comes
  back, or "Back to the day's board" brings it back now.
- **Finish a job:** as if it had been played. It pays, shows its news, and can make a full board and
  give a second wind.
- **Set the full-board days.** At 9, the next full board gives a second wind.
- **Give a second wind, as from the board or as from a boss,** each with its line. Holding two, nothing
  comes, with the "holding two" line.
- **Clear "used today."**

### The simulators

- **The careful player plays as before.** When an open job asks for a move, they make it once a fight
  until the job is done: an aimed shot (Aim, then Attack) or a steady shot (Take cover, then Attack),
  each only at or above the low-health line, and no Bandage in a fight while no-bandage is open. Every
  other job finishes, or doesn't, from how they already play. Back in town they stash what they carry
  above their bandage reserve, as before, and the stash job counts it.
- **They never use a second wind,** so every target is measured without it (decision 53). A lost day
  ends at the loss, as before.
- **The careers play the game's board.** The first career starts on game day 2027-01-01 and each one
  after it a day later, and each day's board comes from BoardPick, as in the game. Jobs count through
  the same Tally and Job::gain() the game uses. The pay goes into carried supplies and counts as earned.
- **The second wind's pace is worked out, not played.** A career ends at level 10, too soon to show it:
  the Hunter's lasts 12.3 days. So the days between second winds are ten over the share of days with a
  full board, and the second winds a week are seven times that share over ten. If a player used every
  one, each would save the rest of one lost day: the second winds a week over the lost days a week, at
  most all of them. That's for information only.
- **bin/simulate prints two new tables** after the story pace: each job's count, pay and finish rate on
  each risk, and the whole board. The targets table has three new rows a risk: the jobs, the full board
  and the pay. The Hunter has a fourth, for the jobs out of reach.

### The counts and the pay

- **Each count is the smallest its lines allow, but for three jobs: wins, no-fall-back and the
  stash.** The content sets the floor: a job whose lines have no {count} must ask for 1, and lines
  that count in the plural need 2 or more. bin/content-check holds every job that asks for more than
  1 to lines with {count}.
  - riflemen, scouts, other-wins, no-bandage, aimed-shot and steady-shot: 1.
  - events, russia-wins and corredor-wins: 1, with the lines of decision 60. Their first lines counted
    in the plural and asked for 2.
  - wins and no-fall-back count in the plural, and ask for 3. That leaves room on every risk. At 4 the
    Hunter sits on the 85% line, as the dice fall: wins and no-fall-back finished on 84.5% and 84.4% of
    Hunt days in the first run, and on 86.3% and 88.6% with decision 60.
  - The stash asks for 100, a little over half what a careful Quiet player keeps a day (176). In the
    first run, at 200, Quiet finished it on 38.9% of days.
- **The pay is 10 supplies a job.** Three jobs make 30, so the board pays 29.5 a day on Quiet, 28.9 on
  Patrol and 26.6 hunting: 8.2% of what a Quiet day earns besides, 5.1% of a Patrol day and 2.5% of a
  Hunt day. The board pay target holds it to at most 10%.
- **The price pace still holds on every risk.** The pay raises what Quiet and Patrol keep a day, from
  148 to 176 and from 254 to 285, and Dutch's prices stay, so the share spent at Dutch's falls from 73.3%
  to 62.8% on Quiet and from 84.0% to 76.5% on Patrol. The Hunter keeps 712 a day against 696, and the
  share spent goes from 65.8% to 63.7%. Every one is over the 50% target. The captured piece costs 3.5
  to 11.9 days of Patrol savings, over the 3-day target.

### What still can't reach 85%

The prompt asks every job to finish on 85% of the days it's up, on every risk, and the whole board on
about 70% of days. In the first run, events missed on every risk, and on Hunt so did riflemen, scouts,
russia-wins and corredor-wins, and the whole board, full on 65.5% of days. The first report offered two
ways to close that: lines that read at a count of 1 for events and the two faction jobs, or a Hunter who
reads the board. Jim picked the first (decision 60). Three jobs still can't get there, on Hunt only:

| Job | Count | Quiet player | Patrol player | Hunter | Hunter, first run |
| --- | ---: | ---: | ---: | ---: | ---: |
| riflemen | 1 | 95.9% | 98.3% | 79.4% | 80.8% |
| scouts | 1 | 99.2% | 91.0% | 55.8% | 57.9% |
| events | 1 | 95.6% | 87.4% | 76.9% | 54.7%, at 2 |

- **Why:** Hunt's fights are 15% riflemen and 5% scouts. Hunt has the fewest events, 15% of patrols, and
  an event whose choice starts a fight doesn't count. The Hunter is out after a loss on about 2 days in
  5, often early, so many days have only a few patrols.
- **No count fixes them:** each already asks for 1. So bin/simulate marks them "Out of reach", not
  "No", and doesn't count them as missed. The simulator tests hold every other job to 85% on every
  risk, and check that each job out of reach asks for 1. Each still finishes on most days it's up, and
  pays the same.
- **They're the Hunter's trade.** Hunt pays in fights and XP, and these jobs are easy one risk down:
  riflemen finish on 98.3% of Patrol days, and scouts and events on 99.2% and 95.6% of Quiet days. A
  real player chasing one would drop a risk for it, as the careful Hunter never does. In the first run,
  a Hunter who did filled the board on 83.1% of days, lost a third of their days instead of two in five,
  and reached level 10 on day 14.7, not 12.6.

### Results

From `bin/simulate` (seed 1, 3,000 days a player at each level, 200 careers a player), after decisions
60 and 61. 54 of the 55 targets hold. The other is the Hunter's three jobs out of reach above, and none
is missed.

The board's jobs, in the careers. Done is the share of the days a job was up that it was done.

| Job | Count | Pays | Done, Quiet player | Done, Patrol player | Done, Hunter |
| --- | ---: | ---: | ---: | ---: | ---: |
| riflemen | 1 | 10 | 95.9% | 98.3% | 79.4% |
| scouts | 1 | 10 | 99.2% | 91.0% | 55.8% |
| russia-wins | 1 | 10 | 98.0% | 96.1% | 90.3% |
| corredor-wins | 1 | 10 | 97.9% | 96.0% | 91.1% |
| wins | 3 | 10 | 98.5% | 96.8% | 92.1% |
| events | 1 | 10 | 95.6% | 87.4% | 76.9% |
| no-bandage | 1 | 10 | 100.0% | 99.9% | 99.8% |
| aimed-shot | 1 | 10 | 100.0% | 99.9% | 99.7% |
| steady-shot | 1 | 10 | 100.0% | 100.0% | 100.0% |
| no-fall-back | 3 | 10 | 98.9% | 96.6% | 90.7% |
| stash | 100 | 10 | 96.9% | 97.3% | 98.2% |
| other-wins | 1 | 10 | 97.5% | 95.9% | 90.3% |

The whole board, and the second wind. Second wind every is the days from one to the next for a player
who plays every day. Pay a day is what the jobs paid, on average, and Of earned is that against what
the day earned besides. Lost days a week, second winds a week and Saved are what second winds would save
if a player used every one, for information only.

| Player | Full board | Second wind every | Pay a day | Of earned | Lost days a week | Second winds a week | Saved |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 95.7% | 10.5 days | 29.5 | 8.2% | 0.52 | 0.67 | 100.0% |
| Patrol player | 91.0% | 11.0 days | 28.9 | 5.1% | 1.10 | 0.64 | 58.2% |
| Hunter | 75.0% | 13.3 days | 26.6 | 2.5% | 2.72 | 0.52 | 19.3% |

Careers without drops, 200 a player: XP a day, days lost, and the day each level is reached. The
careers carry the board's pay, and play decision 59.

| Player | XP a day | Days lost | Level 2 | Level 3 | Level 4 | Level 5 | Level 6 | Level 7 | Level 8 | Level 9 | Level 10 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 96 | 7.4% | 1.6 | 4.8 | 11.0 | 17.1 | 23.4 | 30.1 | 36.9 | 43.7 | 50.4 |
| Patrol player | 198 | 15.7% | 1.1 | 2.7 | 5.7 | 8.7 | 11.7 | 14.8 | 18.2 | 21.5 | 24.8 |
| Hunter | 409 | 38.9% | 1.1 | 1.5 | 3.0 | 4.6 | 6.0 | 7.6 | 9.2 | 10.8 | 12.3 |

Supplies, a career, with Harlan's drops and the board's pay counted as earned.

| Player | Kept a day | Kept | Spent at Dutch's | Dutch paid | Items bought | Spent |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 176 | 8,894 | 6,400 | 1,305 | 13.0 | 62.8% |
| Patrol player | 285 | 7,059 | 6,400 | 1,305 | 13.0 | 76.5% |
| Hunter | 712 | 8,748 | 6,400 | 1,305 | 13.0 | 63.7% |
| Patrol player, mechanic | 285 | 7,092 | 5,760 | 1,438 | 13.0 | 67.5% |

Every level is as in the Phase 3 close-out: the level runs play no story and no board, so they come out
the same.

Every target.

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet, every level | 3 to 5 | 3.32 to 3.53 | Yes |
| Rounds a fight, Patrol, every level | 3 to 5 | 3.65 to 3.89 | Yes |
| Rounds a fight, Hunt, every level | 3 to 5 | 4.10 to 4.39 | Yes |
| Supplies against Patrol | Hunt double, Quiet set by the price pace | Quiet 76%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.09 (100 supplies, 48.0 a win) | Yes |
| A full heal, in Patrol wins, level 10 | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | 7.8% | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 17.7% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 43.2% | Yes |
| Days lost, Quiet player, every level | 4.0% to 13.0%, and 7.0% to 13.0% at level 1 | 6.5% (level 4) to 7.8% (level 1) | Yes |
| No level harder than level 1, Quiet player | At most 9.8% (level 1 plus 2 points) | Highest 7.8% (level 3) | Yes |
| Days lost, Patrol player, every level | 13.0% to 25.0%, and 15.0% to 25.0% at level 1 | 15.1% (level 8) to 17.7% (level 1) | Yes |
| No level harder than level 1, Patrol player | At most 19.7% (level 1 plus 2 points) | Highest 17.0% (level 10) | Yes |
| Days lost, Hunter, every level | 36.0% to 60.0%, and 40.0% to 60.0% at level 1 | 39.0% (level 10) to 43.2% (level 1) | Yes |
| No level harder than level 1, Hunter | At most 45.2% (level 1 plus 2 points) | Highest 41.6% (level 2) | Yes |
| Patrol player, level 2 | Day 1 (at most 1.3) | day 1.1 | Yes |
| Patrol player, level 4 | By day 7 | day 5.7 | Yes |
| Patrol player, level 10 | Around day 25 (22 to 28) | day 24.8 | Yes |
| Hunter, level 10, against Patrol | About half the time (40.0% to 60.0%) | 49.6% | Yes |
| Quiet player, XP a day against Patrol | About half (45.0% to 55.0%) | 48.6% | Yes |
| Quiet player, level 10 | About 2 months (day 45 to 75) | day 50.4 | Yes |
| Dutch's weapon and armor, Quiet player | Around the level's day (at most 2 days after) | 0.1 days at most (tier 2 armor) | Yes |
| Best kit, Quiet player | Within a few days of its level (at most 3) | 1.2 days at most (level 1) | Yes |
| Spent at Dutch's, Quiet player | At least 50.0% of what they keep and sell | 62.8% | Yes |
| Dutch's weapon and armor, Patrol player | Around the level's day (at most 2 days after) | 0.3 days at most (tier 2 armor) | Yes |
| Best kit, Patrol player | Within a few days of its level (at most 3) | 1.1 days at most (level 1) | Yes |
| Spent at Dutch's, Patrol player | At least 50.0% of what they keep and sell | 76.5% | Yes |
| Dutch's weapon and armor, Hunter | Around the level's day (at most 2 days after) | 0.0 days at most (tier 4 weapon) | Yes |
| Best kit, Hunter | Within a few days of its level (at most 3) | 1.0 days at most (level 1) | Yes |
| Spent at Dutch's, Hunter | At least 50.0% of what they keep and sell | 63.7% | Yes |
| The captured piece, in days of Patrol savings | A real saving goal (at least 3 days at every tier from 2) | 3.5 to 11.9 days | Yes |
| Drops a tier, Patrol player | About 1 (0.7 to 1.4) | 1.09 | Yes |
| Drops a day, Patrol player | One every 5 days or so (0.15 to 0.25) | 0.208 (one every 4.8 days) | Yes |
| Drops a tier, Hunter | About 3 (2.2 to 4.0) | 3.02 | Yes |
| Drops a tier, Quiet player | Almost none (at most 0.5) | 0.25 | Yes |
| Story sets in time, Quiet player | Each set from the second found before its level, nearly every career (at least 95.0%) | 100.0% at the worst step | Yes |
| Story sets in time, Patrol player | Each set from the second found before its level, nearly every career (at least 95.0%) | 100.0% at the worst step | Yes |
| Board jobs, Quiet player | Each job done on at least 85.0% of the days it is up | 95.6% at the lowest (events) | Yes |
| Full board, Quiet player | About 70.0% of days or more, so a second wind every 14.3 days or sooner | 95.7%, a second wind every 10.5 days | Yes |
| Board pay, Quiet player | Small: at most 10.0% of what a day earns besides | 29.5 a day, 8.2% | Yes |
| Board jobs, Patrol player | Each job done on at least 85.0% of the days it is up | 87.4% at the lowest (events) | Yes |
| Full board, Patrol player | About 70.0% of days or more, so a second wind every 14.3 days or sooner | 91.0%, a second wind every 11.0 days | Yes |
| Board pay, Patrol player | Small: at most 10.0% of what a day earns besides | 28.9 a day, 5.1% | Yes |
| Board jobs, Hunter | Each job done on at least 85.0% of the days it is up, but riflemen, scouts, events | 90.3% at the lowest (russia-wins) | Yes |
| Board jobs out of reach, Hunter | Each job done on at least 85.0% of the days it is up, at any count | riflemen 79.4%, scouts 55.8%, events 76.9% | Out of reach |
| Full board, Hunter | About 70.0% of days or more, so a second wind every 14.3 days or sooner | 75.0%, a second wind every 13.3 days | Yes |
| Board pay, Hunter | Small: at most 10.0% of what a day earns besides | 26.6 a day, 2.5% | Yes |
| Backgrounds, days lost, Quiet player | Fewest to most, at most 3.0 points | 0.8 points | Yes |
| Backgrounds, XP a day, Quiet player | Most at most 8.0% over least | 0.6% | Yes |
| Backgrounds, days lost, Patrol player | Fewest to most, at most 4.0 points | 3.0 points | Yes |
| Backgrounds, XP a day, Patrol player | Most at most 8.0% over least | 1.6% | Yes |
| Backgrounds, supplies kept a day, Patrol player | Most at most 25.0% over least | 22.7% | Yes |
| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | 3.8 points | Yes |
| Backgrounds, XP a day, Hunter | Most at most 8.0% over least | 2.4% | Yes |
| Backgrounds, supplies kept a day, Hunter | Most at most 25.0% over least | 15.4% | Yes |

### Interface words in code

The content has the board's name and its line, each job's lines, the done lines, and the second wind's
name, card and lines: earned from the board, earned from a boss, holding two, used, and already used
today. The rest is plain interface wording in code: BoardText, the partials, SecondWindRefusal and the
controllers. These are the words the screens needed that the content doesn't have:

- The board: "1 of 3", "Pays 10 supplies", "Done", "1 of 3 done today. New jobs at 0400 EST.", and the
  town's "1 of 3 jobs done today".
- A finished job: "+10 supplies", then "Paid into what you carry." or, for more than one, "+20 supplies
  in all, into what you carry."
- The second wind: "Held", "Full boards", "Every 10 full boards give one. 7 more to the next.", "You
  hold 1 of 2. One a day.", "Use one" with "Back on your feet at 70 health", and after the "used" line,
  "Back on your feet at 70 health."
- Refusals: "A second wind is only for after a lost fight, while you are out until the new day.", "You
  hold no second wind." and "That page was out of date. Nothing was used. Here is where you stand."
- The dev tools' labels and messages.

### Screens

On a phone, with content-sample/ and its placeholder lines, for a nurse at level 3:

- docs/screenshots/board-done-phone.png: a Quiet win that finished the no-bandage job: the job with its
  Done badge, a done line and "+10 supplies", paid into what she carries.
- docs/screenshots/safehouse-board-phone.png: the safehouse, with the day's board under the stash forms
  (no-bandage done, wins at 1 of 3, events at 0 of 1) and the second winds held: 1 of 2, three full
  boards, seven more to the next. Retaken for decisions 60 and 61.
- docs/screenshots/town-board-phone.png: the town, with the board's button under Stash all: "1 of 3 jobs
  done today".
- docs/screenshots/second-wind-phone.png: a loss on Hunt, with the second wind's panel: "You hold 1 of
  2. One a day." and Use one, "Back on your feet at 60 health". Use one is a plain button, so the
  scene's main action, the aid station, stays the one rust button.

The style guide shows the board, a job's news, the town's button, the second wind's panel and the
second winds held, with the sample content.

### Tests

- **The board's rules** (BoardPickTest, BoardRulesTest, JobTest): the board is the same for everyone on
  a game day, three different jobs from config, new at 0400 Eastern; each job is up once in each run of
  four days and never two days running; the counts and pay come from the balance file, and bad numbers
  are refused with every problem; every tenth full board earns a second wind, not the fifth; half
  health, at least 1;
  and each job kind counts what it should and nothing else: wins by role and side, other-wins over the
  other four, no win for a loss or a fall back, a Bandage with no supplies doesn't spoil no-bandage, any
  try at Fall back spoils no-fall-back, aimed and steady hits by decision 46's rules, in lost fights
  too, events only for events, and the stash both ways.
- **The database** (BoardsTest): everyone has the day's board, and a new one at 0400, whose first count
  removes the old rows; a win counts and pays once, and a double tap changes nothing; a loss counts its
  hits but no win, and pays after the loss empties what's carried; a fall back counts no win; an event
  counts, and an event's fight counts like a fight; a story event counts; the guided fight counts
  nothing; the stash job counts net and pays once, done stays done, and a stale stash form counts
  nothing; taking out never takes progress below 0; every tenth full board gives a second wind, holding
  two gives nothing, and the count goes on; the boss hook gives one with its own line; a second wind
  puts the player back at half health with the lock lifted and supplies still lost, and a double tap
  uses nothing; one a day, from an old page too, until the dev tool clears it or the day turns; and
  stale forms and none held use nothing.
- **Through whole requests** (BoardFlowTest): the safehouse shows the board and the second winds, and the
  town counts the jobs done; Stash all finishes the stash job and shows its news once; a result shows a
  finished job and its pay, the same on reload; the second wind from the loss result, the town and the
  aid station, with a double tap and "already used today"; every board dev tool, each use logged; and
  the board dev tools don't exist in production.
- **Decision 59** (StoryRulesTest, PatrolRulesTest, StoryTest): while a briefing or City Hall waits for
  its set, every patrol is a story event on any risk, with no event roll and no share roll, until the
  set is found; and three real patrols find the set, and then the briefing is due.
- **The content** (CatalogTest, ContentContractTest): each job needs a kind, and only the keys its kind
  has, with a known role, side, move or setup; and a job that asks for more than 1 needs {count} in
  every line, which the sample content and the game's counts pass. A job that asks for 1 may leave it
  out, as events, russia-wins and corredor-wins do since decision 60.
- **Deleting a player** (PlayerCommandTest): the board rows go with them, counted.
- **The simulators** (SimulatorTest, SimulateCommandTest, TargetCheckTest): every target on every risk,
  each job out of reach asking for 1, the least there is, the board's tables and target rows, the
  "Out of reach" verdict, which isn't a miss, and bin/simulate's exit code, 1 only for a target that
  doesn't hold.

## Phase 4, prompt 3: the bosses

The Bakalar and City Hall runs, their signature moves, the boss gear, the win scenes, the town after
each boss, and freed Columbus. They follow decisions 47 to 51, 53, 54, 56 and 59 to 61, and five new
ones: 62 to 64, and 65 and 66 after the review. The words came in prompt 1: each run's cards and win
cards, each boss's lines, the loss lines, the boss gear, the after-bakalar loudspeaker set, the
closing card, town-freed, orders-freed and holdout. Content format 4 holds them all, so the content
repo needed nothing. This repo names the runs by id and says what they do by rule. The story stays in
the content repo.

### Decisions 62 to 64 (Dec 6, 2026)

- **Decision 62, what a boss run pays:** only a win pays. Beat the boss and get about one careful Patrol
  day's XP and supplies at the boss's level, the boss gear and a second wind. The guards pay nothing on
  their own, and a loss anywhere in the run pays nothing.
- **Decision 63, holdouts after City Hall:** they fight at about two-thirds of their numbers and pay
  about two-thirds. A careful player loses fewer fights, so a day in freed Columbus earns about what a
  Patrol day did before City Hall. Decision 65 amends the pay: holdouts pay 88%, not two-thirds.
- **Decision 64, boss gear:** it can't be sold to Dutch or left behind. If the pack is full, the win
  waits until the player wears it or makes room.

How each plays:

- **62:** each boss's win_xp and win_supplies are in the bosses section of config/balance.php: 200 XP
  and 560 supplies for bakalar-boss, 200 XP and 555 supplies for city-hall-boss. That's a careful
  Patrol day at the boss's level, rounded: 198.8 XP and 558.6 supplies earned a day at level 8, 197.2
  XP and 554.2 supplies at level 10 (3,000 days, seed 1, in Dutch's gear for the level and the best
  kit). The hunter's share of supplies applies, as on any win. A win that crosses a mark levels up,
  with the banner. A guard win pays nothing: no XP, no supplies, no drop. A loss is the usual loss.
  With these numbers every target still holds (the results below), so the win wasn't tuned down.
- **63, and decision 65:** holdouts.fight_percent is 67, about two-thirds, as decided.
  holdouts.pay_percent is 88, not two-thirds: decision 65 amends decision 63's pay. At 67% pay a day in
  freed Columbus earns 68.9% to 83.7% of a day before City Hall, on every risk, outside the 10% the
  decision's own goal and section 8 ask for. Fewer losses give back at most the days that ended early,
  5.8% of a careful Quiet player's days at level 10 and 34.6% of a Hunter's, and a lost day has already
  played some patrols. That can't make up a third of the pay. At 88% every risk lands within 10% (the
  tables below), so the goal won over the number. The margin is small on both sides: the Quiet
  player's XP lands 0.3 points inside 10% under, and the Hunter's supplies 0.3 points inside 10% over.
  Two points either way breaks one side: at 86 the Quiet player's XP comes to 88.5% of a day before,
  and at 90 the Hunter's to 112.6%.
- **64:** Dutch's shop doesn't list boss gear, and a sale of it is refused (ShopRefusal::BossGear). The
  gear screen shows no Leave for it, and a leave is refused (GearRefusal::BossGear). Taking it off into
  the pack works, as for any gear. A full pack: see the win, below.

### Decisions 65 and 66 (Dec 6, 2026)

Jim decided both after the review, before the merge.

- **Decision 65, holdouts pay 88%:** keep holdouts.pay_percent at 88 and fight_percent at 67. It amends
  decision 63's two-thirds pay: a freed day earns within 10% of a day before City Hall, on every risk.
- **Decision 66, each boss gets numbers of its own:** both bosses were 90, 30, 6: health, Attack and
  Defense. bakalar-boss's Attack is higher than either of its guards' Attack, grown to level 8.
  city-hall-boss has more health than any other enemy in Columbus, bakalar-boss and every enemy grown
  to level 10 included, and Attack lower than either of its guards' Attack, grown to level 10. Its
  threat stays the guard it calls. The two bosses' numbers differ. Each run eases its guards as needed,
  with a named share per run in config/balance.php, not by changing the enemies' own numbers, so each
  run is still won 40% to 60% of the time, with no background and with each. The signature moves can
  be retuned. A player who ignores the warnings still wins clearly fewer bakalar runs. bin/simulate
  checks the rules as targets.

How each plays:

- **65:** the numbers were already 67 and 88, so only the docs changed. Wherever they give decision 63's
  pay, they now say that decision 65 amends it to 88%. The holdout targets are as they were: on every
  risk, at most half the days lost of a day before City Hall, and XP and supplies a day within 10% of
  it.
- **66, the bosses:** bakalar-boss is 62, 54, 5 and city-hall-boss 130, 26, 7, in the bosses section of
  config/balance.php. What a win pays is as before.
  - bakalar-boss hits for 54, over its guards' 38 (dog-team) and 50 (vdv-paratrooper), grown to level
    8. Against the careful player at level 8 it hits 95% of the time, for about 28, so its warned
    strike, 300% of a hit, comes to about half the player's full health when it is taken in the open.
  - city-hall-boss has 130 health, against 79 at most for any enemy grown to level 10 (vdv-paratrooper)
    and 62 for bakalar-boss. It hits for 26, under its guards' 48 (enforcer) and 63 (vdv-paratrooper),
    grown to level 10, and under 41 and 54 at the run's guard share. Against the careful player at
    level 10 it hits about 89% of the time, for about 13. The guard it calls fires for 26 a round, a hit
    that can't miss and that cover doesn't stop, about twice a boss's hit, so the guard stays its
    threat.
  - Health 62 and 130, Attack 54 and 26, Defense 5 and 7: each number differs.
- **66, the guard share:** the runs section of config/balance.php gives each run its guard_percent, 86
  for bakalar and 86 for city-hall. A run's guards are their roles' numbers grown to the player's level,
  as on patrol, at that share of their health and Attack (BossRules::guardPercent(), and
  EnemyStats::share(), which the holdouts use too). Defense stays, as it does when enemies grow, and
  the guards pay nothing, as before. The enemies on patrol don't change. A fight stores its enemy's
  numbers when it starts, as every fight does, so a reload never changes them. The boss table below
  shows the guards at the share.
  - Each run has a share of its own, and both came out at 86. Two points either way breaks a target on
    both runs (seed 1, 2,000 runs and 200 careers a player). At 84 the cop wins 63.5% of bakalar runs
    and 60.2% of city-hall runs, over 60%. At 88 the careful player wins 40.4% and 41.9%, just inside
    40%, and the days of trying go over their ceiling of 2.5 on both runs: 2.66 for the Quiet player's
    bakalar, and 2.62 and 2.58 for the Hunter's. Without a share, at 100, the careful player wins 10.6%
    and 16.4%.
- **66, the signature moves:** warned-strike warns on 45% of bakalar-boss's turns, up from 25%, and
  extra-guard's guard fires for 26 a round, up from 20. The rest is as before: the strike at 300% of a
  hit, cover blocking 80% of it, and the guard called under 50% of the boss's health, for 3 rounds. A
  warned round is a turn bakalar-boss doesn't hit, so with its Attack this high, the warnings help a
  player who answers them and break one who doesn't: the careful player wins 47.6% of bakalar runs, and
  one who ignores the warnings 3.9%.
- **66, the targets:** bin/simulate checks five new ones, each with its numbers: bakalar-boss's Attack
  over both guards', grown to level 8; city-hall-boss's health over every other enemy's, grown to level
  10, and over bakalar-boss's; city-hall-boss's Attack under both guards', grown to level 10, at the
  run's share, which is the stricter test; the two bosses' health, Attack and Defense each different;
  and the player who ignores the warnings winning at most half as many bakalar runs as the careful
  player. The run win targets, 40% to 60% with no background and with each, hold the guard share.
- **Migration 0019 is as it was.** The share is a balance number, and a run's fight already stores its
  enemy's numbers. Nothing new is stored. A run left open under the first version of this pull request
  keeps the numbers of the fight it is in, and its next fight starts with the new ones.

### Opening a run

- **Bakalar opens with the last briefing,** the one at level 8 (decision 47). A player who already had
  it finds Bakalar open: the rule reads the briefings had, not when they were had.
- **City Hall opens at story.city_hall_level, 10,** once Bakalar is beaten and the last set is found.
  StoryRules::runWaits() lists what a run still waits on (RunWait: the last briefing, the level,
  Bakalar, the last set), and the town's button says it, like "Level 10 needed, the last intel first".
  While City Hall waits for the last set at level 10, decision 59 makes every patrol a story event, as
  for a briefing.
- **One boss button at a time.** The town shows the first run not yet beaten, and no button once both
  are. A beaten boss can't be fought again: a start for it is refused (RunRefusal::Beaten).
- **A run can't start** while a fight, an event, a drop, a briefing, boss gear or another run waits,
  while the player is out until 0400, or with no patrols or health left. The town's button shows why,
  in a few words.

### A run

- **A run is a row of steps** (BossRun): its cards, one a screen with Next, and its three fights, each
  right after the card it follows. config/story.php records where by id: runs.<id>.fights_after, the
  card each fight follows, [2, 4, 4] for both runs, so the second guard follows card 4 and the boss the
  last card. That makes 7 steps. bin/content-check checks fights_after against each run's card count:
  each card from 1 to the last, in order, with the boss after the last card.
- **The prompt put the fights after cards 2, 4 and 5.** The content repo's runs have four cards each,
  and their files' notes put the boss right after the second guard, with no card of its own. So
  fights_after is [2, 4, 4]: the second guard and the boss both follow card 4, the last, one after
  the other. If a card was meant to lead into the boss, that's a content change: add it to each
  story/<run>.json and set fights_after to [2, 4, 5]. bin/content-check checks the numbers either way.
- **Starting uses one patrol,** at any time of day (decision 50). The run screen is /run: a card, a
  fight on the real fight screen, or a fight's result with Next.
- **The fights:** the two guards by their enemy ids, grown to the player's level as on patrol, at the
  run's guard share of their health and Attack (decision 66), then the boss as bakalar-boss or
  city-hall-boss, with its own numbers (BossRules), not grown, and its lines from
  dialogue/<boss>.json. A boss isn't in config/enemies.php.
- **Health carries from fight to fight** (decision 49). Bandages work and cost supplies. Fall back is
  off in every fight of a run: the button shows "No falling back in a run", and a move of it is
  refused. Fight it out works against the guards. Against the boss it's off since the close-out
  (decision 67).
- **Nothing heals between fights.** The aid station and the stash refuse an open run, as they refuse an
  open fight, and so do the gear screen's actions, the shop, patrols and briefings. Natural healing
  adds nothing while a run is open, and the 0400 reset keeps the run's health, as for an open fight:
  PlayerStates restarts the healing clock when the run ends.
- **A run ends only in a win or a loss.** A player who leaves comes back to the same card or fight.
  Every run form carries the run's serial, which every action moves on, and a move's form the round
  too. A reload shows the same screen, and a double tap, a resent form or a second tab changes nothing.
- **The lock order:** every run action runs in one transaction. It locks the player's day first
  (PlayerStates::lock(), which locks their patrols, their run and their gear with it), then their
  latest patrol, their run, their story and their board. The gear is locked with the day, as it has
  been for every action since Phase 3. Every action takes the day's row first, so two actions for one
  player never interleave.
- **Each fight counts on the board** like any fight, inside the move's transaction, and its result
  shows the board's news. The cop's first move applies to each fight, and the other background
  bonuses as in any fight.

### The signature moves

The numbers are in the signatures section of config/balance.php, by the move's name.

- **warned-strike (bakalar-boss):** on warn_percent, 45%, of the boss's turns it warns, in place of its
  attack. On its next turn it strikes: a hit that can't miss, at strike_percent, 300%, of a hit's
  damage. Take cover on that round blocks cover_block_percent, 80%, of it, in place of cover's usual
  Defense. The strike shows the boss's in-cover line or in-the-open line.
- **The warning is easy to see.** It's a log line in the threat color, starting with the word
  "Warning:", so it never rests on color alone. Take cover's button says "Blocks most of the strike
  that is coming" while a strike is coming.
- **extra-guard (city-hall-boss):** the first time the boss is under below_percent, 50%, of its full
  health on its turn, it calls a guard, with the call line, in place of its attack. Once a fight. For
  guard_rounds, 3, the guard fires after the boss each round, with the guard's line: guard_damage, 26,
  a hit that can't miss and that cover doesn't stop, less the firefighter's share. Then it leaves,
  with the leaving line. It can't be targeted, and a fight that ends stops it.
- **The rolls:** the warning's chance is the move's only roll. The strike rolls only its swing. The
  call and the guard's shots roll nothing.
- **Tuning:** the bosses' numbers, the runs' guard shares and the moves' numbers were set together
  with bin/simulate, so each run is won about half the time (decision 48) and the strike matters: a
  careful player who ignores the warnings wins bakalar 3.9% of the time, against 47.6%. Decision 66
  retuned them: warn_percent was 25 and guard_damage 20.

### The careful player's fight plan

Decision 46's plan picks Attack, Aim or Take cover by the move that leaves the most health. It learns
both moves:

- **Take cover on a warned round,** always. Cover blocks 80% of a 300% hit, so it beats any shot.
- **Bandage earlier while the guard fires** doesn't pay. A careful player who bandages at a higher
  line while the guard is in the fight wins City Hall 46.1% of the time, against 47.3%, and spends
  more bandages (1.92 against 1.44 a run). So the plan keeps its usual bandage line, and the
  simulators report the earlier line as a player of its own.

### Winning and losing

- **A loss anywhere** is the usual loss (decision 50): health to 0, carried supplies gone, out until
  0400. The result shows one of the run's loss lines, from its boss's file, in place of the usual one,
  picked by the fight's seed, so a reload shows the same line. The run ends, and the next try starts
  from the first card. A second wind works after it, as after any loss.
- **The win** comes when the boss goes down, in the same transaction, once: the boss's XP and supplies,
  the level-up if it crosses a mark, the boss gear into the pack, a second wind through
  Boards::windFromBoss() with its line, or the "holding two" line, and the boss's flag. Bakalar sets
  "Bakalar beaten", which opens the last set, and the order in story/bakalar-won.json becomes the
  current order. City Hall sets player_story.city_hall_beaten, and Columbus is freed for that player.
- **A full pack holds the win.** The boss gear waits on the run, with the full-pack panel: Wear it or
  Pack it, each "Pack is full" until there's room. Nothing else goes on (no patrol, no new run, no
  shop) until the player wears it or leaves something else. Then the win cards open.
- **Then the win cards,** story/<run>-won.json, one a screen. Bakalar's last card shows Harlan's new
  order. City Hall's last card leads into the closing card.
- **It pays once.** The win is paid inside the move that ends the boss, under the serial and the round,
  so a reload, a resent move or a replay pays nothing.

### The town after each boss

Each player's town follows that player's story.

- **After Bakalar:** the loudspeaker line comes from the after-bakalar set: one a game day, the same for
  everyone who has beaten Bakalar, shuffled with no repeat until the set has played, new at 0400
  (DailyLine). The town art is scene-town-after-bakalar.
- **After City Hall:** the town-freed lines take the loudspeaker's place, under "Around town", picked the
  same way. The standing orders come from orders-freed, rotating at 0400. The current order goes away.
  The art is scene-town-freed. The closing card's label shows as a button that's off, marked "Soon", as
  unbuilt buttons are. No boss button.
- **Holdouts on patrol** (decisions 56, 63 and 65): every patrol fight after City Hall is a holdout, the
  same enemy at 67% of its health and Attack, grown to the level first, with one of the holdout contact
  lines, {enemy} filled in and capitalized as in the log. A win pays 88% of the enemy's XP and supplies
  at the risk. Events, story events, the board and the second wind work as before, and XP counts on
  past level 10.
- **Harlan's corner** adds each beaten boss's win scene and, once Columbus is freed, the closing card to
  its replays. A replay pays nothing. /run/won and /run/closing send anyone who hasn't won them back to
  the town.

### The boss gear

- **bakalar-weapon:** +12 Attack, worn from level 8: a tier 5 drop's weapon numbers (decision 51).
- **city-hall-armor:** +9 Defense, worn from level 10: one over a tier 5 drop's armor, +8, the best
  armor in Columbus.
- **The numbers** are in the gear section of config/balance.php, under boss, and config/story.php gives
  each its slot under boss_gear. The names and cards are in gear/boss-gear.json, and the gear screen
  shows them with a "Boss gear" badge and the item's art.
- **Dutch doesn't sell either and won't buy either** (decision 64). His captured piece never picks one.
- **The careful player wears it where it beats what they wear.** bakalar-weapon beats Dutch's tier 5
  weapon, +11, so the careers stop buying that one: 12 items bought, not 13 (the supplies table below).

### The dev tools

At /dev/tools, for admins, in development only, every use logged, as before. They replace the
"Bakalar beaten" stand-in. The run panel shows the run the admin is on or played last, each boss
beaten or not, whether Columbus is free, and what the town's boss button shows.

- **Start a run at any step:** a card, a guard or the boss. It uses no patrol and skips what the run
  waits on, but not a beaten boss, an open fight or event, or no health. An open run is dropped.
- **Make the boss's next turn its signature move,** in the open boss fight, or when the run's boss
  fight starts. A boss that already called its guard can't call another.
- **Set a boss beaten or not:** what a win sets, with nothing paid. City Hall beaten needs Bakalar
  beaten, so setting it sets both, and clearing Bakalar clears both.
- **Free Columbus or take it back.** Free sets the whole story to its end with nothing paid. Taking it
  back clears City Hall only.
- **Reset the bosses:** neither beaten, and no run, open or played.
- **Give a second wind, as from a boss,** fires the boss win's hook on its own, as before.

### The database

migrations/0019_create_player_runs.sql:

- **player_runs,** one row a player, made the first time they start a run: the run they are on or
  played last (run_id), its serial, status (open, won or lost), step, the open fight as JSON, the dev
  tools' "next turn is the signature move", what the end did for its result screen (XP, supplies, the
  level-up, the boss gear and its status, the second wind), what the latest fight did on the board,
  and started_at and updated_at.
- **player_story.city_hall_beaten,** next to bakalar_beaten. Columbus freed follows from it, so it
  isn't stored twice.
- **Deleting a player deletes their run,** by cascade. PlayerDeletion lists player_runs, and bin/player
  delete counts it as "Boss run".

A rollback keeps working, with no run open and with one open:

- **The release before never reads player_runs or city_hall_beaten.** Its INSERTs leave the new column
  at its default, 0, and deleting a player cascades to the new table.
- **With no run open,** the release before shows what it always did: the town with Bakalar's button
  marked "Soon", and the "Bakalar beaten" stand-in in the dev tools.
- **With a run open,** the release before doesn't see it: a run's fight lives in player_runs, not in
  patrols. So the player sees the town and can patrol, heal and shop, natural healing and the 0400
  reset work as they did, and the run waits as it stood. When this release is back, the player is back
  on the run's card or fight. A run's fight takes the player's health from their day, so a player who
  lost a fight in between comes back to the run at the health that loss left. With a run open, the
  0400 reset keeps that health, so they most likely lose the run: the usual loss, and the next try
  starts from the first card.
- **Boss gear in the release before.** A player who beat a boss keeps the flag and the gear. The release
  before doesn't know the boss gear's ids, so its inventory leaves those rows out. In the pack, the
  piece doesn't show. Worn, the slot reads as empty, so the player fights without that piece, and
  wearing or buying a piece to wear in that slot runs into the database's one-item-worn-a-slot key:
  the player sees the error page, and nothing changes. All of it comes back with this release.

### The simulators

- **story.simulated_bakalar_days is gone.** The careers play the runs.
- **bin/simulate runs** (a new section, also in the full run) plays whole runs: the careful player at
  the boss's level, from full health, in Dutch's weapon and armor for the level and the best kit
  (decision 44), with Bakalar's weapon on for City Hall where it beats Dutch's (decision 51), carrying
  6 bandages' worth of supplies. Both guards, then the boss, back to back, through the game's own fight
  code. Health carries, Bandages work, Fall back is off. It reports each run's win rate with no
  background and with each, where runs are lost, and three players for comparison: one who ignores
  the warnings, one who bandages earlier while the guard fires, and one a level under the boss.
- **The careers play the runs.** Once a run is open, the careful player starts it at the start of each
  game day, at full health, before patrolling. It uses the day's first patrol. A loss ends the day. A
  win pays, they wear the boss gear where it beats what they wear, and the day goes on. They never use
  a second wind. A career that reaches level 10 before Columbus is freed plays on until it is, and
  nothing else counts those days.
- **The board leaves out the days of a lost run.** A lost run ends the day before its first patrol, so
  the board can't fill on it. The board's tables count the other days, and say how many they leave
  out: about 2 days a career.
- **After City Hall,** the freed Columbus table plays 3,000 days at level 10 before City Hall, with
  Bakalar's weapon, and in freed Columbus, with both pieces of boss gear and holdouts.
- **New targets:** each run won 40% to 60% of the time, with no background and with each (decision
  48); each boss about 2 days of trying, 1.5 to 2.5 on average, on every risk; Columbus freed around
  day 24 to 36 on Patrol, day 45 to 75 on Quiet, and in 40% to 60% of Patrol's time on Hunt; and in
  freed Columbus, on every risk, at most half the days lost of a day before, and XP and supplies a day
  within 10% of a day before (decisions 63 and 65). Decision 66 added five: the four rules on the
  bosses' numbers, and the player who ignores the warnings winning at most half as many bakalar runs
  as the careful player.
- **The simulator tests play 200 careers a player,** as many as bin/simulate, up from 60, so the run
  pace they check is the one bin/simulate reports. Days of trying are a coin flip a day, and 60 careers
  left too much spread: the first 60 Quiet careers took 2.60 days for City Hall, where 600 took 2.12.
  Each set of careers is played once for the tests that read it.

### Results

From `bin/simulate` (seed 1, 2,000 runs of each boss run a player, 3,000 days a player at each level
and before and after City Hall, 200 careers a player). 76 of the 77 targets hold. The other is the
Hunter's three board jobs out of reach (decision 60), and none is missed.

The bosses. A run's two guards are their roles' numbers grown to the run's level, as on patrol, at the
run's guard share of their health and Attack (decision 66). Numbers are health, Attack and Defense.

| Run | Level | Guard share | Guards | Boss | Win: XP, supplies | Signature move | Boss gear |
| --- | ---: | ---: | --- | --- | ---: | --- | --- |
| bakalar | 8 | 86% | dog-team 52, 33, 4; vdv-paratrooper 59, 43, 5 | bakalar-boss 62, 54, 5 | 200, 560 | warned-strike | bakalar-weapon: +12 Attack, level 8 |
| city-hall | 10 | 86% | enforcer 60, 41, 4; vdv-paratrooper 68, 54, 5 | city-hall-boss 130, 26, 7 | 200, 555 | extra-guard | city-hall-armor: +9 Defense, level 10 |

The runs, 2,000 of each a player. Lost to is the share of all runs lost in each fight. Health left is
after a win, in percent of full health. Bandages and Rounds are a run's, on average. The mechanic's,
the nurse's and the hunter's bonuses don't touch a fight, so they play the careful player's runs roll
for roll.

| Run | Player | Level | Won | Lost to: guard 1, guard 2, boss | Health left | Bandages | Rounds |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| bakalar | Careful | 8 | 47.6% | 0.0%, 0.3%, 52.2% | 13 | 1.48 | 14.5 |
| bakalar | Careful, mechanic | 8 | 47.6% | 0.0%, 0.3%, 52.2% | 13 | 1.48 | 14.5 |
| bakalar | Careful, nurse | 8 | 47.6% | 0.0%, 0.3%, 52.2% | 13 | 1.48 | 14.5 |
| bakalar | Careful, hunter | 8 | 47.6% | 0.0%, 0.3%, 52.2% | 13 | 1.48 | 14.5 |
| bakalar | Careful, cop | 8 | 57.9% | 0.0%, 0.2%, 42.0% | 16 | 1.35 | 14.5 |
| bakalar | Careful, veteran | 8 | 51.6% | 0.0%, 0.3%, 48.2% | 14 | 1.43 | 14.5 |
| bakalar | Careful, farmer | 8 | 51.6% | 0.0%, 0.2%, 48.3% | 13 | 1.51 | 14.7 |
| bakalar | Careful, firefighter | 8 | 52.0% | 0.0%, 0.2%, 47.9% | 14 | 1.45 | 14.7 |
| bakalar | Ignores the warnings | 8 | 3.9% | 0.0%, 0.1%, 96.0% | 21 | 1.29 | 11.4 |
| bakalar | Careful, a level under | 7 | 30.0% | 0.0%, 0.6%, 69.5% | 11 | 1.43 | 14.0 |
| city-hall | Careful | 10 | 47.3% | 0.0%, 1.0%, 51.8% | 15 | 1.44 | 13.7 |
| city-hall | Careful, mechanic | 10 | 47.3% | 0.0%, 1.0%, 51.8% | 15 | 1.44 | 13.7 |
| city-hall | Careful, nurse | 10 | 47.3% | 0.0%, 1.0%, 51.8% | 15 | 1.44 | 13.7 |
| city-hall | Careful, hunter | 10 | 47.3% | 0.0%, 1.0%, 51.8% | 15 | 1.44 | 13.7 |
| city-hall | Careful, cop | 10 | 55.3% | 0.0%, 0.7%, 44.1% | 18 | 1.20 | 13.6 |
| city-hall | Careful, veteran | 10 | 49.4% | 0.0%, 0.7%, 50.0% | 15 | 1.40 | 13.6 |
| city-hall | Careful, farmer | 10 | 53.2% | 0.0%, 0.6%, 46.3% | 15 | 1.38 | 13.8 |
| city-hall | Careful, firefighter | 10 | 54.9% | 0.0%, 0.7%, 44.5% | 15 | 1.38 | 13.8 |
| city-hall | Bandages earlier while the guard fires | 10 | 46.1% | 0.0%, 0.9%, 53.1% | 12 | 1.92 | 14.2 |
| city-hall | Careful, a level under | 9 | 26.0% | 0.0%, 1.0%, 73.1% | 14 | 1.42 | 13.4 |

The first guard never wins and the second hardly ever: at the run's guard share, a careful player at
the boss's level beats them nearly every time, and the guards' real cost is the health they take into
the boss fight. The boss ends nearly every lost run. A level under wins clearly less on both runs,
30.0% and 26.0%.

Freed Columbus: 3,000 days a player at level 10, in one sitting. Before, the player wears Dutch's gear
for the level and the best kit, with Bakalar's weapon. Freed, they wear City Hall's armor too, and every
patrol fight is a holdout, at 67% of its health and Attack, paying 88% (decisions 63 and 65). Supplies
are what a day earned.

| Player | Days lost: before, freed | XP a day: before, freed | Change | Supplies a day: before, freed | Change |
| --- | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 5.8%, 0.0% | 97, 88 | -9.7% | 360, 327 | -9.1% |
| Patrol player | 14.8%, 0.0% | 199, 192 | -3.6% | 560, 539 | -3.8% |
| Hunter | 34.6%, 0.1% | 432, 472 | +9.2% | 1,111, 1,219 | +9.7% |

The runs in the careers, 200 a player. Tried is the days a run was tried, the win's day included, and
Opening to win the days from the run opening to its win, each on average and at the 90th percentile
(slow). Won is the day of the win, on average. Columbus is freed on the day of the City Hall win.

| Player | Run | Tried: average, slow | Opening to win: average, slow | Won |
| --- | --- | ---: | ---: | ---: |
| Quiet player | bakalar | 2.24, 4 | 1.71, 3.87 | 39.1 |
| Quiet player | city-hall | 2.08, 4 | 1.54, 3.73 | 51.5 |
| Patrol player | bakalar | 2.14, 4 | 1.56, 3.67 | 20.3 |
| Patrol player | city-hall | 2.28, 5 | 1.76, 4.07 | 27.1 |
| Hunter | bakalar | 2.15, 4 | 1.65, 3.73 | 11.3 |
| Hunter | city-hall | 2.13, 4 | 1.67, 3.93 | 15.1 |

Columbus is freed on day 51.5 on Quiet, 27.1 on Patrol and 15.1 on Hunt, 55.7% of Patrol's time.

Careers without drops, 200 a player: XP a day, days lost, and the day each level is reached. Days lost
now count the lost runs.

| Player | XP a day | Days lost | Level 2 | Level 3 | Level 4 | Level 5 | Level 6 | Level 7 | Level 8 | Level 9 | Level 10 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 98 | 9.1% | 1.6 | 4.8 | 11.1 | 17.2 | 23.5 | 30.1 | 36.8 | 42.7 | 49.4 |
| Patrol player | 198 | 18.8% | 1.2 | 2.7 | 5.7 | 8.8 | 11.8 | 14.9 | 18.2 | 21.6 | 24.8 |
| Hunter | 391 | 42.7% | 1.1 | 1.5 | 3.1 | 4.7 | 6.1 | 7.5 | 9.1 | 11.4 | 12.9 |

Supplies, a career, with Harlan's drops, the board's pay and the boss wins counted as earned.

| Player | Kept a day | Kept | Spent at Dutch's | Dutch paid | Items bought | Spent |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 184 | 9,090 | 5,550 | 1,305 | 12.0 | 53.4% |
| Patrol player | 292 | 7,231 | 5,550 | 1,305 | 12.0 | 65.0% |
| Hunter | 683 | 8,803 | 5,550 | 1,305 | 12.0 | 54.9% |
| Patrol player, mechanic | 290 | 7,266 | 4,995 | 1,438 | 12.0 | 57.4% |

The board's jobs, in the careers. Done is the share of the days a job was up that it was done, leaving
out the days of a lost run: Quiet 2.2 a career, Patrol 2.1 and Hunt 2.2.

| Job | Count | Pays | Done, Quiet player | Done, Patrol player | Done, Hunter |
| --- | ---: | ---: | ---: | ---: | ---: |
| riflemen | 1 | 10 | 95.1% | 96.6% | 81.5% |
| scouts | 1 | 10 | 99.4% | 91.7% | 55.2% |
| russia-wins | 1 | 10 | 98.1% | 95.9% | 90.3% |
| corredor-wins | 1 | 10 | 98.5% | 97.1% | 91.7% |
| wins | 3 | 10 | 99.0% | 96.3% | 91.8% |
| events | 1 | 10 | 96.1% | 90.2% | 75.3% |
| no-bandage | 1 | 10 | 99.9% | 99.9% | 99.8% |
| aimed-shot | 1 | 10 | 100.0% | 99.9% | 99.5% |
| steady-shot | 1 | 10 | 99.9% | 100.0% | 100.0% |
| no-fall-back | 3 | 10 | 99.2% | 97.0% | 90.3% |
| stash | 100 | 10 | 97.4% | 97.2% | 99.0% |
| other-wins | 1 | 10 | 96.9% | 95.7% | 87.5% |

The whole board, and the second wind, as in prompt 2's table.

| Player | Full board | Second wind every | Pay a day | Of earned | Lost days a week | Second winds a week | Saved |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Quiet player | 95.8% | 10.4 days | 29.5 | 8.1% | 0.47 | 0.67 | 100.0% |
| Patrol player | 91.7% | 10.9 days | 28.9 | 5.1% | 1.06 | 0.64 | 60.8% |
| Hunter | 74.4% | 13.4 days | 26.5 | 2.5% | 2.69 | 0.52 | 19.4% |

The days, every level, the backgrounds and the gear play no runs, so they come out as in prompt 2.

What moved since prompt 2, and why:

- **The level pace barely moved:** Patrol's level 10 stayed on day 24.8, Quiet's went from 50.4 to
  49.4, the Hunter against Patrol from 49.6% to 52.0%, and Quiet's XP against Patrol from 48.6% to
  49.6%. The careers share their dice, so once the first career plays a run, every career after it
  rolls differently from day 1. These moves are that, and every one is well inside its target.
- **Spent at Dutch's fell,** from 62.8%, 76.5% and 63.7% to 53.4%, 65.0% and 54.9% (the mechanic's from
  67.5% to 57.4%), still at least 50%. Bakalar's weapon takes the place of Dutch's tier 5 weapon, so a
  career buys 12 items for 5,550 supplies, not 13 for 6,400, and the boss wins add to what it keeps.
  Quiet's 53.4% is the closest to its floor of the targets that moved.
- **The drops and the captured piece** moved a little, each from the careers' dice: the Patrol
  player's drops a tier from 1.09 to 1.04, the Hunter's from 3.02 to 2.89, and the captured piece from
  3.5 to 11.9 days of savings to 3.4 to 11.7.
- **The board** moved a little each way. The Hunter's lowest job in reach went from 90.3% to 87.5%
  (other-wins), at least 85%.
- **Days lost in the careers rose,** from 7.4%, 15.7% and 38.9% to 9.1%, 18.8% and 42.7%, because a
  lost run is a lost day. No target reads them: the days lost targets come from the day simulator,
  which is as before.

What moved with decision 66, against this pull request's first version, with both bosses at 90, 30,
6 and the guards at their full numbers:

- **The runs are won where they were,** and lost in the boss fight now. The careful player wins 47.6%
  of bakalar runs, from 47.5%, and 47.3% of city-hall runs, from 46.4%. By background, bakalar runs
  are won 47.6% to 57.9%, from 47.5% to 57.9%, and city-hall runs 47.3% to 55.3%, from 46.4% to 56.9%.
  The second guard ended 21.2% of bakalar runs and 11.8% of city-hall runs. Now it ends 0.3% and 1.0%,
  and the boss ends the rest of the lost runs: 52.2% and 51.8% of all runs, from 31.4% and 41.9%.
- **Ignoring the warnings costs more:** 3.9% of bakalar runs won, from 13.3%. bakalar-boss now hits
  harder, and warns on 45% of its turns, from 25%.
- **A level under** wins 30.0% of bakalar runs, from 26.7%, and 26.0% of city-hall runs, from 42.0%.
  The guards grow with the player's level and the bosses don't, and the boss decides more of each run
  now.
- **Fewer bandages:** 1.48 a bakalar run, from 3.92, and 1.44 a city-hall run, from 2.17. bakalar runs
  are shorter, 14.5 rounds from 18.4, and city-hall runs a little longer, 13.7 from 13.0.
- **The days of trying a boss** are 2.08 to 2.28 on every risk, from 1.96 to 2.43. The Quiet player's
  city-hall, at 2.43, was the closest to the 2.5 ceiling, and is now 2.08.
- **Columbus is freed** on day 51.5 on Quiet, 27.1 on Patrol and 15.1 on Hunt, from 51.8, 27.1 and
  15.0, and the Hunter's time against Patrol's is 55.7%, from 55.4%.
- **The careers' other numbers** moved a little each way, from their dice: the runs roll differently,
  so every career after the first run does. Every target they hold still holds. Among them, Patrol's
  level 10 went from day 24.9 to 24.8, the Hunter against Patrol from 51.7% to 52.0%, and Quiet's XP
  against Patrol from 50.0% to 49.6%. Spent at Dutch's went from 53.9%, 65.2% and 55.2% to 53.4%,
  65.0% and 54.9%, and story sets in time for Patrol from 98.0% to 100.0% at the worst step. The
  lowest board jobs went from 95.8%, 91.8% and 87.9% to 95.1%, 90.2% and 87.5%, and the full boards
  from 95.6%, 92.8% and 74.1% to 95.8%, 91.7% and 74.4%. The careers' days lost went from 9.7%, 19.2%
  and 43.6% to 9.1%, 18.8% and 42.7%.
- **Nothing else moved.** Outside the runs and the careers, the level table, fights, days, every
  level, freed Columbus, backgrounds and gear come out the same, roll for roll: none of them plays a
  run.

Every target.

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet, every level | 3 to 5 | 3.32 to 3.53 | Yes |
| Rounds a fight, Patrol, every level | 3 to 5 | 3.65 to 3.89 | Yes |
| Rounds a fight, Hunt, every level | 3 to 5 | 4.10 to 4.39 | Yes |
| Supplies against Patrol | Hunt double, Quiet set by the price pace | Quiet 76%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.09 (100 supplies, 48.0 a win) | Yes |
| A full heal, in Patrol wins, level 10 | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | 7.8% | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 17.7% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 43.2% | Yes |
| Days lost, Quiet player, every level | 4.0% to 13.0%, and 7.0% to 13.0% at level 1 | 6.5% (level 4) to 7.8% (level 1) | Yes |
| No level harder than level 1, Quiet player | At most 9.8% (level 1 plus 2 points) | Highest 7.8% (level 3) | Yes |
| Days lost, Patrol player, every level | 13.0% to 25.0%, and 15.0% to 25.0% at level 1 | 15.1% (level 8) to 17.7% (level 1) | Yes |
| No level harder than level 1, Patrol player | At most 19.7% (level 1 plus 2 points) | Highest 17.0% (level 10) | Yes |
| Days lost, Hunter, every level | 36.0% to 60.0%, and 40.0% to 60.0% at level 1 | 39.0% (level 10) to 43.2% (level 1) | Yes |
| No level harder than level 1, Hunter | At most 45.2% (level 1 plus 2 points) | Highest 41.6% (level 2) | Yes |
| Boss numbers, bakalar-boss Attack | Higher than either guard's, grown to level 8 | 54, against 38 and 50 | Yes |
| Boss numbers, city-hall-boss health | More than any other enemy, bakalar-boss and every enemy at level 10 included | 130, against 79 at most at level 10 and 62 for bakalar-boss | Yes |
| Boss numbers, city-hall-boss Attack | Lower than either guard's, grown to level 10, at the run's guard share of 86% | 26, against 41 and 54 | Yes |
| Boss numbers, each its own | No two bosses share a number: health, Attack and Defense each differ | Health 62 and 130, Attack 54 and 26, Defense 5 and 7 | Yes |
| Boss run won, bakalar | 40.0% to 60.0%, with no background and with each | 47.6%, 47.6% to 57.9% by background | Yes |
| Boss run won, city-hall | 40.0% to 60.0%, with no background and with each | 47.3%, 47.3% to 55.3% by background | Yes |
| Ignores the warnings, bakalar | Clearly fewer wins than the careful player (at most 50.0% as many) | 3.9%, against 47.6% | Yes |
| Holdouts, days lost, Quiet player | Clearly fewer than before City Hall (at most 50.0% as many) | 0.0%, against 5.8% | Yes |
| Holdouts, XP and supplies a day, Quiet player | Within 10.0% of a day before City Hall | XP 90.3%, supplies 90.9% | Yes |
| Holdouts, days lost, Patrol player | Clearly fewer than before City Hall (at most 50.0% as many) | 0.0%, against 14.8% | Yes |
| Holdouts, XP and supplies a day, Patrol player | Within 10.0% of a day before City Hall | XP 96.4%, supplies 96.2% | Yes |
| Holdouts, days lost, Hunter | Clearly fewer than before City Hall (at most 50.0% as many) | 0.1%, against 34.6% | Yes |
| Holdouts, XP and supplies a day, Hunter | Within 10.0% of a day before City Hall | XP 109.2%, supplies 109.7% | Yes |
| Patrol player, level 2 | Day 1 (at most 1.3) | day 1.2 | Yes |
| Patrol player, level 4 | By day 7 | day 5.7 | Yes |
| Patrol player, level 10 | Around day 25 (22 to 28) | day 24.8 | Yes |
| Hunter, level 10, against Patrol | About half the time (40.0% to 60.0%) | 52.0% | Yes |
| Quiet player, XP a day against Patrol | About half (45.0% to 55.0%) | 49.6% | Yes |
| Quiet player, level 10 | About 2 months (day 45 to 75) | day 49.4 | Yes |
| Dutch's weapon and armor, Quiet player | Around the level's day (at most 2 days after) | 0.1 days at most (tier 2 armor) | Yes |
| Best kit, Quiet player | Within a few days of its level (at most 3) | 1.2 days at most (level 1) | Yes |
| Spent at Dutch's, Quiet player | At least 50.0% of what they keep and sell | 53.4% | Yes |
| Dutch's weapon and armor, Patrol player | Around the level's day (at most 2 days after) | 0.4 days at most (tier 2 armor) | Yes |
| Best kit, Patrol player | Within a few days of its level (at most 3) | 1.1 days at most (level 1) | Yes |
| Spent at Dutch's, Patrol player | At least 50.0% of what they keep and sell | 65.0% | Yes |
| Dutch's weapon and armor, Hunter | Around the level's day (at most 2 days after) | 0.0 days at most (tier 2 weapon) | Yes |
| Best kit, Hunter | Within a few days of its level (at most 3) | 1.1 days at most (level 1) | Yes |
| Spent at Dutch's, Hunter | At least 50.0% of what they keep and sell | 54.9% | Yes |
| The captured piece, in days of Patrol savings | A real saving goal (at least 3 days at every tier from 2) | 3.4 to 11.7 days | Yes |
| Drops a tier, Patrol player | About 1 (0.7 to 1.4) | 1.04 | Yes |
| Drops a day, Patrol player | One every 5 days or so (0.15 to 0.25) | 0.199 (one every 5.0 days) | Yes |
| Drops a tier, Hunter | About 3 (2.2 to 4.0) | 2.89 | Yes |
| Drops a tier, Quiet player | Almost none (at most 0.5) | 0.23 | Yes |
| Story sets in time, Quiet player | Each set from the second found before its level, nearly every career (at least 95.0%) | 100.0% at the worst step | Yes |
| Story sets in time, Patrol player | Each set from the second found before its level, nearly every career (at least 95.0%) | 100.0% at the worst step | Yes |
| Days trying, bakalar, Quiet player | About 2 on average (1.5 to 2.5) | 2.24 | Yes |
| Days trying, city-hall, Quiet player | About 2 on average (1.5 to 2.5) | 2.08 | Yes |
| Days trying, bakalar, Patrol player | About 2 on average (1.5 to 2.5) | 2.14 | Yes |
| Days trying, city-hall, Patrol player | About 2 on average (1.5 to 2.5) | 2.28 | Yes |
| Days trying, bakalar, Hunter | About 2 on average (1.5 to 2.5) | 2.15 | Yes |
| Days trying, city-hall, Hunter | About 2 on average (1.5 to 2.5) | 2.13 | Yes |
| Columbus freed, Patrol player | About a month (day 24 to 36) | day 27.1 | Yes |
| Columbus freed, Quiet player | About 2 months (day 45 to 75) | day 51.5 | Yes |
| Columbus freed, Hunter, against Patrol | About half the time (40.0% to 60.0%) | 55.7% | Yes |
| Board jobs, Quiet player | Each job done on at least 85.0% of the days it is up | 95.1% at the lowest (riflemen) | Yes |
| Full board, Quiet player | About 70.0% of days or more, so a second wind every 14.3 days or sooner | 95.8%, a second wind every 10.4 days | Yes |
| Board pay, Quiet player | Small: at most 10.0% of what a day earns besides | 29.5 a day, 8.1% | Yes |
| Board jobs, Patrol player | Each job done on at least 85.0% of the days it is up | 90.2% at the lowest (events) | Yes |
| Full board, Patrol player | About 70.0% of days or more, so a second wind every 14.3 days or sooner | 91.7%, a second wind every 10.9 days | Yes |
| Board pay, Patrol player | Small: at most 10.0% of what a day earns besides | 28.9 a day, 5.1% | Yes |
| Board jobs, Hunter | Each job done on at least 85.0% of the days it is up, but riflemen, scouts, events | 87.5% at the lowest (other-wins) | Yes |
| Board jobs out of reach, Hunter | Each job done on at least 85.0% of the days it is up, at any count | riflemen 81.5%, scouts 55.2%, events 75.3% | Out of reach |
| Full board, Hunter | About 70.0% of days or more, so a second wind every 14.3 days or sooner | 74.4%, a second wind every 13.4 days | Yes |
| Board pay, Hunter | Small: at most 10.0% of what a day earns besides | 26.5 a day, 2.5% | Yes |
| Backgrounds, days lost, Quiet player | Fewest to most, at most 3.0 points | 0.8 points | Yes |
| Backgrounds, XP a day, Quiet player | Most at most 8.0% over least | 0.6% | Yes |
| Backgrounds, days lost, Patrol player | Fewest to most, at most 4.0 points | 3.0 points | Yes |
| Backgrounds, XP a day, Patrol player | Most at most 8.0% over least | 1.6% | Yes |
| Backgrounds, supplies kept a day, Patrol player | Most at most 25.0% over least | 22.7% | Yes |
| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | 3.8 points | Yes |
| Backgrounds, XP a day, Hunter | Most at most 8.0% over least | 2.4% | Yes |
| Backgrounds, supplies kept a day, Hunter | Most at most 25.0% over least | 15.4% | Yes |

### Interface words in code

The content has the runs' cards and win cards, the bosses' lines and signature move lines, the loss
lines, the boss gear's names and cards, the after-bakalar loudspeaker set, the closing card, the freed
town's lines and orders, and the holdout lines. The rest is plain interface wording in code: RunText,
RunRefusal, the other refusals, the controllers and the templates. These are the words the screens
needed that the content doesn't have:

- The runs' names on their buttons, from their ids: "Bakalar" and "City Hall".
- The town's boss button: "Uses a patrol", "Run in progress", "Boss gear waiting", "Out until the new
  day" and the other RunRefusal notes, and what a run waits on, like "Level 10 needed, the last intel
  first", from "after the last briefing", "level 10 needed", "Bakalar beaten first" and "the last intel
  first".
- The fight screen: the kicker, like "Bakalar, fight 1 of 3, round 1", Fall back's "No falling back in
  a run", Take cover's "Blocks most of the strike that is coming", the warning's "Warning:", the
  boss's "Boss" badge, and while the guard is in the fight, "A guard fires too, for 2 more rounds. You
  can't target the guard."
- A run's cards: the kicker, like "1 of 4", with the run's name as the title.
- A fight's result: "A fight comes next", "Guards pay nothing. Your health carries into the next
  fight." and, after a loss, "The run is over. The next try starts from the first card."
- The win: the "Boss gear" badge and panel, "Wear it" and "Pack it", "Pack is full" and "Into your
  pack:", and on the win cards "Skip", "To the last card" and "New order".
- The safehouse: Harlan's corner's "Every briefing and win scene", "Replay the win." and "Replay the
  closing card."
- The town: "Loudspeaker" and, in freed Columbus, "Around town", and the closing label's "Soon".
- Refusals: "Dutch doesn't buy boss gear. It stays with you." with "Not for sale", "Boss gear stays
  with you. It can't be left behind." with "Boss gear stays", RunRefusal's lines, like "Your run is
  still on. It ends in a win or a loss.", and "Out until 0400. No boss runs until the new day."
- Alt text: "The town at dusk. Less smoke rises behind the rooftops.", "The town at first light. No
  smoke over the rooftops." and "The town at first light." A run's cards show scene-patrol, with the
  patrol screen's alt text.
- The dev tools' labels and messages.

### Placeholder art

Six new placeholder SVGs, listed in docs/design.md as upgrade candidates: enemy-bakalar-boss and
enemy-city-hall-boss, the bosses, 16:9 like every enemy, at the top of each boss fight and its win
cards; item-bakalar-weapon and item-city-hall-armor, the boss gear, 16:9, wherever the item shows; and
scene-town-after-bakalar and scene-town-freed, the town's looks after each boss. Their titles and alt
text say only what the picture shows. A run's own cards show scene-patrol for now, and each card can
get its own scene later, by name.

### Screens

On a phone, with content-sample/ and its placeholder lines, for a nurse:

- docs/screenshots/town-boss-phone.png: the town at level 8 after the last briefing, with Harlan's
  current order and Bakalar's button: "Uses a patrol".
- docs/screenshots/run-card-phone.png: the Bakalar run's first card, "1 of 4", with Next.
- docs/screenshots/boss-warning-phone.png: Bakalar's boss fight on a warned round: the "Warning:" line in
  the threat color, Take cover's "Blocks most of the strike that is coming" and Fall back's "No falling
  back in a run".
- docs/screenshots/run-won-phone.png: the Bakalar win: its XP and supplies, the second wind's line, and
  the boss gear, packed, with its art and its Boss gear badge. The log shows a strike taken in cover
  and one taken in the open.
- docs/screenshots/boss-guard-phone.png: City Hall's boss fight with the guard in it: "A guard fires too,
  for 2 more rounds. You can't target the guard.", and the call and the guard's shot in the log.
- docs/screenshots/town-freed-phone.png: freed Columbus: a freed standing order, the closing card's label
  as a button marked "Soon", "Around town" and the freed town's art.
- docs/screenshots/gear-boss-phone.png: the gear screen with Bakalar's weapon in the pack: its art, its
  Boss gear badge, Wear, and Leave marked "Boss gear stays".

boss-warning-phone.png, run-won-phone.png and boss-guard-phone.png were retaken with decision 66's
numbers, and again in the close-out, for decision 67. The other four show none of the numbers that
changed.

The style guide shows a boss's warning in the sample combat log, and a piece of boss gear with its art,
its badge and its Leave off.

### Tests

- **The fight engine** (BossFightTest, LogLineTest): a boss keeps its own numbers at any level, and Fall
  back is off in a boss fight and a guard fight; the warning comes in place of the attack and the
  strike on the boss's next turn; Take cover on the warned round blocks most of it, and the firefighter
  takes a little less; the extra guard comes once, under the line, fires for its rounds, leaves, hits
  a firefighter a little less, and stops when the player is down; the dev tools' "signature next"; a
  boss fight survives the trip through the database, and a patrol fight stores none of the runs'
  fields, so the release before reads it; a broken stored boss is refused; a guard has the run's guard
  share of the grown enemy's health and Attack, kept with the fight; a holdout has its share of the
  grown enemy's health and Attack and pays its share; and the new log lines.
- **The numbers** (BossRulesTest, ArmoryTest, ShopRulesTest, CatalogTest, StoryRulesTest): each run gets
  its boss numbers, its guard share and its signature move from the balance file, and numbers that
  don't work are refused, each with its reason, like a guard share outside 1 to 100, a share for a run
  config/story.php doesn't have, or a run with no share; the boss gear's numbers and slots, never in
  Dutch's shop or captured piece;
  fights_after checked against each run's cards; and what each run waits on, one button at a time.
- **The database** (BossRunsTest): Bakalar opens with the level 8 briefing; City Hall waits for its
  level, Bakalar and the last set; a run uses one patrol and plays its cards, then its fights, in
  order, the guards at the run's guard share; health carries and Bandages work; Fall back is off; the
  town, gear, shop, patrols and briefings wait for an open run; natural healing adds nothing while
  it's open; a resent form, a double tap or a second tab changes nothing; a run waits for an open
  fight or event and needs a patrol, health and the day; a loss is the usual loss, and the next try
  starts from the first card; the Bakalar win pays once and opens the last set; a second boss wind at
  two says so, and the City Hall win frees Columbus for that player only; a full pack holds the boss
  gear until there's room; boss gear can't be sold or left; every fight of a run counts on the board;
  a cop may move first, and a hunter gets their share of the win; the warned strike and the extra
  guard in a run; the dev tools; every patrol fight after City Hall is a holdout that pays its share;
  and deleting a player deletes their run.
- **Through whole requests** (RunFlowTest): the Bakalar run from the town's button through its cards,
  fights and results to the win cards; a loss shows the run's loss line and the next try starts from
  the first card; a full pack shows the boss gear panel and the win waits for room; the City Hall win
  leads into the closing card and frees Columbus for that player only, with the freed town and a
  holdout on patrol; Harlan's corner replays the wins and the closing card for free; every run dev
  tool works and is logged; and the run dev tools don't exist in production.
- **The town and the story** (TownTest, StoryFlowTest, StoryTest): the after-Bakalar loudspeaker set, the
  Bakalar button as a real button, and the story tools without the stand-in.
- **The art** (ArtTest): every boss has its picture, every piece of boss gear its art, and the town its
  three looks.
- **Deleting a player** (PlayerCommandTest): the run row goes with them, counted.
- **The simulators** (SimulatorTest, SimulateCommandTest): each run won 40% to 60% with no background
  and with each, the first guard no wall, the boss ending more runs than the second guard, a level
  under winning less, and the player who ignores the warnings winning at most half as many bakalar
  runs; the four rules on the bosses' numbers, holding with the balance file's, three of them missing
  with both bosses at 90, 30, 6, each missing at its edge and holding one past it; the freed Columbus
  targets on every risk; the run pace in 200 careers; and bin/simulate's new section, tables and
  target rows, the guard share among them.

## Phase 4: close-out

Fight it out is off in a run's boss fight (decision 67). Every target holds where it did, and Phase 4
is done. No content change.

### Decision 67 (Dec 6, 2026): Fight it out is off in boss fights

- **The decision:** in a run's boss fight, Fight it out is off. Its note says why, "No fighting it out
  with a boss", the way Fall back shows "No falling back in a run". The two guard fights keep Fight it
  out, with its usual note, "Attack until it ends".
- **The server refuses it too, not just the button.** A Fight it out in a boss fight changes nothing,
  from a stale form or a forged one.
- **Why:** Fight it out plays Attack every round until the fight ends. Against bakalar-boss it never
  answers the warning by taking cover, and a player who ignores the warnings wins 3.9% of bakalar runs,
  against the careful player's 47.6%. The button made that the easy pick in the fight that matters
  most.
- **The guards keep it.** They have no signature move, and the careful player beats them nearly every
  time: the first guard ends no run, and the second ends 0.3% of bakalar runs and 1.0% of city-hall
  runs.

### How it works

- **One rule for the button and the server.** Combat::allows() allows Fight it out only in a fight with
  no boss. The fight screen turns off a move allows() turns down, and BossRuns::move() refuses it with
  RunRefusal::MoveNotAllowed, "That move can't be played now.", as it refuses Fall back. Combat::play()
  refuses it too, so nothing plays it in a boss fight.
- **A refused move changes nothing:** no roll, no round, no new serial, and no change to health,
  supplies or XP. A form for the boss fight's current round, from a page shown before this release or
  made by hand, gets "That move can't be played now." A form from an earlier step or round gets the
  stale line, "That was already done. Here is where the run stands." Either way the run screen shows the
  fight as it stands.
- **The rest is as it was.** Patrol fights, holdouts and a run's guards have no boss, so Fight it out
  works there. The guided fight keeps its own rules, with "Not tonight".
- **Nothing new is stored,** so there's no migration, and a rollback works as before: the release before
  shows Fight it out in a boss fight and plays it. A boss fight left open across a deploy keeps its
  state, and the next page shows Fight it out off.

### The simulators

- **The careful player never used Fight it out in a boss fight.** The run simulator plays the fight
  plan: Attack, Aim, Take cover and Bandage. So does the player who ignores the warnings, with no cover
  for the strike. Fight it out plays only in the fights table's plain fights against the patrol enemies,
  from full health, as it has since Phase 2.
- **So nothing moved.** The full bin/simulate run gives the same output, byte for byte, on main before
  decision 67 and on this branch after it.

### Results

Phase 4's final results, from `bin/simulate` (seed 1, 2,000 runs of each boss run a player, 3,000 days
a player at each level and before and after City Hall, 200 careers a player). 76 of the 77 targets
hold. The other is the Hunter's three board jobs out of reach (decision 60), and none is missed.

Two tables follow: the story pace, which prompt 3 didn't print, and every target. Every table in prompt
3's results is unchanged, row for row: the bosses, the runs, freed Columbus, the runs in the careers,
the careers, supplies, the board's jobs and the whole board. So is the every level table in the Phase 3
close-out. bin/simulate prints the rest: the levels, the fights, the days, the backgrounds and the gear.

The story pace, as prompt 2 printed it. Set is the day the step's set was complete, Level the day its
level came, on average. Waits is how often the level came first, and Wait how long the step then waited
for its set, in days, on average and at most.

| Player | Step | Set | Level | Waits | Wait: average, most |
| --- | --- | ---: | ---: | ---: | ---: |
| Quiet player | Briefing 1, level 2 | 1.4 | 1.6 | 49.0% | 0.12, 0.20 |
| Quiet player | Briefing 2, level 4 | 2.7 | 11.1 | 0.0% | 0.00, 0.00 |
| Quiet player | Briefing 3, level 6 | 12.2 | 23.5 | 0.0% | 0.00, 0.00 |
| Quiet player | Briefing 4, level 8 | 24.7 | 36.8 | 0.0% | 0.00, 0.00 |
| Quiet player | City Hall, level 10 | 39.7 | 49.4 | 0.0% | 0.00, 0.00 |
| Patrol player | Briefing 1, level 2 | 1.2 | 1.2 | 89.0% | 0.14, 0.20 |
| Patrol player | Briefing 2, level 4 | 2.6 | 5.7 | 0.0% | 0.00, 0.00 |
| Patrol player | Briefing 3, level 6 | 7.2 | 11.8 | 0.0% | 0.00, 0.00 |
| Patrol player | Briefing 4, level 8 | 13.2 | 18.2 | 0.0% | 0.00, 0.00 |
| Patrol player | City Hall, level 10 | 21.3 | 24.8 | 0.0% | 0.00, 0.00 |
| Hunter | Briefing 1, level 2 | 1.1 | 1.1 | 99.0% | 0.18, 0.20 |
| Hunter | Briefing 2, level 4 | 2.7 | 3.1 | 42.0% | 0.11, 0.20 |
| Hunter | Briefing 3, level 6 | 5.1 | 6.1 | 25.5% | 0.11, 0.20 |
| Hunter | Briefing 4, level 8 | 7.9 | 9.1 | 19.0% | 0.08, 0.20 |
| Hunter | City Hall, level 10 | 12.4 | 12.9 | 49.0% | 0.13, 1.00 |

Every target.

| Target | Goal | Result | Holds |
| --- | --- | ---: | --- |
| Rounds a fight, Quiet, every level | 3 to 5 | 3.32 to 3.53 | Yes |
| Rounds a fight, Patrol, every level | 3 to 5 | 3.65 to 3.89 | Yes |
| Rounds a fight, Hunt, every level | 3 to 5 | 4.10 to 4.39 | Yes |
| Supplies against Patrol | Hunt double, Quiet set by the price pace | Quiet 76%, Hunt 200% | Yes |
| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | 2.09 (100 supplies, 48.0 a win) | Yes |
| A full heal, in Patrol wins, level 10 | About 2 (1.6 to 2.4) | 2.08 (100 supplies, 48.0 a win) | Yes |
| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | 7.8% | Yes |
| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | 17.7% | Yes |
| Days lost, Hunter | About 1 in 2 (40.0% to 60.0%) | 43.2% | Yes |
| Days lost, Quiet player, every level | 4.0% to 13.0%, and 7.0% to 13.0% at level 1 | 6.5% (level 4) to 7.8% (level 1) | Yes |
| No level harder than level 1, Quiet player | At most 9.8% (level 1 plus 2 points) | Highest 7.8% (level 3) | Yes |
| Days lost, Patrol player, every level | 13.0% to 25.0%, and 15.0% to 25.0% at level 1 | 15.1% (level 8) to 17.7% (level 1) | Yes |
| No level harder than level 1, Patrol player | At most 19.7% (level 1 plus 2 points) | Highest 17.0% (level 10) | Yes |
| Days lost, Hunter, every level | 36.0% to 60.0%, and 40.0% to 60.0% at level 1 | 39.0% (level 10) to 43.2% (level 1) | Yes |
| No level harder than level 1, Hunter | At most 45.2% (level 1 plus 2 points) | Highest 41.6% (level 2) | Yes |
| Boss numbers, bakalar-boss Attack | Higher than either guard's, grown to level 8 | 54, against 38 and 50 | Yes |
| Boss numbers, city-hall-boss health | More than any other enemy, bakalar-boss and every enemy at level 10 included | 130, against 79 at most at level 10 and 62 for bakalar-boss | Yes |
| Boss numbers, city-hall-boss Attack | Lower than either guard's, grown to level 10, at the run's guard share of 86% | 26, against 41 and 54 | Yes |
| Boss numbers, each its own | No two bosses share a number: health, Attack and Defense each differ | Health 62 and 130, Attack 54 and 26, Defense 5 and 7 | Yes |
| Boss run won, bakalar | 40.0% to 60.0%, with no background and with each | 47.6%, 47.6% to 57.9% by background | Yes |
| Boss run won, city-hall | 40.0% to 60.0%, with no background and with each | 47.3%, 47.3% to 55.3% by background | Yes |
| Ignores the warnings, bakalar | Clearly fewer wins than the careful player (at most 50.0% as many) | 3.9%, against 47.6% | Yes |
| Holdouts, days lost, Quiet player | Clearly fewer than before City Hall (at most 50.0% as many) | 0.0%, against 5.8% | Yes |
| Holdouts, XP and supplies a day, Quiet player | Within 10.0% of a day before City Hall | XP 90.3%, supplies 90.9% | Yes |
| Holdouts, days lost, Patrol player | Clearly fewer than before City Hall (at most 50.0% as many) | 0.0%, against 14.8% | Yes |
| Holdouts, XP and supplies a day, Patrol player | Within 10.0% of a day before City Hall | XP 96.4%, supplies 96.2% | Yes |
| Holdouts, days lost, Hunter | Clearly fewer than before City Hall (at most 50.0% as many) | 0.1%, against 34.6% | Yes |
| Holdouts, XP and supplies a day, Hunter | Within 10.0% of a day before City Hall | XP 109.2%, supplies 109.7% | Yes |
| Patrol player, level 2 | Day 1 (at most 1.3) | day 1.2 | Yes |
| Patrol player, level 4 | By day 7 | day 5.7 | Yes |
| Patrol player, level 10 | Around day 25 (22 to 28) | day 24.8 | Yes |
| Hunter, level 10, against Patrol | About half the time (40.0% to 60.0%) | 52.0% | Yes |
| Quiet player, XP a day against Patrol | About half (45.0% to 55.0%) | 49.6% | Yes |
| Quiet player, level 10 | About 2 months (day 45 to 75) | day 49.4 | Yes |
| Dutch's weapon and armor, Quiet player | Around the level's day (at most 2 days after) | 0.1 days at most (tier 2 armor) | Yes |
| Best kit, Quiet player | Within a few days of its level (at most 3) | 1.2 days at most (level 1) | Yes |
| Spent at Dutch's, Quiet player | At least 50.0% of what they keep and sell | 53.4% | Yes |
| Dutch's weapon and armor, Patrol player | Around the level's day (at most 2 days after) | 0.4 days at most (tier 2 armor) | Yes |
| Best kit, Patrol player | Within a few days of its level (at most 3) | 1.1 days at most (level 1) | Yes |
| Spent at Dutch's, Patrol player | At least 50.0% of what they keep and sell | 65.0% | Yes |
| Dutch's weapon and armor, Hunter | Around the level's day (at most 2 days after) | 0.0 days at most (tier 2 weapon) | Yes |
| Best kit, Hunter | Within a few days of its level (at most 3) | 1.1 days at most (level 1) | Yes |
| Spent at Dutch's, Hunter | At least 50.0% of what they keep and sell | 54.9% | Yes |
| The captured piece, in days of Patrol savings | A real saving goal (at least 3 days at every tier from 2) | 3.4 to 11.7 days | Yes |
| Drops a tier, Patrol player | About 1 (0.7 to 1.4) | 1.04 | Yes |
| Drops a day, Patrol player | One every 5 days or so (0.15 to 0.25) | 0.199 (one every 5.0 days) | Yes |
| Drops a tier, Hunter | About 3 (2.2 to 4.0) | 2.89 | Yes |
| Drops a tier, Quiet player | Almost none (at most 0.5) | 0.23 | Yes |
| Story sets in time, Quiet player | Each set from the second found before its level, nearly every career (at least 95.0%) | 100.0% at the worst step | Yes |
| Story sets in time, Patrol player | Each set from the second found before its level, nearly every career (at least 95.0%) | 100.0% at the worst step | Yes |
| Days trying, bakalar, Quiet player | About 2 on average (1.5 to 2.5) | 2.24 | Yes |
| Days trying, city-hall, Quiet player | About 2 on average (1.5 to 2.5) | 2.08 | Yes |
| Days trying, bakalar, Patrol player | About 2 on average (1.5 to 2.5) | 2.14 | Yes |
| Days trying, city-hall, Patrol player | About 2 on average (1.5 to 2.5) | 2.28 | Yes |
| Days trying, bakalar, Hunter | About 2 on average (1.5 to 2.5) | 2.15 | Yes |
| Days trying, city-hall, Hunter | About 2 on average (1.5 to 2.5) | 2.13 | Yes |
| Columbus freed, Patrol player | About a month (day 24 to 36) | day 27.1 | Yes |
| Columbus freed, Quiet player | About 2 months (day 45 to 75) | day 51.5 | Yes |
| Columbus freed, Hunter, against Patrol | About half the time (40.0% to 60.0%) | 55.7% | Yes |
| Board jobs, Quiet player | Each job done on at least 85.0% of the days it is up | 95.1% at the lowest (riflemen) | Yes |
| Full board, Quiet player | About 70.0% of days or more, so a second wind every 14.3 days or sooner | 95.8%, a second wind every 10.4 days | Yes |
| Board pay, Quiet player | Small: at most 10.0% of what a day earns besides | 29.5 a day, 8.1% | Yes |
| Board jobs, Patrol player | Each job done on at least 85.0% of the days it is up | 90.2% at the lowest (events) | Yes |
| Full board, Patrol player | About 70.0% of days or more, so a second wind every 14.3 days or sooner | 91.7%, a second wind every 10.9 days | Yes |
| Board pay, Patrol player | Small: at most 10.0% of what a day earns besides | 28.9 a day, 5.1% | Yes |
| Board jobs, Hunter | Each job done on at least 85.0% of the days it is up, but riflemen, scouts, events | 87.5% at the lowest (other-wins) | Yes |
| Board jobs out of reach, Hunter | Each job done on at least 85.0% of the days it is up, at any count | riflemen 81.5%, scouts 55.2%, events 75.3% | Out of reach |
| Full board, Hunter | About 70.0% of days or more, so a second wind every 14.3 days or sooner | 74.4%, a second wind every 13.4 days | Yes |
| Board pay, Hunter | Small: at most 10.0% of what a day earns besides | 26.5 a day, 2.5% | Yes |
| Backgrounds, days lost, Quiet player | Fewest to most, at most 3.0 points | 0.8 points | Yes |
| Backgrounds, XP a day, Quiet player | Most at most 8.0% over least | 0.6% | Yes |
| Backgrounds, days lost, Patrol player | Fewest to most, at most 4.0 points | 3.0 points | Yes |
| Backgrounds, XP a day, Patrol player | Most at most 8.0% over least | 1.6% | Yes |
| Backgrounds, supplies kept a day, Patrol player | Most at most 25.0% over least | 22.7% | Yes |
| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | 3.8 points | Yes |
| Backgrounds, XP a day, Hunter | Most at most 8.0% over least | 2.4% | Yes |
| Backgrounds, supplies kept a day, Hunter | Most at most 25.0% over least | 15.4% | Yes |

### Left for later

Closed by decision 68 (Dec 6, 2026), with nothing to build. Each item says why.

- **A card before each boss.** Prompt 3 put the fights after cards 2, 4 and 5. The content's runs have
  four cards each, so the boss follows card 4, right after the second guard: fights_after is [2, 4, 4]
  in config/story.php. A card that leads into the boss is a content change: add it to each run's story
  file, then set fights_after to [2, 4, 5]. bin/content-check checks the numbers either way. Closed:
  this isn't a gap. The batch's fifth card was only the fight, so fights_after stays [2, 4, 4].
- **The Hunter's three board jobs.** Prompt 2 asked for every job to be done on 85% of the days it's up,
  on every risk. On Hunt, riflemen are done on 81.5% of those days, scouts on 55.2% and events on
  75.3%. Each already asks for 1, so no count gets there. Decision 60 took the first of the two ways
  prompt 2's report offered. The other, a Hunter who reads the board and drops a risk for a job, isn't
  built. Closed: decision 60 settled it.
- **A hurt player at invasion night.** Prompt 1 said the night leaves the player at full health. It never
  touches the player's day, so a new player reports in at full health, but a player from before Phase 4
  kept the health they had, hurt or not. That can happen only to an account made before Phase 4's first
  deploy, on the dev site. Closed: no account made since can be hurt there.

### Interface words in code

- Fight it out's note in a boss fight: "No fighting it out with a boss".

### Screens

Retaken for decision 67, on a phone, with content-sample/ and its placeholder lines, for a nurse in the
careful player's gear for her level (decision 44):

- docs/screenshots/boss-warning-phone.png: Bakalar's boss fight on a warned round, as before, with Fight
  it out off: "No fighting it out with a boss".
- docs/screenshots/boss-guard-phone.png: City Hall's boss fight with the guard in it, as before, with
  Fight it out off.
- docs/screenshots/run-won-phone.png: the Bakalar win, as before. The log shows a strike taken in cover,
  for 16, and one taken in the open, after an Attack on the warned round, for 69. Before, the strike in
  the open came after Fight it out.

### Tests

- **The fight engine** (BossFightTest): Fight it out is off in a boss fight on every round tried: the
  warned-strike boss's first round and a warned round, the extra-guard boss's first round and with its
  guard firing, and at low health. Each time allows() says no, play() refuses it, and nothing rolls. A
  guard fight keeps it, and plays it to the end.
- **The database** (BossRunsTest): in both runs, Fight it out is allowed in all four guard fights, and
  each guard falls to one Fight it out. In both boss fights it's refused as a move that can't be played,
  a stale one from the guard fight before is refused as stale, and neither changes the run, its fight,
  health, supplies or XP, or rolls a die. Each boss then falls to Attacks.
- **Through whole requests** (RunFlowTest): the four guard fights' screens show Fight it out on, with
  "Attack until it ends", and both boss fights' screens show it off, with "No fighting it out with a
  boss". A Fight it out posted in each boss fight with its serial and round shows "That move can't be
  played now.", and one with the guard fight's serial shows the stale line. Neither changes anything.
  The walkthroughs now win each boss fight with one Attack a round.

## Phase 5, prompt 1: the radio net

Writing Batch 4 is saved in the content repo as content format 5. The game has the radio net: its own
screen, posts and replies, reactions, follows and the Following tab, reply alerts, the slur and link
filters, the limits, posting after the first briefing, deleting your own posts, and event posts. The
net's words live only in the content repo, so this section names ids, rules and numbers, never what a
line says.

Merge the content pull request first, then this one, then deploy. Each release reads only its own
content format, so a deploy between the two merges stops at the content check and the site keeps running
the release before.

### Decisions 68 to 86 (Dec 6, 2026)

Rules for all of Phase 5, so prompts 2 and 3 build to them. Each number goes in the net section of
config/balance.php when the code that uses it is built. This prompt put in decision 73's.

- **Decision 68, Phase 4's Left for later list is closed,** with nothing to build. The card before each
  boss isn't a gap: the batch's fifth card was only the fight. The Hunter's three board jobs were
  settled by decision 60. A hurt player at invasion night can only be an account made before Phase 4's
  first deploy. The list in the Phase 4 close-out says so.
- **Decision 69, two leaderboards:** Weekly ranks XP earned this week and resets Monday at 0400. Fastest
  ranks the days from enlisting to freeing Columbus, kept for good.
- **Decision 70, replies:** one level deep under a post, oldest first. No replies to replies.
- **Decision 71, reactions:** a small set of radio-style words, approved in Writing Batch 4.
- **Decision 72, titles:** earned at story milestones and built per town. In Columbus: one for each boss
  beaten and one for freeing Columbus. Each new town adds its own. A player keeps every title they've
  earned and picks one to show after their name.
- **Decision 73, length and limits:** posts and replies run up to 280 characters. A player sends at most
  one post or reply every 30 seconds, and 50 a game day, counted together.
- **Decision 74, the first briefing:** everyone can read, react and follow from the start. Posting and
  replying open once the player has had Harlan's first briefing, at level 2.
- **Decision 75, mutes:** Jim can mute a player for 24 hours, 7 days or 30 days. A muted player can still
  read and play but can't post, reply or react. A ban is for good.
- **Decision 76, the leaderboards' length:** each shows the top 25, plus the player's own rank and number
  when they're not in it.
- **Decision 77, Writing Batch 4 is approved.** A ban is for the whole game: a banned account can't log
  in. About doesn't say how the game is built; the README does.
- **Decision 78, reply alerts:** a number on the Safehouse tab shows new replies under the player's
  posts. Tapping through shows them, and the number clears once they're seen. No email or push.
- **Decision 79, no links:** a post or reply that holds a web address doesn't go out, and the player is
  told why.
- **Decision 80, no editing:** to fix a post or reply, the player deletes it and posts again, so a report
  always shows what was said.
- **Decision 81, one reaction per player per post or reply.** Tapping another word moves it, so each
  count is the number of players who reacted.
- **Decision 82, Fastest's days:** game days, 0400 to 0400, with the enlisting day as day 1. Tied players
  share a rank and are listed in the order they freed Columbus.
- **Decision 83, hidden by reports:** when three different players report a post or reply, everyone else
  stops seeing it until Jim restores or removes it. Its author is told it's hidden until the moderator
  looks.
- **Decision 84, a ban:** hides everything the player posted, replied and reacted, at once. Their posts
  show as removed by the moderator, and all of it stays on Jim's panel as the record. A banned player
  drops off both leaderboards.
- **Decision 85, deleting an account:** players stop seeing all of it at once, and the player drops off
  both leaderboards. Posts or replies that were reported or hidden stay on Jim's panel as the record.
  Everything else is deleted.
- **Decision 86, the net's own screen:** a Radio net button near the top of the Safehouse opens it and
  shows the same reply number as the tab. The Bonumark line moves from the Safehouse to the bottom of
  the net's screen. The Safehouse keeps its stash, board, second winds, Harlan's corner and intel.

### Decision 87 (Dec 6, 2026): the slur filter on the net, word by word

Jim picked A. Matching a post the way names are matched takes the spaces out of the whole post, so a
short listed term can show up across two ordinary words and refuse an innocent post. On the net:

- A space between two words is a break. Each word is checked on its own, with the separators inside it
  taken out and the number swaps undone, as before.
- A run of three or more single letters split by spaces or separators joins into one word first, so
  letters spaced out one at a time are still caught.
- `whole_word` terms work as they did.
- Player names keep their matching.

How it's built:

- WordFilter has a second method for posts and replies, `matchesPost()`. Names still use `matches()`,
  unchanged.
- A space is any space character or a line break. A dot, a hyphen or any other separator doesn't break
  a word, so "magic-attack" is one word and is checked with the hyphen out.
- A run's letters can be digits or the swap signs too, so "c 4 t" and "c @ t" join. Two single letters
  are no run.
- A term with a space in it matches the post's words in a row, each with its separators out and the
  swaps undone, so an extra space or a line break can't hide it. The decision didn't say, and checking
  each word alone would never match such a term, so this was chosen here. The list has none today.
- The cost: a term with a space put in part of the way through it now goes out. Reports, in prompt 3,
  catch what the filter misses.
- The tests build a filter in the test with harmless terms (WordFilterTest) and use the sample
  content's placeholder terms (NetTest): "magic attack" goes out, and "c a t", "c.a.t", "c4t" and
  "concat" are refused when the list holds "cat".

### Content: format 5

- **Ten dialogue files, the ones the prompt suggested:** dialogue/radio-net.json, reactions.json,
  titles.json, event-posts.json, reports.json, moderation.json, leaderboards.json, profile.json,
  settings.json and about.json. Each part of the batch is a set of named lines, which is what a dialogue
  file holds, so the format argued for no others. No new folder and no new key.
- **Lists named by the logic's ids.** A reaction, title, kind of event post or report reason has a list
  named by its id in config/net.php, with underscores for hyphens: `personal_info` for `personal-info`.
  The order they show in comes from config/net.php, not from the file.
- **The report reasons are six one-line lists, not one list of six.** That is how the format holds "a
  list that shows all its lines in order". Each reason needs its id anyway: prompt 3 stores a report's
  reason by id, so an old report keeps its reason when the lines are reworded or moved, and
  bin/content-check matches the ids both ways, as it does for the bounty jobs.
- **A title's name and its card line are two lists:** the name named by the title's id, and the card
  line by the id with `_card` after it. NetBook refuses a title id that ends in "-card", so no title's
  name can be another title's card line.
- **Settings:** each section's heading in a list named with `_heading` after the section, and its line
  in a list named by the section: title, event_posts, blocked, email_password, log_out and
  delete_account. The section ids are in ContentContract::SETTINGS_SECTIONS, since no game logic needs
  them.
- **One line a list,** except the event posts', which the game picks from. The game shows every other
  list as written: a button's word, a title, a reason or a line. A file holds only the lists the game
  reads, so a word never sits unseen.
- **New placeholders, each only in its own lists:** `{name}` in the event posts and the block lines,
  `{level}` in a level-up's, `{date}`, `{time}` and `{reason}` in the mute line, `{rank}`, `{total}` and
  `{value}` in your rank, the profile's eight, each only in its own line, and `{version}` in About's
  version line. Every other new list takes none. A line is filled once, in a single pass
  (Content\Lines::fill()), so a player named "{level}" shows as written.
- **The lines that say the net's numbers must say them:** too_long 280, too_fast 30 and day_limit 50,
  from the net section of config/balance.php (ContentContract::netNumberProblems()), the way the bounty
  jobs say their counts. A change to a number fails the content check until the line says it too.
- **Why this is the smallest change.** No file changed shape and the files hold nothing new: the rules
  are about which lists a file holds and what each may say. The format number went from 4 to 5, so a
  release refuses content it can't read instead of misreading it.
- **bin/content-check knows all of it:** every file and list, the ids both ways, one line a list, the
  placeholders and the numbers. docs/content-format.md has the details, and the content repo's
  FORMAT.md matches it.
- **content-sample/ has a placeholder for every new id and list,** with no batch words in it, and the
  code still runs on content-sample/ alone. ContentContractTest checks that the logic and
  content-sample/ name the same ids.

### The net logic by id

config/net.php records the net by id, with no words. NetBook reads and checks it, and Catalog loads it
with the other logic files, reporting every problem at once.

- **reactions:** ack, cheer and support, in the order posts show them.
- **titles:** bakalar (won the bakalar run), city-hall (won the city-hall run) and columbus (freed
  Columbus), each with its town, columbus. A title's run must be a run in config/story.php, and no two
  titles are earned by the same thing. A new town adds its own.
- **event_posts:** level-up (a win that crosses a level mark), bakalar-beaten (won the bakalar run) and
  columbus-freed (won the city-hall run, which frees Columbus: one post for both). One moment makes one
  post, and there must be a level-up kind.
- **report_reasons:** hate, harassment, sexual, personal-info, spam and other, in order.
- **link_domains:** the 28 top-level domains the link filter knows.

Stand-ins, so bin/content-check matches the ids now. Nothing shows them yet:

- **The titles,** recorded with what earns each. Prompt 2 awards them, shows them after names and on the
  profile, and adds the title picker.
- **The report reasons,** and the report and block lines. Prompt 3 builds report and block.
- **The moderation, leaderboards, settings and about lists,** and the profile's lines other than Follow
  and Following. Prompts 2 and 3 show them. The net shows About's Bonumark line now (decision 86).
- **The removed and hidden lines.** The net already shows each for a post with that status, and no
  release writes either status yet. Prompt 3 does.
- **The event posts setting,** stored and on for everyone. Prompt 3 puts the switch in Settings.

### The net's numbers

A new net section of config/balance.php, read through NetRules:

| Key | Value | What |
| --- | --- | --- |
| max_length | 280 | Characters in a post or reply, after trimming (decision 73) |
| wait_seconds | 30 | The wait after a post or reply before the next (decision 73) |
| per_day | 50 | Posts and replies a game day from 0400, counted together (decision 73) |
| page_size | 20 | Posts a page, on All, Following and a player's page. Chosen here. |

No other number changed. bin/simulate passes as before.

### The database

migrations/0020_create_net.sql:

- **net_posts:** every post and reply. parent_id is NULL for a post and the post's id for a reply.
  parent_player_id copies the post's player onto each reply, so the reply count is one indexed query.
  event, pick and level hold an event post. body is what the player sent, empty for an event post and
  once deleted. status is live or deleted now, and allows hidden and removed for prompt 3. form_id is
  the write form's one-time id, unique for each player.
- **net_reactions:** one row per player per post or reply, keyed on both, with the reaction's id.
- **net_follows:** follower and followed, one way, with a check that nobody follows themselves.
- **player_net:** one row a player, made the first time they use the net: seen_reply_id, the newest
  reply under their posts they've seen; event_posts, on by default; and limits_from, the moment the dev
  tools last cleared their limits, always NULL in production.
- **Indexes:** the All tab reads posts by id, newest first; a player's posts and the Following tab by
  (player_id, parent_id, id), with net_follows by its key; a post's replies by (parent_id, id); the
  limits by (player_id, created_at); the reply count by (parent_player_id, id).
- **A rollback keeps working.** The release before never reads the new tables. Deleting a player there
  cascades to their reactions, follows and net row, and leaves their posts and replies live with no
  player. This release shows a post with no player as the deleted line, words and all, and it takes no
  reaction or reply. Their words stay in the database, unseen. If that ever happens, this clears them:
  `UPDATE net_posts SET body = '', status = 'deleted', deleted_at = UTC_TIMESTAMP() WHERE player_id IS
  NULL AND status = 'live'`.
- **Deleting a player** (bin/player delete): their reactions and the reactions to their posts, their
  follows both ways and their net row are deleted and counted. Their posts and replies stay as the
  deleted line, with their words, their name and their event post data gone, so other players' replies
  keep their place. Prompt 3 keeps reported or hidden ones for the record (decision 85).

### Posts and replies

- **The text is cleaned first** (PostText): control characters out except line breaks and tabs, and the
  direction controls that can flip text (U+202A to U+202E and U+2066 to U+2069). Then it's composed
  (NFC) and its ends trimmed of spaces, blank lines and invisible format characters. Anything over 8 KB
  is too long before it's counted. Nothing else changes: no Markdown, no HTML.
- **The length** counts what a person sees as one character (grapheme_strlen), so an emoji with a skin
  tone, or a flag, counts as one. 280 emoji go out, and 281 don't. An empty box, or one with only
  spaces, is refused with the write box's line.
- **The order is the prompt's:** the gate, the length, the slur filter, the link filter, the day's limit,
  then the wait. A reply's post is checked after the gate: one that's missing, or a reply, is the 404
  page, and a deleted one gets the deleted line. Each refusal shows its line from radio-net.json
  (NetRefusal), changes nothing and doesn't count. The text goes back into the box through the session,
  so nothing typed is lost.
- **The slur filter** is filters/slurs.json through the same WordFilter names use, on the same key
  (lookalikes folded, capitals ignored), checked a word at a time (decision 87).
- **The one-time id:** each write form carries 32 random hex digits. A post or reply stores it, unique
  for its player, and a second send with the same id finds the first and sends nothing, so a double tap
  or a resent form posts once. It's checked before the gate and the limits, so the second tap never
  shows a limit line.
- **The limits** count rows: the day's from 0400 Eastern, through GameClock, and the wait from the last
  post or reply, across 0400 too. A deleted post keeps its row, so it counts. A refused post has no row,
  and event posts are left out by their kind, so neither counts.
- **Deleting your own** (decision 80): Delete, on your own live post or reply, opens a confirm screen
  with Delete and Keep it. The row stays with status deleted and its words gone, and its reactions are
  deleted. A deleted post keeps its replies, takes no new reply or reaction, and shows the deleted line
  in its place. A deleted reply stops counting toward reply alerts. Anyone else's is the 404 page.
- **The net never touches the game day.** It locks only the player's own row of player_net, so an open
  fight, event or run, or being out until 0400, closes nothing.

### The link filter (decision 79)

A post or reply reads as holding a web address, and doesn't go out, when it holds:

- a scheme: a word and "://", or "http:", "https:", "ftp:" or "mailto:" on its own. "data:", "file:"
  and "javascript:" count only with "://" after them, as Jim's review asked;
- "www." at the start of a word;
- a word, a dot and one of config/net.php's 28 top-level domains, with no letter or digit right after
  it: "example.com", "bit.ly/x", "news.example.co.uk", "someone@example.org";
- four numbers joined by dots, like "192.0.2.7".

Lookalikes fold first (NFKC), so full-width letters and dots, and the ideographic full stop, read as
their plain forms. Capitals don't matter.

These go out: "Columbus, Ind.", "St. Louis", "e.g.", "U.S.", "1.5 miles", "Mr. Smith said so.",
"Intel data: two trucks.", "On file: three names.", "i.e.", "a.m." and "p.m.", "14.30", "0.5", "1.2.3",
"12.06.2026", "Wait...", "Note:", "04:00", "No.1", "P.S." and "U.S.A.". The prompt's own example named
a character from the content repo, so the tests use "Mr. Smith" in its place. A space after a full stop ends the word, and a single letter or a number after a
dot is no domain. Domains that are everyday words, like "it", "is", "me", "be", "in", "us" and "so",
aren't on the list, so "We held it.It was close." goes out.

The one ordinary slip it catches is a missed space after a full stop right before a word on the list,
like "Good fight.gg" or "the net.Net". With the space, both go out.

### Reactions and follows

- **Reactions** (decisions 71 and 81): each tap is a form with the reaction and the one the page showed
  as yours. The first tap adds yours, a second on the same word takes it back, and another word moves
  it, so a player has one at most on each post or reply and each count is the players who reacted. When
  what the page showed is out of date, from a second tab or a double tap, nothing changes. A deleted
  post or reply shows no reactions and refuses one.
- **Follows:** one way, with no approval, from a player's page. The form carries whether the page showed
  Following, so a resent form changes nothing. Nobody follows themselves: their own page has no button,
  and the server refuses it.
- **Following** lists the posts of the players you follow, event posts included, newest first.

### Reply alerts (decision 78)

New replies are live replies by other players under your posts, with an id past
player_net.seen_reply_id. Your own replies don't count, and neither do reactions or follows. The count
is one query on the (parent_player_id, id) index, made once a page, when the tab bar or the Radio net
button asks for it (View::netAlerts()). Both show it as a number, "99+" past 99, with words for screen
readers.

Opening the net lists each post with new replies, the newest first, with how many, linked to the post's
page, then marks them seen. The mark moves to the newest reply it listed, never back, so a reply that
comes in while the page loads still counts next time.

### A player's page

/net/player/{id}: the name, Follow or Following, and their posts, event posts included, newest first, a
page at a time. Your own page has no Follow button. A name on the net links here. Prompt 2 builds it
into the service record.

### Event posts

- **What posts:** a win that crosses a level mark posts a level-up, with the level the banner shows. A
  win across two marks is one level-up, to the higher level, so it posts once. Winning the Bakalar run
  posts bakalar-beaten, and winning City Hall posts columbus-freed, one post for both.
- **Where:** inside the transaction of the win that earns it, after everything else the win locks: the
  day, the patrol, the run, the story, the board, then the net. Patrols posts a fight's level-up, and
  BossRuns the boss's last move's level-up and then the win.
- **How it's stored:** a row of net_posts with its kind in event, pick, a roll of the dice from 0 to
  2147483647, the new level for a level-up, and an empty body. Its words come from the content each
  time it shows: Content\Lines::pick() hashes the pick with the kind's id to choose a line from the
  kind's list, and Content\Lines::fill() puts in the player's name and the level, once. A reload shows
  the same line, and no words are stored.
- **Once:** a win happens once, so its post does too. A reload or a resent form is refused before the
  win. Replays from Harlan's corner, invasion night and its guided fight, and the dev tools that change
  levels, the story or the bosses never win anything, so they post nothing.
- **The setting:** player_net.event_posts, on by default. With it off, the game posts nothing for the
  player. Prompt 3 puts the switch in Settings.
- **No limits:** event posts don't count toward the limits, and they post before the first briefing too.
- **Like any post:** they take reactions and replies, and replies under them count toward their
  player's alerts. A player can delete their own.
- **Nothing from before:** event posts start with this release. Nothing earned before it posts.

### The screens

- /net, a post's page, a player's page and the delete page are scene cards on scene-safehouse, behind
  the night gate, with Safehouse marked on the tab bar. docs/design.md has each part.
- Every action is a form that posts with its CSRF token, then redirects back to the page it came from.
  The way back is checked (NetPaths::back()): only the net's own pages, so a form can't send a player
  anywhere else. Tabs and paging are links. It all works without JavaScript.
- Post text prints through `$view->postText()`: escaped, with its line breaks as `<br>`. Every other
  word goes through e().
- The Safehouse has the Radio net button under its status strip. The Safehouse never showed the Bonumark
  line, so nothing moved off it: the line is new at the bottom of the net.
- **Paging is by id:** a page is the newest posts older than the last one shown, newest first, with one
  more read to know there's another page. Ids follow the order sent, so a post that comes in while a
  player pages never shows a post twice. "Older posts" carries the last id, and "Newest posts" goes back
  to the top.

### Room for prompts 2 and 3

Built so they slot in without rework. None of it is built now.

- **Hidden and removed** (decisions 83 and 84): net_posts.status allows both. Posts::visible() already
  leaves hidden posts out for everyone but their author, who sees the words with the hidden line under
  them, and a removed post shows the removed line in its place. Prompt 3 only writes the status.
- **Blocks:** every list goes through Posts::visible(), the one place to add "not from a player I
  blocked". Net::follow() and Net::reply() are where a blocked player's follow and reply are refused.
- **Mutes** (decision 75): Net::mayPost() is the gate. A mute is a second check there and in
  Net::react(), with its own NetRefusal and the content's mute line, refused like the gate.
- **The event posts setting:** stored in player_net.event_posts, on by default, with
  Posts::setEventPosts() for the Settings switch.
- **Deleting an account** (decision 85): PlayerDeletion clears a player's posts in one statement. Prompt
  3 keeps reported or hidden ones for Jim's record.
- **Titles and the profile:** NetBook has the titles with what earns each, and a player's page is its own
  route and template, ready to grow into the service record.

### Borrowed from Bonumark Stream

From Bonumark Stream 0.8.7, on main, read for this prompt and rewritten for the game. Each piece carries
a comment naming its source file and version. Nothing is shared at run time: no shared code, database
or login.

| Here | Bonumark Stream 0.8.7 | What |
| --- | --- | --- |
| Posts::insert() | _bonumark_stream/app/comments.php, bms_create_comment() | One row a post or reply, with its parent and its player, stored as typed and escaped only when it shows |
| Posts::sentSince() | _bonumark_stream/app/comments.php, bms_comment_enforce_rate_limits() | The count for one player in a window, for the limits |
| Posts::replies() | _bonumark_stream/app/comments.php, bms_list_comments_for_slug() | A post's replies, oldest first, with each player's name joined in |
| Posts::all() | _bonumark_stream/app/stream-order.php, bms_stream_query_each() | The keyset seek: the rows after a cursor, in order, instead of an offset |
| Posts::byPlayer() | _bonumark_stream/app/profiles.php, bms_account_recent_stream_posts() | One player's posts, newest first, for their page |
| View::postText() | _bonumark_stream/app/views/default/templates/comments.php | nl2br(htmlspecialchars()): the text escaped first, then only its line breaks made markup |

The report tools come in prompt 3.

### The dev tools

At /dev/net, linked from /dev/tools, for admins, in development only, every use logged:

- **Post or reply as a player:** any player, a post, or a reply under a post by its id. It skips the gate
  and the limits. The length and the filters still apply.
- **Make an event post:** any kind for any player, whatever their setting. A level-up shows their level
  now. It earns nothing.
- **Clear a player's limits:** sets their limits_from to now, so the wait and the day's count start
  again. Their posts stay.
- **Fill the net:** 1 to 500 test posts, one a minute up to now, across every player in turn, for paging.
  They count toward their players' limits like any post.
- **Clear the net:** every post, reply and reaction, for everyone. Follows and settings stay, and every
  seen mark goes back to 0.

### Interface words in code

The content has the net's lines, the reactions, the event posts, Follow and Following on a player's page,
and the Bonumark line. The rest is plain interface wording in the templates and controllers:

- The net: "Radio net", "Safehouse", "Town", the tabs "All" and "Following", "Posts to show", "Older
  posts", "Newest posts", "Pages", "From the game", "Reply", "1 reply", "%d replies", "No replies yet",
  "Delete", "Reactions", and "Your post" and "Your reply", the boxes' names for screen readers.
- New replies: "New replies", "1 new reply" and "%d new replies", and ", 1 new reply" and ", %d new
  replies" after the Safehouse tab's name and on the Radio net button, for screen readers.
- Deleting: "Delete this post?" and "Delete this reply?", "Its words go for good. There is no editing: to
  fix a post, delete it and send it again." with reply for a reply, "Delete" and "Keep it".
- The dev page: "Radio net tools" with its headings, labels, help and messages, like "Posted as %s: post
  %d.", "Pick a player." and "Enter a number of posts from 1 to 500."

No screen needed a line the content doesn't have.

### Screens

On a phone, with content-sample/ and its placeholder lines, for a nurse at level 3 who has had her first
briefing, unless it says otherwise:

- docs/screenshots/net-safehouse-phone.png: the Safehouse, with the Radio net button under the status
  strip and 2 new replies on the button and the tab.
- docs/screenshots/net-phone.png: the net, with New replies first, the write box and All: her post with
  Delete, her reactions with their check marks, two event posts and a post from yesterday with its date,
  then the Bonumark line.
- docs/screenshots/net-desktop.png: the net at 1440 by 900.
- docs/screenshots/net-post-phone.png: her post's page, with its two replies, oldest first, and the reply
  box.
- docs/screenshots/net-player-phone.png: a player she follows: Following and his posts.
- docs/screenshots/net-refused-phone.png: a post with a link, refused with the link line and the text
  still in the box.
- docs/screenshots/net-delete-phone.png: "Delete this post?", with Delete and Keep it.
- docs/screenshots/net-deleted-phone.png: the post deleted: the deleted line in its place, its replies
  kept.
- docs/screenshots/net-before-briefing-phone.png: a farmer at level 2 before the first briefing, with the
  before-briefing line in the write box's place.
- docs/screenshots/dev-net-phone.png: the radio net's dev tools.

### Tests

- **Content** (ContentContractTest, ContentCheckCommandTest, NetBookTest): the logic names the ids the
  prompt gives, in order, and content-sample/ names the same; every new file and list is required, and
  each holds one line but the event posts'; a list the game doesn't read is an error; each new
  placeholder only in its own lists; the net's lines must say its numbers; config/net.php holds its five
  lists in order, and each kind of mistake is reported.
- **The text and the filters** (PostTextTest, LinkFilterTest, WordFilterTest): cleaning and trimming,
  line breaks kept, control and direction characters out; the length as a person counts it, emoji
  included; too long by length or by bytes; every kind of web address caught, lookalikes too; "data:",
  "file:" and "javascript:" only with "://"; 19 ordinary lines let through; and the slur filter on the
  net word by word, with harmless terms built in the test: "magic attack" goes out, and "c a t",
  "c.a.t", "c4t" and "concat" are refused. A term with a space matches words in a row, whole words
  match as before, and names keep their matching.
- **The database** (NetTest): the gate, refused before briefing 1 and open after; the checks in order;
  the length after trimming, and 280 emoji; the slur filter checking a word at a time, with the sample
  placeholder terms; the link filter's ordinary lines; one every 30 seconds and 50 a game day from
  0400, posts and replies together, deleted ones counted and refused ones not; clearing the limits; a
  double tap sends once; replies one level deep, oldest first, never under a reply or a post that's
  gone; reactions add, take back and move, one per player, and an out-of-date page changes nothing;
  deleted posts take none; follow and unfollow, never yourself; reply alerts count other players'
  replies until seen, and a deleted reply stops counting; delete only your own, replies kept and
  reactions gone; a hidden post shows only to its author; pages newest first with no post twice; the
  net never touches the game day; event posts before the first briefing, toward no limit, by the
  setting, and the dev tool's of any kind; deleting an account leaves the deleted line; and a post the
  release before leaves with no player shows it too.
- **Event posts in play** (PatrolsTest, BossRunsTest, PatrolFlowTest, RunFlowTest, StoryFlowTest): a
  level-up posts once with the new level; two marks post once, with the higher level; a win with no mark,
  a loss and the setting off post nothing; levels from before this release post nothing; the Bakalar win
  posts once, after its level-up; City Hall's win is one post; reloads, replays, the dev tools and
  invasion night post nothing.
- **Through whole requests** (NetFlowTest): before the first briefing a player reads, reacts and follows,
  then posts after it; each refusal shows its line and keeps the text; a reply's number shows on the tab
  and the button until the net is opened; deleting asks first, then shows the deleted line with the
  replies kept; paging, Following and a player's own page; player text escaped everywhere, and a name
  filled in once; every form carries the token, and a forged one changes nothing; the net is behind the
  night gate and for logged-in players only; the dev tools work, and exist only for admins in
  development; the screens use the real numbers.
- **The view** (ViewTest, NetPathsTest, GameClockTest, FlashTest): the tab's number, one query a page,
  "99+" and its words; postText escapes and keeps line breaks; the net's addresses and the way back; a
  post's time today and its date on other days, in game time.
- **Deleting a player** (PlayerCommandTest): their reactions, follows both ways and net row go, counted,
  and their posts stay as the deleted line.
- **bin/simulate** still passes. No balance number changed.

## Phase 5, prompt 1b: the new screens

Every screen a player sees has a new layout. Jim saw each one running beside the live game and passed
it, and this prompt put them all in. It's layout only: no new picture, no new word from the content, and
no change to a rule, a number, a price or the database. The content repo needed nothing.

The drawings came as 56 templates and their styles. 47 replaced a template the game had, and 9 are new.
Where an earlier section of this file says where something sits on a screen, this one replaces it. The
old scene card, its parts and its styles are still here, for the style guide and the dev tools. Prompt
1c takes them out.

### Decisions 88 to 100 (Dec 23 and 24, 2026)

- **Decisions 88 to 93** are about the pictures and when this work happens. Nothing in the game comes
  from them.
- **Decision 94 (Dec 23, 2026), the town:** what you can do comes before the voices.
- **Decision 95 (Dec 23, 2026), patrol and the fight:** the moves come right after the last round, and
  the whole log comes after them.
- **Decision 96 (Dec 24, 2026), the story cards, the briefings and the boss runs:** Next stays in one
  spot from card to card. In the guided fight the one move that's on is rust. When a boss warns the
  player, Attack stays rust, so the screen doesn't give the answer away.
- **Decision 97 (Dec 24, 2026), gear and the garage:** the garage has a row of links to its shelves.
  Town is rust there only when there's no upgrade the player can pay for.
- **Decision 98 (Dec 24, 2026), the aid station, the safehouse and the radio net:** the reply box comes
  right under the post, above its replies. Delete is at the top right, away from the reactions.
- **Decision 99 (Dec 24, 2026), the front door:** every page before login shows the town and one thing
  to do. The plain error page stays as it is.
- **Decision 100 (Dec 24, 2026), the rules for every screen:**
  - A phone, a small laptop and a desktop count the same. The desktop's layout starts at 60rem wide, and
    it's never a phone's column in the middle.
  - What you can do comes before what you read. The numbers a choice depends on stay above it.
  - On a phone the first thing you can do is on the first screen. When the screen is short, the picture
    gives way.
  - The screen's name is on its picture. There are no eyebrows. What one would say is a tag on the
    picture, or a badge in front of the first line.
  - Rust is what to do next, once a screen. Four screens can have more: the town when a boss is ready,
    the swap screen, the garage and the front page.
  - A button that's off is never rust, and it says why.
  - What a player presses over and over stays in one spot.
  - No page scrolls sideways, down to 320 pixels wide, and text turned up to double still works.

### How a screen is built

- **Four blocks,** in this order in the page: the picture with the screen's name on it (`.scr__view`),
  what you have and what you can do (`.scr__day`), what you read after that (`.scr__voices`) and the way
  out (`.scr__out`). A phone shows them one under the other. A desktop puts the picture and the voices on
  the left and the day on the right.
- **The kinds of screen,** each a class beside `.scr`:
  - Plain: the town, picking a risk, an event, a patrol's or a run's result, and leaving gear behind.
  - `scr--fight`: every fight, the patrol's, a run's and the guided one.
  - `scr--card`: a story card, and the error page. The words change and Next doesn't move.
  - `scr--shelf`: a screen of things to pick from. `.scr__side` holds who you are and what you have, and
    stays put on a desktop. `.scr__shelf` holds the list. The gear and swap screens, the garage, the net,
    a post with replies and a player's page.
  - `scr--aid`, `scr--house` and `scr--net`: the aid station's, the safehouse's and the net's own touches.
  - `scr--door`: every page before login, with `scr--pick` for the background and `scr--landing` for the
    front page.
- **The styles** are at the end of app.css, sections 22 and 23. Their order matters: some rules win only
  because they come later.
- **The controllers pass each part of a screen by itself.** A fight gets where it is (the risk, the run's
  fight or "Invasion night"), and the template adds the round. A result gets the risk and the enemy's
  name. No template takes a string apart. Nothing a player's screen uses is called a kicker any more.

### The shared parts

The drawings' town had its own copy of four parts. Each is one partial now, with an option where the
town's differs, and nothing on a screen moved:

- **A button** (partials/button.php), the same everywhere.
- **The picture** (partials/view.php). `plain` is the town's: no shade under the name, and its tags in
  the corners on their own.
- **A voice's panel** (partials/voice.php). `order` puts Harlan's current order over his line, and
  `buttons` puts what waits for the player under it.
- **The haul** (partials/haul.php): the supplies carried, Stash all and the supplies stashed, in one row.
  The town and the safehouse have it. `lead` makes Stash all rust, as in the safehouse.

The garage's rows for later levels are a partial too (partials/later.php). The town's three meters stay
in the town: they share a section with the player's name and the clock.

### A fight's moves hold still

- **The problem:** the moves sit under the last round, so longer words pushed them down, by up to 97
  pixels on a phone. A player pressing Attack over and over missed.
- **The landing spot:** the last round starts with an empty `<span id="last-round">`. The styles put it
  at the round's bottom edge, right over the moves. After a move the page goes to `#last-round`, so the
  moves end up in the same place however long the words are. It comes first in the round, so a screen
  reader starts with what just happened.
- **Where it lands:** on a phone, with room over the moves for both health bars and a usual round, and
  never more than half the screen, so Attack still shows with big text or with the phone on its side. A
  desktop stays at the top, and the last round keeps room for four lines, or five on a small laptop.
- **Every fight opens at its top,** so the player sees who it is first. Next in a boss run goes to /run.
  It used to go past the enemy's picture and name. Nothing uses `id="fight"` any more.
- **What still moves:** on a phone, only the first press. The fight opens at its top, so Attack moves
  once, to the spot it keeps from then on. On a desktop the moves shift in the longest rounds, and while
  City Hall's guard is in the fight, because its line sits over the health bars. That's expected.

### Big text on a phone

With the browser's text size doubled, the drawings ran up to 90 pixels off the side of a phone on some
screens. A few rules after their own big-text styles stop that: a column is never wider than the screen,
a panel's title and its speaker wrap, a long name breaks, and the words only a screen reader gets stay
inside a table that scrolls. They only apply under 19rem, so nothing moves at the normal text size.

### Interface words in code

The drawings add three, and change none:

- "Sell", the garage's link to that shelf. The other links use their shelves' names.
- "The shelves", the name of that row of links for screen readers.
- "Boss", after the fight and the round, for screen readers. On the picture it's a tag.

Two lines are split into parts: the town's name and background, and a fight's place and round.

### Tests

- **24 tests looked for the old markup.** Each now looks for the same word, number, button or link on the
  new screen. The safehouse's walk-in line used to come first. It now comes after what the player can do
  and how the stash works, and the test checks that order.
- **The rules for every page** (PageRules, run by the flow tests' browser on every page it opens, so the
  next prompts' screens are checked too): one h1 and no heading level skipped; no id twice, and every
  for, aria-labelledby and aria-describedby pointing to something on the page; one rust button, apart
  from the four screens; an off button never rust, with a note that says why; and no eyebrow. The dev
  tools and the style guide are left out until 1c. PageRulesTest breaks each rule on purpose.
- **A fight** (PatrolFlowTest, RunFlowTest, StoryFlowTest): where each move lands, the landing spot in a
  patrol's fight, a run's fight, the guided fight and its last page, and every fight opening at its top.
- **The front door** (AccountFlowTest): every page before login shows the town.
- **The palette** (PaletteTest): gold text on a raised panel, the tag on a drop's panel, 7.97:1.
