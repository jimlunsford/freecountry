# Phase 4, prompt 2: fixes after review

The fixes Jim sent for this step, saved word for word, but for four lines of dialogue. Those are private story text, so they went only to the content repo, and each is marked here in square brackets. The message names no server, so nothing else is replaced.

---

Review is done, with two changes before the merge. Jim decided both on Dec 5, 2026. Write them into docs/decisions.md as decisions 60 and 61.

## Decision 60: three bounty lines read at a count of 1

Jim approved three new lines. They replace the old ones in dialogue/bounties.json, word for word:

- events: [the events line, in the content repo only]
- russia-wins: [the russia-wins line, in the content repo only]
- corredor-wins: [the corredor-wins line, in the content repo only]

Set those three jobs' counts to 1. The lines have no {count}, so make sure bin/content-check allows a job line without it.

## Decision 61: a second wind every tenth full board

- second_wind.full_boards goes from 5 to 10. It amends decision 53. Boss wins still give one each.
- Reyes's "earned from the board" line changes to match, word for word: [Reyes's new line, in the content repo only]

## How

1. A content pull request in jimlunsford/freecountry-content with the four changed lines. bin/content-check must pass on it.
2. Update #14 on its branch: the counts, the second wind number, the docs and the tests.
3. Rerun bin/simulate. Report the job table and the board table again, as in your last report: each job's finish rate, the full-board rate, the days between second winds, the pay, and what second winds would save if used. Update the "out of reach" list. Every other target must still hold.
4. Update #14's description, push, and check CI.

Don't merge either pull request. Report back with both pull request links and the commits to merge, and I'll review them first.
