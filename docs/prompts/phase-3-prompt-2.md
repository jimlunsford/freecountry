# Phase 3, prompt 2 of 3: gear, drops and the other 16 enemies

The build prompt for this step, saved word for word. The one change: the server's hostname is replaced by "the server".

---

# Phase 3, prompt 2: gear, drops and the other 16 enemies

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server. Save this prompt word for word as docs/prompts/phase-3-prompt-2.md, with the server's hostname replaced by "the server."

This prompt replaces the gear stand-in with real gear: the slots, the pack, the gear screen and enemy drops. It puts all six factions on patrol. Prompt 3 adds Dutch's shop, prices and the balance pass. The Phase 3 decisions in docs/decisions.md are the goal.

No new story text. Every line a player reads comes from the content folder. Screen chrome is fine in code. If a screen needs a line the content doesn't have, use plain interface wording and list it in the report.

## 1. Two content fixes

Branch and pull request in jimlunsford/freecountry-content. Jim approved both.

- Every gear name starts with a capital letter. Eleven drop names start with a small letter today.
- El Corredor's two weapons whose names carry an explanation in brackets lose the brackets and what's in them. The name is the part before the bracket, capitalized.
- Change nothing else. bin/content-check passes.

## 2. Gear

- Three slots: weapon (adds Attack), armor (adds Defense) and kit. Kit items work through the moves:
  - Scope: Aim hits harder.
  - Trauma kit: Bandage heals more.
  - Plate carrier insert: Take cover blocks more.
  - Radio: turns up more events on patrol.
- config/gear.php gives every item its slot, its tier or grade, its level and its numbers. An item's level is its tier's level: 1, 3, 5, 7 and 9.
  - Dutch's weapon and armor at each tier add exactly today's gear.tiers budget.
  - A drop adds a little more than Dutch's piece at the same tier, by a named number.
  - Kit grades spread their levels across Columbus. Each grade's effect is a named number.
- Gear never breaks. A loss never takes gear: only carried supplies.
- A player can't wear an item above their level.
- The pack holds 10 items, as a named number.
- The stand-in goes. Attack and Defense come from what the player actually wears. A player wearing Dutch's tier for their level has exactly the numbers the stand-in gave, so prompt 1's tables still hold.
- Starting gear: a new player starts wearing Dutch's tier 1 weapon and armor. On deploy, every existing player gets Dutch's weapon and armor for their current tier, worn, so nobody is weaker after the deploy than before.

## 3. Drops

- A win can drop gear. The chance is a named number for each risk:
  - Patrol: about one drop per tier, so one every five days or so for a careful player.
  - Hunt: about three per tier.
  - Quiet: almost none.
- The drop comes from the beaten enemy's faction, at the tier for the player's level: weapon or armor, at even odds.
- The result screen shows the drop: its name, its faction's card line and what it adds. It offers Wear it, Pack it and Leave it.
- With a full pack, the result screen says so. The player can leave the drop or leave an item from the pack to make room. Nothing is lost unless the player chooses it.
- Every gear action runs in a transaction with row locks. A resent form, a double tap or two open tabs can't copy, lose or wear an item twice. The form carries what the player saw, so a stale form is refused, like the stash.

## 4. All six factions on patrol

- Faction mix: about two-thirds of fights are Russia and El Corredor, and the other third is split evenly across China, North Korea, Iran's cells and La Llave. Each outsider faction turns up about once a day on Patrol. The weights live in config/balance.php.
- The 16 new enemies fight like the eight, with their content lines and placeholder portraits by id, listed in docs/design.md as upgrade candidates.

## 5. The gear screen

Mark the Gear tab available. Built on the scene card, phone first, working without JavaScript.

- Portrait: placeholder art by background.
- Who you are: name, background, and level with the XP bar.
- Stats: health, Attack and Defense, each showing the base plus what gear adds.
- Equipped: weapon, armor and kit. Tap one to swap it with an item from the pack. A swap shows what changes, as numbers, before the player confirms.
- Pack: what's carried but not worn, with a count against 10. Each item shows its name, card line, slot, level and what it adds. A pack item can be left behind, with a confirm.
- Your record: fights won. Bosses beaten and towns freed come in Phase 4.

## 6. Dev tools

- Give yourself any item by id.
- Make your next win drop gear.
- Empty your pack.

## 7. The simulators

- The careful player wears Dutch's weapon and armor for their level, with no kit. Every target from prompt 1 still holds, unchanged.
- Report what a drop and each kit grade do to days lost at levels 1, 5 and 10, on each risk. Prompt 3's balance pass decides whether the targets assume kit.
- The career simulator reports drops per tier on Quiet, Patrol and Hunt. Tune the drop chances to the decision.

## Tests

- Wearing, packing, leaving and swapping, with the pack limit.
- No wearing above your level.
- The stand-in's numbers equal Dutch's gear at every level.
- Starting gear for new players, and the deploy grant for existing ones.
- A drop's faction, tier and slot.
- The full-pack choices.
- A resent or stale gear form refused, and two tabs never copying an item.
- Each kit effect.
- The faction mix.
- The simulator targets and the drop pace.
- The content check for every line the new screens read.

## Done when

- Jim plays on dev:
  - He gets a drop with the dev tools and wears it.
  - He packs and leaves items and swaps gear on the gear screen.
  - He sees his stats change and meets enemies from all six factions.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo. The code still runs on content-sample/ alone.
- The simulators hit the targets.

## Report

- What changed in each repo, and the merge order (the content pull request first).
- The gear table: every item's slot, level and numbers.
- The drop chances and the drop pace.
- What kit and drops do to days lost.
- Any config key to add on the server before deploying.
- Any sudo command, one at a time.
- How Jim tests it after `sudo freecountry-deploy dev`.
- Any line a screen needed that the content doesn't have.
- What's next.
