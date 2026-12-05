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

Phase 3 was done Dec 5, 2026, in four pull requests: #9, #10, #11 and #12. Phase 4 is next.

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

Next.

- The opening night, with a tutorial fight.
- Story briefings at level milestones.
- Daily bounties.
- The second-wind item.
- Story events: patrol events that carry pieces of the story.
- The town's two bosses.

## Phase 5: Social

- The radio net, a public feed with posts, replies and reactions. Text only.
- Player profiles, with follow and block.
- Leaderboards.
- Moderation tools.
- Settings and About.

There are no direct messages and no player-vs-player fights. docs/decisions.md says why.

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

## Later, after the first build

- The map and travel.
- Other towns.
- Story quests.
- Crews.
- Paid extras.
