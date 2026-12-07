# Free Country

[![CI](https://github.com/jimlunsford/freecountry/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/jimlunsford/freecountry/actions/workflows/ci.yml)

Free Country is a free-to-play browser game built for phones. A coalition has invaded the United
States. You are a local in Columbus, Indiana, who joins the resistance. Each day you patrol, fight,
level up and work toward freeing the town. The game day resets once, at 0400 Eastern.

It follows the tradition of Legend of the Green Dragon: short daily turns, a story told in text, and a
town you come back to every day.

**Status: in development.** Phase 1 (Foundation), Phase 2 (Core loop), Phase 3 (Gear and growth)
and Phase 4 (Story) are done. The game isn't open to players yet. The dev site has the landing page,
invite-only sign-up, login and password reset, the core loop (the town, patrols and fights, the aid
station, natural healing and the stash), gear and growth (levels to 10, weapons, armor and kit, drops,
and Dutch's shop), and the story: invasion night, Harlan's briefings, the story events, the safehouse
board's bounties, the second wind, the two boss runs and freed Columbus. Phase 4 was done Dec 6, 2026,
in pull requests #13, #14, #15 and #16, with #6 and #7 in the content repo. Phase 5, Social, is in
progress: the radio net, where players post, reply, react and follow, is built.
The game will live at [freecountrygame.com](https://freecountrygame.com). The work in progress runs at
[dev.freecountrygame.com](https://dev.freecountrygame.com).

## How it's built

Jim Lunsford designs and directs the game. Claude Code writes the code under his direction, and Jim
tests every phase.

Jim plans each step in a separate chat and hands Claude Code one prompt at a time. Each prompt becomes
one pull request. Jim reviews it and tests it. When he says the review passed, Claude Code merges it
with a merge commit. The prompts are saved in
[docs/prompts/](docs/prompts/), and the rules every build session follows are in [CLAUDE.md](CLAUDE.md).

A few pieces come from [Bonumark Stream](https://github.com/jimlunsford/bonumarkstream), Jim's own
microblog software, rewritten for the game: the login throttle, the network key the rate limits use,
and the radio net's posts, replies, paging and escaping. Each carries a comment naming its source file
and version, and [docs/decisions.md](docs/decisions.md) lists them. Nothing is shared at run time.

## The stack, and why

- **Plain PHP 8.3 and MariaDB.** No framework. The game is small and meant to run for years. Plain PHP
  keeps every request easy to follow, quick to serve and cheap to host.
- **Composer for a few proven libraries.** Today that is PHPMailer for email, plus the test and
  analysis tools.
- **A self-managed VPS** running nginx, PHP-FPM and MariaDB. Full control over the server, the cost
  and the players' data.
- **Plain CSS and a little plain JavaScript.** No build step. Fonts and art are self-hosted, so pages
  make no requests to other servers.
- **Strict checks.** PHPStan at its strictest level and PHPUnit run on every push.

## Two repos

- **jimlunsford/freecountry** (this one, public): the game code.
- **jimlunsford/freecountry-content** (private): the story, dialogue, events and the slur filter list.

The writing is the heart of the game and stays private until players reach it. A slur filter list
should never sit in public view. Splitting the repos lets the code be open while the writing stays
private.

This repo carries [content-sample/](content-sample/): placeholder content in the same format as the
real thing, so the game runs for anyone who clones it. The format is in
[docs/content-format.md](docs/content-format.md).

## Run it locally

You need PHP 8.3 or newer with the pdo_mysql, intl, curl and mbstring extensions, and Composer.
MariaDB 10.11 is needed for accounts, migrations and the database tests. The landing page and the
style guide run without a database.

1. Install the tools:

   ```bash
   composer install
   ```

2. Make a config file outside the project folder. The game refuses a config file inside it, so a real
   password can never end up in git:

   ```bash
   mkdir -p "$HOME/freecountry-local"
   cp config/config.example.php "$HOME/freecountry-local/config.php"
   ```

   The example works as it is for a first look. It uses the sample content and writes its log next to
   the config file. Its `mail.transport` is `log`, so emails are written to that log instead of sent.

3. Start the game:

   ```bash
   FREECOUNTRY_CONFIG="$HOME/freecountry-local/config.php" bin/serve
   ```

   Open http://127.0.0.1:8000. The style guide, with every interface component, is at
   http://127.0.0.1:8000/styleguide.

4. With a database: create a MariaDB database and a user for it, put them in your config file, then
   apply the migrations:

   ```bash
   FREECOUNTRY_CONFIG="$HOME/freecountry-local/config.php" bin/migrate
   ```

5. To sign up, make an invite code:

   ```bash
   FREECOUNTRY_CONFIG="$HOME/freecountry-local/config.php" bin/invite create
   ```

   Enlist with it at http://127.0.0.1:8000/enlist. The link to confirm your email is in the log.

6. For the dev tools at http://127.0.0.1:8000/dev/tools, which jump your game day to the next 0400, set
   health, supplies, your stash, patrols and level, let time pass for natural healing, give you any gear,
   make your next win drop gear and empty your pack, make yourself an admin:

   ```bash
   FREECOUNTRY_CONFIG="$HOME/freecountry-local/config.php" bin/admin grant you@example.com
   ```

## Checks

```bash
composer check
```

This runs PHP lint, PHPStan and PHPUnit, the same checks CI runs. The database tests need a MariaDB
database whose name ends in `_test`, set in `FC_TEST_DB_HOST`, `FC_TEST_DB_PORT`, `FC_TEST_DB_NAME`,
`FC_TEST_DB_USER` and `FC_TEST_DB_PASSWORD`. Without them, those tests are skipped on your machine. On
CI they always run.

## Balance

```bash
bin/simulate
```

This plays thousands of fights and days with the numbers in config/balance.php and prints the results
and the balance targets as Markdown tables. It exits 1 when a target misses. `bin/simulate --help`
lists its options. The latest results are in [docs/decisions.md](docs/decisions.md).

## What's where

| Folder | What it holds |
| --- | --- |
| `public/` | The web root: the front controller, CSS, JavaScript, fonts and art. |
| `src/` | The application code. |
| `templates/` | Plain PHP templates, including the scene card every screen is built on. |
| `config/` | The config example, the balance file with every game number, the routes, and the game logic by id: the enemies, what each event choice does and the gear. |
| `migrations/` | Numbered SQL files for the database. |
| `bin/` | Command-line scripts: `serve`, `migrate`, `content-check`, `lint`, `invite`, `admin`, `player` and `simulate`. |
| `resources/` | Data the code reads that isn't content, like the hashed list of common passwords. |
| `deploy/` | The server's deploy script and examples of the server files. See [docs/server.md](docs/server.md). |
| `content-sample/` | Placeholder content in the real format, with a file for every id the game reads. |
| `tests/` | PHPUnit tests. |
| `docs/` | The [build plan](docs/build-plan.md), [decisions](docs/decisions.md), [design](docs/design.md), [content format](docs/content-format.md) and [server](docs/server.md). |

## Credits

Free Country is a [Phoenix 2:33 LLC](https://phoenix233.com) game by
[Jim Lunsford](https://jimlunsford.com).

Fonts: Barlow, Barlow Condensed and JetBrains Mono, under the SIL Open Font License 1.1. Each
license is in its folder under [public/assets/fonts/](public/assets/fonts/).

The common password list comes from zxcvbn, under the MIT License. It is stored only as hashes, with
its license, in [resources/common-passwords/](resources/common-passwords/).

## Copyright

Copyright 2026 Phoenix 2:33 LLC. All rights reserved.

The code is public so anyone can read it. It is not open source: no license is granted to copy,
change or reuse it.
