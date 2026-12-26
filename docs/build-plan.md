# Build plan

Free Country is built in phases. Each phase is a few prompts, and each prompt is one pull request that
Jim tests and merges. The detail lives in Jim's planning chat, and this file changes as each phase is
planned.

## The first build

The first build is one playable Columbus, tested by Jim alone.

## Phase 1: Foundation

- The repos and the skeleton. Done.
- The dev site on the server, with HTTPS and a safe deploy. It is open to the public and to search
  engines, and sign-up there is invite-only. Done.
- The landing page. Done.
- Invite-only sign-up with email verification, the password rules, the name rules and the age gate.
  Done.
- Login, staying logged in for 30 days, and password reset. Done.
- Email through Brevo. Done.
- Invite codes and the admin flag, from the command line. Done.

The live site comes later, before outside players.

## Phase 2: Core loop

Three prompts:

1. Content and the town: Writing Batch 1 saved as content, the player's game day, the 0400 reset, the
   town screen and test tools that exist only in development. Done.
2. Patrol and fights. The player picks Quiet, Patrol or Hunt, then gets a fight or an event. Fights
   with five moves: Attack, Aim, Take cover, Bandage and Fall back, plus Fight it out. The combat engine
   with a fight simulator, the eight Columbus enemies, and winning, losing and falling back. Done.
3. The aid station, healing, the stash and the balance pass, which puts real numbers in the balance
   file. Done.

Phase 2 was done Dec 4, 2026.

### Targets (decided Dec 3, 2026)

Each number goes in config/balance.php when the code that uses it is built.

- A day of play takes 10 to 15 minutes: 15 patrols a day, fights of 3 to 5 rounds.
- Quiet pays half, Patrol pays normal, Hunt pays double. Hunt's better chance of enemy gear comes with
  gear in Phase 3.
- Difficulty: a careful player who heals when hurt ends the day in the aid station about 1 day in 5 on
  Patrol, and about every other day if hunting a lot. Most losses come from pushing on with low health.
  A fight simulator in the tests proves the odds (prompt 2).
- Quiet (decided Dec 4, 2026): a careful player who picks Quiet ends about 1 day in 10 in the aid
  station, half the Patrol rate. docs/decisions.md has the details.
- Healing: natural healing takes a player from empty to full in about 4 hours. A full heal at the aid
  station costs about what 2 Patrol wins bring in. Everyone is at full health at 0400.
- Events: about 1 patrol in 5 is an event instead of a fight, a bit more on Quiet and a bit less on
  Hunt. An event can cost health or carried supplies but never drops a player below 1 health. Some
  events turn into a fight, which works like any other fight.
- Enemies: the eight Columbus enemies. Scouts show up mostly on Quiet, heavies mostly on Hunt. Phase 3
  adds the other 16.
- Starikov's loudspeaker: one line per game day, the same for everyone, changing at 0400. The order is
  shuffled, and no line repeats until all 30 have played.
- Harlan's standing orders: one at a time, changing at 0400. Phase 4 briefings add milestone orders on
  top.

## Phase 3: Gear and growth

Three prompts and a close-out:

1. Levels and growth: Writing Batch 2 saved as content, XP and levels to 10, the level-up banner, level
   growth, enemy growth, a gear stand-in, background bonuses, the background cards at sign-up and the
   three lines Phase 2 was missing. Done (pull request #9).
2. Gear, drops and the other 16 enemies: the weapon, armor and kit slots, the 10-item pack, level
   requirements, the gear screen, enemy drops and all six factions on patrol. Real gear replaces the
   gear stand-in, and every player starts with tier 1. Done (#10).
3. Dutch's shop and the balance pass: buy and sell, all of Dutch's own gear always on the shelf plus one
   captured faction piece a day, changing at 0400 (decision 45), the mechanic's better trades, prices
   from the simulator, and a balance pass for a careful player in Dutch's gear and the best kit
   (decision 44). Done (#11).
4. The close-out: Take cover blocks most of the enemy's hit and steadies the next Attack (decision 46),
   the careful player takes cover when it pays, and every target checked again. Done (#12).

Phase 3 was done Dec 5, 2026, in four pull requests: #9, #10, #11 and #12.

### Decisions (Dec 4, 2026)

Each number goes in config/balance.php when the code that uses it is built. docs/decisions.md has what
prompt 1 built to them, and the simulator's results.

- Level pace: a fast start, then a slower finish. A careful Patrol player reaches level 2 on day one,
  level 4 by the end of the first week and level 10 around day 25, leaving the last days of Columbus for
  the bosses. A hunter gets there in about half the time.
- Quiet pays half per day: a careful player's full day on Quiet earns about half a Patrol day's XP, so
  freeing Columbus on Quiet takes about 2 months. Quiet stays the safe road, about 1 day in 10.
- A level adds health plus a small bump to Attack and Defense, automatically. Gear adds more on top. The
  best gear matters about as much as level.
- Enemies grow with the player's level, but slower than the player does. The Phase 2 targets hold for a
  careful player wearing the gear Dutch sells at their level. Hunt keeps the real challenge.
- Gear comes in five tiers across Columbus. Dutch gets a new weapon and armor every 2 levels: levels 1,
  3, 5, 7 and 9. Drops come in the same tiers with faction names and are a little better than Dutch's.
  Kit items (scope, trauma kit, plate carrier insert, radio) come in two or three grades.
- Gear keeps pace: a careful player can afford each new tier, weapon and armor, around the day they
  reach its level, on every risk. Quiet's supply pay is tuned so a Quiet player can afford gear on
  Quiet's slower schedule. Exact prices come from the simulator.
- Drops are rare: on Patrol about one per tier (one every five days or so), about three per tier on Hunt,
  almost none on Quiet. Dutch stays the main way to gear up, and extra gear sells to him for supplies.
- Faction mix in Columbus: about two-thirds of fights are Russia and El Corredor, and one-third are the
  other four factions (China, North Korea, Iran's cells, La Llave). Each outsider faction turns up about
  once a day on Patrol.
- Gear names tell the story: early gear is what a Columbus local has, climbing to captured and military
  gear. Drops carry their faction's real designations. No brand names anywhere.
- Background bonuses are small tweaks, and no background should be the obvious pick. Mechanic: better
  trades with Dutch. Nurse: heals more at the aid station. Hunter: more supplies. Cop: sees trouble
  first, and in some fights moves first (decision 43 replaced spotting ambushes). Veteran: hits harder.
  Farmer: more health. Firefighter: takes a little less damage.

## Phase 4: Story

Three prompts, then the close-out:

1. The story path: Writing Batch 3 saved as content (content format 4), invasion night with the guided
   fight, Harlan's briefings at levels 2, 4, 6 and 8, and the 15 story events in order with the intel
   they leave. Done (pull request #13).
2. Bounties and the second wind: the safehouse board with three jobs at 0400, and earning, holding and
   using a second wind. Decision 59 makes every patrol a story event while a step waits. Done (pull
   request #14).
3. The bosses: the Bakalar and City Hall runs, their signature moves, boss gear, the win scenes, the
   loudspeaker and town changes, and freed Columbus. Decisions 62 to 64 set what a run pays, the
   holdouts and the boss gear, and decisions 65 and 66 the holdouts' pay and each boss's own numbers.
   Done (pull request #15).
4. The close-out: Fight it out is off in a run's boss fight (decision 67), and every target checked
   again. Done (#16).

Phase 4 was done Dec 6, 2026, in four pull requests: #13, #14, #15 and #16, and two in the content
repo: #6 and #7.

The story itself is decided and written (decision 57). It lives only in the content repo, so neither
this plan nor any other file in this repo tells it.

### Decisions (Dec 5, 2026)

Each number goes in config/balance.php when the code that uses it is built. docs/decisions.md has what
each prompt built to them, and the simulator's results.

- 47, briefings: Harlan calls the player in at levels 2, 4, 6 and 8. The level 8 briefing opens
  Bakalar. City Hall opens at level 10, once Bakalar is beaten. For a careful Patrol player that's about
  days 1, 6, 12 and 18, with City Hall around day 25.
- 48, boss difficulty: a careful player at the boss's level, in Dutch's weapon, armor and best kit for
  that level (decision 44), wins about 1 run in 2, guards included. A boss takes about 2 days.
- 49, a boss run: two guard fights, then the boss, back to back. Health carries through. Bandages work.
  There's no aid station between fights and no falling back. Lose any fight and the run is over, the
  usual loss.
- 50, what a run costs: one patrol, any time of day. A loss is the usual loss (out until 0400, carried
  supplies gone), so in practice it's one losing try a day.
- 51, boss gear: a step ahead. The Bakalar boss's piece has tier 5 drop numbers and can be worn at
  level 8. The City Hall boss's piece is the best in Columbus, above any tier 5 drop. Every player who
  reaches the next fight has the piece, so the next fight is tuned with it on.
- 52, bounties: three small jobs on the safehouse board at 0400. Each finishes on its own as the player
  patrols, and each can be finished in a day on every risk. They pay supplies only. XP stays with
  fights, so the level pace holds.
- 53, the second wind: used after a loss, it puts the player back on their feet at half health and
  lifts the lock. Carried supplies stay lost. One a day. Earned every fifth day the player finishes all
  three bounties (every tenth since decision 61), and from each boss win. A player holds at most two.
  The balance targets are measured without it.
- 54, story events: 15 story events in five sets of three. A set unlocks after invasion night, after
  the briefings at levels 2, 4 and 6, and after the Bakalar win. Sets come in order; within a set, any
  order. Each event turns up once, and all three of a set come before the next step: the next briefing,
  or City Hall for the last set. A story event takes the place of a normal event; it doesn't add events
  to the day. Every result ends with an intel line the briefings can count on.
- 55, invasion night: about three minutes. Scene cards, a guided fight the player can't lose that asks
  for each move, two cards meeting Harlan, then the town.
- 56, after City Hall: Columbus stays live. Mop-up patrols meet weaker holdouts, bounties keep running,
  the town shows freed, XP keeps counting, and a closing card points to the next town, marked as coming.
- 57, the story: decided and written. It lives in the content repo only.
- 58, Writing Batch 3: approved Dec 5, 2026, all four parts.

### Decision 59 (Dec 5, 2026)

- 59, a waiting step: while a step waits for its set (a briefing, or City Hall for the last set), every
  patrol is a story event until the set is found. No roll for the event chance or the share. That's
  three patrols at most. It bends decision 54 only during a wait. The day still has 15 patrols.

### Decisions 60 and 61 (Dec 5, 2026)

- 60, three bounty lines read at a count of 1: Jim approved new lines for events, russia-wins and
  corredor-wins that ask for one. They are in the content repo, and those three jobs ask for 1.
- 61, a second wind every tenth full board: second_wind.full_boards goes from 5 to 10. It amends
  decision 53. Boss wins still give one each.

### Decisions 62 to 64 (Dec 6, 2026)

- 62, what a boss run pays: only a win pays. Beat the boss and get about one careful Patrol day's XP and
  supplies at the boss's level, the boss gear and a second wind. The guards pay nothing on their own,
  and a loss anywhere in the run pays nothing.
- 63, holdouts after City Hall: they fight at about two-thirds of their numbers and pay about
  two-thirds. A careful player loses fewer fights, so a day in freed Columbus earns about what a Patrol
  day did before City Hall. Decision 65 amends the pay: holdouts pay 88%, not two-thirds.
- 64, boss gear: it can't be sold to Dutch or left behind. If the pack is full, the win waits until the
  player wears it or makes room.

### Decisions 65 and 66 (Dec 6, 2026)

- 65, holdouts pay 88%: holdouts.pay_percent stays at 88 and fight_percent at 67. It amends decision
  63's two-thirds pay: a freed day earns within 10% of a day before City Hall, on every risk.
- 66, each boss gets numbers of its own: bakalar-boss's Attack is higher than either of its guards'
  Attack, grown to level 8. city-hall-boss has more health than any other enemy in Columbus,
  bakalar-boss and every enemy grown to level 10 included, and Attack lower than either of its guards'
  Attack, grown to level 10. Its threat stays the guard it calls. The two bosses' numbers differ. Each
  run eases its guards by a named share in config/balance.php, not by changing the enemies' own
  numbers, so each run is still won 40% to 60% of the time, with no background and with each. A
  player who ignores the warnings still wins clearly fewer bakalar runs. bin/simulate checks the
  rules on the bosses' numbers as targets.

### Decision 67 (Dec 6, 2026)

- 67, Fight it out is off in boss fights: in a run's boss fight, Fight it out is off, and its note says
  why. The server refuses it too, so a stale or forged one changes nothing. The two guard fights keep
  it. Fight it out plays Attack every round, so against bakalar-boss it never answers the warning: a
  player who ignores the warnings wins 3.9% of bakalar runs.

## Phase 5: Social

Three prompts, then the close-out, with the new screens between the first two:

1. The radio net: Writing Batch 4 saved as content (content format 5), the net's own screen, posts,
   replies, reactions, follow and the Following tab, reply alerts, the slur and link filters, the
   limits, posting after the first briefing, deleting your own posts, and event posts. In progress.
   - 1b. The new screens: every screen a player sees gets its new layout, on phones and desktops
     (decisions 94 to 100). In progress.
   - 1c. The clean-up: the old parts nothing uses any more come out, and the style guide, docs/design.md
     and the screenshots are brought up to date.
2. Profiles, titles and leaderboards: the service-record profile, earned titles and the title picker,
   Who's been around, and the Weekly and Fastest boards.
3. Safety, Settings and About: report and block, Jim's moderation panel (the reports queue, mute, ban
   and delete), Settings (event posts, email and password, log out, delete account) and About.
4. The close-out, then v0.5.0.

The net is text only. There are no direct messages and no player-vs-player fights. docs/decisions.md
says why.

### Decisions (Dec 6, 2026)

Each number goes in the net section of config/balance.php when the code that uses it is built.
docs/decisions.md has what each prompt built to them.

- 68, Phase 4's Left for later list is closed, with nothing to build. The card before each boss isn't a
  gap: the batch's fifth card was only the fight. The Hunter's three board jobs were settled by decision
  60. A hurt player at invasion night can only be an account made before Phase 4's first deploy.
- 69, two leaderboards. Weekly ranks XP earned this week and resets Monday at 0400. Fastest ranks the
  days from enlisting to freeing Columbus, kept for good.
- 70, replies sit one level deep under a post, oldest first. No replies to replies.
- 71, reactions are a small set of radio-style words, approved in Writing Batch 4.
- 72, titles are earned at story milestones and built per town. In Columbus: one for each boss beaten
  and one for freeing Columbus. Each new town adds its own. A player keeps every title they've earned
  and picks one to show after their name.
- 73, posts and replies run up to 280 characters. A player sends at most one post or reply every 30
  seconds, and 50 a game day, counted together.
- 74, everyone can read, react and follow from the start. Posting and replying open once the player has
  had Harlan's first briefing, at level 2.
- 75, Jim can mute a player for 24 hours, 7 days or 30 days. A muted player can still read and play but
  can't post, reply or react. A ban is for good.
- 76, each leaderboard shows the top 25, plus the player's own rank and number when they're not in it.
- 77, Writing Batch 4 is approved. A ban is for the whole game: a banned account can't log in. About
  doesn't say how the game is built; the README does.
- 78, reply alerts: a number on the Safehouse tab shows new replies under the player's posts. Tapping
  through shows them, and the number clears once they're seen. No email or push.
- 79, the net carries no links. A post or reply that holds a web address doesn't go out, and the player
  is told why.
- 80, no editing. To fix a post or reply, the player deletes it and posts again, so a report always
  shows what was said.
- 81, one reaction per player per post or reply. Tapping another word moves it, so each count is the
  number of players who reacted.
- 82, Fastest counts game days, 0400 to 0400, with the enlisting day as day 1. Tied players share a rank
  and are listed in the order they freed Columbus.
- 83, when three different players report a post or reply, everyone else stops seeing it until Jim
  restores or removes it. Its author is told it's hidden until the moderator looks.
- 84, a ban hides everything the player posted, replied and reacted, at once. Their posts show as
  removed by the moderator, and all of it stays on Jim's panel as the record. A banned player drops off
  both leaderboards.
- 85, deleting an account: players stop seeing all of it at once, and the player drops off both
  leaderboards. Posts or replies that were reported or hidden stay on Jim's panel as the record.
  Everything else is deleted.
- 86, the net has its own screen. A Radio net button near the top of the Safehouse opens it and shows
  the same reply number as the tab. The Bonumark line moves from the Safehouse to the bottom of the
  net's screen. The Safehouse keeps its stash, board, second winds, Harlan's corner and intel.

### Decision 87 (Dec 6, 2026)

- 87, the slur filter checks a post or reply on the net a word at a time. A space between two words is
  a break. Each word is checked on its own, with the separators inside it taken out and the number
  swaps undone. A run of three or more single letters split by spaces or separators joins into one
  word first, so letters spaced out one at a time are still caught. whole_word terms work as before,
  and player names keep their matching.

## Phase 6: Polish

- Motion and feel.
- The final art, swapped in by name.
- An accessibility pass.
- A balance pass.

## Launch work

The live site opens to outside players after the first build. Before it does:

- Review the email service for account emails: Brevo's open and click tracking, and the Unsubscribe
  header it adds to every email.
- Tighten DMARC for freecountrygame.com past p=none.
- Add Google's DKIM for freecountrygame.com.
- The Privacy page says reported posts are kept after a ban or a deleted account (decision 85).
- Fill the real slur list (filters/slurs.json) in the content repo before outside players. It's empty
  now.

## Later, after the first build

- The map and travel.
- Other towns.
- Story quests.
- Crews.
- Paid extras.
