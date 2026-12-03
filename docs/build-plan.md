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

- The town screen.
- Patrols. The player picks Quiet, Patrol or Hunt, then gets a fight or an event.
- Fights with five moves: Attack, Aim, Take cover, Bandage and Fall back. Plus Fight it out.
- Winning, losing and falling back.
- The aid station.
- The stash.
- The 0400 reset.
- Real numbers in the balance file.
- Test tools that exist only in development.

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
- Patrol events.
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
