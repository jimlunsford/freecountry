# Phase 4, prompt 3: fixes after review

The fixes Jim sent for this step, saved word for word. The message names no server and quotes no story text, so nothing is replaced.

---

Review is done, with two decisions before the merge. Jim decided both on Dec 6, 2026. Write them into docs/decisions.md and the Phase 4 section of docs/build-plan.md as decisions 65 and 66. Name the bosses only by their ids.

## Decision 65: holdouts pay 88%

Keep holdouts.pay_percent at 88 and fight_percent at 67. It amends decision 63's two-thirds pay: a freed day earns within 10% of a day before City Hall, on every risk. Make the docs say so wherever they give decision 63's pay.

## Decision 66: each boss gets numbers of his own

Right now both bosses are 90, 30, 6. Change them:

- bakalar-boss: Attack higher than either of its guards' Attack, grown to level 8.
- city-hall-boss: more health than any other enemy in Columbus, bakalar-boss and every enemy grown to level 10 included. Attack lower than either of its guards' Attack, grown to level 10. Its threat stays the guard it calls.
- The two bosses' numbers are different from each other.
- Ease each run's guards as needed so each run still holds 40% to 60%, overall and with every background. Do it with a named share per run in config/balance.php, not by changing the enemies' own numbers. You may retune the signature moves too.
- A player who ignores the warnings must still win clearly fewer bakalar runs.
- Add targets for the three rules above, so bin/simulate checks them.

## How

1. Don't touch migration 0019.
2. Rerun bin/simulate. Every other target must still hold.
3. Update #15 on its branch: the numbers, the docs, the tests and its description. Push and check CI.

Don't merge. Report back with the new boss table, the run win table, the careers table, anything else that moved, and the commit to merge. I'll review it first.
