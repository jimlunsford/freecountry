# Phase 3, prompt 3 of 3: Dutch's shop and the balance pass

The build prompt for this step, saved word for word. It already calls the server "the server", so nothing is replaced.

---

# Phase 3, prompt 3: Dutch's shop and the balance pass

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server. Save this prompt word for word as docs/prompts/phase-3-prompt-3.md, with the server's hostname replaced by "the server."

This prompt builds Dutch's shop and runs the Phase 3 balance pass. It's the last build prompt of Phase 3. Don't mark Phase 3 done: a close-out follows after Jim plays it.

No new story text. Every line a player reads comes from the content folder. Dutch's lines are already there: walk in, walk in for a mechanic, buy, sell, can't afford, level-locked, pack full and new stock. Screen chrome is fine in code. If a screen needs a line the content doesn't have, use plain interface wording and list it in the report.

## Decisions for this prompt (Dec 5, 2026)

Write these into docs/decisions.md now.

- Decision 44: the balance pass tunes to a careful player wearing Dutch's weapon, armor and kit for their level. Drops stay a rare prize on top.
- Decision 45: everything of Dutch's own is always on the shelf: his weapons, armor and kit. Each day he adds one captured faction piece, drop quality, at the player's tier, for a high price. Everyone sees the same faction and slot that day, and it's gone at 0400.

## 1. Dutch's shop

- The town's Scavenger button opens Dutch's shop. Mark it available.
- Dutch's walk-in line shows on arrival, and his mechanic lines for a mechanic.
- Buy:
  - Every item of Dutch's own is listed, each with its price.
  - Each item compares to what the player wears in that slot: a green arrow for better, red for worse, and the numbers.
  - An item above the player's level shows the level it needs and can't be bought. Dutch's level-locked line shows.
  - Too few supplies: Dutch's can't-afford line shows, with the price in {cost}.
  - A full pack: Dutch's pack-full line shows.
  - A bought item goes into the pack, or is worn right away if the player picks Wear it.
- The captured piece:
  - It's picked from the game day itself, the same for every player: a faction and a slot. It comes at each player's own tier.
  - It shows with Dutch's new-stock line and the faction's card line.
  - Its price is a high named multiple of Dutch's price at that tier.
  - A player can buy it once per game day.
- Sell:
  - Pack items only, never what's worn and never a drop that's still waiting.
  - Dutch pays a named share of his price for the item's tier or grade, in {supplies}, with his sell line.
  - Sold supplies go to carried supplies.
- Payment comes from carried supplies first, then the stash, like the aid station. The screen says where it came from.
- The mechanic's better trades: decision 43's background bonus, background.mechanic in config/balance.php. The mechanic pays that much less and gets that much more, both ways.
- Every buy and sell is one transaction with row locks, in the same order as the gear actions. The form carries what the page showed. A resent form, a double tap or two tabs can never buy twice, sell twice, or make or lose a supply.

## 2. Prices

- Every price is a named number in config/balance.php: each tier's weapon and armor, each kit grade, the captured piece's multiple and the sell share.
- Tune them with the career simulator (section 3) so a careful player can afford each new tier's weapon and armor around the day they reach its level, on every risk. That includes Quiet on Quiet's slower schedule.
- Kit is affordable within a few days of its level.
- The captured piece is a real saving goal, not an every-tier buy.

## 3. The balance pass

- The career simulator now plays the economy. A careful player earns, heals at the aid station, bandages, and buys from Dutch when they can afford it. They buy the tier's weapon and armor first, then the best kit for their level. They sell drops they don't wear.
- The day simulator's careful player wears Dutch's weapon, armor and the best kit for their level.
- Retune the enemy growth table so every Phase 3 target holds for that player: the pace, days lost at every level with no level harder than level 1, fights of 3 to 5 rounds, a full heal at about 2 Patrol wins, the backgrounds and the drop pace.
- Quiet's supply pay: tune it so a Quiet player buys each tier on Quiet's schedule. Quiet's XP stays about half of Patrol's.
- The plate carrier insert: the careful player never takes cover, so the insert never pays. Either teach the simulated player when cover pays or retune the insert, so it's worth wearing for someone. Say which you did.
- Report what a drop does to days lost at levels 1, 5 and 10, on top of the new baseline.

## 4. Two small fixes

- Kit can be taken off into the pack when there's room.
- Fights won counts from the prompt 2 deploy. Say so on the gear screen only if the screen needs it.

## Tests

- Buy and sell, with compare arrows, the level lock, can't afford and a full pack.
- Payment from carried supplies, then the stash.
- The mechanic's discount, both ways.
- The captured piece: the same for every player on a game day, gone at 0400, and once per player per day.
- Selling only pack items.
- A resent or stale shop form refused, and two tabs never buying, selling or making supplies twice.
- Taking off kit.
- Every simulator target, and the price pace on every risk.
- The content check for every Dutch line the shop reads.

## Done when

- Jim plays on dev:
  - He levels up and gets a drop.
  - He buys and sells at Dutch's, including the captured piece, and swaps gear.
  - He sees his stats change.
  - He plays a mechanic and sees the better trades.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo. The code still runs on content-sample/ alone.
- The simulators hit every target.

## Report

- What changed, and the merge order if the content repo changed.
- The price table.
- The career table: the day each tier's weapon and armor is bought against the day its level is reached, on each risk.
- The new enemy growth table, and the days lost by level.
- What you did about the insert.
- Quiet's supply pay.
- Any config key to add on the server before deploying.
- Any sudo command, one at a time.
- How Jim tests it after `sudo freecountry-deploy dev`.
- Any line a screen needed that the content doesn't have.
- What's left to close Phase 3.
