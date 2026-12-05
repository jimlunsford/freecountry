# Phase 4, prompt 2 of 3: bounties and the second wind

The build prompt for this step, saved word for word. It already calls the server "the server", so nothing is replaced.

---

# Phase 4, prompt 2: bounties and the second wind

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server. Save this prompt word for word as docs/prompts/phase-4-prompt-2.md, with the server's hostname replaced by "the server."

Jim played prompt 1 on dev, and it plays fine. This prompt builds the safehouse board and the second wind (decisions 52 and 53), and changes how a waiting briefing finds its set (decision 59). The content is already in the content repo from prompt 1: dialogue/bounties.json and dialogue/second-wind.json. No new story text. If a screen needs a line the content doesn't have, use plain interface wording and list it in the report.

## 1. Decision 59 (Dec 5, 2026)

Write it into docs/decisions.md and the Phase 4 section of docs/build-plan.md.

Prompt 1's report found that a briefing usually waits for its set: level 2 comes about 17 patrols in with about 3 events, so briefing 1 waited in 86% of Patrol careers, and the Hunter waited at every step, once for 7.2 days. Decision 59: while a step waits for its set (a briefing, or City Hall for the last set), every patrol is a story event until the set is found. No roll for the event chance or the share. That's three patrols at most. It bends decision 54 only during a wait. The day still has 15 patrols.

- Report the story pace table again, as prompt 1 did, with how often each step waits and for how long, on Quiet, Patrol and Hunt.
- Every target still holds.

## 2. The board (decision 52)

- Three jobs go up at 0400 each game day, picked from the 12 in config by a seeded shuffle of the game day: the same board for everyone, no job twice, no stored state, like the town's lines. Prompt 1 left the job ids as stand-ins in config/story.php. Give each job its kind and count, by id, in config, with the counts and pay in config/balance.php.
- Each job finishes on its own as the player plays, counted for that game day:
  - riflemen and scouts: wins over that role;
  - russia-wins and corredor-wins: wins over that faction; other-wins: a win over any of the other four;
  - wins: any win;
  - events: patrols that end as an event, not a fight, story events included;
  - no-bandage: a win in a fight with no Bandage used;
  - aimed-shot and steady-shot: a hit landed with that setup;
  - no-fall-back: wins in fights where the player never tried Fall back;
  - stash: supplies stashed that day.
- A fight from an event counts like any fight. The guided fight never counts.
- A job pays supplies when it finishes, once, into carried supplies. No XP. The result or screen where it finishes shows it with one of the done lines and the pay.
- Progress is counted inside the same transactions and locks as the action that earns it, so a double tap, a resent form or a second tab never counts or pays twice.
- 0400 brings a new board. Unfinished jobs go away.

**The screens:**
- The Safehouse shows the board: the board line, the three jobs with their {count} filled in, progress like "1 of 2", what each pays, and a done mark.
- The town shows how many of today's jobs are done, linking to the Safehouse.

## 3. The second wind (decision 53)

- Earned every fifth day the player finishes all three jobs: count full-board days, and every fifth one gives a second wind with its "earned from the board" line. Prompt 3 adds one for each boss win; build the hook and the "earned from a boss" line now, with a dev tool to fire it.
- A player holds at most two. A fifth full day while holding two gives nothing, shows the "holding two" line, and the count goes on.
- Using one: only while out until 0400 after a loss. The player is back on their feet at half of full health, and the lock lifts. Carried supplies stay lost. One a day: a second try the same day shows the "already used today" line.
- The button shows on the loss result, the aid station and the town while the player is out. The Safehouse shows how many the player holds, with the item's name and card.
- The same locks and stale-form protection as the aid station.

## 4. Dev tools

Development only and admins only, every use logged, as now:
- Set today's board, or finish a job.
- Set the full-board day count.
- Give a second wind, as from the board or from a boss.
- Clear "used today."

## 5. The database

- New tables or columns for each player's job progress for the game day, the full-board day count, second winds held and the day one was last used. The release before never reads them and keeps working after a rollback.
- Deleting a player deletes their rows.

## 6. The simulators

The careful player plays as before. When a job asks for a move (an aimed shot, a steady shot, a fight with no Bandage), they make that move once to finish it. They never use a second wind: the targets are measured without it (decision 53).

Tune the counts and pay until these hold, then hold them in tests:
- Each job, when it's on the board, finishes on at least 85% of days on every risk.
- All three finish on about 70% of days or more on every risk, so a second wind comes about once a week.
- Bounty pay is small: report it against a day's supplies on each risk. The price pace still holds on every risk.
- Every Phase 3 target and the story pace still hold.

If a job can't hit 85% on every risk at any count, say which and why, and what you'd change.

Report, on Quiet, Patrol and Hunt:
- each job's finish rate and count;
- the full-board rate and the days between second winds;
- the pay per job and per day;
- what second winds would save in days lost if a player used every one (for information only).

## Tests

- The board is the same for everyone on a game day, three different jobs, new at 0400.
- Each job kind counts what it should and nothing else, including event fights and story events. The guided fight counts for nothing.
- A job pays once, and a double tap or resent form counts and pays nothing twice.
- Every fifth full-board day gives a second wind. Holding two gives nothing. The count goes on.
- A second wind works only while out until 0400: half health, lock lifted, supplies stay lost, once a day.
- The boss hook gives one with its own line.
- While a step waits, every patrol is a story event until the set is found.
- The dev tools exist only in development.
- The simulator targets.

## Done when

- Jim plays a day on dev and sees the board fill in as he patrols, with the pay landing in his carried supplies.
- With the dev tools he reaches a fifth full-board day and gets a second wind. He loses a fight, uses it, and is back on his feet at half health.
- He reaches a briefing's level with its set unfound and sees his next patrols turn into story events until it's found.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo.
- The simulators hit every target.

## Report

- What changed in each repo, and the merge order if the content repo changes.
- The tables.
- Any config key to add on the server before deploying.
- Any sudo command, one at a time.
- How Jim tests it after `sudo freecountry-deploy dev`.
- Any line a screen needed that the content doesn't have.
- What's next.
