# Phase 1, prompt 1 of 3: repos and skeleton

The build prompt for this step, saved word for word. The one change: the server's hostname is replaced by "the server".

---

You're building the foundation of Free Country, a daily-turn browser game. This is Phase 1, prompt 1 of 3: repos and skeleton. No game features yet. No server changes.

## The game in brief
Free Country is a free-to-play, phone-first browser game in the tradition of Legend of the Green Dragon (LoGD). A coalition has invaded the United States. The player is a local in Columbus, Indiana, who joins the resistance. Each day they patrol, fight, level up and work toward freeing the town. One daily reset at 0400 Eastern. It's a Phoenix 2:33 LLC game made by Jim Lunsford (https://jimlunsford.com). Domain: freecountrygame.com. Dev site: dev.freecountrygame.com.

## How we work
- Jim directs the build from a separate planning chat. You build. Jim tests and merges.
- Work on a branch and open one pull request for this prompt with a clear description. Don't merge it.
- No placeholders for Jim to fill in. If you need a value, decide it or generate it, and say what you chose.
- End with the report described at the bottom.

## The repos
- jimlunsford/freecountry (public): the game code. Anyone can read it, including people who might hire Jim. Keep it clean and well documented.
- jimlunsford/freecountry-content (private): the story, dialogue, events and the slur filter list. Nothing from it may ever be copied into the public repo.
Both should be attached to this session. If the content repo isn't, try to add it. If you can't, do the public repo work and list the content repo steps in your report.

## Step 0: check the server, read-only
If Remote Desktop Commander tools are available:
1. Confirm the hostname is the server. If it isn't, stop and report.
2. Record the PHP version and loaded extensions, the MariaDB version, and whether Composer is installed.
3. Change nothing. No sudo. No writes.
Target that PHP version everywhere (composer.json, CI). If the tools aren't available, target PHP 8.3 and flag it in the report.
Keep the server hostname out of the public repo. In public files, call it "the server."

## Step 1: the rules file
Create CLAUDE.md at the root of the public repo. Every future session reads it first. It must hold these rules:
- Plain PHP and MariaDB. No framework. Composer only for a few proven libraries. vendor/ is never committed.
- Every game number (patrols per day, damage, healing, prices, XP) lives in one balance file. No magic numbers in code.
- Every image loads by name from one art folder through one helper, so swapping art is a file swap.
- Output escaped everywhere. Prepared statements only. CSRF protection on every form. Secure session cookies.
- Secrets never go in either repo. The real config file lives outside the repo on the server. The repo carries only a config example with no secrets.
- Story text, dialogue, events and the slur filter list live only in the private content repo. The public repo carries only sample content with placeholder lines, in the same format.
- Any code borrowed from Bonumark Stream (github.com/jimlunsford/bonumarkstream) gets a comment naming the source file and version.
- The game uses the 24-hour clock everywhere (0400, not 4 a.m.). Game time zone: America/New_York. The daily reset is 0400 Eastern.
- Phone first. Story text at least 16 px. Tap targets at least 44 px. Text scales with phone settings. Respect prefers-reduced-motion. Color is never the only signal.
- Tests cover logins and passwords, the 0400 reset, combat math and the economy. Tests run on every push.
- Server work: confirm the server's hostname first (Jim's prompts name it). Inspect before changing. Keep a way to roll back. Never chmod 777. Never run sudo yourself: give Jim one sudo command at a time and wait for his result. Secrets are generated on the server and never printed or pasted into chat.
- Docs and the README are written plainly: direct, short sentences, no em dashes.
- Every prompt ends with a report: what changed, how to test, anything Jim must run, what's next.
- Keep docs/decisions.md current whenever a technical decision is made.

## Step 2: the skeleton
Build a small, clean structure. Suggested layout (change it only for a good reason, and say why):
- public/ : the web root. index.php front controller, assets/ (css, fonts, art)
- src/ : application code
- config/ : config loader and config.example.php
- migrations/ : numbered SQL migrations
- bin/ : CLI scripts (migrate now, the 0400 reset later)
- tests/
- content-sample/ : placeholder content in the real content format
- docs/
Build:
- A front controller and a small router.
- A config loader that reads the real config from a path outside the repo, set by an environment variable. config.example.php documents every key.
- A PDO database layer for MariaDB, prepared statements only.
- A migration runner (bin/migrate) that tracks applied migrations in a table. One first migration that creates only that tracking table.
- Session setup with secure cookie flags, a CSRF token helper and an output escaping helper.
- Security headers: a strict Content-Security-Policy that allows only the site's own scripts, styles, fonts and images, plus frame-ancestors none, nosniff and a referrer policy.
- Error logging to a file outside the web root. Players never see errors.
- A content loader that reads content files from a configured path, defaulting to content-sample/. Use a format that's easy to edit by hand (JSON is fine) and document it.
- The balance file with a few clearly named starter entries, and its loader. Real numbers come in Phase 2.

## Step 3: the base of the look
The interface is a gritty, modern tactical HUD, not an old text game. Build the base now so every later screen is born in it:
- Three free, open-licensed fonts, self-hosted, with no requests to outside servers: Barlow Condensed for headings and buttons, Barlow for story text, JetBrains Mono for numbers, timestamps and the combat log. Include their license files. If you can't download them in this session, wire the CSS with system fallbacks and list the exact files and official sources in your report.
- Color roles as CSS variables: near-black olive background, smoke-white text, rust for the main action, red for threats and damage, olive for the player and health, muted gold for loot. Every text pairing passes WCAG AA contrast. List the checked pairs in docs/.
- Square edges. Monospace readouts. Segmented bars.
- The scene card layout: art at the top, framed like a scope or drone feed with corner brackets; story text in the middle; two to four big action buttons at the bottom, where the thumb lands.
- The bottom tab bar for logged-in screens: Town, Patrol, Gear, Safehouse, Map. Map shows as not yet available.
- Tap feedback: buttons press in instantly.
- An art helper that loads an SVG by name from public/assets/art/, with a few simple placeholder SVGs.
- A dev-only style guide page showing every component. It must not exist when the app runs in production mode.
No JavaScript framework. Plain CSS, and a little plain JavaScript only where needed.
If you can, run the app in this session and attach screenshots of the style guide at phone and desktop widths to the pull request.

## Step 4: tests and CI
- PHPUnit tests for the config loader, the escaping helper, CSRF, the router and the migration runner.
- PHPStan at the strictest level the code passes cleanly, aiming for level 6 or higher.
- A GitHub Actions workflow on every push and pull request: PHP lint, PHPStan and PHPUnit, with MariaDB as a service for the database tests. Standard GitHub-hosted runners only.
- A passing-tests badge in the README.
Run everything here before you open the pull request.

## Step 5: README and docs
README.md, written plainly for anyone who finds the repo, including people who might hire Jim:
- What Free Country is, in a few lines. Status: in development.
- How it's built: Jim Lunsford designs and directs the game. Claude Code writes the code under his direction, and Jim tests every phase. Say this plainly.
- The stack and why: plain PHP and MariaDB, no framework, on a self-managed VPS.
- How the repos are split (public code, private content) and why.
- How to run it locally with the sample content.
- Credits: a Phoenix 2:33 LLC game (https://phoenix233.com) by Jim Lunsford (https://jimlunsford.com).
- Copyright: all rights reserved, Phoenix 2:33 LLC. No open-source license. Don't add a LICENSE file.
docs/:
- docs/build-plan.md: the six phases in brief (Foundation, Core loop, Gear and growth, Story, Social, Polish) and what each one builds.
- docs/decisions.md: the technical decisions so far, each with one line on why: plain PHP and MariaDB with no framework; Composer for a few libraries; two repos, public code and private content; GitHub Actions on the public repo only; Brevo for email; freecountrygame.com with dev.freecountrygame.com; one balance file; art loaded by name; self-hosted fonts; secrets only on the server. Add anything you decide in this prompt.
- docs/prompts/phase-1-prompt-1.md: this prompt, word for word, except the server hostname becomes "the server."
.gitignore: vendor/, any real config, logs, local content paths, editor files.

## Step 6: the content repo
In jimlunsford/freecountry-content:
- A README explaining that it's private and what lives here.
- The same folder structure and format as content-sample/, with the format documented.
- An empty slur list file in the right format. Jim fills it in later. Don't write any slurs.
- No Actions workflows.

## Report
End with:
1. What you built, as a short list.
2. The server facts from step 0, or what you assumed.
3. Anything you decided that wasn't specified, and why.
4. The pull request link and the CI result.
5. How Jim can check the work.
6. Anything Jim needs to do.
7. Open questions.
