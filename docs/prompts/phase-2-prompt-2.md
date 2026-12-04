# Phase 2, prompt 2 of 3: patrol and fights

The build prompt for this step, saved word for word. The one change: the server's hostname is replaced by "the server".

---

# Phase 2, prompt 2: patrol and fights

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server. Save this prompt word for word as docs/prompts/phase-2-prompt-2.md, with the server's hostname replaced by "the server."

This prompt makes the Patrol tab work: pick a risk, land on a fight or an event, play it through, see the result. Prompt 3 adds the aid station screen, natural healing, the stash and the balance pass. The Phase 2 targets in docs/decisions.md are the goal. Build to them and prove them with the simulator below.

No new story text. Every line a player reads comes from the content folder. Screen chrome (button labels like "Attack", headings, numbers) is fine in code. If a screen needs a line the content doesn't have, use plain interface wording and list it in the report for Jim to decide.

## 1. Patrol

- The Patrol tab and the town's Patrol button open the patrol screen. Mark both available.
- The player picks Quiet, Patrol or Hunt. Each says in plain words what it means: Quiet is safer and pays half, Hunt is harder and pays double.
- A patrol uses one of the day's 15, whatever it lands on. With no patrols left, or out until 0400, the screen says why and offers the way back to town.
- Each patrol is a fight or an event. Events: about 1 in 5 on Patrol, a bit more on Quiet, a bit less on Hunt. Each chance is a named number in config/balance.php.
- The enemy: one of the eight Columbus enemies, about half Russia and half El Corredor. Scouts mostly on Quiet, heavies mostly on Hunt, riflemen and specialists in between. The role weights for each risk live in config/balance.php.

## 2. Events

- Run them from config/events.php and the content: the scene, the choices as buttons, then the result.
- Outcomes as recorded: gain or lose supplies or health by size, or a fight with a named enemy, with "sometimes" at events.sometimes_percent.
- An event never drops a player below 1 health. A loss of supplies comes out of carried supplies and never goes below 0.
- An event that turns into a fight starts that fight right away, at the patrol's risk, and pays at that risk.
- The result shows the choice's line (or its "sometimes" line) and what changed, as numbers.

## 3. Fights

- Stats: Health, Attack and Defense. The player's base Attack and Defense are named numbers; Phase 3 adds levels, gear and background bonuses on top. Each enemy role has its own Health, Attack, Defense, XP and supplies. A specialist's signature move is a later decision: in this phase, roles differ only in their numbers.
- Each round the player picks a move and the enemy answers:
  - Attack: a normal hit, or a miss.
  - Aim: no hit this round. The next Attack hits harder. The bonus is lost if the next move isn't Attack.
  - Take cover: raises Defense for the round, so the enemy's hit does less.
  - Bandage: spends carried supplies to heal. The button shows its cost. With too few carried supplies it heals nothing, the content's empty-bandage line shows, and the enemy still gets its turn.
  - Fall back: try to escape. Success ends the fight: no XP, and the patrol still counts. Failure gives the enemy a hit that can't miss, and the fight goes on.
  - Fight it out: plays Attack every round until the fight ends, then shows the whole log. It never bandages or falls back.
- Hit chance and damage come from Attack against Defense, with a little randomness. Write the formulas in plain words in docs/decisions.md.
- Fights average 3 to 5 rounds at every risk.
- The combat log uses the content: the enemy's contact line when the fight starts, its attack lines, the combat log groups, and its down line when it loses. {enemy} is filled with the enemy's in-line name, capitalized at the start of a line. {dmg}, {heal}, {cost} and {hp} are filled with numbers. The low-health line shows when health drops under a named threshold.
- The fight lives on the server. A reload shows the same fight, never a new roll. A move counts once: a double tap or a resent form can't play two moves or replay a round, and two open tabs can't both play it. Nothing the player sends can set an outcome.
- One fight at a time. An unfinished fight must be finished before the next patrol, and it stays open across 0400, so waiting for the reset never dodges a loss.
- All randomness comes from one injectable source, seeded in tests and the simulator.

## 4. After the fight

- Win: the content's headline, then the XP and supplies earned, scaled by risk and added to the player. Store XP now; levels and the level-up banner come in Phase 3.
- Lose: the headline, all carried supplies gone, the out-until-0400 lock, and the line that goes under every loss. The Aid station button goes to the town until prompt 3 builds the aid station.
- Fell back: the headline, no XP, the patrol counts.
- Each result offers the next patrol (when one is allowed) and the town.

## 5. Healing prices and the simulators

Prompt 3 builds the aid station screen and natural healing, but the simulators need their prices now.

- Add to config/balance.php: the aid station's price in supplies per point of health, set so a full heal costs about what 2 Patrol wins bring in; and natural healing, empty to full in about 4 hours. Prompt 3 uses both.
- Build two simulators, runnable from bin/ and used by the tests with fixed seeds:
  - Fights: for each risk and each enemy, the win rate, average rounds, health lost, XP and supplies.
  - Days: a careful player plays 15 patrols in one sitting. Careful means they heal to full at the aid station price whenever health drops under half and their carried supplies allow it, and they Bandage in a fight when low. A Patrol player picks Patrol every time. A hunter picks Hunt for most patrols. No natural healing: one sitting is the worst case.
- Tune the starter numbers until the simulators hit the targets, then hold them in tests with a fair margin:
  - On Patrol, about 1 day in 5 ends in a loss.
  - Hunting a lot, about every other day ends in a loss.
  - Fights average 3 to 5 rounds at every risk.
  - Quiet pays half and Hunt double what Patrol pays.
  - A full heal costs about 2 Patrol wins.
- Put the simulators' results table in docs/decisions.md and in the report.

## 6. Screens

- Built on the scene card and the existing components, phone first, working without JavaScript.
- The fight: the enemy's name, role and card line, a placeholder portrait by enemy id, both health bars with numbers, the moves as big buttons with Fight it out set apart, and the log under them.
- The event: its title, scene and choices.
- Placeholder art by name for each enemy and one event scene, listed in docs/design.md as upgrade candidates.

## Tests

Combat math; every move; the hit and damage formulas; fall back both ways; Fight it out; Bandage with and without supplies; the event floor at 1 health; supplies never below 0; the patrol count; the lock; no patrol while a fight is open; a reload showing the same fight; a resent move refused; a fight left open across 0400; the simulator targets; and the content check for every line the new screens read.

## Done when

- Jim plays a full day on dev: Quiet, Patrol and Hunt; fights won, lost and fallen back from; events with choices; Bandage and Fight it out. A loss locks him out until 0400 with his carried supplies gone, and the dev tools bring him back.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo. No content changes are expected. If one is needed, say why and make it a content repo pull request.
- The simulators hit the targets.

## Report

What changed; the simulators' table; the formulas in plain words; any config key to add before deploying; any sudo command, one at a time; how Jim tests it after `sudo freecountry-deploy dev`; any line a screen needed that the content doesn't have; and what's next.
