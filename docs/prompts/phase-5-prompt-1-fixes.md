# Phase 5, prompt 1: fixes after review

The fixes Jim sent for this step, saved word for word. The message names no server and quotes no content, so nothing is replaced.

---

Review of #17 at c08d4fc. Fix three things before merge. Content #8 needs nothing.

1. Content words in the public repo. Four test fixtures copy approved lines or words from the content repo:
- tests/Unit/Content/ContentContractTest.php: the radio-net write_box fixture and the titles fixture.
- tests/Unit/Net/LinkFilterTest.php: the "a game name" case.
- tests/Unit/Net/PostTextTest.php: the word in the length test.
Replace each with neutral words that don't come from the content repo. Then, by script, check every added line in this pull request against every line, title, reaction and filter term in the content repo, and report that nothing matches beyond ordinary words. Add a rule to the Content section of CLAUDE.md: tests and fixtures never borrow words from the content repo.
Then rewrite the branch to one commit with every fix in it, and force-push with lease, so main's history never holds c08d4fc. Update the pull request description.

2. The link filter's bare schemes. "data:", "file:" and "javascript:" on their own refuse ordinary lines like "Intel data: two trucks." and "On file: three names." Count those three only when "://" follows. Keep http:, https: and mailto: on their own. Add both lines to the ones that must go out.

3. Decision 87 (Dec 6, 2026): the slur filter on the net. Jim picked A. Matching the way names do squeezes the spaces out of a whole post, so a short listed term can show up across two ordinary words and refuse an innocent post. On the net:
- A space between two words is a break. Each word is checked on its own, with the separators inside it taken out and the number swaps undone, as now.
- A run of three or more single letters split by spaces or separators joins into one word first, so letters spaced out one at a time are still caught.
- whole_word terms work as they do now.
- Player names keep their matching as it is.
Test it with a WordFilter built in the test that holds a short, harmless term like "cat": "magic attack" goes out; "c a t", "c.a.t", "c4t" and "concat" are refused. Keep the tests with the sample content. Write decision 87 into docs/decisions.md and the Phase 5 section of docs/build-plan.md.

4. The launch list. Add a line to Launch work in docs/build-plan.md: fill the real slur list in the content repo before outside players. It's empty now.

Run composer check, the content check on both folders, and bin/simulate. Report the new commit, CI, and the result of the scan. Don't merge. Wait for Jim's review.
