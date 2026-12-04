# Phase 2: close-out

The close-out prompt for Phase 2, saved word for word. It names no server, so nothing is replaced.

---

# Phase 2: close-out

Jim played a full day on dev with main at 189b413, and Phase 2 holds up. Close it out.

Save this prompt word for word as docs/prompts/phase-2-close.md.

1. docs/build-plan.md: mark Phase 2 (Core loop) done, Dec 4, 2026, the same way Phase 1 is marked. Update the README's status line to match.
2. docs/decisions.md: one short entry for the close-out. Phase 2 shipped in three prompts (#5, #6, #7). Every simulator target holds. Quiet met its 1 day in 10 target without softening its fights, because the stash lets a careful player afford to heal.
3. One branch, one pull request, docs only. No code or balance changes.
4. After Jim says the review passed, merge it with a merge commit pinned to the reviewed commit, and confirm main is green.
5. Then tag that merge commit v0.2.0 as an annotated tag with the message "Phase 2: Core loop", the same way v0.1.0 marks Phase 1. If pushing the tag is refused from your session, don't work around it. Give Jim the exact git commands to run on his own machine, one at a time.

Report: the pull request, the merge commit, and the tag (or the commands for Jim).
