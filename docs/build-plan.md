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

- XP and levels, up to level 10.
- Weapon, armor and kit slots, with a pack that holds 10 items.
- All 24 enemies.
- The scavenger's shop.
- The gear screen.

## Phase 4: Story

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
