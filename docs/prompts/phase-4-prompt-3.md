# Phase 4, prompt 3 of 3: the bosses

The build prompt for this step, saved word for word. It already calls the server "the server", so nothing is replaced.

---

Phase 4, prompt 3: the bosses
Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. Save this prompt word for word as docs/prompts/phase-4-prompt-3.md.
This prompt builds the Bakalar and City Hall runs, their signature moves, the boss gear, the win scenes, the loudspeaker and town changes, and freed Columbus. The Phase 4 close-out comes after it, in its own prompt.
The words are already in jimlunsford/freecountry-content, from prompt 1: each run's cards and win cards, each boss's lines and signature move lines, the loss lines, the boss gear, the after-bakalar loudspeaker set, the closing card, town-freed, orders-freed and holdout. Read them there. Don't change them. Nothing from the content repo goes in the public repo: not in code, tests, docs, this saved prompt, commit messages or pull request descriptions. That includes the plot: what happens in a run, what a boss says and what the town becomes. Write about the runs by id and by rule.
If a screen needs a line the content doesn't have, use plain interface words in code and list them for Jim, as before. No content pull request unless the format can't hold something. If it can't, say so first and keep the change as small as content format 4's.
The decisions are 47 to 51, 53, 54, 56 and 59 to 61 in docs/decisions.md. Jim decided three more on Dec 6, 2026. Write them into docs/decisions.md and the Phase 4 section of docs/build-plan.md:

* 62, what a boss run pays: only a win pays. Beat the boss and get about one careful Patrol day's XP and supplies at the boss's level, the boss gear and a second wind. The guards pay nothing on their own, and a loss anywhere in the run pays nothing.
* 63, holdouts after City Hall: they fight at about two-thirds of their numbers and pay about two-thirds. A careful player loses fewer fights, so a day in freed Columbus earns about what a Patrol day did before City Hall.
* 64, boss gear: it can't be sold to Dutch or left behind. If the pack is full, the win waits until the player wears it or makes room.

1. Opening a run

* Bakalar opens with the level 8 briefing (decision 47). The town's Bakalar button, "Soon" now, becomes live. A player who already had that briefing finds it open.
* City Hall opens at level 10, once Bakalar is beaten and set 5 is found. It waits for set 5 the way a briefing waits for its set, and decision 59 already makes every patrol a story event during that wait. Enforce it: a City Hall run can't start until all three are true. Until then the button shows what it waits on.
* One boss button on the town at a time. Once a boss is beaten, the player can't fight it again.
* A run can't start while a fight, an event, a briefing or another run is open, or while the player is out until 0400.

2. A run

* Starting a run uses one patrol (decision 50) and can happen any time of day.
* Each run's cards are in story/<run>.json, shown one a screen with Next. A guard fight follows the card that leads into it, and the boss fight follows the last card. In the approved content that's after cards 2, 4 and 5 for both runs. Record those positions in config/story.php by id, the way invasion night records fight_after, and have bin/content-check check them against each run's card count.
* The fights run on the real fight screen: the two guards by their existing enemy ids, then the boss as enemy bakalar-boss or city-hall-boss, with the boss's lines from its dialogue file.
* Health carries from fight to fight (decision 49). Bandages work and cost supplies as usual. Fall back is off in every fight of a run. Fight it out works as it does in any fight. There is no aid station while a run is open: the aid station and the stash moves refuse it, the way they refuse an open fight.
* Natural healing adds no health while a run is open. A run must never be a way to heal between fights.
* A run, once started, ends only in a win or a loss. A player who leaves comes back to the same card or fight. A reload shows the same screen. A double tap, a resent form or a second tab changes nothing, with the locks and serials the fights, briefings and second wind use. Keep the lock order every action uses: the day, then the patrol, then the story, then the board, with gear where a win gives it.
* Each fight in a run counts on the board like any fight, inside the run's transactions.
* The cop's first move applies to each fight. The other background bonuses apply as in any fight.

3. The signature moves
Both numbers come from the simulator (section 8). Put them in config/balance.php by name.

* warned-strike (Bakalar's boss): the boss warns one round ahead with the warning line, then strikes on its next turn with big damage. Take cover on the warned round blocks most of it, with cover's usual block or a named share of its own. The strike shows the in-cover line or the in-the-open line. Set how often it comes. The warning must be easy to see on the fight screen: the log line, and the threat color.
* extra-guard (City Hall's boss): once a fight, the first time the boss drops under half health, he calls a guard, with the call line. For a named number of rounds the guard fires too, with the guard's line, then leaves with the leaving line. The guard can't be targeted. Set the guard's damage and rounds.
* The careful player's fight plan (decision 46) learns both: Take cover on a warned round, and Bandage earlier while the guard is firing if that's what pays. Show it in docs/decisions.md.

4. Winning and losing

* A loss in any fight of a run is the usual loss (decision 50): carried to the aid station, carried supplies lost, out until 0400. The loss result uses one of the run's loss lines in place of the usual one. The run ends, and the next try starts from the first card. A second wind works after it as after any loss.
* A win comes when the boss goes down. Only a win pays (decision 62). In one transaction, once:
   * XP and supplies, each about one careful Patrol day's worth at the boss's level, as named numbers in config/balance.php. Check the level pace and price pace targets still hold with them, and tune down if they don't.
   * The boss gear into the pack. Boss gear can't be sold to Dutch or left behind (decision 64). If the pack is full, the win shows the full-pack panel until the player wears the boss gear or leaves something else.
   * A second wind through Boards::windFromBoss(), with its line, or the "holding two" line.
   * Bakalar: the "Bakalar beaten" flag, which opens set 5. Its win file's order becomes the current order.
   * City Hall: Columbus freed for this player (section 5).
* Then the win cards, story/<run>-won.json, one a screen. City Hall's win cards lead into the closing card.
* The win pays once. A reload or a replay pays nothing.

5. The town after each boss
Each player's town follows that player's story. A freed town is freed only for the player who freed it.

* After Bakalar: the loudspeaker line on the town comes from the after-bakalar set instead of the first set: one a game day, the same for every player who has beaten Bakalar, shuffled, no repeat until the set has played, changing at 0400. The town art changes.
* After City Hall:
   * The loudspeaker line gives way to the town-freed lines, the same way: one a game day, shuffled.
   * The standing orders come from orders-freed, rotating at 0400. The current order goes away.
   * The town art changes to freed.
   * The town shows the closing card's label as a button that's off, the way unbuilt buttons look.
   * Patrol fights are holdouts (decisions 56 and 63): the same enemies, at a named share of their numbers, about two-thirds, with one of the holdout contact lines, {enemy} filled and capitalized as in the combat log. They pay a named share of what the enemy pays at that risk, about two-thirds. Events, story events, the board and the second wind keep working. XP keeps counting past level 10, as it already does.
* Harlan's corner in the safehouse adds each win scene and the closing card to its replay list. A replay pays nothing.
* Placeholder art by name, in docs/design.md as upgrade candidates: the two bosses' portraits, the town after Bakalar, the freed town, and the two pieces of boss gear.

6. The boss gear

* bakalar-weapon: tier 5 drop numbers, wearable at level 8 (decision 51).
* city-hall-armor: the best armor in Columbus, above any tier 5 drop, wearable at level 10.
* The gear screen shows each with its name and card line from gear/boss-gear.json. Dutch doesn't sell either and won't buy either.

7. Dev tools
Development only and admins only, every use logged, as now. These replace the "Bakalar beaten" stand-in:

* Start a run at any step: a card, a guard or the boss.
* Make the next boss turn the signature move.
* Set a boss beaten or not, Bakalar or City Hall, with what a win would set, but no pay.
* Free Columbus or take it back, for testing the town.
* Reset the bosses.

8. The simulators

* The fight simulator plays whole runs: the careful player at the boss's level, in Dutch's weapon and armor for that level and the best kit (decision 44), from full health, with the fight plan. City Hall also wears Bakalar's weapon (decision 51). Report the win rate for each run, overall and by background, and where runs are lost: which guard, or the boss.
* Targets: each run is won 40% to 60% of the time (decision 48). Also report the rate for a player who ignores the warnings, so the strike's number shows it matters, and for one a level under the boss's.
* The career simulator plays the runs in place of story.simulated_bakalar_days, which goes away. Once a run is open, the careful player starts it at the start of each game day, at full health, before patrolling. A loss ends the day. A win, and the day goes on. The careers never use a second wind.
* Report, on Quiet, Patrol and Hunt: the days from each run opening to its win, on average and at the 90th percentile, and the day Columbus is freed. Add targets: each boss takes about 2 days of trying on average. Columbus is freed in about a month on Patrol, about two months on Quiet, and in about half Patrol's time on Hunt.
* After City Hall: report days lost, XP a day and supplies a day against holdouts, on every risk, next to the same numbers at level 10 before City Hall. Set the two shares so a careful player loses clearly fewer days than before, and a day's XP and supplies land within 10% of what they were before (decision 63). Add those as targets.
* Every Phase 3 target and every Phase 4 target still holds: the level pace, the price pace, the story pace, the board and the rest. If a boss win's XP or supplies move one, tune the win down, and say so.

9. The database

* New tables or columns for a player's run: which run, its step, its serial and when it started, and for each boss whether it's beaten. Columbus freed can follow from City Hall beaten.
* Rollback: the release before must keep working after a rollback, with no run open and with one open. Say how.
* Deleting a player deletes their run rows, and bin/player delete counts them.

Tests

* Bakalar opens with the level 8 briefing. City Hall waits for level 10, Bakalar and set 5, and says what it waits on.
* A run uses one patrol, shows its cards in order, fights both guards and the boss in order, carries health, allows Bandages, and refuses Fall back. The aid station and the stash refuse an open run. Natural healing adds nothing during a run.
* A reload, a double tap, a resent form and a second tab change nothing.
* The warned strike warns a round ahead, and cover blocks most of it. The extra guard comes once, under half health, for its rounds, and leaves.
* A loss anywhere ends the run as the usual loss, with a run loss line. A second wind works after it.
* A win pays once: the XP, the supplies, the gear, a second wind, and the flag or freed Columbus. A full pack holds the boss gear until there's room. Boss gear can't be sold or left.
* A beaten boss can't be fought again.
* The loudspeaker set after Bakalar, and the freed lines, freed orders, freed art and the closing label after City Hall, for that player only.
* Holdouts after City Hall: weaker by their share, with a holdout line, paid by their share.
* Harlan's corner replays the wins and the closing card and pays nothing.
* The dev tools exist only in development.
* The content check for the run card positions.
* The simulator targets.

Done when

* Jim, with the dev tools, opens Bakalar, plays the run through both guards to the boss, sees the strike warned and takes cover, wins, reads the win cards, gets the gear and a second wind, and sees the town and loudspeaker change.
* He loses a run and sees a run loss line.
* He reaches City Hall, sees it wait for set 5, plays the run, sees the extra guard, wins, reads the win cards and the closing card, and sees freed Columbus: the freed lines, freed orders, the closing label and holdouts on patrol.
* composer check passes. bin/content-check passes on content-sample/ and on the content repo. The code still runs on content-sample/ alone.
* The simulators hit every target, or the report lists what's out of reach and why.

Report

* What changed, and whether the content repo needed anything.
* The boss numbers, the guards' numbers in a run, the signature move numbers, the win's XP and supplies, the holdouts' two shares, and the boss gear's numbers.
* The run win rates, overall, by background and where runs are lost, with the rates for ignoring warnings and a level under.
* The career table: days to each boss and the day Columbus is freed, on every risk, and the holdout table.
* Every target, and any that moved.
* Any config key to add on the server before deploying.
* Any sudo command, one at a time.
* How Jim tests it after `sudo freecountry-deploy dev`.
* Any line a screen needed that the content doesn't have.
* What's next: the Phase 4 close-out.
