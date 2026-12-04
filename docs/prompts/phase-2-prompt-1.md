# Phase 2, prompt 1 of 3: content and the town

The build prompt for this step, saved word for word. The one change: the server's hostname is replaced by "the server".

---

# Phase 2, prompt 1: content and the town

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server.

This message has two parts. Everything above the line that starts "PRIVATE CONTENT BELOW" is this prompt. Save it word for word as docs/prompts/phase-2-prompt-1.md, with the server's hostname replaced by "the server." Everything below that line is Writing Batch 1: story text Jim approved on Dec 3, 2026. It is private. It goes only in jimlunsford/freecountry-content. None of it goes in the public repo: not in code, tests, docs, the saved prompt, commit messages or pull request descriptions.

Phase 2 builds the core loop in three prompts:

1. Content and the town (this prompt): the batch saved as content, the player's game day, the 0400 reset, the town screen and the dev test tools.
2. Patrol and fights: Quiet, Patrol and Hunt, events, the combat engine with a fight simulator, the eight enemies and after the fight.
3. The aid station, healing, the stash and the balance pass.

## Phase 2 targets (decided Dec 3, 2026)

Write these into docs/decisions.md and the Phase 2 section of docs/build-plan.md now, so prompts 2 and 3 build to them. Each number goes in config/balance.php when the code that uses it is built.

- A day of play takes 10 to 15 minutes: 15 patrols a day, fights of 3 to 5 rounds.
- Quiet pays half, Patrol pays normal, Hunt pays double. Hunt's better chance of enemy gear comes with gear in Phase 3.
- Difficulty: a careful player who heals when hurt ends the day in the aid station about 1 day in 5 on Patrol, and about every other day if hunting a lot. Most losses come from pushing on with low health. A fight simulator in the tests proves the odds (prompt 2).
- Healing: natural healing takes a player from empty to full in about 4 hours. A full heal at the aid station costs about what 2 Patrol wins bring in. Everyone is at full health at 0400.
- Events: about 1 patrol in 5 is an event instead of a fight, a bit more on Quiet and a bit less on Hunt. An event can cost health or carried supplies but never drops a player below 1 health. Some events turn into a fight, which works like any other fight.
- Enemies: the eight Columbus enemies. Scouts show up mostly on Quiet, heavies mostly on Hunt. Phase 3 adds the other 16.
- Starikov's loudspeaker: one line per game day, the same for everyone, changing at 0400. The order is shuffled, and no line repeats until all 30 have played.
- Harlan's standing orders: one at a time, changing at 0400. Phase 4 briefings add milestone orders on top.

## 1. The content repo

Branch and pull request in jimlunsford/freecountry-content.

- Follow docs/content-format.md. Use the folders and formats that already fit: dialogue/ for Starikov, Harlan, the eight enemies (card, contact, attack and down lines), the combat log, the after-the-fight headlines and Sgt. Ana Reyes's aid station lines; events/ for the 40 events.
- Copy the approved lines exactly. Don't edit, add or improve story text. The intro paragraph and the note at the top of each part are review notes, not content.
- The events need two things the format doesn't hold yet: a choice that usually ends one way and sometimes another, each with its own line, and a choice whose only result is a number, with no line after it. Make the smallest format change that holds both. Update docs/content-format.md, bin/content-check and its tests, and content-sample/ to match, and record the change in docs/decisions.md.
- An event with no choice in the batch gets one choice labeled "Move on."
- Ids are plain lowercase: recon-scout, motor-rifleman, dog-team, vdv-paratrooper, halcon, sicario, enforcer and monstruo-crew for the enemies, and a short id from each event's title for the events (cellar-door, fever, wide-tracks). Shown names keep their accents: Halcón.
- Add the story's characters to filters/reserved-names.json so nobody can pass as one: Col. Oleg Starikov, Lt. Col. Pavel Rudakov, Maj. Tuck Harlan, Emilio Arteaga (El Libro), Dutch Kessler and Sgt. Ana Reyes. Block their full names, their ranked names and the unusual surnames, but not common surnames on their own. A player named Reyes or Harlan can still sign up.
- bin/content-check must pass on the content repo.

## 2. The game logic, in the public repo

Branch and pull request in jimlunsford/freecountry. No story text in it.

- Record the batch's game logic by id: each enemy's faction and role, and what each event choice does (gain or lose supplies or health, small or medium; start a fight with a named enemy; usually one result, sometimes another). Keep it where prompt 2 can read it, with every size and every chance as a named number in config/balance.php. This prompt records it; prompt 2 wires it into patrols.
- content-sample/ gets a placeholder file for every new id, in the same format, so the game runs without the private repo. A test checks that the logic and content-sample/ name the same ids.

## 3. The game day and the 0400 reset

- Each player has a game day: patrols left (15), health, supplies carried, and whether they're out until 0400 after a loss. Add migrations as needed.
- At 0400 Eastern, through GameClock: patrols refill, health goes to full and the out-until-0400 lock lifts. Carried supplies stay carried.
- The reset must be right even if no scheduled job ever runs: a player's day rolls over the first time the game sees them in a new game day. Add a cron job or timer only if something must happen on schedule. If nothing needs one yet, don't add one, and say so. That changes the plan's "plain cron job" for the reset, so record it in docs/decisions.md.
- Tests: the reset, the days daylight saving time starts and ends, and a player who skips several days.

## 4. The town screen

- Built on the scene card, with placeholder art loaded by name.
- Status strip: health, patrols left and supplies carried.
- Harlan's standing order for the game day and Starikov's loudspeaker line for the game day. Pick both from the game day itself where you can, so they need no stored state.
- Action buttons: Patrol and Aid station show "Soon" until prompts 2 and 3 build them. The Scavenger shows "Soon" until Phase 3. No boss button yet.
- A countdown to 0400 on the 24-hour clock. It works without JavaScript; a little JavaScript may keep it ticking.
- Mark the Town tab available.

## 5. Dev test tools

- Development only and admins only. In production they don't exist: no route, no button, and a test proves it.
- Jump to the next 0400 (roll your game day over now), set your health, give yourself supplies, set patrols left, set your level (stored now, used in Phase 3) and clear the out-until-0400 lock.
- Log every use.

## Done when

- Jim logs in on the dev site and sees the town: his health, patrols and supplies, Harlan's order, Starikov's line and the countdown. He uses the dev tools to jump to 0400 and sees a new line, a new order and his day reset.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo.
- The code still runs on content-sample/ alone.

## Report

What changed in each repo; merge order (the content pull request first); any config key to add on the server before deploying; any sudo command, one at a time; how Jim tests it after `sudo freecountry-deploy dev`; anything in the batch that didn't fit, listed for Jim to decide; and what's next.
