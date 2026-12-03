# Build plan

Free Country is built in six phases. Each phase is a few prompts, and each prompt is one pull request
that Jim tests and merges. This is the plan in brief. The detail lives in Jim's planning chat, and this
file changes as each phase is planned.

## 1. Foundation

The ground everything else stands on. No game features yet.

- The two repos, the code skeleton and the rules file (CLAUDE.md).
- The security base: escaped output, prepared statements, CSRF on every form, secure sessions,
  security headers, error pages that never leak details.
- The tactical HUD look: fonts, colors, the scene card, the tab bar, and a style guide page.
- The balance file, the art helper, the content loader and the migration runner.
- Tests and CI on every push.
- The server: the dev and live sites with HTTPS, the database, and a safe way to deploy.
- Player accounts: sign up, log in, passwords, and email through Brevo.

## 2. Core loop

The daily turn that makes it a game.

- The 0400 reset: a fresh game day, with patrols refilled.
- Patrols: head out, meet an enemy or an event, come back.
- Combat: attack, take damage, win or lose, with every number from the balance file.
- Health, healing, XP, levels and money.
- The Town, Patrol and Safehouse screens, built on the scene card.

## 3. Gear and growth

Reasons to keep coming back.

- Gear slots and items, and the Gear screen.
- Shops and prices.
- More enemies and a level curve up to the top level.
- Upgrades, and the economy tuned so money stays meaningful.

## 4. Story

Columbus under occupation, told a day at a time.

- The story, written in the private content repo: the intro, the main thread and the ending.
- Contacts in town and their dialogue.
- Patrol events with choices.
- Progress toward freeing the town, and the Map screen to show it.

## 5. Social

Other players in the same town.

- Daily news and a leaderboard.
- Messages between players, with the slur filter.
- Player against player, kept fair for people who play a few minutes a day.
- Tools for Jim to moderate.

## 6. Polish

Ready for launch.

- Finished art, swapped in by name over the placeholders.
- A first-day walkthrough for new players.
- An accessibility review on real phones, with screen readers and large text.
- Speed, backups, monitoring and a launch checklist.
