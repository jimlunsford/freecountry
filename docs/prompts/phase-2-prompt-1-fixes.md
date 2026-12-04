# Phase 2, prompt 1: fixes after review

The review notes Jim sent for this step, saved word for word, with two changes. The two new story lines
in point 3 are replaced by "(new line, in the content repo)", as the notes ask. The example in point 4
quotes a whole combat log line from the batch, so its line is left out too. Both are private story text
and live only in the content repo.

---

Review notes from Jim's planning chat. Fix these on the same two branches, then report.

Save this message as docs/prompts/phase-2-prompt-1-fixes.md, with the two quoted lines in point 3 replaced by "(new line, in the content repo)". Those two lines are private story text.

Content repo (#3):
1. The three straight-fight events (too-quiet, keys-in-it, made): the single choice's label is "Fight", not "Move on".
2. gas-can and third-level: keep them as you set them. Usually gain supplies (medium), sometimes the fight, no line for the usual result.
3. Two "sometimes" lines don't stand alone. Replace them with these approved lines. The usual lines stay as they are.
   - water-main, cross-the-lot, sometimes: (new line, in the content repo)
   - poster, tear-it-down, sometimes: (new line, in the content repo)
4. {enemy} inside a line: give each enemy a form for use inside a line: "the recon scout", "the motor rifleman", "the dog team", "the VDV paratrooper", "the halcón", "the sicario", "the enforcer", "the monstruo crew". The game fills {enemy} with it and capitalizes it at the start of a line ("The halcón" and then the rest of a combat log line, in the content repo). Put the form in each enemy's content file, add it to the format and the content check, and give content-sample/ a placeholder for each. Prompt 2 does the rendering.
5. Your split of the combat log groups is fine.

Code repo (#5):
6. Put Phase 4's story events back in docs/build-plan.md: "Story events: patrol events that carry pieces of the story." Prompt 2 builds the starter events; Phase 4 adds the story ones.

Keep the public repo free of batch text, including the two new lines above. Run composer check and bin/content-check on both content folders, push both branches and report.
