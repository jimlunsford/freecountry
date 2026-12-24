# Design

The base of the look. Every later screen is built from these parts. To see them all at once, run the
game in development and open /styleguide.

## The idea

A gritty, modern tactical HUD, not an old text game. The art sits in a frame like a scope or a drone
feed. Readouts are monospace. Bars are segmented. Edges are square. The phone comes first: one column,
big buttons at the bottom where the thumb lands, and a tab bar for getting around.

## Fonts

Three free, open-licensed fonts, self-hosted in public/assets/fonts/. Pages make no requests to font
services.

| Font | Used for | Weights | Source |
| --- | --- | --- | --- |
| Barlow Condensed | Headings, labels, buttons, tabs | 500, 600, 700 | [jpt/barlow](https://github.com/jpt/barlow) |
| Barlow | Story text and body text | 400, 400 italic, 600 | [jpt/barlow](https://github.com/jpt/barlow) |
| JetBrains Mono | Numbers, timestamps, the combat log, HUD chips | 400, 700 | [JetBrains/JetBrainsMono](https://github.com/JetBrains/JetBrainsMono) |

- License: SIL Open Font License 1.1. Each folder holds its OFL.txt.
- The files are woff2, taken unchanged from the Fontsource 5.3.0 packages (@fontsource/barlow,
  @fontsource/barlow-condensed and @fontsource/jetbrains-mono), which republish the fonts above.
- Each weight comes in two subsets, latin and latin-ext. The browser downloads latin-ext only when a
  page uses one of its characters. All 16 files total 344 KB, and a page loads only what it uses.
- `font-display: swap` shows text right away in a system font, then swaps in the real one.
- If a font file is missing, the CSS falls back to system fonts of the same kind.

## Sizes

- Sizes are in rem, so text follows the player's text size settings. On iPhone and iPad the page also
  follows Dynamic Type.
- Story text is 1.125rem: 18px at the default size, never below 16px.
- Body text is 1rem. The smallest text is 0.75rem, used only for short HUD labels and tags.
- Tap targets are at least 44px tall, and grow with the text size. Main action buttons are at least
  52px.

## Color roles

Colors live as tokens in public/assets/css/app.css. Nothing else in the CSS names a color, apart from
plain black at low opacity for shadows and scanlines.

| Token | Hex | Job |
| --- | --- | --- |
| `--color-bg` | `#0e110c` | Page background. Near-black olive. |
| `--color-surface` | `#161a13` | Panels, the tab bar, the combat log. |
| `--color-surface-raised` | `#1f2519` | Raised panels and HUD labels. |
| `--color-line` | `#3a4331` | Dividers and unlit bar segments. |
| `--color-line-strong` | `#5d6a4c` | Input and secondary button borders. |
| `--color-text` | `#ebe8dc` | Smoke white. Story text, headings, focus ring. |
| `--color-text-muted` | `#a4a694` | Labels, captions, inactive tabs. |
| `--color-action` | `#a9451e` | Rust. The main action button. |
| `--color-action-edge` | `#cc5f33` | Button edge and the active tab marker. |
| `--color-action-pressed` | `#8f3714` | The main action button while pressed. |
| `--color-action-text` | `#e8824f` | Rust text: links and highlights. |
| `--color-threat` | `#ff6a5c` | Red. Threats and damage, as text. |
| `--color-threat-fill` | `#ff4d3d` | Red. Enemy bar segments. |
| `--color-player` | `#9fbb63` | Olive. The player and health. |
| `--color-loot` | `#d4b660` | Muted gold. Loot and rewards. |
| `--color-disabled-bg` | `#22281d` | Disabled button background. |
| `--color-disabled-text` | `#9a9c8b` | Disabled button label. |

## Contrast

Every pairing below is checked by tests/Unit/Design/PaletteTest.php on every push. The ratios are WCAG 2
contrast ratios.

### Text: needs 4.5:1 (WCAG AA)

| Text | Background | Where | Ratio |
| --- | --- | --- | --- |
| `color-text` | `color-bg` | Story text and headings on the page | 15.49:1 |
| `color-text` | `color-surface` | Text on panels and the tab bar | 14.36:1 |
| `color-text` | `color-surface-raised` | Text on raised panels and HUD labels | 12.80:1 |
| `color-text-muted` | `color-bg` | Labels and secondary text on the page | 7.66:1 |
| `color-text-muted` | `color-surface` | Inactive tab labels and panel captions | 7.10:1 |
| `color-text-muted` | `color-surface-raised` | Captions on raised panels | 6.33:1 |
| `color-text` | `color-action` | Main action button label | 4.81:1 |
| `color-text` | `color-action-pressed` | Main action button label while pressed | 6.28:1 |
| `color-action-text` | `color-bg` | Links and rust highlights on the page | 7.01:1 |
| `color-action-text` | `color-surface` | Links and rust highlights on panels | 6.49:1 |
| `color-threat` | `color-bg` | Threats and damage on the page | 6.76:1 |
| `color-threat` | `color-surface` | Damage in the combat log | 6.27:1 |
| `color-player` | `color-bg` | Player and health readouts on the page | 8.84:1 |
| `color-player` | `color-surface` | Healing in the combat log | 8.19:1 |
| `color-loot` | `color-bg` | Loot on the page | 9.65:1 |
| `color-loot` | `color-surface` | Loot in the combat log and supplies in the status strip | 8.95:1 |
| `color-loot` | `color-surface-raised` | The tag on a drop's panel | 7.97:1 |
| `color-disabled-text` | `color-disabled-bg` | Disabled button label | 5.40:1 |
| `color-disabled-text` | `color-surface` | Unavailable tab label in the tab bar | 6.30:1 |

### Bars, borders and focus: needs 3:1 (WCAG AA, non-text)

| Part | Next to | What | Ratio |
| --- | --- | --- | --- |
| `color-action` | `color-bg` | Main action button against the page | 3.22:1 |
| `color-action-edge` | `color-bg` | Button edge and the active tab marker | 4.76:1 |
| `color-line-strong` | `color-bg` | Input and secondary button borders | 3.29:1 |
| `color-line-strong` | `color-surface` | Input borders on panels | 3.05:1 |
| `color-text` | `color-bg` | Keyboard focus ring | 15.49:1 |
| `color-player` | `color-line` | Lit health segment beside an unlit one | 4.82:1 |
| `color-threat-fill` | `color-line` | Lit threat segment beside an unlit one | 3.15:1 |
| `color-threat-fill` | `color-bg` | Lit threat segment against the page | 5.78:1 |
| `color-loot` | `color-line` | Lit loot segment beside an unlit one | 5.26:1 |
| `color-action-edge` | `color-surface` | Picked choice edge and radio on a choice card, a picked reaction's edge and the new replies number's edge on the tab bar | 4.41:1 |
| `color-threat-fill` | `color-surface` | Radio intercept edge and signal square | 5.36:1 |
| `color-player` | `color-surface` | Level-up banner and second wind panel edges | 8.19:1 |
| `color-loot` | `color-surface` | Drop and board panel edges, and an event post's edge on the radio net | 8.95:1 |
| `color-text-muted` | `color-line` | Lit neutral segment beside an unlit one | 4.17:1 |
| `color-action-edge` | `color-surface-raised` | Marker on the holding page chip, and the new replies number's edge on the Radio net button | 3.93:1 |
| `color-text` | `color-action` | Check mark on the player's own reaction | 4.81:1 |

Add a new pairing to `Palette::TEXT_PAIRS` or `Palette::NON_TEXT_PAIRS` in src/Design/Palette.php and
the tests check it from then on. Then update these tables.

## Components

Phase 5, prompt 1b changed the screens, and prompt 1c brings this section up to date.

All of them are on the style guide page.

- **Scene card** (`$view->scene([...])`). Art on the feed at the top, story text in the middle, and two
  to four actions at the bottom. Every game screen is built on it.
- **Feed** (templates/partials/feed.php). The art in a 16:9 frame with scanlines, corner brackets, a
  center reticle and up to four HUD chips. It flickers once as it loads.
- **Action buttons** (templates/partials/actions.php). Full width, square, numbered 01 to 04. A link, a
  form that posts with its CSRF token, or a disabled button with a note. One per scene is the main
  action, in rust.
- **Tab bar** (templates/partials/tabbar.php). On logged-in screens: Town, Patrol, Gear, Safehouse and
  Map. The current tab has a rust bar on top. A tab whose screen is not built yet is not a link: it
  shows a "Soon" stamp, and screen readers hear "not yet available". Today Town, Patrol, Gear and
  Safehouse are built. The Safehouse tab carries the reply number when there are new replies on the
  radio net (decision 78).
- **Meters** (templates/partials/meter.php). Segmented bars with the exact value printed beside them.
  Any value above zero lights at least one segment.
- **Stats.** Square readout boxes for level, day and the like. `stats--fit` fits as many to a row as
  the width allows, `stats--two` keeps two to a row, and `stat--wide` gives one box a whole row.
- **Status strip** (templates/partials/status.php). The top of the town, the patrol screens, the aid
  station and the safehouse: health, the level and patrols left as meters, then supplies carried and
  supplies stashed side by side, and the countdown to 0400. Health is always health as it stands now,
  natural healing included.
- **Level meter** (templates/partials/level.php). "Level 3" over a neutral bar of the XP won toward the
  next level, with the numbers beside it: "150/600 XP". At the top level the bar is full and says "Top
  level". Screen readers hear one meter: "150 of 600 XP toward level 4".
- **Level-up banner** (templates/partials/level-up.php). On a win's result screen, under any notice,
  when the win crossed a level mark. It opens with the words "Level up", then the new level as a big
  heading, one line from the content, and what the level added as result stats with signs: Health +10,
  Attack +1, Defense +1. An olive edge on the left, with the words up front, so color is never the only
  signal. A win that crosses two marks shows one banner, with the higher level.
- **Stash all** (templates/partials/stash-all.php). One tap on the town screen, right under the status
  strip, that moves everything carried into the stash and comes back to the town. It says how much:
  "85 supplies into the stash". With nothing carried, or a fight or an event open, it is off and says
  why. The safehouse has Stash all too, as its main action.
- **Stash forms** (templates/partials/stash-form.php). A panel with one number field and one button:
  the safehouse's Stash some and Take some out. The field brings up the number pad on a phone. The help
  line says what the player has now.
- **Result stats** (templates/partials/stats.php). One to three readout boxes in a row, each a label and
  a value with a sign: the aid station's heal before the tap (Health back +60, Cost in supplies 60) and
  after it (Health +60, Supplies -60). A plain line under them says where the supplies come from.
- **Voice panel** (templates/partials/voice.php). A panel with a header strip, the speaker's portrait,
  their name and one line. The town uses it for Harlan's standing order and Starikov's loudspeaker, and
  the aid station for Reyes.
- **Fight** (templates/patrol/fight.php). A scene card for one fight: the enemy's portrait on the feed,
  a card line under a role badge, both health bars with their numbers, the lines of the last round, then
  the moves. The whole log sits under the card once it holds more than the last round.
- **Moves** (templates/partials/moves.php). One form with a big button for each move. Attack leads
  across the top, Aim, Take cover, Bandage and Fall back share two columns, and Fight it out sits apart
  under a rule. A move that can't be played now is disabled and says why, like "Health is full".
  Bandage shows its cost. Each button says what its move does in a short note. After Aim, Attack's
  says "Aimed shot", and after Take cover, "Steady shot" (decision 46).
- **Combat log** (templates/partials/log.php). Monospace lines with a 24-hour timestamp. Values carry a
  sign and a unit: -10 HP, +15 HP, -20 supplies.
- **Notices.** A colored edge plus a word up front: Done, Alert, Loot, Note.
- **Badges.** Small outlined tags.
- **Panels and dialogue.** Boxes with a header strip. Dialogue puts the speaker's portrait beside the
  line.
- **Forms.** Labels above fields, help text below, errors in words, never color alone.
- **Choice cards** (templates/enlist/background.php). One radio card per background at sign-up: its
  name, its card from the content, then its bonus in plain words, in heavier type.
- **Portrait feed** (the scene's `portrait` option). A square portrait shows whole on the feed, not
  cropped to 16:9. The gear screens show the player's portrait this way, by background.
- **Gear screen** (templates/gear.php). Panels for who you are (name, background and the level meter),
  stats (each total with its parts under it: "5 base, +7 gear"), what you wear (weapon, armor and kit,
  each with Swap), the pack (with its count: "3/10") and your record (fights won).
- **Gear item** (templates/partials/gear-item.php). An item's name, its badges (slot, level, and a
  drop's side), its card line, what it adds in a few words ("+8 Attack", "Aimed shots +75% damage"),
  and its buttons.
- **Changes table.** Under an item on the swap screen and on a drop: "If you wear it", each number now
  and then, and the change as a signed number or "No change". The change is olive when it goes up and
  red when it goes down, and the sign and words say the same, so color is never the only signal.
- **Gear buttons** (templates/partials/gear-buttons.php). Smaller buttons in a row under an item,
  still full tap targets (`btn--compact`): a link, a form that posts with its CSRF token, or a
  disabled button with a note, like "Level 9 needed".
- **Swap screen** (templates/gear-swap.php). The piece worn in a slot, then each pack item for it with
  its changes table and Wear it. **Leave confirm** (templates/gear-leave.php): the item, "Gear you
  leave behind is gone for good.", Leave it behind and Keep it.
- **Drop panel** (templates/partials/drop.php). On a win's result screen when the win dropped gear: a
  panel with a gold edge on the left, the word "Drop" and a "New" badge, the item and its changes
  table. The scene's actions offer Wear it, Pack it and Leave it. With a full pack it says so and lists
  the pack, each item with Leave, to make room. Once the player chooses, the badge says Worn, Packed or
  Left, and a line says what happened.
- **Board** (templates/partials/board.php). In the safehouse, under the stash forms, with a gold edge
  on the left: the board's name, the day's line, then the three jobs, each with its line, its progress
  ("1 of 3"), what it pays and a Done badge once it's finished. A last line says how many are done and
  when new jobs come: "1 of 3 done today. New jobs at 0400 EST."
- **Board news** (templates/partials/board-news.php). On the screen where a job finishes: the patrol's
  result, or the town or the safehouse after a stash move. The same gold edge, each job finished with
  its Done badge, one of the done lines and its pay ("+10 supplies"), and where the pay went. When the
  full board earned a second wind, or would have, the second wind's line ends it.
- **Board link** (templates/partials/board-link.php). A button on the town, under Stash all, to the
  safehouse board: the board's name and "1 of 3 jobs done today".
- **Second wind** (templates/partials/second-wind.php). On the loss result, the aid station and the town
  while the player is out until 0400: an olive edge, the second wind's name, "You hold 1 of 2. One a
  day." and Use one, noted "Back on your feet at 70 health". Once one is used that day, the "already
  used" line takes the button's place.
- **Second winds held** (templates/partials/second-winds-held.php). In the safehouse, under the board:
  the second wind's name and card, Held and Full boards as readouts, and how many full boards to the
  next.

### The radio net

The net has its own screen (decision 86), on scene-safehouse: the same room. The tab bar marks
Safehouse as current on every net page.

- **Reply number** (templates/partials/net-count.php). New replies under the player's posts, as a
  number in a small rust square with a lighter rust edge, in the mono face: "3", and "99+" past 99. It
  sits over the Safehouse tab's icon at the top right, like the "Soon" stamp, and at the right end of
  the Radio net button. The number is hidden from screen readers, which hear words after the name
  instead: "Safehouse, 3 new replies". With no new replies there is nothing, not even a 0.
- **Radio net button** (templates/partials/net-button.php). On the Safehouse, right under the status
  strip: a full-width button, "Radio net", with the reply number. The rest of the Safehouse is as it
  was.
- **The net's screen** (templates/net/index.php). A scene card, kicker "Safehouse", heading "Radio net".
  Top to bottom: New replies, when there are any; the write box, or the before-briefing line in its
  place; the All and Following tabs; the posts, newest first, a page at a time; Older posts and Newest
  posts; Safehouse and Town; then the Bonumark line, small, muted and centered, at the very bottom.
- **New replies** (templates/partials/net-alerts.php). A panel with a rust edge on the left: each post
  with new replies, "2 new replies" underlined over the post's first two lines, linked to its page.
  Opening the net marks them seen, so the next page shows none and the number clears.
- **Write box** (templates/partials/net-box.php). A text area at the story size, at least three lines
  high, with the content's prompt in it and Send under it, in rust. A refused post comes back with its
  line in an alert above the box and the words still in it. Before Harlan's first briefing the
  before-briefing line takes the box's place, in a panel with a gray edge.
- **Net tabs** (templates/net/list.php). All and Following, side by side, each half the width and 44px
  high, in the display face. The current one is in the main text color with a rust bar under it and
  aria-current; the other is muted. They're links, so they work without JavaScript.
- **Post** (templates/partials/net-post.php). A panel: the player's name, bold and linked to their page;
  when it went out, in the mono face and muted, "1432" today or "Dec 5, 1432" before; the words at the
  story size, with line breaks kept; the three reactions; then the replies link, "Reply", "1 reply" or
  "4 replies", and Delete on the player's own. An event post has a gold edge on the left and a "From the
  game" badge. A deleted post shows only the deleted line, muted and in italics, in its place. Long
  words wrap anywhere, so nothing runs off a phone.
- **Reactions** (the `react` buttons in the post). The three words in config/net.php's order, each a
  button 44px high with its count beside it in the mono face. The player's own is rust with a check mark
  in front of the word and aria-pressed, so it never rests on color alone. Screen readers hear the word,
  then the count. A deleted post shows none.
- **A post's page** (templates/net/post.php). The post, then its replies, oldest first, indented under a
  line on the left, then the reply box. A reply has no reply box and no replies link. "No replies yet"
  stands in for the link when there are none.
- **A player's page** (templates/net/player.php). Kicker "Radio net", the player's name as the heading,
  then Follow, in rust, or Following, plain, with aria-pressed, and their posts, a page at a time. The
  player's own page has no button.
- **Delete** (templates/net/delete.php). A scene card that asks first, "Delete this post?", says there's
  no editing, and offers Delete, the main action, or Keep it. No JavaScript dialog.

## Tap feedback

Buttons press in the moment a finger lands: no transition, a 2px drop, and the shading flips from the
bottom edge to the top. iOS shows the pressed state only when the page has a touch listener, so
public/assets/js/app.js adds an empty one. app.js also shows the Show button on password fields and
ticks the town's countdown. Both work without it: the password field stays hidden, and the countdown
shows the time left when the page loaded.

## Accessibility

- Color is never the only signal. Bars print their values, notices start with a word, the active tab
  has a marker and `aria-current`, and form errors say "Error".
- Meters are one `role="meter"` element with a name and a value, so screen readers read each bar once.
- Decorative parts (HUD chips, button numbers, the "Soon" stamp) are hidden from screen readers.
- The countdown's ticking digits are hidden from screen readers, which hear the time left in words.
- The reply number on the Safehouse tab and the Radio net button is hidden from screen readers too.
  They hear it in words after the name: "Safehouse, 3 new replies".
- A reaction that's the player's has a check mark and `aria-pressed`, and Follow and Following carry
  `aria-pressed`, so neither rests on color.
- Every image needs alt text. Pass an empty string only for pure decoration.
- A "Skip to content" link appears on keyboard focus. The focus ring is a 3px smoke-white outline.
- `prefers-reduced-motion` turns off the feed flicker and every transition. Nothing loops.

## Art

- Every image lives in public/assets/art/ and loads by name through the art helper:
  `$view->art('scene-town', 'alt text')`.
- Names are lowercase words joined by hyphens, starting with a kind: `scene-`, `portrait-`, `enemy-`,
  `item-` or `icon-`.
- To swap art, drop in a file with the same name. Formats are tried in this order: avif, webp, png,
  jpg, svg. Finished art wins over a placeholder SVG left behind.
- An unknown name shows `missing` (a "NO SIGNAL" card) and writes a warning to the log.
- Scenes are 16:9. Portraits are square. Icons are 24 by 24 on a 2px stroke.
- Today's art is simple placeholder SVGs: scene-town, scene-town-after-bakalar, scene-town-freed,
  scene-patrol, scene-event, scene-aid-station, scene-safehouse, scene-garage, scene-night,
  scene-briefing, portrait-placeholder, portrait-harlan, portrait-starikov, portrait-reyes,
  portrait-dutch, the seven player portraits, the 24 enemy- images, the two bosses' (enemy-bakalar-boss
  and enemy-city-hall-boss), the two pieces of boss gear (item-bakalar-weapon and item-city-hall-armor),
  missing, the five tab icons, icon-app and poster-landing (the landing page's full-screen poster, 9:16).
- The player's portrait is named by background, like portrait-player-nurse. The gear screens show it.
- Enemy art is 16:9, like a scene: it fills the feed at the top of the fight. It is named by enemy id,
  like enemy-halcon. A boss is named by its id in config/story.php, like enemy-bakalar-boss, and its
  art also heads the run's win cards.
- The town has three looks, each player's by their story: scene-town while Columbus is occupied,
  scene-town-after-bakalar once Bakalar is beaten, and scene-town-freed once City Hall is. The closing
  card uses scene-town-freed too.
- Only boss gear has its own art, 16:9 like a scene, above its name wherever the gear item shows:
  item-bakalar-weapon and item-city-hall-armor, by item id. The other gear has none.

### Upgrade candidates

The placeholders that most need finished art, the most seen first:

- **The eight Russia and El Corredor enemies,** together in two fights of three, each shown at the top
  of every fight with it: enemy-recon-scout, enemy-motor-rifleman, enemy-dog-team, enemy-vdv-paratrooper,
  enemy-halcon, enemy-sicario, enemy-enforcer and enemy-monstruo-crew.
- **The 16 enemies of the other four sides,** on patrol since Phase 3, prompt 2, each side about once a
  day on Patrol. China: enemy-pathfinder, enemy-pla-infantryman, enemy-drone-operator and
  enemy-rocket-team. North Korea: enemy-infiltrator, enemy-kpa-rifleman, enemy-raider and
  enemy-shock-trooper. Iran's cells: enemy-cell-lookout, enemy-insurgent-rifleman, enemy-saboteur and
  enemy-sniper-team. La Llave: enemy-spotter, enemy-gunrunner, enemy-smuggler and enemy-breacher.
- **The seven player portraits,** one a background, on every gear screen: portrait-player-mechanic,
  portrait-player-nurse, portrait-player-hunter, portrait-player-cop, portrait-player-veteran,
  portrait-player-farmer and portrait-player-firefighter.
- **scene-event,** shown for every patrol event. One scene serves all 40 events and the 15 story events
  for now. Events can get their own scenes later, by name.
- **scene-night,** invasion night's scene cards: the first screens every new player sees. One scene
  serves all six cards for now. Each card can get its own later, by name.
- **scene-patrol,** the patrol screen and every card of the boss runs, and **scene-town,** the town.
- **portrait-reyes** and **scene-aid-station,** where every loss ends and most days stop at least once.
- **portrait-dutch** and **scene-garage,** Dutch's shop, where every tier's gear is bought.
- **scene-safehouse,** the stash, and every screen of the radio net: the same room.
- **scene-briefing,** every card of Harlan's four briefings, and their replays from Harlan's corner.
- **The two bosses,** enemy-bakalar-boss and enemy-city-hall-boss: at the top of each boss fight, every
  try, and of each run's win cards and their replays.
- **The town after each boss,** scene-town-after-bakalar and scene-town-freed: every visit to the town
  from the first boss win on, then from the City Hall win on, and the closing card.
- **The two pieces of boss gear,** item-bakalar-weapon and item-city-hall-armor: on the win, the full-pack
  panel and the gear screen.

## Screenshots

docs/screenshots/ is a record, not a spec. The style guide page itself is always current.

- Phase 1, prompt 1: the first front page (home-phone.png, since replaced by the landing page) and the
  style guide, at phone width (390 px) and desktop width (1440 px).
- Phase 1, prompt 2: the holding page on a phone.
- Phase 1, prompt 3: the landing page, the background step of sign-up and the placeholder town
  screen, on a phone.
- Phase 2, prompt 1: the town (town-phone.png, replacing the placeholder) and the dev tools, on a
  phone. Both show content-sample/, never the private content.
- Phase 2, prompt 2: picking a risk (patrol-phone.png), a fight in round 3 (fight-phone.png), a win
  (fight-won-phone.png), a loss (fight-lost-phone.png) and an event (event-phone.png), on a phone, with
  content-sample/.
- Phase 2, prompt 3: the aid station before a heal paid partly from the stash (aid-station-phone.png)
  and just after it (aid-station-healed-phone.png), the safehouse (safehouse-phone.png), and the town
  with supplies stashed and Stash all (town-phone.png, replacing prompt 1's), on a phone, with
  content-sample/.
- Phase 3, prompt 2: a win's drop on the result screen (drop-phone.png), the gear screen with three items
  in the pack (gear-phone.png) and an armor swap with what it changes (gear-swap-phone.png), on a phone,
  with content-sample/.
- Phase 3, prompt 3: Dutch's shop for a mechanic at level 5 (shop-phone.png): his line, the captured
  piece, the shelf with its arrows and the mechanic's prices, Later, and a pack item to sell, on a phone,
  with content-sample/.
- Phase 3 close-out: a fight just after Take cover (fight-cover-phone.png): a heavy's hit through cover
  for 5, Attack's "Steady shot" and Take cover's new note, on a phone, with content-sample/.
- Phase 4, prompt 1: invasion night's first card (invasion-night-phone.png), the guided fight
  (guided-fight-phone.png), the town with a briefing due (town-briefing-phone.png), a briefing's last
  card (briefing-phone.png), the town with the current order (town-orders-phone.png), Harlan's corner
  (harlans-corner-phone.png) and a story event's result (story-event-phone.png), on a phone, with
  content-sample/.
- Phase 4, prompt 2: the safehouse board with a second wind held (safehouse-board-phone.png), the town's
  board button (town-board-phone.png), a result that finishes a job (board-done-phone.png) and the
  second wind on a loss (second-wind-phone.png), on a phone, with content-sample/.
- Phase 4, prompt 3: the town with Bakalar's button (town-boss-phone.png), a run's first card
  (run-card-phone.png), Bakalar's warning (boss-warning-phone.png), the Bakalar win with its boss gear
  (run-won-phone.png), City Hall's guard (boss-guard-phone.png), freed Columbus (town-freed-phone.png)
  and boss gear on the gear screen (gear-boss-phone.png), on a phone, with content-sample/.
- Phase 5, prompt 1: the Safehouse with the Radio net button and the reply number
  (net-safehouse-phone.png), the net with new replies first (net-phone.png, and net-desktop.png at
  1440 by 900), a post's page with its replies (net-post-phone.png), a player's page with Following
  (net-player-phone.png), a post refused for a link (net-refused-phone.png), deleting a post
  (net-delete-phone.png and net-deleted-phone.png), the net before the first briefing
  (net-before-briefing-phone.png) and the net's dev tools (dev-net-phone.png), on a phone unless it
  says otherwise, with content-sample/.
