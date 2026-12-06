# Phase 4: close-out

The close-out prompt for Phase 4, saved word for word. It names no server and quotes no story text, so nothing is replaced.

---

# Phase 4 close-out

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. Save this prompt word for word in docs/prompts/, named the way the Phase 3 close-out's prompt is.

One branch and pull request in jimlunsford/freecountry. No content change. Nothing from the content repo goes in the public repo.

## Decision 67 (Dec 6, 2026): Fight it out is off in boss fights

Write it into docs/decisions.md and the Phase 4 section of docs/build-plan.md.

- In a run's boss fight, Fight it out is off. Its note says why, the way Fall back shows "No falling back in a run". The two guard fights keep Fight it out.
- The server refuses it too, not just the button. A stale or forged Fight it out in a boss fight changes nothing.
- Why: Fight it out plays Attack every round, so against bakalar-boss it never answers the warning and wins about 4% of runs.
- Tests: off in both boss fights, on in all four guard fights, refused by the server in a boss fight.
- The careful player in the simulators never uses Fight it out in a boss fight, so no target should move. Confirm it with bin/simulate.

## Phase 4 done

- Mark Phase 4 done in README.md, CLAUDE.md, docs/build-plan.md and docs/decisions.md, the way Phase 3 was marked: the date, the code pull requests (#13, #14, #15 and this one) and the content pull requests (#6 and #7).
- Run a full bin/simulate on the final numbers and put every target in docs/decisions.md as Phase 4's final results.
- If anything from Phase 4's decisions or prompts isn't built, list it under "Left for later" for Jim to decide. Don't build it.

## Done when

- composer check passes. bin/content-check passes on content-sample/ and on the content repo. CI is green.
- Don't merge and don't tag.

## Report

- What changed.
- Any interface words added in code.
- Any sudo command, one at a time. None is expected.
- How Jim tests it after `sudo freecountry-deploy dev`: Fight it out off in a boss fight, on in a guard fight.
- The final targets, and anything that moved.
- The "Left for later" list.
- What's next: Jim plays a fresh account from invasion night to freed Columbus, then v0.4.0.
