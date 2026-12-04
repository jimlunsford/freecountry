# Phase 3, prompt 1: fixes after review

The fixes Jim sent for this step, saved word for word: everything above the line that starts "PRIVATE CONTENT BELOW", as the prompt asks. The line below it is private story text. It went only to the content repo, so it is not here.

---

# Phase 3, prompt 1 fixes

Two fixes before freecountry #9 and freecountry-content #4 merge. Push to the same branches. Save this prompt word for word as docs/prompts/phase-3-prompt-1-fixes.md, everything above the line that starts "PRIVATE CONTENT BELOW". The line below it is private story text. It goes only in the content repo.

## 1. No level harder than level 1

The even levels run harder than level 1. Level 2 loses 25.5% of days on Patrol, 59% on Hunt and 11.3% on Quiet, and levels 4 and 6 aren't far behind. A careful Patrol player reaches level 2 on day one, so new players get the hardest days in the game. The prompt asked for drift to the easy side. The level windows were widened on the hard side to let it pass.

- Reshape the growth so no level runs harder than level 1 on any risk, beyond sampling noise. Gear still steps every 2 levels. How is your call: enemy growth that steps with the tiers, a level step that's bigger between tiers, or something cleaner. Say which and why.
- Keep everything else that holds now: the pace, fights of 3 to 5 rounds, a full heal at about 2 Patrol wins, and tier 5 gear adding about what the levels add.
- Put the hard side of every level window back to Phase 2's: 13% Quiet, 25% Patrol, 60% Hunt. Keep the wider easy side for the pull-ahead.
- Add a target: at every level above 1, days lost on each risk are no more than level 1's plus a small named margin for sampling.

## 2. The cop sees trouble first (decision 43, Dec 4, 2026)

- Replace the ambush dodge. In a named share of fights, about 1 in 4, the cop moves first: the enemy doesn't act in round one, whatever the cop's move.
- Every fight counts, patrol fights and fights that start from events alike. It's decided when the fight starts, with the shared dice, and stored with the fight, so a reload never rerolls it.
- The combat log shows the cop's line, from the content, at the start of round one.
- Tune the share so the cop lands with the veteran and the firefighter on days lost, inside the background spreads. Report the share.
- Remove the old spot_percent and the event-dodge code. Record decision 43 in docs/decisions.md.

## 3. Content

- Add the cop's line below to the content repo on content #4's branch, in the list that fits. It uses no tokens. content-sample/ gets a placeholder. bin/content-check passes on both.

## Done when

- composer check passes. bin/content-check passes on content-sample/ and on the content repo.
- The simulators hit every target, with the restored windows and the new level check.
- The tables in docs/decisions.md are updated: days lost by level, the careers and the backgrounds.

## Report

What changed in each repo; how you fixed the levels and why; the new tables; the cop's share and how often it fires a day; any change to the merge order or the deploy; and what's next.
