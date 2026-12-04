# Phase 2, prompt 3 of 3: the aid station, healing, the stash and the balance pass

The build prompt for this step, saved word for word. The one change: the server's hostname is replaced by "the server".

---

# Phase 2, prompt 3: the aid station, healing, the stash and the balance pass

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server. Save this prompt word for word as docs/prompts/phase-2-prompt-3.md, with the server's hostname replaced by "the server."

This prompt finishes Phase 2. After it, a player can play a whole day: patrol, fight, heal, stash, lose, and come back at 0400. Phase 2's "Done when" in docs/build-plan.md is the bar.

No new story text. Sgt. Ana Reyes's aid station lines are in the content. Screen chrome is fine in code. List any line a screen needed that the content doesn't have.

## Decided Dec 4, 2026

Write these into docs/decisions.md:

- Quiet is safer per day, not just per fight. A careful Quiet player ends about 1 day in 10 in the aid station, half the Patrol rate. Get there by softening Quiet's fights. Quiet still pays half, and the loss rule stays the same everywhere.
- Spending in town draws on the stash. The aid station takes carried supplies first, then stashed ones, automatically. The stash has Stash all, stash an amount, and take out an amount, so a player can carry bandage money on patrol and risk it.

## 1. Natural healing

- Health comes back on its own at the rate in config/balance.php: empty to full in 240 minutes. Work it out from the time since health last changed, the same lazy way the day rolls over. No scheduled job.
- No natural healing while a fight is open, and none while out until 0400. 0400 still brings everyone to full, except a player with an open fight, as now.
- Every screen that shows health shows it as it stands now.

## 2. The aid station

- The town's Aid station button and the loss screen's Aid station button open it. Take off "Soon" and "Goes to town for now."
- Reyes's line for each moment, from the content: walking in, hurt, healed, not enough supplies, already full, out until 0400, and after the reset (the first time a player who lost opens the aid station on the next game day).
- One button heals to full, or as far as the player's supplies reach. Before the tap it shows the health it will restore and what it will cost, carried first, then stashed. The price is healing.aid_station_supplies_per_health.
- Out until 0400: no healing. The screen shows Reyes's line for it and the countdown.
- No healing while a fight or an event is open.
- A heal runs in one transaction with the same locks and stale-form protection as patrols. A double tap heals and charges once.

## 3. The stash

- The Safehouse tab opens the safehouse. For now it holds only the stash; the radio net and the rest come in Phase 5. Mark the tab available.
- Stash all, stash an amount, and take out an amount. Whole numbers only, never more than the player has, never below 0.
- Stash all also sits on the town screen as one tap, as docs/design.md says.
- The status strip shows carried and stashed supplies.
- A loss takes only carried supplies. The stash is safe.
- The stash works only in town: stashing and taking out are refused while a fight or an event is open.
- The same transaction, lock and stale-form rules as patrols.

## 4. The balance pass

Update the day simulator, then tune config/balance.php until every target holds, and hold them in tests with a fair margin.

- The careful player now stashes what they carry above a named bandage reserve whenever they're back in town, heals to full at the aid station when under half health (paying carried first, then stash), and Bandages when low. Run two patterns: one sitting with no natural healing (the worst case, which the targets use) and two sittings four hours apart (natural healing tops up in between).
- Targets:
  - A careful Quiet player loses about 1 day in 10.
  - A careful Patrol player loses about 1 day in 5.
  - A hunter loses about every other day.
  - Fights average 3 to 5 rounds at every risk.
  - Quiet pays half and Hunt double what Patrol pays.
  - A full heal costs about 2 Patrol wins.
- Also report, with no target: days lost with two sittings, supplies carried and stashed at the end of a day, and how fast the stash grows per day. Phase 3 prices the scavenger's gear from that.

## 5. Dev tools

- Add: set stashed supplies, and let time pass (move the player's healing clock back a number of minutes, so natural healing shows without waiting).

## Tests

Natural healing: the rate, the cap at full, none during a fight or while out, and across 0400. The aid station: the price, carried then stash, a partial heal when short, the out-until-0400 refusal, a double tap. The stash: Stash all, an amount, take out, the limits, refused during an open fight or event. A loss leaves the stash alone. The simulator targets.

## Done when

- Jim plays a full day on dev: patrols at each risk, wins, a fall back, a heal at the aid station paid partly from the stash, stashing and taking out, a loss that leaves his stash alone, and the reset bringing him back. Natural healing shows, using the dev tool to pass time.
- Don't mark Phase 2 done in docs/build-plan.md. Jim marks it after he plays it.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo. The simulators hold every target.

## Report

What changed; the simulator tables for one sitting and two sittings; every balance number that changed, old and new, and why; any config key to add before deploying; any sudo command, one at a time; how Jim tests it after `sudo freecountry-deploy dev`; any line a screen needed that the content doesn't have; and what's next.
