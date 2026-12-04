# Phase 3, prompt 1 of 3: levels and growth

The build prompt for this step, saved word for word. The one change: the server's hostname is replaced by "the server". The second part of the message, Writing Batch 2, is private story text. It went only to the content repo, so it is not here.

---

# Phase 3, prompt 1: levels and growth

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server.

This message has two parts. Everything above the line that starts "PRIVATE CONTENT BELOW" is this prompt. Save it word for word as docs/prompts/phase-3-prompt-1.md, with the server's hostname replaced by "the server." Everything below that line is Writing Batch 2: story text Jim approved on Dec 4, 2026. It is private. It goes only in jimlunsford/freecountry-content. None of it goes in the public repo: not in code, tests, docs, the saved prompt, commit messages or pull request descriptions.

Phase 3 builds gear and growth in three prompts:

1. Levels and growth (this prompt): the batch saved as content, XP and levels to 10, the level-up banner, level growth, enemy growth, a gear stand-in, background bonuses, the background cards at sign-up and the three lines Phase 2 was missing.
2. Gear, drops and the other 16 enemies: the weapon, armor and kit slots, the 10-item pack, level requirements, the gear screen, enemy drops and all six factions on patrol.
3. Dutch's shop and the balance pass: buy and sell, fixed basics plus rotating stock at 0400, the mechanic's better trades, prices from the simulator and the Phase 3 close.

## Phase 3 decisions (Dec 4, 2026)

Write these into docs/decisions.md and the Phase 3 section of docs/build-plan.md now, so prompts 2 and 3 build to them. Each number goes in config/balance.php when the code that uses it is built.

- Level pace: a fast start, then a slower finish. A careful Patrol player reaches level 2 on day one, level 4 by the end of the first week and level 10 around day 25, leaving the last days of Columbus for the bosses. A hunter gets there in about half the time.
- Quiet pays half per day: a careful player's full day on Quiet earns about half a Patrol day's XP (today it's about 41%), so freeing Columbus on Quiet takes about 2 months. Quiet stays the safe road, about 1 day in 10.
- A level adds health plus a small bump to Attack and Defense, automatically. Gear adds more on top. The best gear matters about as much as level.
- Enemies grow with the player's level, but slower than the player does. The Phase 2 targets hold for a careful player wearing the gear Dutch sells at their level. Hunt keeps the real challenge.
- Gear comes in five tiers across Columbus. Dutch gets a new weapon and armor every 2 levels: levels 1, 3, 5, 7 and 9. Drops come in the same tiers with faction names and are a little better than Dutch's. Kit items (scope, trauma kit, plate carrier insert, radio) come in two or three grades.
- Gear keeps pace: a careful player can afford each new tier, weapon and armor, around the day they reach its level, on every risk. Quiet's supply pay is tuned so a Quiet player can afford gear on Quiet's slower schedule. Exact prices come from the simulator.
- Drops are rare: on Patrol about one per tier (one every five days or so), about three per tier on Hunt, almost none on Quiet. Dutch stays the main way to gear up, and extra gear sells to him for supplies.
- Faction mix in Columbus: about two-thirds of fights are Russia and El Corredor, and one-third are the other four factions (China, North Korea, Iran's cells, La Llave). Each outsider faction turns up about once a day on Patrol.
- Gear names tell the story: early gear is what a Columbus local has, climbing to captured and military gear. Drops carry their faction's real designations. No brand names anywhere.
- Background bonuses, locked in the design, are small tweaks, and no background should be the obvious pick. Mechanic: better trades with Dutch. Nurse: heals more at the aid station. Hunter: more supplies. Cop: spots ambushes. Veteran: hits harder. Farmer: more health. Firefighter: takes a little less damage.

## 1. The content repo

Branch and pull request in jimlunsford/freecountry-content.

- Follow docs/content-format.md. Copy the approved lines exactly. Don't edit, add or improve story text. The batch's intro, the notes at the top of each part and any paragraph that explains rules or the story behind the lines are review notes, not content.
- The batch holds:
  - the other 16 enemies: card, contact, attack and down lines and in-line names, like the eight;
  - gear names and card lines: Dutch's weapons and armor, the kit grades, the faction drop ladders and each faction's drop card line;
  - Dutch's garage lines;
  - the level-up lines;
  - the seven background cards;
  - three lines Phase 2 was missing: the safehouse walk-in line, Reyes when a fight or event is still open, and Reyes's partial heal.
- Ids are plain lowercase.
  - Enemies: pathfinder, pla-infantryman, drone-operator, rocket-team, infiltrator, kpa-rifleman, raider, shock-trooper, cell-lookout, insurgent-rifleman, saboteur, sniper-team, spotter, gunrunner, smuggler, breacher.
  - Factions: china, north-korea, iran-cells, la-llave.
  - Gear: a short id from each name (farm-shotgun, ak-74m, 6b23-vest).
  - Backgrounds keep their existing ids.
- Use the folders that already fit. Where the format doesn't hold something yet, like gear or a background card with its bonus line, make the smallest change that holds it. Update docs/content-format.md, bin/content-check and its tests, and content-sample/ to match. Record the change in docs/decisions.md.
- Tokens: Dutch's lines use {cost} and {supplies}. The partial heal uses {heal} and {cost}. bin/content-check allows each list only its own tokens.
- bin/content-check must pass on the content repo.

## 2. The game logic, in the public repo

Branch and pull request in jimlunsford/freecountry. No story text in it.

- Record the 16 enemies' faction and role in config/enemies.php now. The batch labels each one. They stay off patrol until prompt 2 sets the faction mix, so today's faction weights don't change.
- Gear and Dutch's lines get no game logic in this prompt. If bin/content-check needs logic to match the ids, add the smallest stand-in and say what prompt 2 replaces.
- content-sample/ gets a placeholder for every new id and list. A test checks that the logic and content-sample/ name the same ids.

## 3. XP and levels

- Levels run 1 to 10, from XP. player.max_level stays the cap. Past level 10, XP keeps counting, so nothing is lost when a later chapter raises the cap.
- The XP to reach each level is a table in config/balance.php, tuned to the level pace by the career simulator (section 6).
- Existing players keep their XP and get the level it earns, quietly: no banner for levels earned before this deploy.
- A level adds health, Attack and Defense, each a named number per level. Full health rises, and current health rises by the same amount. A level-up is not a full heal.
- The town's status strip shows the level and an XP bar to the next level. The win result shows the XP earned and how close the next level is.
- The level-up banner shows on the result screen when a win crosses a level mark, from a patrol or an event fight. It shows the new level, one line from the content's level-up lines, and what grew, as numbers. A win that crosses two marks shows one banner with the higher level. The lines rotate so a player never sees the same one twice in a row.
- The dev tools' set level now sets XP to that level's mark and applies its growth. Add set XP, so Jim can land just under a mark.

## 4. Enemy growth

- Enemies grow with the player's level by smaller named steps than the player's: health, Attack and Defense per level, per role.
- XP and supplies per win may grow with level too. Choose the simplest way that hits the targets in section 6, and say which you chose.
- Anything that's a flat number today but should keep pace with level, like Bandage and event supplies, either grows with level or becomes a share of full health. List each choice. A full aid station heal still costs about 2 Patrol wins at every level.
- Quiet's XP pay may split from its supply pay to hit its pace. Prompt 3 tunes the supply side.

## 5. The gear stand-in and background bonuses

- Gear budget: config/balance.php gets the Attack a weapon adds and the Defense an armor adds at each of the five tiers. Tier 5's weapon and armor together add about as much as the levels from 1 to 10 do. Lower the base Attack and Defense so a level-1 player with tier-1 gear has today's numbers. That keeps the Phase 2 targets at level 1.
- Until prompt 2 builds real gear, every player fights as if wearing Dutch's tier for their level. Keep this stand-in in one place, so prompt 2 can swap it for what the player actually wears. The simulators use the same budget.
- Background bonuses, each a small named number:
  - Nurse: the aid station heals more for the same supplies.
  - Hunter: more supplies from every win.
  - Cop: spots ambushes. When an event's "sometimes" result is a fight, a cop sees it coming a named share of the time and gets the "usually" result instead.
  - Veteran: hits harder.
  - Farmer: more full health.
  - Firefighter: takes a little less damage.
  - Mechanic: better trades with Dutch. Prompt 3 wires it. Record the number now.
- Sign-up shows each background's card from the content, with its bonus in plain words.

## 6. The simulators

- The day simulator plays every level from 1 to 10, with the player wearing their level's tier. It runs for Quiet, Patrol and Hunt, and for each background.
- A new career simulator plays a careful player day after day from level 1. It reports the day they reach each level on Quiet, Patrol and Hunt.
- Tune until these hold, then hold them in tests with a fair margin:
  - Pace on Patrol: level 2 on day one, level 4 by day 7, level 10 around day 25.
  - Pace on Hunt: level 10 in about half the Patrol time.
  - Pace on Quiet: a day's XP is about half a Patrol day's, and level 10 takes about 2 months.
  - At every level, for a careful player wearing their tier: about 1 day in 5 lost on Patrol, about every other day lost when hunting a lot, about 1 day in 10 lost on Quiet, and fights of 3 to 5 rounds. A small drift to the easy side as levels climb is the "pull ahead" the decision wants. Hunt stays near its target at every level.
  - No background is the obvious pick: none is far better than the others on days lost, XP or supplies. The mechanic's edge shows up in prompt 3.
- Report how a player with no gear does at levels 5 and 10.
- Put these tables in docs/decisions.md and in the report:
  - the level table: XP, health, Attack, Defense and enemy growth;
  - the career days;
  - the day results by level, risk and background.

## 7. The three missing lines

- The Safehouse screen gets its walk-in line.
- At the aid station, Reyes's line shows when a fight or event is still open. Her partial heal line shows when the supplies pay for only part of a heal. These replace the plain interface wording Phase 2 used.

## Tests

- The XP table, and the level from XP.
- A level-up's growth, with current health rising by the same amount.
- One banner for a win that crosses two levels.
- No banner for levels earned before the deploy.
- The cap at 10, with XP still counting.
- Enemy growth by level.
- The gear stand-in.
- Each background bonus, including the cop's ambush check on a seeded "sometimes" fight.
- The simulator targets at every level, and the career pace.
- The content check for every new list and token.

## Done when

- Jim plays on dev and wins his way to a level-up. He sees the banner and a new line, and his health, Attack and Defense grow. The dev tools set him to levels 5 and 10, and patrols feel right at each.
- A new test account sees the background cards at sign-up.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo. The code still runs on content-sample/ alone.
- The simulators hit the targets.

## Report

- What changed in each repo, and the merge order (the content pull request first).
- The tables.
- Any config key to add on the server before deploying.
- Any sudo command, one at a time.
- How Jim tests it after `sudo freecountry-deploy dev`.
- Anything in the batch that didn't fit, listed for Jim to decide.
- Any line a screen needed that the content doesn't have.
- What's next.
