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
