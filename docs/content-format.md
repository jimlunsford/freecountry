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
story/<id>.json         Story passages.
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
  "format": 3,
  "name": "Free Country content",
  "note": "Anything writers should know."
}
```

`"format"` is required and must be `3`. It changes only if the format changes, so the game can refuse
files it does not understand instead of misreading them. `"name"` and `"note"` are optional.

Format 2 (Phase 2, prompt 1) made two changes. An event choice may leave out `"text"` and may add
`"sometimes"`: see events/ below. A dialogue file may add `"name_in_line"`: see dialogue/.

Format 3 (Phase 3, prompt 1) added one folder, gear/, for gear names and card lines: see gear/ below.
Everything else Writing Batch 2 holds fits the dialogue format as it was: the new enemies, Dutch's lines,
the level-up lines, the background cards and the three lines Phase 2 was missing.

## story/

```json
{
  "id": "intro",
  "title": "The title of the passage",
  "paragraphs": [
    "Each paragraph is one entry in this list.",
    "The game shows them in order."
  ]
}
```

The game reads these story files by id:

| File | Where it shows |
| --- | --- |
| `story/intro.json` | Not shown yet. The style guide shows the copy in content-sample/, never the private one. |
| `story/intercept.json` | The radio intercept on the landing page. The title is the intercept's header line, like `INTERCEPT // CITY HALL // 0400`, and each paragraph is one line of the broadcast. |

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

Any other name in braces is an error, in dialogue and in events.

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
| Events and gear | None |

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

The game reads one event file for every event in config/events.php, with the same choice ids. An event
file that config/events.php doesn't have is an error too, because the game would never show it.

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
order. A gear file config/gear.php doesn't have is an error, because the game would never show it.

| File | What it holds |
| --- | --- |
| `gear/dutch-weapons.json`, `gear/dutch-armor.json` | Dutch's weapons and armor, a new one every 2 levels. Each item has its own card. |
| `gear/kit-scope.json`, `gear/kit-trauma-kit.json`, `gear/kit-insert.json`, `gear/kit-radio.json` | The kit slot: two or three grades of each kind. Each item has its own card. |
| `gear/drops-<faction>.json`, one for each of `russia`, `el-corredor`, `china`, `north-korea`, `iran-cells` and `la-llave` | The faction's drops: five weapons, then five armor. One card line, on the file, for all of them. |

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

The game reads two filters today, both for player names:

| Filter | What it holds |
| --- | --- |
| `filters/slurs.json` | Slurs. A name holding one is refused. |
| `filters/reserved-names.json` | Staff words (admin, moderator) and the story's character names, so nobody can pass as staff or as a character. Add each character's name here when the story names them. |

Phase 5 uses the slur list on the radio net too.

## Checking a folder

```bash
bin/content-check content-sample
bin/content-check /full/path/to/freecountry-content
```

It checks two things and prints every problem it finds, with the file name:

1. The format: every rule on this page.
2. What the game reads: the story, dialogue and filter files in the tables above, with every line list
   the game reads and each enemy's `"name_in_line"`; one event file for each event in
   config/events.php, with the same choices; one gear file for each key in config/gear.php, with the
   same items in the same order; and only the placeholders above.

It exits with an error if there are any. CI runs it on content-sample/ on every push, and each deploy runs
it on the private content, so content the game can't read never goes live. The game also checks each file
when it first loads it, and shows the error page rather than half a story.
