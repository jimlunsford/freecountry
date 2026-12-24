# Free Country: rules for every session

Read this file first, every time. Then read docs/decisions.md and docs/build-plan.md.

Free Country is a free-to-play, phone-first browser game in the tradition of Legend of the Green Dragon.
A coalition has invaded the United States. The player is a local in Columbus, Indiana, who joins the
resistance. One daily reset at 0400 Eastern. It's a Phoenix 2:33 LLC Project by Jim Lunsford.
Jim holds the copyright: every notice and credit line follows jimlunsford/hq's STANDARD.md, Copyright Notices.
Live site: freecountrygame.com. Dev site: dev.freecountrygame.com.

Jim directs the build from a separate planning chat. Claude Code builds. Jim tests and reviews.

Phases 1 to 4 are done. Phase 4 (Story) was done Dec 6, 2026, in pull requests #13, #14, #15 and #16,
with #6 and #7 in the content repo. Phase 5 (Social) is in progress: prompt 1 built the radio net, and
prompt 1b put in the new screens. Prompt 1c comes next: it takes out the old parts nothing uses any more.
docs/build-plan.md has every phase.

## The rules

### Stack

- Plain PHP and MariaDB. No framework.
- Composer only for a few proven libraries. vendor/ is never committed.
- No JavaScript framework. Plain CSS, and a little plain JavaScript only where needed. The game works without JavaScript.

### Numbers and art

- Every game number (patrols per day, damage, healing, prices, XP) lives in one balance file:
  config/balance.php. Code reads it through `$app->balance()`. No magic numbers in code.
- Every image loads by name from one art folder (public/assets/art/) through one helper
  (`$view->art('scene-town', 'alt text')`), so swapping art is a file swap.

### Security

- Output escaped everywhere. Templates print with `e()`. Raw output is allowed only for the result
  of a `$view` helper or a variable whose name ends in `Html`. A test checks this.
- Prepared statements only. Never build SQL from values. Table and column names never come from input.
- CSRF protection on every form. Every POST is checked centrally in `App::dispatch()`. Put
  `$view->csrfField()` in every `<form method="post">`.
- Secure session cookies: HttpOnly and SameSite=Lax always. With `session.secure` on, also Secure and
  the `__Host-` prefix. The config loader refuses a production config with `session.secure` off.
- No inline scripts, inline styles or event handler attributes. The Content-Security-Policy blocks them.
- Secrets never go in either repo. The real config file lives outside the repo on the server. The repo
  carries only config/config.example.php, with no secrets.

### Content

- Story text, dialogue, events and the slur filter list live only in the private content repo
  (jimlunsford/freecountry-content). Nothing from it is ever copied into this public repo.
- This repo carries only sample content (content-sample/) with placeholder lines, in the same format.
  The format is in docs/content-format.md. Run `bin/content-check` after any content change.
- Tests and fixtures never borrow words from the content repo: no line, name, title, reaction or filter
  term, even a short one. Write neutral words of your own.

### Borrowed code

- Any code borrowed from Bonumark Stream (github.com/jimlunsford/bonumarkstream) gets a comment naming
  the source file and version.

### Time

- The game uses the 24-hour clock everywhere: 0400, not 4 a.m.
- Game time zone: America/New_York. The daily reset is 0400 Eastern.
- Store times in UTC (the database session runs in UTC). Convert to game time only to show it, through
  `GameClock`.

### Phone first and accessibility

- Story text at least 16 px. Tap targets at least 44 px.
- Text scales with phone settings: sizes in rem, never fixed pixel font sizes.
- Respect prefers-reduced-motion.
- Color is never the only signal. Pair it with a word, a sign, a shape or a number.
- Colors come only from the `--color-*` tokens in public/assets/css/app.css. Every text pairing passes
  WCAG AA (4.5:1) and every bar, border and focus ring passes 3:1. Add any new pairing to
  `Palette::TEXT_PAIRS` or `Palette::NON_TEXT_PAIRS` and the tests check it.

### Tests

- Tests cover logins and passwords, the 0400 reset, combat math and the economy, as each one is built.
- Tests run on every push and pull request (.github/workflows/ci.yml).
- PHPStan runs at level max with strict rules. Fix the cause. No baseline, no ignore comments.
- Run `composer check` before opening a pull request.

### Server work

- Confirm the server's hostname first. Jim's prompts name it.
- Keep the server's hostname out of this public repo. In public files, call it "the server."
- Inspect before changing. Keep a way to roll back.
- Never chmod 777.
- Never run sudo yourself. Give Jim one sudo command at a time and wait for his result.
- Secrets are generated on the server and never printed or pasted into chat.

### Writing

- Docs and the README are written plainly: direct, short sentences, no em dashes. A test checks for
  em dashes and en dashes in every file we write.
- Keep docs/decisions.md current whenever a technical decision is made.

### Every prompt

- Work on a branch. Open one pull request per prompt with a clear description.
- Claude Code doesn't merge on its own. When Jim says the review passed, Claude Code merges with a merge
  commit, pinned to the reviewed commit, and confirms main is green.
- No placeholders for Jim to fill in. If a value is needed, decide it or generate it, and say what you chose.
- Save the prompt in docs/prompts/ (phase-1-prompt-1.md and so on), word for word, with the server's
  hostname replaced by "the server."
- Every prompt ends with a report: what changed, how to test, anything Jim must run, what's next.

## Project map

```
public/                 The web root. Nothing outside it is served.
  index.php             Front controller. Every request that is not a real file comes here.
  assets/css/app.css    The whole look: tokens, fonts, components, then the screens, last and in order.
  assets/css/styleguide.css   Extra styles for the style guide page only.
  assets/css/holding.css      Styles for the holding page only.
  assets/js/app.js      Small enhancements. Optional.
  assets/fonts/         Self-hosted fonts, each with its license.
  assets/art/           Every image. Loaded by name.
  holding/index.html    The holding page on freecountrygame.com until launch. Static, no PHP.
src/                    Application code. Namespace FreeCountry\, autoloaded by Composer.
  App.php               Builds services, handles a request, turns errors into error pages.
  helpers.php           e(), the escaping helper.
  Account/              Players, sign-up, login, remember-me, throttles, invites, password and name rules,
                        deleting a player.
  Balance/              Reads config/balance.php.
  Cli/                  The code behind the bin/ scripts.
  Clock/                Game time.
  Config/               Reads and checks the real config file.
  Content/              Reads and checks story, dialogue, events and filters.
  Controller/           Thin page handlers.
  Database/             PDO wrapper and the migration runner.
  Design/               Color tokens and WCAG contrast math.
  Game/                 The game's rules: the enemies, events and gear (Catalog), the player's game day,
                        natural healing and the 0400 reset (PlayerStates), levels from XP (Levels), a
                        player's numbers (PlayerRules), the background bonuses (BackgroundBonuses), the
                        daily lines (DailyLine), the dice (Dice) and the healing numbers (HealingRules).
    Board/              The safehouse board and the second wind: the numbers (BoardRules), the day's jobs
                        (BoardPick), each job and what it counts (Job, JobKind, Tally), each player's board
                        (Boards, PlayerBoard, BoardNews), using a second wind (SecondWinds, WindNews), and
                        why it can refuse (SecondWindRefusal).
    Combat/             The fight engine: moves, the setups Aim and Take cover leave (Setup), hit and
                        damage, the log, a boss's signature move (Signature, SignatureMove, BossTurns)
                        and the holdouts' shares (Holdouts). Never touches the database.
    Gear/               Gear: every item with its numbers (Armory, GearRules), what a player owns and wears
                        (Inventories, Inventory, Loadout), and wearing, taking kit off, leaving and drops
                        (PlayerGear), and why each can refuse (GearRefusal).
    Patrol/             Patrols: the risks, what a patrol runs into, events, and storing each fight.
    Shop/               Dutch's shop: the prices (ShopRules), the day's captured piece (CapturedPiece),
                        buying and selling (Shop), and why each can refuse (ShopRefusal).
    Simulation/         The fight, day, run and career simulators behind bin/simulate, the careful
                        player's gear (CarefulGear) and fight plan (FightPlan), the boss runs
                        (RunSimulator, RunPlay, RunResults) and their pace (RunPace), the story pace
                        (StoryPace), the board's pace (BoardPace, BoardResults), and the targets they
                        check.
    Story/              The story path: what config/story.php records (StoryBook, NightPlan, BossRun), its
                        rules (StoryRules), each player's story (Stories, PlayerStory), invasion night and
                        its guided fight (InvasionNight, GuidedFight), Harlan's briefings (Briefings), the
                        boss runs (BossRuns, PlayerRun, BossRules, RunWait), and why each can refuse
                        (StoryRefusal, RunRefusal).
    Town/               The aid station and the stash (Stash, StashMove), and why each can refuse
                        (TownRefusal).
  Http/                 Request, Response, Router, cookies, security headers, the HTTP client.
  Mail/                 The emails, the outbox, and the SMTP and log mailers.
  Net/                  The radio net: what config/net.php records (NetBook, EventKind, Title, Moment), its
                        numbers (NetRules), sending, deleting, reacting and following (Net), the posts and
                        replies, reactions, follows and reply alerts in the database (Posts, Post,
                        PostPage, ReplyAlert, PlayerNet, PostStatus), the text rules (PostText), the link
                        filter (LinkFilter), the event posts (EventPosts), and why each can refuse
                        (NetRefusal, NetRefused, NetMissing).
  Security/             Sessions and CSRF.
  Support/              Logger, error handler, small helpers.
  View/                 Templates, asset URLs, the art helper, HUD helpers, and the words on the patrol,
                        gear, story, board and run screens (PatrolText, GearText, StoryText, BoardText,
                        RunText). The radio net's words (NetText), what a post shows (PostCard), its write
                        box (WriteBox) and its addresses (NetPaths).
templates/              Plain PHP templates, one for each screen. partials/ holds the parts screens share
                        ("Screens" below lists the main ones), the board's and the second wind's panels,
                        and the radio net's parts: a post, the write box, new replies, the Radio net
                        button and the reply number. The old scene card and its parts are there too, for
                        the style guide and the dev tools, until prompt 1c. patrol/ holds picking a risk,
                        an event, every fight and a patrol's result. story/ holds the card screen of
                        invasion night, the briefings and the boss runs. run/ holds a run fight's result.
                        net/ holds the radio net's screens. account/, enlist/, pages/ and landing.php are
                        the pages before login. email/ holds the HTML email layout. dev/ holds the dev
                        tools.
config/                 config.example.php, balance.php and routes.php. enemies.php and events.php record
                        the game logic by id: each enemy's faction and role, what each event choice does.
                        gear.php gives every gear item its slot and its tier or kit grade, by content file.
                        story.php records the story path by id: the story events and their sets, invasion
                        night, the briefings, the boss runs (guards, boss, where each fight comes, the
                        signature move, the boss gear), the closing card, the bounty jobs with what each
                        counts, and the second wind's file. net.php records the radio net by id: the
                        reactions, the titles with what earns each and its town, the event posts with what
                        makes each, the report reasons and the link filter's top-level domains.
migrations/             Numbered SQL files, applied once each, in order.
bin/                    migrate, content-check, lint, serve, invite, admin, player, simulate.
resources/              Data the code reads that isn't content: the hashed common password list.
deploy/                 freecountry-deploy (the server's deploy script) and examples/ of the server
                        files, with made-up names. docs/server.md explains them.
content-sample/         Placeholder content in the real format.
tests/                  PHPUnit. Unit/ needs nothing. Database/ needs a MariaDB test database. Support/
                        holds the flow tests' browser and the rules it holds every page to (PageRules).
docs/                   Build plan, decisions, design, content format, the build prompts, screenshots.
```

## How things work

- A request: public/index.php calls `App::main()`. Any POST without a valid CSRF token stops with a 403.
  The router (config/routes.php) finds the handler. Every response gets the security headers and
  `Cache-Control: no-store`. Any exception is logged with a short reference code, and the player sees a
  plain error page with that code. Players never see error details.
- Config: the path comes from the `FREECOUNTRY_CONFIG` environment variable. The file must sit outside
  the project folder. Every key is required and checked. Extra keys are allowed, so add a new key to
  the server's config before deploying the code that reads it. See config/config.example.php.
- Development and production: `app.env` is "development" or "production". The style guide at
  /styleguide exists only in development.
- Pages: controllers call `$view->page('template', [...])` and pass each part of a screen by itself, so
  no template takes a string apart. Logged-in screens pass `activeTab` to get the tab bar: along the
  bottom on a phone, across the top on a desktop. A tab whose screen isn't built yet shows "Soon": mark
  it available in the pull request that builds its screen.
- Screens: every screen is a `.scr` made of the same blocks, in this order. A phone stacks them. From
  60rem wide a desktop puts the picture and the voices on the left and the day on the right.
  - `.scr__view`: the picture with the screen's name on it (partials/view, or partials/door before login).
  - `.scr__day`: what the player has and what they can do. The buttons sit in `.scr__go`.
  - `.scr__voices`: what they read after that. `.scr__out`: the way out.
- The kinds of screen, each a class beside `.scr`. Start a new screen from the nearest one:
  - Plain, like templates/town.php and templates/patrol/result.php.
  - `scr--shelf`, a screen of things to pick from, like templates/gear.php and templates/net/index.php.
    `.scr__side` holds who the player is and what they have, and stays put on a desktop. `.scr__shelf`
    holds the list.
  - `scr--card`, one card at a time with Next in one spot (templates/story/card.php).
  - `scr--fight`, every fight (templates/patrol/fight.php).
  - `scr--aid`, `scr--house` and `scr--net` tune the aid station, the safehouse and the net. `scr--door`
    is every page before login, like templates/account/login.php.
- The shared parts, in templates/partials/. Use them before writing markup:
  - button: a link, a form that posts, or a button that's off and says why. `scr__lead` is the big first
    one, `tile` a place with a line on what it does now, `btn--compact` a small one, `scr__wide` a row to
    itself.
  - gauges (health, level, patrols left), tally (supplies carried and stashed, and the time to 0400),
    haul (the supplies with Stash all between them) and sums (what something gave or took).
  - voice (a panel with a portrait, who speaks and what they say), notice, and piece (a gear item with its
    price, its changes and its buttons).
- Decision 100 has the rules for every screen. The flow tests' browser holds each page it opens to the
  ones a test can read, so a new screen needs a flow test: one h1 and no level skipped, no id twice and
  no label pointing nowhere, one rust button (`btn--primary`), an off button that is never rust and says
  why, and no eyebrow, a short line right above a heading. What an eyebrow would say goes in a tag on the
  picture, or in a badge in front of the first line.
- A fight's moves stay in one spot. After a move the page goes to `#last-round`, an empty span at the
  start of the last round that app.css puts right over the moves. Every fight opens at its top.
- Accounts: `$app->auth()->player($request, $now)` is the logged-in player or null. Logged-in pages
  redirect to /login without one. Account work (sign-up, login, reset) goes through `$app->accounts()`.
- The game day: `$app->playerStates()->current($playerId, $now)` is the player's day: patrols left,
  health, supplies carried and stashed, XP, the level and the out-until-0400 lock. It rolls over at 0400
  Eastern the first time the game sees the player in a new game day, so no scheduled job runs the reset.
  A fight left open keeps the player's health through the reset. Health also comes back on its own:
  `current()` works it out from the healing clock (`health_at`), except while a fight is open or the
  player is out until 0400. Every other change to health restarts the clock.
- Patrols and fights: `$app->patrols()` starts a patrol, makes an event's choice and plays a fight's
  moves. Each action is one transaction that locks the player's day, then their patrol. Every form
  carries the patrol's serial, and a move's form the round, so nothing plays twice. A form only names a
  risk, a choice or a move; the dice decide the rest. Anything a fight rolls at its start, like the
  log's seed and whether a cop moves first, is stored with the fight, so a reload never rolls again.
  Aim and Take cover set up the next Attack (`Setup`, decision 46): an aimed shot or a steady one. A
  fight stores its setup as two flags, aimed and steady, so the release before can still read it.
- The town: `$app->aidStation()` heals and `$app->stash()` moves supplies between carried and stashed.
  Each action is one transaction that locks the player's day, then their latest patrol, and refuses
  while a fight or an event is open (TownRefusal says why). Every town form carries the supplies the
  page showed, and a heal its price, so a resent form changes nothing. A heal takes carried supplies
  first, then stashed ones. A loss takes only carried supplies.
- Randomness: every roll comes from `$app->dice()`. Tests pass tests/Support/ScriptedDice to script each
  roll, and the simulators a seeded RandomDice. Never call rand() or random_int() in game code.
- Levels and growth: the level comes from XP (`Levels`), and the stored level follows it the first time
  the game sees a player, quietly. A win that crosses a mark stores a level-up on the patrol for the
  result screen's banner. `PlayerRules::stats()` gives a player's full health, Attack and Defense from
  the level, what they wear and their background. Enemies grow to the player's level when a fight
  starts: `enemy_growth` gives each level a percent of every enemy's level 1 health and Attack.
- Gear: config/gear.php gives each item its slot and its tier or kit grade, and the gear section of
  config/balance.php gives each tier and grade its level and numbers (`Armory`). A weapon adds Attack,
  armor Defense, and kit its bonus: a scope to Aim, a trauma kit to Bandage, an insert to Defense and a
  radio to the events on patrol. Every player's day carries what they own (`PlayerState::$inventory`),
  read from player_gear. The first read of a player with no weapon or armor on gives them Dutch's for
  their level's tier, so new players start in tier 1 and players from before gear got the stand-in's
  tier. `$app->playerGear()` wears, takes kit off, leaves and takes drops. Worn kit comes off into the
  pack when it has room. A weapon or armor is only swapped, because an empty slot would get Dutch's
  piece for free at the next read. Each action is one transaction that locks the player's day, then
  their patrol, then their gear, and refuses while a fight or an event is open (GearRefusal says why). Every gear form carries the rows and ids the page showed,
  so a resent form or a second tab changes nothing. Gear never breaks, and a loss never takes it.
- Drops: a win drops gear one time in `gear.drop_one_in` at its risk: the beaten enemy's side's weapon or
  armor, at the tier for the player's level. The drop waits on the patrol until the player wears, packs
  or leaves it, and no new patrol starts until then.
- Dutch's shop: `$app->shop()` buys and sells. Each trade is one transaction that locks the player's day,
  then their patrol, then their gear, and refuses while a fight or an event is open (ShopRefusal says
  why). Out until 0400 doesn't close it. Every shop form carries what the page showed: a buy its item,
  price, supplies carried and stashed, pack count, game day and what's worn in the slot, and a sale its
  row, id and supplies carried. A form that doesn't match changes nothing. A buy pays from carried
  supplies first, then the stash. A sale takes only a pack item, never worn gear or a waiting drop, and
  pays into carried supplies. The prices are in the shop section of config/balance.php (`ShopRules`).
  The mechanic's `trade_percent` works both ways. The captured piece comes from the game day alone
  (`CapturedPiece`), so every player sees the same side and slot at their own tier, and
  `player_state.captured_on` allows one a game day.
- The story path: config/story.php names it by id, and the story section of config/balance.php gives
  its numbers (`StoryRules`). `$app->stories()` reads and stores each player's story (player_story and
  player_story_events). What follows from it, like the open set, the briefing that is due and the
  current order, comes from `StoryRules`, so nothing is stored twice. Every story action locks the
  player's day, then their patrol, then their story, and every story form carries the story's serial.
- Invasion night: a player with no story row hasn't played it, so every new player, and every player
  from before Phase 4, sees it first. Until it's done, the town and every game screen behind it redirect
  to /invasion-night: config/routes.php wraps each of their routes in `NightGate`. `$app->invasionNight()`
  plays it: scene cards, the guided fight, more cards, then Report in. The guided fight is scripted
  (`GuidedFight`), so it never rolls and can't be lost. The night locks only the story and never
  touches the player's day: no XP, no supplies, no patrol, no win, no drop.
- Story events: sets open in order (decision 54). While a set is open, a patrol's event is a story event
  from it at story.share_percent. Once the player has the level the next step waits on, every patrol is
  a story event until the set is found, with no roll (decision 59). It takes the place of a normal event
  and plays like one. It is found when its choice is made, and every result of it ends with its intel
  line. A story patrol keeps event_id NULL and its event in story_event under story_serial, so the
  release before can still read the row.
- Briefings: `$app->briefings()`. Each comes at its level once its set is found, one at a time, and a
  patrol waits for one that is due. Opening it (POST /briefing) pays its drop once into carried supplies
  and makes its order the current order. Reading its cards (GET /briefing) pays nothing, so Skip and the
  replays in Harlan's corner are free.
- The safehouse board: `$app->boards()`. Three jobs go up at 0400 each game day, the same for everyone,
  picked by `BoardPick` from the game day, with nothing stored. config/story.php gives each job its kind
  and what it counts, and the bounties section of config/balance.php its count and pay (`BoardRules`).
  An action counts toward the day's jobs inside its own transaction, with the board locked last:
  `Boards::count()` with a `Tally` of what it did. A patrol counts when its event choice or its fight
  ends, and the stash when supplies move. A job pays once, into carried supplies, and the patrol stores
  what it did on the board under board_serial, so the release before can still read the row. The day's
  first count deletes the days before. The guided fight never counts.
- The second wind: `$app->secondWinds()`. Used only while out until 0400 after a loss, one a game day:
  half of full health, and the lock lifts. It locks the day, then the patrol, then the board, and its
  form carries the game day and the second winds the page showed. Every tenth full-board day gives one
  (decision 61), and each boss win one, through `Boards::windFromBoss()`. A player holds two at most.
- The boss runs: `$app->bossRuns()`, at /run. Bakalar opens with the last briefing, City Hall at level 10
  once Bakalar is beaten and the last set is found (`StoryRules::runWaits()`), and the town shows one
  boss button at a time. A run uses a patrol. Its steps are its cards and its three fights: two guards,
  then the boss, each fight after the card config/story.php's fights_after names. The guards are
  their roles grown to the player's level at the run's guard share of their health and Attack, and
  each boss has numbers of its own (decision 66). Health carries, and Fall back is off. Fight it out
  is off against the boss, and the server refuses it there (decision 67). While a run is open nothing
  heals: no natural healing, and the aid station, stash, gear, shop, patrols and briefings refuse. A
  run ends only in a win or a loss. A loss is the usual loss. The win pays once, in the move that ends
  the boss: the boss's XP and supplies, the boss gear (which waits while the pack is full), a second
  wind and the boss's flag. Each player's run is one row of player_runs, and every run form carries its
  serial, and a move its round. Every action locks the day, then the patrol, the run, the story and the
  board. The bosses' numbers, the runs' guard shares, the signature moves and the holdouts' shares are
  in the bosses, runs, signatures and holdouts sections of config/balance.php (`BossRules`). Boss gear
  never sells and is never left behind.
- After City Hall, Columbus is free for that player: the town's own lines, the freed standing orders
  and art, the closing card's label as a button that's off, and every patrol fight a holdout, weaker
  and paying less (`Holdouts`).
- Balance: after changing a number in config/balance.php, run `bin/simulate`. The simulators play a
  careful player in Dutch's weapon and armor for their level and the best kit (`CarefulGear`, decision
  44), who picks Attack, Aim or Take cover by a fight plan (`FightPlan`, decision 46), and the careers
  buy it all at Dutch's, open each briefing as it comes, play each boss run once a day from the day it
  opens, play the board and report the story pace, the runs' and the board's. bin/simulate also plays
  whole runs and days in freed Columbus. They never use a second wind. The simulator tests hold the
  Phase 2, Phase 3, story pace, board, run and holdout targets, and docs/decisions.md keeps the latest
  results tables. A target no number the content allows can reach shows as "Out of reach", which
  doesn't fail bin/simulate, and docs/decisions.md says why.
- The radio net: `$app->net()`, at /net, behind the night gate, with its own screen (decision 86):
  posts, replies one level deep, reactions, follows, the All and Following tabs and each player's page.
  config/net.php names it by id, and the net section of config/balance.php gives its numbers
  (`NetRules`). Every action is one transaction that locks the player's own row of player_net and never
  their game day, so an open fight, event or run, or being out until 0400, closes nothing. A post or
  reply passes the first-briefing gate, the length (`PostText`), the slur filter, the link filter
  (`LinkFilter`) and the two limits, in that order. The slur filter checks a post a word at a time
  (`WordFilter::matchesPost()`, decision 87). Names keep their matching (`matches()`). A refusal
  (`NetRefusal`) changes nothing, and the text comes back in the box. Every write form carries a
  one-time id, so a double tap sends once, and a reaction or follow form carries what the page showed.
  Deleting keeps the row, as the deleted line, with its replies. Post text prints through
  `$view->postText()`: escaped, with line breaks kept.
- Reply alerts: the number of new replies under a player's posts shows on the Safehouse tab and the
  Radio net button. It's one indexed query a page (`View::netAlerts()`), and opening the net marks the
  replies seen.
- Event posts: `$app->eventPosts()`. A win that crosses a level mark, and each boss run's win, posts on
  the net for the player, inside the transaction that earns it, with the net locked last: the day, the
  patrol, the run, the story, the board, then the net. It stores its kind, a roll of the dice and the
  level, never words: its line is picked from the content each time it shows (`Lines::pick()`). Event
  posts don't count toward the limits, and a player with event posts off in player_net gets none.
- Content the game reads: src/Content/ContentContract.php lists it. `bin/content-check` checks it, and
  checks that events/ matches config/events.php and gear/ matches config/gear.php. When code starts
  reading a new id, add it there and add a placeholder file to content-sample/.
- Dev tools: /dev/tools, for admins, in development only. In production the route doesn't exist. The
  story tools replay invasion night, set the story step, make the next patrol a story event and reset
  the story. The run tools start a run at any step, make the boss's next turn its signature move, set a
  boss beaten or not, free Columbus or take it back, and reset the bosses, all with nothing paid. The
  board tools set today's board, finish a job, set the full-board days, give a second wind as from the
  board or a boss, and clear "used today". The radio net's tools, at /dev/net, post or reply as any
  player, make an event post of any kind for any player, clear a player's wait and the day's count,
  fill the net with test posts and clear it. Every use is logged.
- Email: code adds emails to `$app->outbox()`. They are sent after the page is out, so a page that
  sends an email takes no longer than one that doesn't. `mail.transport` "log" writes them to the log
  instead, for tests and local runs. Email templates (templates/email/) may use style attributes,
  because email clients ignore stylesheets. They never load scripts, images or anything remote.
- Migrations: add a new numbered file, like migrations/0002_create_players.sql. Never edit one that has
  run anywhere; the runner spots edits by checksum. Migrations only go forward. Roll back by restoring a
  backup, so back up before migrating the live site.
- Logs go to the file set in `log.path`, outside public/.
- The server: Jim deploys with `sudo freecountry-deploy dev`, which builds a release from both repos,
  dumps the database, migrates and switches atomically. Rollback is one command. Every migration must
  keep working with the previous release's code. docs/server.md has the details.
- `app.test_error_button` adds a "Force a test error" button to the style guide in development. It is
  off by default and production refuses it. Turn it on only to prove the error page, then off again.

## Commands

```sh
composer install                      # Install the tools. Never commit vendor/.
composer check                        # PHP lint, PHPStan and PHPUnit. Run before every pull request.
bin/content-check content-sample      # Check a content folder against the format.
FREECOUNTRY_CONFIG=/full/path/config.php bin/serve            # Run locally on http://127.0.0.1:8000
FREECOUNTRY_CONFIG=/full/path/config.php bin/migrate          # Apply pending migrations.
FREECOUNTRY_CONFIG=/full/path/config.php bin/migrate --status # List migrations. Changes nothing.
FREECOUNTRY_CONFIG=/full/path/config.php bin/invite create 3  # Make three invite codes. --note adds a note.
FREECOUNTRY_CONFIG=/full/path/config.php bin/invite list      # List invite codes and their status.
FREECOUNTRY_CONFIG=/full/path/config.php bin/admin grant EMAIL # Mark an account as admin. revoke undoes it.
FREECOUNTRY_CONFIG=/full/path/config.php bin/player delete EMAIL # Delete a player and all tied to them. Asks first.
bin/simulate                          # Run the fight and day simulators. --help lists the options.
```

Database tests need a MariaDB database whose name ends in `_test`. Set `FC_TEST_DB_HOST`,
`FC_TEST_DB_PORT`, `FC_TEST_DB_NAME`, `FC_TEST_DB_USER` and `FC_TEST_DB_PASSWORD`. Without them the
database tests are skipped locally. On CI they always run.
