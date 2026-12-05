# Phase 3: close-out

The close-out prompt for Phase 3, saved word for word. It already calls the server "the server", so nothing is replaced.

---

# Phase 3 close-out: Take cover, and Phase 3 done

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server. Save this prompt word for word as docs/prompts/phase-3-close.md, with the server's hostname replaced by "the server."

This prompt fixes Take cover and closes Phase 3. Jim played prompt 3 on dev, and everything checked out.

No new story text. Every line a player reads comes from the content folder. If a screen or the log needs a line the content doesn't have, use plain interface wording and list it in the report.

## 1. Take cover (decision 46, Dec 5, 2026)

Write the decision into docs/decisions.md.

Prompt 3's balance pass found that Take cover never pays. The player gives up a shot, the enemy still hits, and the fight runs a round longer. Decision 46 makes cover set up the next shot:

- Take cover blocks most of the enemy's hit that round. Its Defense is a named number. Raise it if it needs to be bigger.
- It also steadies the player's next Attack: a named bonus to hit and to damage, each smaller than Aim's.
- The steady bonus is lost if the next move isn't Attack. Fight it out's first Attack counts as an Attack.
- Aim and cover don't stack. A new setup replaces the old one.
- The fight screen shows a steady shot the same way it shows an aimed one. The Take cover button says what it does in plain words.
- The log uses the existing cover lines and attack lines. If a steadied shot needs its own line, use plain wording and list it.
- Aim is the risky setup and cover the safe one. Tune cover so it pays when the player is hurt.

## 2. The balance check

- The simulators' careful player takes cover when it pays, worked out like the aim plan.
- Every Phase 3 target still holds:
  - the pace;
  - days lost at every level, with no level harder than level 1;
  - fights of 3 to 5 rounds;
  - a full heal at about 2 Patrol wins;
  - the backgrounds;
  - the drop pace;
  - the price pace on every risk.
- If cover makes the careful player's days easier than the targets allow, retune the enemy growth table and say what changed.
- Report how often the careful player takes cover, at what health, and what it saves in days lost.

## 3. Close Phase 3

- docs/build-plan.md: mark Phase 3 done, with today's date and the four pull requests it took (#9, #10, #11 and this one). Name Phase 4 as next.
- docs/decisions.md: add a short Phase 3 summary at the top of its section: what was built, the targets and where they landed.
- Update README.md and CLAUDE.md wherever they still describe Phase 3 as in progress.
- Don't push a tag. After this merges, Jim's command chat publishes the v0.3.0 release.

## Tests

- Take cover cuts the enemy's hit.
- The steady bonus applies to the next Attack and to Fight it out's first Attack.
- The bonus is lost after any other move.
- Aim replaces a steady bonus, and cover replaces an aim.
- The fight screen shows a steady shot.
- Every simulator target.

## Done when

- Jim takes cover in a fight on dev, sees the hit come in lighter and his next shot steadier, and wins.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo.
- The simulators hit every target.

## Report

- What changed.
- The cover numbers.
- How often the careful player takes cover, and what it saves.
- The tables, with any change to the enemy growth.
- Any config key to add on the server before deploying.
- Any sudo command, one at a time.
- How Jim tests it after `sudo freecountry-deploy dev`.
- Any line the log needed that the content doesn't have.
- What's next.
