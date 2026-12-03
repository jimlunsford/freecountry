# Phase 1, prompt 2 of 3: the dev site on the server

The build prompt for this step, saved word for word. The one change: the server's hostname is replaced by "the server".

---

You're setting up the Free Country dev site on the server. This is Phase 1, prompt 2 of 3. Read CLAUDE.md first. Its rules apply.

## Where things stand
- Prompt 1 built the skeleton in jimlunsford/freecountry (public) and jimlunsford/freecountry-content (private). Both are merged to main.
- The server is the server: Ubuntu 24.04, nginx, PHP 8.3 with php8.3-fpm as the default, PHP 8.4 also installed, MariaDB 10.11, Certbot, UFW, Fail2ban and VPS-wide Restic backups. It already runs about 19 sites. Composer isn't installed yet.
- Domain: freecountrygame.com. Jim owns it. No DNS records point at the server yet.
- Keep the server hostname, user names, paths and other server specifics out of the public repo. In public files, call it "the server."

## What this prompt delivers
1. dev.freecountrygame.com: the game from main, over HTTPS, in development mode.
2. freecountrygame.com and [www.freecountrygame.com](https://www.freecountrygame.com): a static holding page over HTTPS. www redirects to the bare domain.
3. A safe, repeatable deploy that pulls both repos, with a quick rollback.
4. The game's own database, config, logs and sessions, isolated from the other sites.
5. Backup coverage for the game's config and database, proven with a restore test.

## Locked decisions
- The game gets its own PHP 8.3 FPM pool, running as its own user, with its own socket. The pool sets FREECOUNTRY_CONFIG to the config file's path.
- Composer is installed from Ubuntu's own package. Deploys run it as the game's user, never as root, with --no-dev.
- The server pulls each repo with its own read-only deploy key. Showing Jim a key's public half is fine. The private half never leaves the server.
- The game gets its own MariaDB database and database user, with rights on that database only.
- Secrets (the database password and any app keys) are generated on the server and written straight into the config file. Never print, echo or paste them.
- The config file lives outside every web root and outside both code checkouts, readable only by the users that need it. It points the content path at the private repo's checkout.
- Sessions live in the game's own folder, and something cleans that folder. Choose the simplest reliable cleanup and say why.
- HSTS and static-file caching headers go in the nginx config. Start HSTS with a max-age of one week, without includeSubDomains or preload. It gets raised before launch.
- Only the front controller executes PHP. Hidden files, the config example and anything outside public/ are never served.
- The dev site is open to the public and to search engines: no password, no noindex. It runs in development mode, so the style guide shows. Because it's public, development mode must still never show visitors error details, stack traces or paths. Check this.
- Sign-up on dev will be invite-only. That's built in prompt 3. Don't build accounts here.
- The holding page on freecountrygame.com: the game's tactical poster style, the title FREE COUNTRY, the line "They took Columbus. Take it back.", "Coming soon", a link to the public repo (https://github.com/jimlunsford/freecountry), and a footer with "© Phoenix 2:33 LLC" linking to https://phoenix233.com and "A game by Jim Lunsford" linking to https://jimlunsford.com. Static HTML and CSS only, using the game's own fonts and colors, with no outside requests. It lives in the public repo and deploys with the game.

## How to work on the server
- Use Remote Desktop Commander. Confirm the hostname is the server before anything else. If it isn't, stop.
- Never run sudo yourself. When a step needs sudo, give Jim exactly one command at a time: what it does, the command, and what he should see. Wait for his result before the next one. When a group of related changes is safer as one self-checking script, show Jim the whole script before he runs it.
- Inspect before changing. Back up any file before you edit it, and keep a way to roll back every change.
- Follow the conventions the server already uses for its other PHP sites: users, folder layout, pool config, nginx layout, Certbot's webroot method and renewal, log rotation and the Restic backup setup. Match them unless there's a security reason not to, and say so when there is.
- Never chmod 777. Least privilege everywhere.
- Don't touch any other site, its config or its database.

## Step 1: inspect (read-only)
Learn how the server is set up. Pick an existing PHP site that's similar to this game and record:
- how it's laid out, and its nginx server block, FPM pool, user and group
- where its config and logs live
- how Certbot issues and renews its certificate
- how its logs rotate
- how Restic backs up site files and databases
Also record what UFW and Fail2ban allow, and the server's public IPv4 and IPv6 addresses.
Change nothing in this step.

## Step 2: the plan, then stop
Write a plan for Jim covering:
- The exact DNS records Jim must add at his registrar (A, plus AAAA if the server has IPv6) for freecountrygame.com, [www.freecountrygame.com](https://www.freecountrygame.com) and dev.freecountrygame.com.
- Users and groups, the folder layout, owners and permissions.
- The FPM pool settings.
- The nginx server blocks for all three names, including the HTTP-to-HTTPS redirect and every header.
- Certificates, and how renewal is proven.
- The database and its user.
- How the config file gets generated without exposing a secret.
- The session folder and its cleanup.
- The deploy: how it pulls both repos, installs with Composer, runs migrations, switches the live code without breaking requests in flight, and rolls back. Who runs it and how, without giving anyone more access than they need.
- Log rotation.
- Backup coverage and the restore test.
- Every sudo command Jim will run, in order, and what each one does.
- The repo changes: the holding page, the deploy script and any server example files, all free of server specifics.
Then stop. Jim will review the plan with his planning chat and tell you to go. Make no changes before he does.

## Step 3: build it, once Jim says go
Work through the plan. Repo changes go on a branch with one pull request. Don't merge it.
Once Jim adds the DNS records, confirm all three names resolve to the server before requesting certificates.

## Step 4: prove it
- https://dev.freecountrygame.com loads the front page, and /styleguide works.
- https://freecountrygame.com shows the holding page, and www redirects to it.
- HTTP redirects to HTTPS on all three names.
- The certificates are valid and served publicly, and a renewal dry run passes.
- The response headers are right: HSTS, the CSP and the other security headers.
- A forced error on dev shows visitors only a reference code, and the details land in the game's log.
- Hidden files, the config example and anything outside public/ return 404 or 403.
- The game connects to its database, and the migrations are applied.
- A deploy of main works end to end, and a rollback to the previous release works.
- The game's config and database are in the backups, and restoring the database into a scratch database succeeds. Drop the scratch database afterward.
- No other site changed. Spot-check two of them.

## Report
1. What's live, with the URLs.
2. Every change on the server, file by file, with where its backup is.
3. The sudo commands Jim ran.
4. Decisions you made, and why.
5. The pull request link and the CI result.
6. How Jim deploys and rolls back, in plain steps.
7. Anything left for Jim to do.
8. Open questions.

Also, two doc fixes in this prompt's pull request:
1. docs/build-plan.md, Phase 1, says the dev site has a password. That changed. The dev site is open to the public and to search engines, with invite-only sign-up. Fix that line.
2. CLAUDE.md says Claude Code never merges. Replace that rule with this: Claude Code doesn't merge on its own. When Jim says the review passed, Claude Code merges with a merge commit, pinned to the reviewed commit, and confirms main is green.
