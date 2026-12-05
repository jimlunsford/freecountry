# Phase 4, prompt 1 of 3: the story path

The build prompt for this step, saved word for word. It already calls the server "the server", so nothing is replaced. The second part of the message, Writing Batch 3, is private story text. It went only to the content repo, so it is not here.

---

# Phase 4, prompt 1: the story path

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server.

This message has two parts. Everything above the line that starts "PRIVATE CONTENT BELOW" is this prompt. Save it word for word as docs/prompts/phase-4-prompt-1.md, with the server's hostname replaced by "the server." Everything below that line is Writing Batch 3: story text Jim approved on Dec 5, 2026. It is private. It goes only in jimlunsford/freecountry-content. None of it goes in the public repo: not in code, tests, docs, the saved prompt, commit messages or pull request descriptions. That includes the plot: what the story events reveal, what happens at each boss and how Columbus ends.

Phase 4 builds the story in three prompts:

1. The story path (this prompt): the batch saved as content, invasion night with the guided fight, Harlan's briefings at levels 2, 4, 6 and 8, and the 15 story events in order with the intel they leave.
2. Bounties and the second wind: the safehouse board with three jobs at 0400, and earning, holding and using a second wind.
3. The bosses: the Bakalar and City Hall runs, their signature moves, boss gear, the win scenes, the loudspeaker and town changes, and freed Columbus. Then the Phase 4 close-out.

## Phase 4 decisions (Dec 5, 2026)

Write these into docs/decisions.md and the Phase 4 section of docs/build-plan.md now, so prompts 2 and 3 build to them. Write them as rules, with no story. Each number goes in config/balance.php when the code that uses it is built.

- 47, briefings: Harlan calls the player in at levels 2, 4, 6 and 8. The level 8 briefing opens Bakalar. City Hall opens at level 10, once Bakalar is beaten. For a careful Patrol player that's about days 1, 6, 12 and 18, with City Hall around day 25.
- 48, boss difficulty: a careful player at the boss's level, in Dutch's weapon, armor and best kit for that level (decision 44), wins about 1 run in 2, guards included. A boss takes about 2 days.
- 49, a boss run: two guard fights, then the boss, back to back. Health carries through. Bandages work. There's no aid station between fights and no falling back. Lose any fight and the run is over, the usual loss.
- 50, what a run costs: one patrol, any time of day. A loss is the usual loss (out until 0400, carried supplies gone), so in practice it's one losing try a day.
- 51, boss gear: a step ahead. The Bakalar boss's piece has tier 5 drop numbers and can be worn at level 8. The City Hall boss's piece is the best in Columbus, above any tier 5 drop. Every player who reaches the next fight has the piece, so the next fight is tuned with it on.
- 52, bounties: three small jobs on the safehouse board at 0400. Each finishes on its own as the player patrols, and each can be finished in a day on every risk. They pay supplies only. XP stays with fights, so the level pace holds.
- 53, the second wind: used after a loss, it puts the player back on their feet at half health and lifts the lock. Carried supplies stay lost. One a day. Earned every fifth day the player finishes all three bounties, and from each boss win. A player holds at most two. The balance targets are measured without it.
- 54, story events: 15 story events in five sets of three. A set unlocks after invasion night, after the briefings at levels 2, 4 and 6, and after the Bakalar win. Sets come in order; within a set, any order. Each event turns up once, and all three of a set come before the next step: the next briefing, or City Hall for the last set. A story event takes the place of a normal event; it doesn't add events to the day. Every result ends with an intel line the briefings can count on.
- 55, invasion night: about three minutes. Scene cards, a guided fight the player can't lose that asks for each move, two cards meeting Harlan, then the town.
- 56, after City Hall: Columbus stays live. Mop-up patrols meet weaker holdouts, bounties keep running, the town shows freed, XP keeps counting, and a closing card points to the next town, marked as coming.
- 57, the story: decided and written. It lives in the content repo only.
- 58, Writing Batch 3: approved Dec 5, 2026, all four parts.

## 1. The content repo

Branch and pull request in jimlunsford/freecountry-content.

- Follow docs/content-format.md. Copy the approved lines exactly. Don't edit, add or improve story text.
- Not content: each part's intro paragraph, each part's "Notes for the build", card titles and labels like "Card 3: The bridge." or "Contact:", and the bracketed effects like [Supplies, small.]. Card titles are for the build. The bracketed effects become event logic in the public repo (section 2).
- The batch holds:
  - invasion night: seven cards, the first with a line for each background, and the guided fight's contact line, five move lines and win line;
  - four briefings: a few cards each, a supply drop and a new order line; the level 8 briefing has a line for each background;
  - 15 story events in five sets: a scene, two choices, the results ("usually" and "sometimes" where given) and an intel line;
  - the two boss runs: approach cards, each boss's in-line name, contact, attack and down lines, the signature move's lines, the loss lines, the win cards, and the new order after the first boss;
  - two pieces of boss gear, each a name and a card line, in the gear format;
  - a second loudspeaker set, used after the first boss;
  - after the last boss: the closing card and its label, the freed-town lines, Harlan's freed standing orders and the holdout contact lines;
  - bounties: the board line, 12 jobs and the done lines;
  - the second wind: its name, card and lines.
- Ids are plain lowercase and say nothing about the plot:
  - invasion-night;
  - briefing-1 to briefing-4;
  - story-1 to story-15, in sets set-1 to set-5, numbered as the batch numbers them;
  - boss runs bakalar and city-hall, and the bosses as enemies bakalar-boss and city-hall-boss;
  - boss gear bakalar-weapon and city-hall-armor;
  - the second loudspeaker set after-bakalar, beside the existing set; town-freed for the freed-town lines; orders-freed for the freed standing orders; holdout for the holdout lines;
  - bounty jobs, a short id from each: riflemen, scouts, russia-wins, corredor-wins, wins, events, no-bandage, aimed-shot, steady-shot, no-fall-back, stash, other-wins;
  - second-wind.
- Use the folders that already fit. Where the format doesn't hold something yet, like scene-card sequences with a line per background, or an event's intel line, make the smallest change that holds it. Call it content format 4. Update docs/content-format.md, bin/content-check and its tests, and content-sample/ to match. Record the change in docs/decisions.md.
- Tokens: bounty jobs use {count}. Holdout lines use {enemy}, filled with the enemy's in-line name and capitalized at the start of a line, like the combat log. bin/content-check allows each list only its own tokens. Story cards, story events and boss lines get none.
- bin/content-check must pass on the content repo.

## 2. The game logic, in the public repo

Branch and pull request in jimlunsford/freecountry. No story text in it.

- Story events by id: each choice's effect from the batch's brackets (no change; supplies small or medium; supplies lost, small; health, small; or a fight with a named enemy by its existing id), with "usually" and "sometimes" the way Phase 2 events work. Which set each event is in.
- Boss runs by id, recorded now for prompt 3: each run's two guards by their existing enemy ids, and its boss. The boss gear ids, with their slots. The bounty job ids and the second wind id. Add the smallest stand-in logic that lets bin/content-check match the ids, and say what prompts 2 and 3 replace.
- content-sample/ gets a placeholder for every new id and list. A test checks that the logic and content-sample/ name the same ids.

## 3. Invasion night

- A player's first visit after they verify and log in opens invasion night, before the town. It plays once per player. Until it's done, the town and the patrol screen send the player back to it.
- Scene cards in the existing scene-card look, phone first, one card a screen with a Next button. Placeholder art by name, listed in docs/design.md as upgrade candidates.
- The first card shows the player's background line.
- The guided fight runs on the real fight screen against the recon scout. Each step shows the soldier's line, and only the move it asks for is live; the other moves show but wait. Fall back and Fight it out are off. The fight is scripted, not rolled, so the player can't lose. It asks for Attack twice: once to open, once to finish after Aim. Every other move once.
- Invasion night pays no XP or supplies, uses no patrol, doesn't count as a fight won, can't drop gear and leaves the player at full health.
- Progress is stored on the server. A reload shows the same card. A double tap, a resent form or a second tab changes nothing, with the same locks and serials the fight screen uses.
- The last card's button, Report in, opens the town and unlocks set 1.

## 4. Briefings

- At levels 2, 4, 6 and 8, once the set before it is found (section 5), Harlan's order line on the town screen becomes a button: "Harlan wants to see you."
- A briefing must be opened before the next patrol. The patrol screen says so and links to it. A player can skip to the last card, which shows the order and the supply drop, so skipping never costs the drop.
- The supply drop is a named number per briefing in config/balance.php, paid once into carried supplies. Keep it small, and check the price pace targets still hold with it.
- The new order becomes the current order. The town shows it above the standing order line, which keeps rotating as it does now. It stays until the next briefing's order replaces it.
- The level 8 briefing shows the line for the player's background, and opens Bakalar. Store that now. Until prompt 3 builds the run, the town's boss button shows "Soon", the way unbuilt buttons did in earlier phases.
- If a player has passed more than one milestone, the briefings come one at a time, in order, each after its set.
- The Safehouse gets Harlan's corner: every briefing the player has had, to replay, with no second drop. Under it, the intel list: every intel line the player has found, in order.

## 5. Story events

- Sets unlock by decision 54. Set 5 unlocks on a stored "Bakalar beaten" flag that prompt 3 sets. Until then, only the dev tools set it.
- While a set has events the player hasn't found, a patrol's event can be a story event from that set, in place of a normal event, at a named share. Design the rule so a careful player on every risk finds each set before reaching the next milestone level in nearly every career. If the player reaches the level first, the briefing waits until the set is found, and the share rises until it is. Record that City Hall will wait for set 5 the same way; prompt 3 enforces it.
- Story events run like Phase 2 events: the choices as buttons, the result with its line and what changed, "sometimes" at events.sometimes_percent, never below 1 health, supplies never below 0. A fight starts at the patrol's risk and pays at that risk. The cop's first move applies.
- Every result ends with the event's intel line, whatever the choice. The intel is stored for the player once.
- The same locks, serials and stale-form protection as events.

## 6. Existing players

Every player who exists at deploy sees invasion night on their next visit and starts the story at set 1. The briefings for levels they've already passed come in order, each after its set.

## 7. Dev tools

Development only and admins only, every use logged, as now:

- Replay invasion night.
- Set the story step: invasion night done, briefings had (0 to 4) and sets found (0 to 5).
- Make the next patrol's event a story event.
- Set or clear the "Bakalar beaten" flag, a stand-in until prompt 3.
- Reset the story.

## 8. The database

- New tables or columns for each player's story step, briefings had, story events found, intel and the current order. The release before never reads them and keeps working after a rollback.
- Deleting a player deletes their story rows.

## 9. The simulators

- The career simulator finds story events with the share rule. Report, on Quiet, Patrol and Hunt: the day each set is complete against the day each milestone level comes, how often a briefing waits, and for how long.
- The supply drops are paid in careers. Every Phase 3 target still holds, including the price pace on every risk.

## Tests

- Invasion night plays once, can't be lost, asks for each move, shows the background line, survives a reload and pays nothing.
- The town and patrol send a player back to invasion night until it's done.
- Briefings come at their levels, after their set, one at a time. A patrol waits for an unopened briefing. Skipping keeps the drop. The drop pays once, and a replay pays nothing.
- The level 8 briefing shows the background line and opens Bakalar.
- Sets unlock in order. Each story event is found once and takes the place of a normal event. Every result shows the intel line. Set 5 waits for the "Bakalar beaten" flag.
- A briefing waits when its set isn't found, and the share rises until it is.
- Existing players start at invasion night.
- The dev tools exist only in development.
- The content check for every new list and token.
- The story pace in the career simulator, and every Phase 3 target.

## Done when

- Jim makes a new test account, verifies it and plays invasion night: the cards, his background line, the guided fight, Harlan and the town.
- He finds set 1 on patrol, reaches level 2, gets "Harlan wants to see you," opens the briefing, and gets the drop and the new order. With the dev tools he reaches levels 4, 6 and 8 and gets each briefing after its set, with his background line at level 8. He replays a briefing and reads his intel in the Safehouse.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo. The code still runs on content-sample/ alone.
- The simulators hit every target.

## Report

- What changed in each repo, and the merge order (the content pull request first).
- The story pace table, and how the briefing-wait rule works.
- The supply drop amounts.
- Any config key to add on the server before deploying.
- Any sudo command, one at a time.
- How Jim tests it after `sudo freecountry-deploy dev`.
- Anything in the batch that didn't fit, listed for Jim to decide.
- Any line a screen needed that the content doesn't have.
- What's next.
