# Phase 1, prompt 1: fixes after review

The follow-up prompt after Jim reviewed pull request 1, saved word for word.

---

Good work. Jim reviewed PR #1. Before he merges, fix these on the same branch, push, let CI pass and update the PR description. Don't open a new PR.

1. docs/build-plan.md is wrong in places. The prompt named the phases but didn't give their contents, so you wrote your own outline, and parts of it contradict locked design calls. There will never be direct messages between players or player-vs-player fights. There is no money: supplies are the only currency. The map and travel between towns come after the first build. Replace the file with this plan, in plain, short sentences, and keep character and place names out of it (the story stays private):

The first build is one playable Columbus, tested by Jim alone.
- Phase 1, Foundation: the repos and skeleton (done); the dev site on the server with HTTPS, a password and a safe deploy; the landing page; sign-up with email verification, the password rules and the age gate; login and password reset; email through Brevo. The live site comes later, before outside players.
- Phase 2, Core loop: the town screen; patrols (pick Quiet, Patrol or Hunt, then a fight or an event); fights with five moves (Attack, Aim, Take cover, Bandage, Fall back) plus Fight it out; winning, losing and falling back; the aid station; the stash; the 0400 reset; real numbers in the balance file; dev-only test tools.
- Phase 3, Gear and growth: XP and levels up to 10; weapon, armor and kit slots with a 10-item pack; all 24 enemies; the scavenger's shop; the gear screen.
- Phase 4, Story: the opening night with a tutorial fight; story briefings at level milestones; daily bounties; the second-wind item; patrol events; the town's two bosses.
- Phase 5, Social: the radio net, a public feed with posts, replies and reactions, text only; player profiles with follow and block; leaderboards; moderation tools; Settings and About. No direct messages and no player-vs-player.
- Phase 6, Polish: motion and feel, the final art swapped in by name, an accessibility pass and a balance pass.
Later, after the first build: the map and travel, other towns, story quests, crews and paid extras.

2. Supplies, not money. Rename economy.starting_money to economy.starting_supplies in config/balance.php and its tests, and change "money" to "supplies" in docs/content-format.md. Add a comment in balance.php saying supplies are the only currency.

3. Set player.max_level to 10, with a comment that this is the cap for chapter one and it rises with each chapter. Leave the other starter numbers alone. Their comment should say Phase 2 sets the real values.

4. Add to docs/decisions.md: no direct messages and no player-vs-player, for player safety and fairness with players as young as 13; supplies are the only currency.

5. Save this follow-up as docs/prompts/phase-1-prompt-1-fixes.md.

Then give a short report: what changed and the CI result.
