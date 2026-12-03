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
/etc/freecountry-deploy/dev.conf      The deploy settings. No secrets.
/usr/local/sbin/freecountry-deploy    The deploy script, installed from deploy/.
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
4. Builds the autoloader with Composer (`--no-dev`). The game has no runtime packages, so this needs no
   network.
5. Checks the content with `bin/content-check`. The content repo has no CI, so this is its gate.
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

## Logs

- The game's log: `/var/log/fcgame/freecountry.log`. Each error has the reference code the player saw.
  Reading it needs sudo:

  ```bash
  sudo grep -F <reference> /var/log/fcgame/freecountry.log
  ```

- PHP's own errors, before the game's log is set up: `/var/log/fcgame/php-error.log`.
- nginx logs per site in /var/log/nginx/. Access logs leave out query strings, so tokens in links never
  land in a log.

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

The server's nightly backup covers the config, the code, the deploy settings and script, and the
database. A restore of the database into a scratch database was tested when the dev site was set up.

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
