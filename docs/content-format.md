# Content format

Story text, dialogue, events and the slur filter list live in the private content repo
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
filters/<id>.json       Word lists, such as the slur filter.
```

All four folders must exist, even when empty. Only `.json` files belong in them.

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
  "format": 1,
  "name": "Free Country content",
  "note": "Anything writers should know."
}
```

`"format"` is required and must be `1`. It changes only if the format changes, so the game can refuse
files it does not understand instead of misreading them. `"name"` and `"note"` are optional.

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

`"lines"` is an object of named lists, never a plain list. Each list needs at least one line.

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
      "id": "choice-one",
      "label": "What the button says",
      "text": [
        "What the player reads after picking this choice."
      ]
    }
  ]
}
```

- `"choices"` holds one to four choices, because a scene shows at most four buttons.
- Each choice needs an `"id"` (unique within the event), a `"label"` and `"text"`.
- What a choice does to the player (damage, supplies, items) is game logic and numbers. It lives in code
  and the balance file, keyed by the event and choice ids, never in the content file.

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

It prints every problem it finds, with the file name, and exits with an error if there are any. CI runs
it on content-sample/ on every push. The game also checks each file when it first loads it, and shows
the error page rather than half a story.
