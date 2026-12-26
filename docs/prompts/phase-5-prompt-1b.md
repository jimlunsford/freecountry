# Phase 5, prompt 1b: the new screens

The build prompt for this step, saved word for word. It already calls the server "the server", so nothing is replaced. It came with freecountry-screens.zip, the drawings. What they hold is in templates/ and public/assets/css/app.css.

---

# Phase 5, Prompt 1b: The New Screens

You're working in jimlunsford/freecountry, a public repository. Read CLAUDE.md first, then docs/decisions.md, docs/build-plan.md and docs/design.md.

Every screen a player sees has a new layout. Jim has seen each one running beside the live game, and he passed it. This prompt puts them all in. Prompt 1c comes after it: it takes out the old parts nothing uses any more, and brings the style guide, docs/design.md and the screenshots up to date.

It's layout only. No new pictures, no new words from the content, no change to a rule, a number, a price or the database. The content repo isn't needed.

## The Public Repo Rule

This repository is public. Nothing from the content repo goes in it: no line, name, title, reaction or filter term, in code, tests, docs, commits or pull requests. Tests and samples use neutral words of your own. Call the server "the server", never its hostname. A security problem that no deployed version fixes yet goes only in your final report to me, under "Private".

## Where Things Stand

- main is 0d7c892, and no pull request is open. If that has changed, stop and tell me.
- Work on a branch. One pull request. Don't merge it. The planning chat reviews it, then Jim tells you.
- Save this prompt word for word as docs/prompts/phase-5-prompt-1b.md.

## The Drawings

freecountry-screens.zip is attached to this message. Its SHA-256 is bc5fb42fabd37fed823826202d85ee8139b3a041f80ecd21493adf95d8991145. If it isn't there, or the sum is different, stop and tell me.

Unpack it outside the repository. In it:

- templates/: 56 templates, laid out like the game's own. 47 replace one the game has, and 9 are new.
- new.css: their styles. They lean on app.css and come after it.
- fight-fix.css: the rules for section 3.

They're the game's real templates, run on its own controllers, fonts, pictures and words. They hold nothing from the content repo, so they can go in this one.

**The drawing is what Jim passed.** Where it differs from docs/design.md or from what you'd do yourself, the drawing wins. If you think something in it is wrong, build it as drawn and say so in the report.

Before you change anything, make a copy of the game to measure against: main, with the 56 templates laid over templates/ and new.css added to the end of public/assets/css/app.css. Keep it outside the repository and never push it. Below it's called **the drawn copy**.

## 1. Put the Screens In

- The 56 templates go in where they lie.
- new.css goes at the end of public/assets/css/app.css, in the order it's in. Order matters: some rules win only because they come later. Its first comment calls it a drawing. Write a new one that says what these styles are. templates/layout.php doesn't change.
- Two pages outside the game load app.css too: the holding page (public/holding/index.html) and the plain error page (`App::plainErrorHtml()`). Neither may change. On a trial copy neither moved by a pixel.
- The old styles and partials stay where they are, even the ones nothing uses now. 1c takes them out. The style guide and the dev tools keep their templates in this prompt. They only have to keep working.

## 2. Make Them the Game's Own Code

The drawings were made to be looked at. Five things in them aren't good enough to keep. None of the fixes may move anything on a screen.

1. **Types.** PHPStan finds 67 errors, all in six files with missing @var lines: town.php, and partials/make-room, tally, gauges, view and button.
2. **Raw HTML.** town.php and shop.php print closures that return HTML. That breaks the escaping rule, 7 times in the town and 5 in the shop. Make them partials, or build them into variables that end in Html. SourceRulesTest stops at the first one it finds, so look for all of them.
3. **Tags cut out of a string.** patrol/fight.php and patrol/result.php take $kicker apart to get at the risk, the run's fight and the enemy. Have the controllers pass each part by itself. No screen a player sees has an eyebrow now, so nothing they use should be called a kicker. Name each one for what it says. The dev tools and the style guide keep theirs until 1c.
4. **Copies.** town.php has its own copy of four shared parts: a button, the picture, a voice's panel, and the row with the supplies and Stash all, which the safehouse has too. Use one of each. Where the town's differs, give the partial an option for it. If one can't be shared without something moving, leave it and say so.
5. **Notes that point nowhere.** town.php's docblock sends you to partials/orders.php and partials/board-link.php, which 1c removes. Say what's in each value right there. Check the other docblocks for the same thing.

## 3. A Fight's Moves Hold Still

The moves sit under the last round, so longer words push them down, by up to 97 pixels on a phone. A player pressing Attack over and over misses. This is the one thing the drawings don't do yet:

- In patrol/fight.php, give the last round's section a landing spot as its first child: `<span class="last__land" id="last-round"></span>`. It comes first in the page, so a screen reader starts with what just happened.
- Add fight-fix.css to the end of app.css, after everything else. It puts that spot at the round's bottom edge, right over the moves, so they end up in the same place however long the words are.
- After a move the page goes to #last-round, where it went to #fight: in PatrolController, InvasionNightController and RunController. The guided fight's last page has Next there instead of the moves, and it lands the same way.
- Every fight opens at its top, so the player sees who it is first. A patrol's and the guided fight already do. A boss run's doesn't: Next sends it to #fight, past the enemy's picture and name. Send it to /run.
- Nothing uses id="fight" after that, so take it out.

On a phone the page then lands with room over the moves for both health bars and a usual round, and never more than half the screen, so Attack still shows with big text or with the phone on its side. On a desktop it stays at the top, and the last round keeps room for four lines, or five on a small laptop.

I've tried this on 324 made-up rounds with every enemy and both bosses, and with real presses. On a phone no button moves more than a pixel. On a desktop they hold still in 299 of the rounds, and on a small laptop in 277. The rest are the longest rounds. That's expected, so leave it.

## 4. Tests

On a trial copy, 1,267 of the 1,292 tests passed with the drawings on. If anything breaks besides these 25, find out why before you touch the test:

- The escaping rule, from section 2.
- 24 that look for the old markup, in AccountFlowTest, AidStationTest, BoardFlowTest, GearFlowTest, NetFlowTest, PatrolFlowTest, RunFlowTest, ShopFlowTest, StashTest and TownTest.

Point each of the 24 at the same fact on the new screen: the same word, number, button or link. Don't drop one, and don't loosen one until it can't fail. My own check found every word, number, link and form of the live game on the new screens, so each fact is there. If you can't find one, stop and tell me.

Section 3 changes the redirects some tests expect. Test the new ones: where each move lands, that the landing spot is on the page in a patrol's fight, a run's fight, the guided fight and its last page, and that a run's fight opens at /run.

Then hold every page to the rules. Do it once, in the tests' own browser (tests/Support/Browser.php), so every page a flow test opens gets checked and the next prompts' screens do too. The dev tools and the style guide are left out until 1c. All 152 pages I tried pass:

- One h1, and no heading level skipped.
- No id twice. Every for, aria-labelledby and aria-describedby points to something on the page.
- One rust button (btn--primary) at most. Four screens can have more: the town when a boss is ready, the swap screen, the garage and the front page.
- A button that's off is never rust, and its note says why it's off.
- No eyebrow: no short line of text right above a heading, unless only a screen reader gets it.

## 5. Look at It

Run the drawn copy and your build side by side, on one database, with content-sample/. Use a script, the dev tools and a browser. Open every screen, and every state you can reach, at 360x640, 390x664, 390x844, 768x1024, 1024x768, 1280x900 and 1920x1080. 390x664 is what Safari leaves of a 390x844 iPhone while its bars show.

- Every box is where the drawn copy has it. Only a fight may differ, by what section 3 changes.
- Every word, number, link, button and form is the same, hidden fields and all.
- Press through a whole fight at 390x664, at 1280x900, on a phone's side (844x340), and at 390x664 with the browser's text size doubled. The moves stay where they are, and Attack shows whole every time.
- With the text size doubled, nothing on any screen runs off the side.
- The holding page and the plain error page match main's to the pixel.

I'll check the same things with the game's real words before Jim says it passed.

## 6. Docs

**docs/decisions.md** gets a section for this prompt: what it built, how the screens are put together, what you folded into shared parts, and the interface words the drawings add or change. These decisions go in it:

- 88 to 93 are about the pictures and when this work happens. Nothing in the game comes from them.
- 94 (Dec 23, 2026), the town. What you can do comes before the voices.
- 95 (Dec 23, 2026), patrol and the fight. The moves come right after the last round, and the whole log comes after them.
- 96 (Dec 24, 2026), the story cards, the briefings and the boss runs. Next stays in one spot from card to card. In the guided fight the one move that's on is rust. When a boss warns the player, Attack stays rust, so the screen doesn't give the answer away.
- 97 (Dec 24, 2026), gear and the garage. The garage has a row of links to its shelves. Town is rust there only when there's no upgrade the player can pay for.
- 98 (Dec 24, 2026), the aid station, the safehouse and the radio net. The reply box comes right under the post, above its replies. Delete is at the top right, away from the reactions.
- 99 (Dec 24, 2026), the front door. Every page before login shows the town and one thing to do. The plain error page stays as it is.
- 100 (Dec 24, 2026), the rules for every screen:
  - A phone, a small laptop and a desktop count the same. The desktop's layout starts at 60rem wide, and it's never a phone's column in the middle.
  - What you can do comes before what you read. The numbers a choice depends on stay above it.
  - On a phone the first thing you can do is on the first screen. When the screen is short, the picture gives way.
  - The screen's name is on its picture. There are no eyebrows. What one would say is a tag on the picture, or a badge in front of the first line.
  - Rust is what to do next, once a screen, apart from the four screens in section 4.
  - A button that's off is never rust, and it says why.
  - What a player presses over and over stays in one spot.
  - No page scrolls sideways, down to 320 pixels wide, and text turned up to double still works.

**docs/build-plan.md:** Phase 5's list gets 1b and 1c after 1. 1b is this prompt, in progress. 1c is the one described at the top. Prompt 1 stays in progress until Jim has played it.

**CLAUDE.md:** where the build stands, the project map, and how a screen is built. "Game screens are built on the scene card" isn't true any more. Say what takes its place: the blocks, the kinds of screen and the shared parts. Prompt 2 builds its screens from that.

**docs/design.md:** gold text on a raised panel is a pairing the game uses and never listed (the tag on a drop's panel, 7.97:1). Add it to `Palette::TEXT_PAIRS` and the table. Put one line at the top of Components that says prompt 1b changed the screens and 1c brings the section up to date.

**README.md:** the templates/ row says every screen is built on the scene card. Fix it. Leave the rest.

## Leave Alone

- The game's rules, config/balance.php, the migrations, content-sample/ and public/assets/art/.
- docs/screenshots/, the style guide's template, the dev tools' templates, and every old partial and style. They're 1c's.
- Any bug you find that isn't about the screens. Put it in the report.

## Done When

- composer check passes. bin/content-check passes on content-sample/. CI is green.
- Section 5 holds at every size.
- After `sudo freecountry-deploy dev`, Jim plays it on his phone and his desktop: the town, a patrol fought by hand, a result, gear, the garage, the aid station, the safehouse, the radio net and a post. With the dev tools he replays invasion night and runs a boss. Then he logs out and back in.

## Report

- What changed, in short.
- Everywhere the build differs from the drawings, and why. Say so if it's nowhere.
- Each test you changed: what it looked for, and what it looks for now.
- What section 5 found: how many pages, at which sizes, and what moved.
- Which of the town's copies are shared now, and any you left.
- Any bug you saw and left alone.
- How Jim tests it, and anything he has to run.
- Private: any security problem that no deployed version fixes yet, or None.
- What's next: Phase 5, prompt 1c.
