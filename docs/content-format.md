# Content format

Story text, dialogue, events, gear names and the slur filter list live in the private content repo
(jimlunsford/freecountry-content). This repo carries content-sample/: placeholder content in exactly the
same format, so the game runs anywhere.

The format is plain JSON files in folders, easy to edit by hand in any text editor.

## Where the game looks

The config key `content.path` names the content folder: a checkout of the private repo on the server.
Leave it empty and the game uses content-sample/.

## Layout

```
content.json            The manifest.
story/<id>.json         Story passages, or scene cards shown one a screen.
dialogue/<id>.json      Lines a character can say.
events/<id>.json        Things that happen on patrol, with choices.
gear/<id>.json          Gear names and card lines, a group of items to a file.
filters/<id>.json       Word lists, such as the slur filter.
```

All five folders must exist, even when empty. Only `.json` files belong in them.

## Rules for every file

- The file holds one JSON object, in braces `{ }`.
- The file name is the id: lowercase letters and digits, words joined by hyphens, like
  `patrol-ambush.json`.
- `"id"` must match the file name, without `.json`.
- `"note"` is optional, in every file. It is for writers and the game ignores it.
- Text can't be empty. Lists of lines can't be empty, except in filters.
- Fields not listed below are errors, which catches typos like `"pargraphs"`.
- Numbers never go in content. Damage, rewards and odds live in the balance file, config/balance.php.
- Write times on the 24-hour clock: 0400, not 4 a.m.
- Save files as UTF-8.

## content.json

```json
{
  "format": 5,
  "name": "Free Country content",
  "note": "Anything writers should know."
}
```

`"format"` is required and must be `5`. It changes only if the format changes, so the game can refuse
files it does not understand instead of misreading them. `"name"` and `"note"` are optional.

Format 2 (Phase 2, prompt 1) made two changes. An event choice may leave out `"text"` and may add
`"sometimes"`: see events/ below. A dialogue file may add `"name_in_line"`: see dialogue/.

Format 3 (Phase 3, prompt 1) added one folder, gear/, for gear names and card lines: see gear/ below.
Everything else Writing Batch 2 holds fits the dialogue format as it was: the new enemies, Dutch's lines,
the level-up lines, the background cards and the three lines Phase 2 was missing.

Format 4 (Phase 4, prompt 1) made two changes, for Writing Batch 3. A story file may hold scene cards,
each with a line for every background where the screen shows one, and the new order the cards end with:
see story/ below. An event may add `"intel"`, the line that ends every result of a story event: see
events/. Everything else in the batch fits the folders as they were: the guided fight's lines, the
bosses, the second loudspeaker set, the freed town, the holdouts, the bounty board and the second wind
are dialogue files, and the boss gear is a gear file. One placeholder is new: `{count}`, for the bounty
jobs.

Format 5 (Phase 5, prompt 1) holds Writing Batch 4, the radio net's words, with no new folder and no
new key. Everything is a dialogue file: see the table below. It made four changes:

- **Lists named by the logic's ids.** The reactions, titles, event posts and report reasons are named in
  config/net.php, by id, and each has a list named by its id, with underscores for hyphens:
  `personal_info` for the report reason `personal-info`. The order they show in comes from
  config/net.php, so the report reasons show in that order wherever the lists sit in the file. A title
  has two lists: its name, named by its id, and its card line, named with `_card` after it.
- **One line where the game shows a list as written.** Every list in the net's files holds exactly one
  line, except the event posts', which the game picks from at random. A list the game doesn't read is an
  error, so a word never sits unseen.
- **New placeholders,** each allowed only in its own lists: see Placeholders below.
- **Lines that say the net's numbers.** `too_long`, `too_fast` and `day_limit` must say the numbers in
  the net section of config/balance.php: 280, 30 and 50 today.

A placeholder is filled once. A player's name is player-made, so a name with braces in it, like
`{level}`, shows as written: the game never reads a filled line for placeholders again. Every line is
escaped when it shows, like all output.

## story/

A story file holds a passage or scene cards, never both.

A passage is a title and its paragraphs:

```json
{
  "id": "intercept",
  "title": "The title of the passage",
  "paragraphs": [
    "Each paragraph is one entry in this list.",
    "The game shows them in order."
  ]
}
```

Scene cards show one a screen, in order, each with a Next button:

```json
{
  "id": "briefing-1",
  "cards": [
    {
      "paragraphs": [
        "Each card's paragraphs show first."
      ],
      "backgrounds": {
        "mechanic": "Then the line for the player's background.",
        "nurse": "One line for each of the seven backgrounds."
      }
    },
    {
      "paragraphs": [
        "The last card."
      ],
      "label": "A short line at the foot of the card."
    }
  ],
  "order": "The new order the cards end with."
}
```

- `"cards"` lists one or more cards. Each card needs `"paragraphs"`, `"backgrounds"` or both.
- `"backgrounds"` holds one line for each background, keyed by its id: `mechanic`, `nurse`, `hunter`,
  `cop`, `veteran`, `farmer` and `firefighter`. The player sees only the line for their own. A card with
  backgrounds needs all seven.
- `"label"` is optional: a short line at the foot of the card, like a sign of what comes next.
- `"order"` is optional: Harlan's new order, which the cards end with. The game shows it on the last
  card and then on the town screen. Only files that end with an order may have one.
- Card titles are for the writers, not the player. They never go in the file.

The game reads these story files by id. The scene card files are named in config/story.php.

| File | What it holds | Where it shows |
| --- | --- | --- |
| `story/intercept.json` | A passage | The radio intercept on the landing page. The title is the intercept's header line, like `INTERCEPT // CITY HALL // 0400`, and each paragraph is one line of the broadcast. |
| `story/invasion-night.json` | Cards: at least four, the first with backgrounds | Invasion night, the first screens a new player sees. The guided fight comes after card 3. The last card's button, Report in, opens the town. |
| `story/briefing-1.json` to `story/briefing-4.json` | Cards, at least two, and an order. A card of briefing 4 has backgrounds. | Harlan's briefings at levels 2, 4, 6 and 8. Opening a briefing pays its supply drop, once, and its order goes on the town screen. The last card shows the order and the drop. Harlan's corner in the safehouse replays them. |
| `story/bakalar.json`, `story/city-hall.json` | Cards | The boss runs. Phase 4, prompt 3 shows them. |
| `story/bakalar-won.json` | Cards and an order | The first boss win. Phase 4, prompt 3 shows it. |
| `story/city-hall-won.json` | Cards | The second boss win. Phase 4, prompt 3 shows it. |
| `story/closing.json` | Cards, the last with a label | The closing card after the last boss. Phase 4, prompt 3 shows it. |

`story/intro.json` is only in content-sample/, for the style guide.

## dialogue/

```json
{
  "id": "sample-contact",
  "speaker": "The name shown above the lines",
  "lines": {
    "greeting": [
      "Each named list holds lines for one moment.",
      "When a list has more than one line, the game can pick one."
    ],
    "farewell": [
      "Line names are lowercase words joined by underscores."
    ]
  }
}
```

`"lines"` is an object of named lists, never a plain list. Each list needs at least one line. When a
list has more than one line, the game picks one.

`"name_in_line"` is optional: the speaker's name for use inside a line, like `"the recon scout"`. Write
it in lowercase, except for a part that is always capitalized, like `"the VDV paratrooper"`. Every enemy
needs one, because the game puts it in place of `{enemy}`.

The game reads these dialogue files:

| File | Line lists | Where they show |
| --- | --- | --- |
| `dialogue/starikov.json` | `loudspeaker` | The town. One line a game day, the same for everyone, changing at 0400. The order is shuffled, and no line repeats until all of them have played. |
| `dialogue/harlan.json` | `standing_orders` | The town. One order a game day, picked the same way. |
| `dialogue/<enemy>.json`, one for each enemy in config/enemies.php | `card`, `contact`, `attack`, `down`, plus `"name_in_line"` | Fights. `card` sits on the enemy's card, `contact` starts the log, `attack` is the enemy's hit and `down` is its defeat. The speaker is the enemy's shown name, accents and all: Halcón. |
| `dialogue/combat-log.json` | `attack_hit`, `attack_miss`, `aim`, `aimed_shot_hit`, `aimed_shot_miss`, `take_cover`, `cover_hit`, `bandage`, `bandage_empty`, `fall_back`, `fall_back_caught`, `enemy_miss`, `fight_it_out`, `low_health`, `win`, `lose`, `cop_first` | The combat log. `cop_first` is the cop's line when they move first: it follows the contact line, and the enemy doesn't act in round one. |
| `dialogue/after-the-fight.json` | `win`, `lose`, `out_until_reset`, `fell_back` | The headline on a fight's result screen. `out_until_reset` shows under every loss. |
| `dialogue/aid-station.json` | `walk_in`, `hurt`, `healed`, `partial_heal`, `not_enough_supplies`, `full_health`, `out_until_reset`, `after_reset`, `patrol_open` | The aid station. `walk_in` opens it. Under it, Reyes says one line for the moment, the first that fits: `healed` just after a heal to full, `partial_heal` just after a heal the supplies paid for only part of, `patrol_open` while a fight or an event is still open, `out_until_reset` while out until 0400, `after_reset` on the first visit of the game day after a loss, if health is still full from 0400 (a player already hurt again hears `hurt`, and the greeting is spent), `full_health`, `not_enough_supplies` when the supplies carried and stashed buy no health, `partial_heal` again when they buy only part of the missing health, with the heal on offer, and `hurt`. Each list's line changes at 0400, so a reload shows the same words. |
| `dialogue/safehouse.json` | `walk_in` | The safehouse opens with it. |
| `dialogue/level-up.json` | `banner` | The level-up banner on a win's result screen, under the new level. The lines rotate, so a player never sees the same one twice in a row. |
| `dialogue/backgrounds.json` | For each background, a list named by its id and one named with `_bonus` after it: `mechanic` and `mechanic_bonus`, and so on for `nurse`, `hunter`, `cop`, `veteran`, `farmer` and `firefighter` | Sign-up. Each background's card shows who the player was, then its bonus in plain words. |
| `dialogue/dutch.json` | `walk_in`, `walk_in_mechanic`, `buy`, `sell`, `cant_afford`, `level_locked`, `pack_full`, `new_stock` | Dutch Kessler's garage, the scavenger. Phase 3, prompt 3 shows them, with the shop. `walk_in_mechanic` greets a mechanic. |
| `dialogue/invasion-night.json` | `contact`, `attack`, `take_cover`, `bandage`, `aim`, `finish`, `win` | Invasion night's guided fight. `contact` opens the log and `win` takes the place of the enemy's `down` line. Each step's line shows above the moves, asking for one: `attack`, `take_cover`, `bandage`, `aim`, then `finish`, the second Attack. The steps are named in config/story.php. |
| `dialogue/bakalar-boss.json`, `dialogue/city-hall-boss.json` | `contact`, `attack`, `down`, `lose` and the lists of the boss's signature move, plus `"name_in_line"` | The bosses. Phase 4, prompt 3 shows them. The Bakalar boss's signature move has `warning`, `hit_open` and `hit_cover`; the City Hall boss's has `call`, `guard_fires` and `guard_leaves`. `lose` is a line after a loss. The boss's name is written into each line. |
| `dialogue/after-bakalar.json` | `loudspeaker` | The town's loudspeaker after the first boss, in place of `starikov.json`. Phase 4, prompt 3 shows it. |
| `dialogue/town-freed.json` | `town` | The town after the last boss, in place of the loudspeaker. Phase 4, prompt 3. |
| `dialogue/orders-freed.json` | `standing_orders` | Harlan's standing orders after the last boss. Phase 4, prompt 3. |
| `dialogue/holdout.json` | `contact` | Mop-up patrols after the last boss: a holdout's contact line. Phase 4, prompt 3. |
| `dialogue/bounties.json` | `board`, `done`, and one list for each bounty job in config/story.php, named by its id with underscores for hyphens: `riflemen`, `russia_wins` | The bounty board in the safehouse. Phase 4, prompt 2 shows it. |
| `dialogue/second-wind.json` | `card`, `earned_board`, `earned_boss`, `holding_two`, `used`, `already_used` | The second wind. The speaker is its name. Phase 4, prompt 2 shows it. |
| `dialogue/radio-net.json` | `write_box`, `send`, `all_empty`, `following_empty`, `before_briefing`, `too_long`, `too_fast`, `day_limit`, `slur`, `link`, `deleted`, `removed`, `hidden` | The radio net. `write_box` is the empty box's prompt and `send` its button. `all_empty` and `following_empty` show on a tab with no posts. `before_briefing` takes the box's place until Harlan's first briefing. `too_long`, `too_fast`, `day_limit`, `slur` and `link` say why a post didn't go out, and must say the net's numbers. `deleted`, `removed` and `hidden` show in place of a post: deleted by its player, removed by the moderator, or hidden pending reports, to its author. Phase 5, prompt 3 shows `removed` and `hidden`. |
| `dialogue/reactions.json` | One list for each reaction in config/net.php, named by its id: `ack`, `cheer`, `support` | The words on each post's reaction buttons, in config/net.php's order. |
| `dialogue/titles.json` | For each title in config/net.php, a list named by its id and one named with `_card` after it: `bakalar` and `bakalar_card`, `city_hall` and `city_hall_card`, `columbus` and `columbus_card` | A title's name, shown after a player's name, and its card line on their profile. Phase 5, prompt 2 shows them. |
| `dialogue/event-posts.json` | One list for each kind of event post in config/net.php: `level_up`, `bakalar_beaten`, `columbus_freed` | What the game posts on the net for a player. It picks one line at random, stores the pick with the post, and fills it in each time the post shows. |
| `dialogue/reports.json` | One list for each report reason in config/net.php, named by its id: `hate`, `harassment`, `sexual`, `personal_info`, `spam`, `other`; then `sent`, `block_ask` and `block_done` | Report and block. The reasons show in config/net.php's order. Phase 5, prompt 3 shows them. |
| `dialogue/moderation.json` | `muted`, `banned` | A muted player on the net, and a banned account at login. Phase 5, prompt 3. |
| `dialogue/leaderboards.json` | `weekly`, `weekly_about`, `fastest`, `fastest_about`, `fastest_empty`, `your_rank` | The Weekly and Fastest boards: each name, the line under it, Fastest with nobody on it, and the player's own rank. Phase 5, prompt 2. |
| `dialogue/profile.json` | `name_title`, `level_background`, `enlisted`, `record`, `freed`, `follow`, `following` | A player's profile, top to bottom. `follow` and `following` are the follow button's two words, which the net's player page shows from Phase 5, prompt 1. Phase 5, prompt 2 shows the rest. |
| `dialogue/settings.json` | For each section, its heading in a list named with `_heading` after it, and its line in a list named by the section: `title`, `event_posts`, `blocked`, `email_password`, `log_out`, `delete_account` | Settings. Phase 5, prompt 3. |
| `dialogue/about.json` | `intro`, `made_by`, `bonumark`, `contact`, `version` | About, in order. `bonumark` also shows small at the bottom of the radio net. Phase 5, prompt 3 shows the page. |

`dialogue/sample-contact.json` is only in content-sample/, for the style guide.

### Placeholders

A line can hold a placeholder in braces, like `{dmg}`. The game fills it in when it shows the line:

| Placeholder | Filled with |
| --- | --- |
| `{enemy}` | The enemy's `"name_in_line"`, like "the halcón". Where a sentence starts, at the start of a line or after a full stop, question mark or exclamation mark, the game capitalizes it: "The halcón". |
| `{dmg}` | Damage. |
| `{heal}` | Health back. |
| `{cost}` | Supplies used. |
| `{hp}` | The player's health left. |
| `{xp}` | XP won. |
| `{supplies}` | Supplies won, or what Dutch pays for something sold. |
| `{count}` | How many a bounty job asks for. A job that asks for more than 1 needs it in every line, checked against the counts in config/balance.php. A job that asks for 1 may leave it out. |
| `{name}` | A player's name, as they wrote it. |
| `{level}` | A player's level: the new level in a level-up's event post. |
| `{date}` | A date in game time. |
| `{time}` | A time in game time, on the 24-hour clock, like 0400. |
| `{reason}` | Why the moderator muted the player. |
| `{rank}`, `{total}`, `{value}` | The player's place on a leaderboard, how many are on it, and their number: XP or days. |
| `{title}` | The title a player picked to show. |
| `{background}` | A player's background. |
| `{wins}`, `{losses}` | A player's fights won and lost. |
| `{days}` | How many game days a player took to free Columbus. |
| `{version}` | The game's version. |

Any other name in braces is an error, in dialogue, story and events.

Each list gets only some of them. A placeholder a list doesn't get would show to players as written,
braces and all, so it is an error too:

| Lines | Placeholders |
| --- | --- |
| An enemy's `card` | `{enemy}` |
| An enemy's `contact` and `down` | `{enemy}`, `{hp}` |
| An enemy's `attack` | `{enemy}`, `{hp}`, `{dmg}` |
| `combat-log.json`: `attack_hit`, `aimed_shot_hit`, `cover_hit` and `fall_back_caught` | `{enemy}`, `{hp}`, `{dmg}` |
| `combat-log.json`: `bandage` | `{enemy}`, `{hp}`, `{heal}`, `{cost}` |
| `combat-log.json`: `bandage_empty` | `{enemy}`, `{hp}`, `{cost}` |
| `combat-log.json`: every other list | `{enemy}`, `{hp}` |
| `after-the-fight.json`: `win` | `{enemy}`, `{xp}`, `{supplies}` |
| `after-the-fight.json`: `lose`, `out_until_reset` and `fell_back` | `{enemy}` |
| `aid-station.json`: `healed` and `partial_heal` | `{heal}`, `{cost}` |
| `aid-station.json`: every other list | None |
| `dutch.json`: `buy` and `cant_afford` | `{cost}`: the price |
| `dutch.json`: `sell` | `{supplies}`: what Dutch pays |
| `dutch.json`: every other list | None |
| `starikov.json`, `harlan.json`, `safehouse.json`, `level-up.json` and `backgrounds.json` | None |
| `holdout.json`: `contact` | `{enemy}` |
| `bounties.json`: each job's list | `{count}` |
| `bounties.json`: `board` and `done` | None |
| `invasion-night.json`, the bosses, `after-bakalar.json`, `town-freed.json`, `orders-freed.json` and `second-wind.json` | None |
| `event-posts.json`: `level_up` | `{name}`, `{level}` |
| `event-posts.json`: every other list | `{name}` |
| `reports.json`: `block_ask` and `block_done` | `{name}` |
| `moderation.json`: `muted` | `{date}`, `{time}`, `{reason}` |
| `leaderboards.json`: `your_rank` | `{rank}`, `{total}`, `{value}` |
| `profile.json`: `name_title` | `{name}`, `{title}` |
| `profile.json`: `level_background` | `{level}`, `{background}` |
| `profile.json`: `enlisted` | `{date}` |
| `profile.json`: `record` | `{wins}`, `{losses}` |
| `profile.json`: `freed` | `{days}` |
| `about.json`: `version` | `{version}` |
| `radio-net.json`, `reactions.json`, `titles.json`, `settings.json`, and every other list of `reports.json`, `moderation.json`, `leaderboards.json`, `profile.json` and `about.json` | None |
| Story files, events, intel and gear | None |

In a log line, `{hp}` is the player's health once that line has happened: after the enemy's hit in
`attack`, after the bandage in `bandage`. `{dmg}` in `cover_hit` is the damage that got through the
cover. In the aid station's `healed` and `partial_heal`, `{heal}` is the health the heal brought back
and `{cost}` the supplies it took, carried and stashed together. `healed` follows a heal to full, and
`partial_heal` a heal that stopped short of full when the supplies ran out. Before a heal like that,
`partial_heal` shows the heal on offer, so it should read right both ways.

## events/

```json
{
  "id": "sample-event",
  "title": "The event's title",
  "text": [
    "What the player reads when the event starts."
  ],
  "choices": [
    {
      "id": "wait-it-out",
      "label": "What the button says",
      "text": [
        "What the player reads after the usual result."
      ],
      "sometimes": [
        "What the player reads after the less likely result."
      ]
    },
    {
      "id": "move-on",
      "label": "Move on"
    }
  ]
}
```

- `"choices"` holds one to four choices, because a scene shows at most four buttons.
- Each choice needs an `"id"` (unique within the event) and a `"label"`.
- `"text"` is optional. It holds the lines the player reads after the choice's result, or after its
  usual result when it can end two ways. Leave it out when the result is only a number, like supplies
  gained, or a fight. The player then sees the number or the fight with no line first.
- `"sometimes"` is optional. It holds the lines after the less likely result of a choice that can end
  two ways. Only a choice that can end two ways may have them. Either result can be just a number, so a
  choice can have `"sometimes"` without `"text"`.
- An event with no real choice gets one choice. A straight fight gets `"fight"`, labeled "Fight". Any
  other event gets `"move-on"`, labeled "Move on".
- What a choice does to the player (supplies or health gained or lost, a fight, which result is the
  usual one) is game logic. It lives in config/events.php, keyed by the event and choice ids, with every
  size and chance in config/balance.php. It never goes in the content file.
- `"intel"` is the line that ends every result of a story event, whatever the choice. A story event
  needs one, and an event on patrol has none. The player's intel list in the safehouse holds it once
  they have found the event.

The game reads one event file for every event in config/events.php, with the same choice ids, and one
for every story event in config/story.php. Story events are `story-1` to `story-15`, in five sets of
three, and their choices are `first` and `second`, in the batch's order. An event file that neither
logic file has is an error too, because the game would never show it.

## gear/

```json
{
  "id": "dutch-weapons",
  "items": [
    {
      "id": "farm-shotgun",
      "name": "The item's name",
      "card": "The item's card line."
    }
  ]
}
```

```json
{
  "id": "drops-russia",
  "card": "One card line for every item in the file.",
  "items": [
    {
      "id": "makarov-pm",
      "name": "The item's name"
    }
  ]
}
```

- `"items"` lists the file's items, lowest tier or grade first. It can't be empty.
- Each item needs an `"id"` (lowercase words joined by hyphens, unique within the file) and a `"name"`.
- A name never starts with a small letter, because screens show it as written, often at the start of a
  line. A capital letter, a digit or a caliber's dot is fine. bin/content-check refuses a small letter.
- Each item needs a card line: its own `"card"`, or the file's `"card"`, which every item without one
  shows. An item's own card wins.
- No placeholders, in names or cards.
- What an item does (its slot, tier, level and numbers) is game logic. It never goes in the content file.

The game reads one gear file for each key in config/gear.php, holding the same item ids in the same
order, and `gear/boss-gear.json` for the boss gear in config/story.php. A gear file neither has is an
error, because the game would never show it.

| File | What it holds |
| --- | --- |
| `gear/dutch-weapons.json`, `gear/dutch-armor.json` | Dutch's weapons and armor, a new one every 2 levels. Each item has its own card. |
| `gear/kit-scope.json`, `gear/kit-trauma-kit.json`, `gear/kit-insert.json`, `gear/kit-radio.json` | The kit slot: two or three grades of each kind. Each item has its own card. |
| `gear/drops-<faction>.json`, one for each of `russia`, `el-corredor`, `china`, `north-korea`, `iran-cells` and `la-llave` | The faction's drops: five weapons, then five armor. One card line, on the file, for all of them. |
| `gear/boss-gear.json` | The boss gear: `bakalar-weapon`, then `city-hall-armor`. Each item has its own card. Phase 4, prompt 3 gives them their numbers. |

The gear screen, the swap and leave screens and a win's drop show each item's name and card line.
The dev tools' "Give yourself an item" list shows the names too.

## filters/

```json
{
  "id": "slurs",
  "contains": [],
  "whole_word": []
}
```

- `"contains"`: terms blocked wherever they appear, even inside a longer word.
- `"whole_word"`: terms blocked only as a whole word. Use it for short terms that also appear inside
  ordinary words.
- Matching ignores upper and lower case.
- Both lists may be empty. Every entry must be text.
- The real slur list exists only in the private content repo. Never put a real term in this repo, in
  tests or in docs. The sample file uses harmless placeholder words.
- `"contains"` terms are also matched with spaces, dots and other separators taken out, and with
  common number swaps undone (0 for o, 3 for e), so "s.a.m.p.l.e" or "s4mple" can't slip past.
- `"whole_word"` terms match where only letters join a word: "Admin1" holds the word "admin",
  "Badminton" doesn't.

The game reads two filters today. Both check player names:

| Filter | What it holds |
| --- | --- |
| `filters/slurs.json` | Slurs. A name holding one is refused. |
| `filters/reserved-names.json` | Staff words (admin, moderator) and the story's character names, so nobody can pass as staff or as a character. Add each character's name here when the story names them. |

The radio net uses the slur list too: a post or reply holding a term doesn't go out. A post is checked a
word at a time (decision 87). A space between two words is a break, and each word is checked with the
separators inside it taken out and the number swaps undone. A run of three or more single letters split
by spaces or separators joins into one word first, so "s a m p l e" is still caught. A term with a space
in it matches the post's words in a row. `"whole_word"` terms match as they do for names.

## Checking a folder

```bash
bin/content-check content-sample
bin/content-check /full/path/to/freecountry-content
```

It checks two things and prints every problem it finds, with the file name:

1. The format: every rule on this page.
2. What the game reads: the story, dialogue and filter files in the tables above, with every line list
   the game reads, each enemy's and boss's `"name_in_line"`, and each scene card file's cards, order,
   backgrounds and label; one event file for each event in config/events.php and config/story.php, with
   the same choices, and intel for each story event; one gear file for each key in config/gear.php and
   one for the boss gear, with the same items in the same order; the radio net's files, with a list for
   each id in config/net.php, one line in each list but the event posts', no list the game doesn't read,
   and the net's numbers in `too_long`, `too_fast` and `day_limit`; and only the placeholders above.

It exits with an error if there are any. CI runs it on content-sample/ on every push, and each deploy runs
it on the private content, so content the game can't read never goes live. The game also checks each file
when it first loads it, and shows the error page rather than half a story.
