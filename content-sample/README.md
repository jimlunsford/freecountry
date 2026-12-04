# Sample content

Placeholder content in the real content format. It lets the game run anywhere without the private content repo.

The real story, dialogue, events and slur filter list live only in the private content repo. Nothing from that repo is ever copied here.

There is a placeholder file for every id the game reads: the 40 events in config/events.php, the eight enemies in config/enemies.php, and the town's, the fights' and the aid station's dialogue. A test checks that config/ and this folder name the same ids. Add a placeholder here whenever the game starts reading a new id.

The format is documented in [docs/content-format.md](../docs/content-format.md). Check a folder with:

```bash
bin/content-check content-sample
```
