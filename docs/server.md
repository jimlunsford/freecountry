# The server

How Free Country runs on the server, how a deploy works and how to undo one.

Names in this file are examples: `fcgame` for the run user, `fcgame-deploy` for the deploy user,
`/srv/fcgame` for the site folder. The server uses its own names. They are in its settings file,
`/etc/freecountry-deploy/dev.conf`, which never goes in this repo. The example server files are in
[deploy/examples/](../deploy/examples/).

## What runs where

| Address | What it serves |
| --- | --- |
| https://dev.freecountrygame.com | The game from main, in development mode. Public and open to search engines. |
| https://freecountrygame.com | The holding page until launch. Static files only, no PHP. |
| https://www.freecountrygame.com | Sends visitors to the bare domain. |

Plain HTTP on all three names sends visitors to HTTPS. Both certificates renew on their own through
the server's certbot timer.

The game has its own PHP-FPM pool, its own MariaDB database and user, its own config, logs and
sessions. Nothing is shared with the other sites on the server.

## Two users

- **The run user** (`fcgame`) runs the PHP pool and the migrations. It reads the code and the config. It
  writes only its sessions, temp files and logs. It can't change its own code, and it holds no keys.
- **The deploy user** (`fcgame-deploy`) owns the code, holds the two read-only deploy keys, and runs git
  and Composer. It can't read the config, so it never sees the database password.

nginx reads only public/, which is the one part of a release open to everyone.

## Folders

```
/srv/fcgame/                          The site folder.
  repos/freecountry.git               Bare copies of both repos, fetched with the deploy keys.
  repos/freecountry-content.git
  releases/<time>-<game>-<content>/   One folder per deploy. Never changed after it is built.
    public/                           The web root.
    content/                          The private content, exported from its repo.
    REVISION                          Both commits, the refs, when and by whom.
  current -> releases/<id>            The live release.

/etc/fcgame/config.php                The real config. Readable by the run user only.
/etc/fcgame/config.php.bak-<time>     The config as it was before each change by a script.
/etc/freecountry-deploy/dev.conf      The deploy settings. No secrets.
/usr/local/sbin/freecountry-deploy    The deploy script, installed from deploy/.
/usr/local/sbin/freecountry-mail-setup  Sets the SMTP login and key, installed from deploy/.
/var/lib/fcgame/sessions/             Sessions. Cleaned daily by systemd-tmpfiles.
/var/log/fcgame/                      The game's log and PHP's error log.
/var/backups/fcgame/                  A database dump from before each migration. The newest 10.
```

The config's `content.path` is `content`, a path inside the release. So code and content always come
from the same deploy, and a rollback brings back the matching content too.

## Deploy

```bash
sudo freecountry-deploy dev
```

This builds main. To try a branch on dev before it is merged:

```bash
sudo freecountry-deploy dev --ref <branch>
```

The script stops at the first problem. In order, it:

1. Checks the settings file and both users, and takes a lock so two deploys can't overlap.
2. Fetches both repos and turns the refs into commits.
3. Exports both commits into a new release folder with `git archive`. No .git folder is ever copied.
4. Installs the runtime packages and builds the autoloader with Composer (`--no-dev`). The one runtime
   package is PHPMailer. Composer downloads it from GitHub the first time and keeps it in the deploy
   user's cache after that.
5. Checks the content with `bin/content-check`. The content repo has no CI, so this is its gate. It
   checks the format and everything the new release's code reads, so content missing a file, a line
   list or an event the code expects stops the deploy.
6. Sets the file permissions.
7. If a migration is pending, dumps the database first, then runs `bin/migrate` as the run user.
8. Switches `current` to the new release with one atomic rename.
9. Checks that the dev site answers 200. If it doesn't, it switches back and stops with an error.
10. Removes releases older than the newest 5. The live one and the one before it are always kept.

It ends with `DEPLOYED <release id>`. Each deploy and rollback also writes one line to the system
journal, tagged `freecountry-deploy`.

Requests in flight don't break. nginx resolves `current` once at the start of each request, so every
request runs entirely inside one release. OPcache keys files by their real path, so no PHP reload is
needed.

## Rollback

```bash
sudo freecountry-deploy dev rollback
```

Points `current` back at the previous release in about a second, then runs the health check. To pick a
release, list them and name one:

```bash
sudo freecountry-deploy dev status
```

```bash
sudo freecountry-deploy dev rollback <release id>
```

## The migration rule

Migrations only go forward. Every migration must keep working with the previous release's code: add
tables and columns, and don't drop or rename them in the same release. Drop the old column in a later
release, once nothing reads it. Then a code rollback is always safe.

To undo what a migration did to the data, restore the dump the deploy took just before it. Roll the
code back first, then:

```bash
sudo sh -c 'gunzip -c "$1" | mariadb "$2"' sh /var/backups/fcgame/fcgame-before-<release id>.sql.gz fcgame
```

The dump holds the whole database as it was before that release's migrations. Anything players did
after the deploy is lost, so this is for the dev site or a real emergency.

## Updating the deploy script

The script runs as root, so it never updates itself. When a pull request changes
deploy/freecountry-deploy, deploy it, then install the new copy from the live release:

```bash
sudo install -o root -g root -m 0755 /srv/fcgame/current/deploy/freecountry-deploy /usr/local/sbin/freecountry-deploy
```

deploy/freecountry-mail-setup installs the same way, into the same folder.

## Config changes

Change the config before deploying the code that reads a new key. The game ignores keys it doesn't
know, so the release that's live keeps running, and a rollback past the change still starts.

Releases from before Phase 1, prompt 3 refuse keys they don't know. So when Phase 1, prompt 3 first
reached the dev site, the dev site showed its error page for the minute between the mail settings and
the deploy. Rolling back to one of those releases needs the config backup put back too:

```bash
sudo install -o fcgame -g fcgame -m 0600 /etc/fcgame/config.php.bak-<time> /etc/fcgame/config.php
```

Config changes go through a script that backs up the config first. Never paste a secret into a
command line or a chat. Secrets are typed into a script that reads them hidden.

## Email

The game sends email through Brevo's SMTP relay (smtp-relay.brevo.com, port 465, encrypted from the
first byte). Emails come from `Free Country <noreply@freecountrygame.com>`, with Reply-To
support@freecountrygame.com. freecountrygame.com is authenticated in Brevo, so its DNS records sign the
mail.

The SMTP login and key live only in the config, under `mail.smtp`. To set them, or to change the key:

```bash
sudo freecountry-mail-setup dev
```

It asks for the login (shown) and the key (hidden, so paste it and press Enter). It checks them against
Brevo first, so a wrong key changes nothing. Then it backs up the config, writes the mail settings
with every other value kept, reads the result back, and checks the database login and the SMTP login
from the saved file. The key is never printed, never on a command line and never in the environment.
It also adds `app.url` from the deploy settings' `HEALTH_URL` if the config has none: links in emails
start with it.

Emails are sent after the page is out. When one fails, the game's log says "An email could not be
sent." with the subject and the reason, never the address.

`mail.transport` "log" writes each email to the game's log instead of sending it. It's for tests and
local runs. Production refuses it.

## Invite codes, admins and deleting a player

Sign-up needs an invite code. The commands run as the run user, the only user that can read the
config:

```bash
sudo -u fcgame env FREECOUNTRY_CONFIG=/etc/fcgame/config.php php /srv/fcgame/current/bin/invite create
```

That makes one code. `create 5` makes five, and `--note "for Sam"` keeps a note with them. Each code
works once and expires after 30 days. Codes are stored only as hashes, so copy them when they are
shown. To see every code with its status (unused, used or expired), who used it and when:

```bash
sudo -u fcgame env FREECOUNTRY_CONFIG=/etc/fcgame/config.php php /srv/fcgame/current/bin/invite list
```

To mark an account as admin, by its email (`revoke` undoes it):

```bash
sudo -u fcgame env FREECOUNTRY_CONFIG=/etc/fcgame/config.php php /srv/fcgame/current/bin/admin grant player@example.com
```

On the dev site, admins get the dev tools at /dev/tools. In production admin does nothing yet: the dev
tools don't exist there.

To delete a player, by their email:

```bash
cd / && sudo -u fcgame env FREECOUNTRY_CONFIG=/etc/fcgame/config.php php /srv/fcgame/current/bin/player delete player@example.com
```

It shows the player it found (id, name, email, when they joined and last logged in, whether the email
is confirmed and whether they are an admin) and asks you to type yes. Anything else deletes nothing.
Then, in one transaction, it deletes the player, their email links (used ones too), their remember-me
tokens, every login attempt made with their email and the rate-limit counts kept against their email.
The invite code they used stays spent, and `bin/invite list` shows it as "(account deleted)". Counts
kept only per network stay until they age out. The game's log records the player's id and what was
removed, never the email address. There is no undo except restoring a database backup. Starting from
`cd /` keeps the run user out of a folder it can't read.

## Logs

- The game's log: `/var/log/fcgame/freecountry.log`. Each error has the reference code the player saw.
  Reading it needs sudo:

  ```bash
  sudo grep -F <reference> /var/log/fcgame/freecountry.log
  ```

- PHP's own errors, before the game's log is set up: `/var/log/fcgame/php-error.log`.
- nginx logs per site in /var/log/nginx/. Access logs leave out query strings, so tokens in links never
  land in a log.

The game doesn't write passwords, tokens, SMTP keys or email addresses to its log. The one exception
is `mail.transport` "log", which writes each email to the log in full, address and links included.
That is its job, so production refuses it. Login failures and rate limits are stored in the database
only as hashes of the email and the network.

The game's logs rotate weekly, 12 kept, or sooner past 10 MB.

## Proving the error page

The style guide on dev can show a "Force a test error" button. It is off by default. To prove the
error page on the public site:

1. Set `'test_error_button' => true` under `app` in the config.
2. Open /styleguide and press the button. The page shows "Signal lost" and a reference code only.
3. Find the details in the game's log with that reference.
4. Set it back to `false`. The button and its address are gone again.

Production refuses the setting.

## Backups

The server's nightly backup covers the config, the code, the deploy settings and scripts, and the
database. A restore of the database into a scratch database was tested when the dev site was set up.

Two things stay out of the nightly backup on purpose:

- The pre-migration dumps in /var/backups/fcgame/. The nightly job dumps the live database itself, so
  they would only be a second copy of player data.
- The deploy keys in the deploy user's home. A lost key is replaced in a minute: make a new one and add
  it to the repo on GitHub as a read-only deploy key. A copy in a backup is one more place it could leak
  from.

## Headers and caching

nginx sends the same security headers as the game on everything it serves itself, plus HSTS. The game
sends its own on every page, and nginx adds only HSTS there. A test keeps
[deploy/examples/nginx/freecountry-headers.conf](../deploy/examples/nginx/freecountry-headers.conf)
equal to `SecurityHeaders::all()`.

| What | Cache-Control |
| --- | --- |
| Game pages | `no-store`, sent by PHP |
| Assets with `?v=` | `public, max-age=31536000, immutable` |
| Assets without `?v=` (fonts and art named in CSS) | `public, max-age=604800` |
| The holding page and other static files | `no-cache` |

HSTS is `max-age=604800` (one week), with no includeSubDomains and no preload.

## Rate limits

nginx limits POSTs to the account forms (/enlist, /login, /logout, /check-email, /verify, /forgot and
/reset) to 20 a minute per address, with a burst of 20. Past that it answers 429 before PHP does any
work. A person never meets it. GETs don't count. The limit lives only in the game's own nginx files:
the zone in [freecountry.conf](../deploy/examples/nginx/freecountry.conf), the location in
[dev-site.conf](../deploy/examples/nginx/dev-site.conf).

Behind it, the game keeps its own limits:

| What | Limit |
| --- | --- |
| Wrong passwords | 5 free per account from one network, 20 free per network, then a delay that doubles from 1 second to 15 minutes. No hard lockout. |
| Wrong invite codes | 10 an hour per network. |
| Verification emails | 1 a minute and 5 a day per account. |
| Reset emails | 3 an hour per address, and 10 requests an hour per network. |
| "You already have an account" notes | 3 a day per address. |
