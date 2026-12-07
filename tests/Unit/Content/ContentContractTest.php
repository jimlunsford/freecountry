<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Content;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Content\ContentContract;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Controller\ShopController;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Shop\ShopRefusal;
use FreeCountry\Net\NetRules;
use FreeCountry\Tests\Support\TempDirectory;
use PHPUnit\Framework\TestCase;

final class ContentContractTest extends TestCase
{
    use TempDirectory;

    private const SAMPLE = __DIR__ . '/../../../content-sample';

    private const CONFIG = __DIR__ . '/../../../config';

    public function testTheSampleContentHoldsEverythingTheGameReads(): void
    {
        self::assertSame([], ContentContract::problems(new ContentLoader(self::SAMPLE), Catalog::load(self::CONFIG)));
    }

    public function testTheLogicAndTheSampleContentNameTheSameIds(): void
    {
        $content = new ContentLoader(self::SAMPLE);
        $catalog = Catalog::load(self::CONFIG);
        $story = $catalog->story();

        $logic = [...array_keys($catalog->events()), ...array_keys($story->events)];
        sort($logic);
        self::assertSame($logic, $content->ids('events'), 'One event file for each patrol event and story event.');

        foreach ($catalog->events() + $story->events as $id => $event) {
            self::assertSame(
                $event->choiceIds(),
                array_column($content->event($id)['choices'], 'id'),
                'The choices of ' . $id,
            );
            self::assertSame(isset($story->events[$id]), $content->event($id)['intel'] !== null, 'Intel for story events only: ' . $id);
        }

        foreach (array_keys($catalog->enemies()) as $id) {
            self::assertContains($id, $content->ids('dialogue'), 'Every enemy has a dialogue file.');
        }

        $gear = array_keys(ContentContract::gear($catalog));
        sort($gear);
        self::assertSame($gear, $content->ids('gear'));
        foreach (ContentContract::gear($catalog) as $id => $items) {
            self::assertSame($items, array_column($content->gear($id)['items'], 'id'), 'The items of ' . $id);
        }

        $cards = ContentContract::storyCards($story);
        $passages = array_diff($content->ids('story'), array_keys($cards));
        sort($passages);
        self::assertSame(['intercept', 'intro'], $passages, 'Every other story file is a scene card file the logic names.');
        foreach ($cards as $id => $rule) {
            self::assertGreaterThanOrEqual($rule['min'], count($content->cards($id)['cards']), $id);
        }

        foreach (ContentContract::dialogue($catalog) as $id => $lists) {
            self::assertSame([], array_diff($lists, array_keys($content->dialogue($id)['lines'])), 'Every list the logic names, in dialogue/' . $id . '.json');
        }

        $backgrounds = $content->dialogue(ContentContract::BACKGROUNDS)['lines'];
        foreach (Background::cases() as $background) {
            self::assertArrayHasKey($background->value, $backgrounds, 'Every background has a card.');
            self::assertArrayHasKey($background->value . '_bonus', $backgrounds, 'And its bonus in plain words.');
        }
    }

    public function testTheStoryLogicNamesTheIdsThePromptGives(): void
    {
        $story = Catalog::load(self::CONFIG)->story();

        self::assertSame(array_map(static fn (int $n): string => 'story-' . $n, range(1, 15)), array_keys($story->events));
        self::assertSame(['set-1', 'set-2', 'set-3', 'set-4', 'set-5'], $story->setIds());
        foreach (array_values($story->sets) as $number => $events) {
            self::assertSame(
                array_map(static fn (int $n): string => 'story-' . $n, range($number * 3 + 1, $number * 3 + 3)),
                $events,
                'Three events a set, numbered as the batch numbers them.',
            );
        }
        foreach ($story->events as $id => $event) {
            self::assertSame(['first', 'second'], $event->choiceIds(), $id);
        }

        self::assertNotNull($story->night);
        self::assertSame('invasion-night', $story->night->cards);
        self::assertSame('recon-scout', $story->night->enemy);
        self::assertSame(
            ['attack', 'take-cover', 'bandage', 'aim', 'attack'],
            array_map(static fn ($move): string => $move->value, array_values($story->night->steps)),
            'Attack twice, to open and to finish after Aim, and every other move once. No Fall back or Fight it out.',
        );
        self::assertSame(['briefing-1', 'briefing-2', 'briefing-3', 'briefing-4'], $story->briefings);
        self::assertSame(['bakalar', 'city-hall'], array_keys($story->runs));
        self::assertSame('bakalar-boss', $story->runs['bakalar']->boss);
        self::assertSame('city-hall-boss', $story->runs['city-hall']->boss);
        self::assertSame(['bakalar-weapon', 'city-hall-armor'], array_keys($story->bossGear));
        self::assertSame('weapon', $story->bossGear['bakalar-weapon']->value);
        self::assertSame('armor', $story->bossGear['city-hall-armor']->value);
        self::assertSame(
            ['riflemen', 'scouts', 'russia-wins', 'corredor-wins', 'wins', 'events', 'no-bandage', 'aimed-shot', 'steady-shot', 'no-fall-back', 'stash', 'other-wins'],
            array_keys($story->bounties),
        );
        self::assertSame('second-wind', $story->secondWind);
    }

    public function testEveryStoryFileTheLogicNamesIsRequired(): void
    {
        $problems = implode("\n", ContentContract::problems(new ContentLoader($this->content([])), self::storyCatalog()));

        foreach ([
            'story/night.json is missing.',
            'story/briefing.json is missing.',
            'story/first-run.json is missing.',
            'story/first-run-won.json is missing.',
            'story/the-end.json is missing.',
            'dialogue/night.json is missing.',
            'dialogue/big-boss.json is missing.',
            'dialogue/bounties.json is missing.',
            'dialogue/wind.json is missing.',
            'dialogue/after-bakalar.json is missing.',
            'dialogue/town-freed.json is missing.',
            'dialogue/orders-freed.json is missing.',
            'dialogue/holdout.json is missing.',
            'events/tip-off.json is missing. config/story.php has this event.',
            'events/ambush.json is missing. config/events.php has this event.',
            'gear/boss-gear.json is missing. config/story.php has it.',
        ] as $expected) {
            self::assertStringContainsString($expected, $problems);
        }
    }

    public function testChecksWhatEachStoryFileHolds(): void
    {
        $card = ['paragraphs' => ['P']];
        $backgrounds = array_fill_keys(array_map(static fn (Background $background): string => $background->value, Background::cases()), 'B');
        $dir = $this->content([
            'story/night.json' => (string) json_encode(['id' => 'night', 'cards' => [$card, ['paragraphs' => ['P'], 'backgrounds' => $backgrounds]]]),
            'story/briefing.json' => (string) json_encode(['id' => 'briefing', 'cards' => [$card]]),
            'story/first-run.json' => (string) json_encode(['id' => 'first-run', 'cards' => [$card], 'order' => 'O']),
            'story/first-run-won.json' => (string) json_encode(['id' => 'first-run-won', 'cards' => [['backgrounds' => ['nurse' => 'N', 'pilot' => 'P']]], 'order' => 'O']),
            'story/the-end.json' => (string) json_encode(['id' => 'the-end', 'cards' => [$card + ['label' => 'L'], $card]]),
            'story/intercept.json' => (string) json_encode(['id' => 'intercept', 'cards' => [$card]]),
            'events/tip-off.json' => self::event('tip-off', ['first' => [], 'second' => []]),
            'events/ambush.json' => (string) json_encode([
                'id' => 'ambush',
                'title' => 'T',
                'text' => ['P'],
                'choices' => [['id' => 'fight', 'label' => 'A'], ['id' => 'hide', 'label' => 'B']],
                'intel' => 'Never shown.',
            ]),
            'dialogue/big-boss.json' => (string) json_encode(['id' => 'big-boss', 'speaker' => 'S', 'lines' => [
                'contact' => ['C'], 'attack' => ['A'], 'down' => ['D'], 'lose' => ['L'], 'warning' => ['W'], 'hit_open' => ['H'],
            ]]),
            'dialogue/bounties.json' => (string) json_encode(['id' => 'bounties', 'speaker' => 'S', 'lines' => ['board' => ['B'], 'wins' => ['W'], 'done' => ['D']]]),
            'gear/boss-gear.json' => '{"id": "boss-gear", "items": [{"id": "rifle", "name": "N", "card": "C"}]}',
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::storyCatalog());

        foreach ([
            'story/night.json: the first card needs "backgrounds", a line for each background.',
            'story/briefing.json: needs at least 2 cards. It has 1.',
            'story/briefing.json: needs an "order", the new order the cards end with.',
            'story/briefing.json: a card needs "backgrounds", a line for each background.',
            'story/first-run.json: has an "order", but the game shows one only for the briefings and the first run\'s win.',
            'story/first-run.json: needs exactly 2 cards, because config/story.php puts the run\'s last fight, the boss, after card 2, the last card. It has 1. Change fights_after there to match the cards.',
            'story/first-run-won.json card 1: "backgrounds" needs a line for each background, mechanic, nurse, hunter, cop, veteran, farmer, firefighter, and no other.',
            'story/the-end.json: the last card needs a "label".',
            'story/intercept.json: must be a passage, with "title" and "paragraphs".',
            'events/tip-off.json: a story event needs "intel", the line that ends every result.',
            'events/ambush.json: has "intel", but only story events show it.',
            'dialogue/big-boss.json: no "hit_cover" lines. The game reads them.',
            'dialogue/big-boss.json: no "name_in_line". The game puts it in place of {enemy}, like "the recon scout".',
            'dialogue/bounties.json: no "no_bandage" lines. The game reads them.',
            'gear/boss-gear.json: the items must be boss-rifle, in that order, as in config/story.php. They are rifle.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        self::assertStringNotContainsString('story/night.json: needs at least', implode("\n", $problems), 'Two cards: one before the fight and one after.');
    }

    public function testEachStoryListGetsOnlyItsOwnPlaceholders(): void
    {
        $dir = $this->content([
            'dialogue/bounties.json' => (string) json_encode(['id' => 'bounties', 'speaker' => 'S', 'lines' => [
                'board' => ['{count} new jobs.'],
                'wins' => ['Win {count} fights.'],
                'no_bandage' => ['Win without a Bandage, {count} time.'],
                'done' => ['Done, {enemy}.'],
            ]]),
            'dialogue/holdout.json' => (string) json_encode(['id' => 'holdout', 'speaker' => 'S', 'lines' => ['contact' => ['{enemy} holds a corner.', '{enemy} at {hp}.']]]),
            'dialogue/big-boss.json' => (string) json_encode(['id' => 'big-boss', 'speaker' => 'S', 'name_in_line' => 'the boss', 'lines' => ['contact' => ['{enemy} waits.'], 'attack' => ['Hits for {dmg}.']]]),
            'dialogue/night.json' => (string) json_encode(['id' => 'night', 'speaker' => 'S', 'lines' => ['shoot' => ['Shoot {enemy}!']]]),
            'dialogue/wind.json' => (string) json_encode(['id' => 'wind', 'speaker' => 'S', 'lines' => ['used' => ['Back at {hp}.']]]),
            'story/night.json' => (string) json_encode(['id' => 'night', 'cards' => [['paragraphs' => ['Meet {enemy}.'], 'label' => 'Soon, {xp}.']], 'order' => 'Get {count}.']),
            'events/tip-off.json' => (string) json_encode([
                'id' => 'tip-off',
                'title' => 'T',
                'text' => ['P'],
                'choices' => [['id' => 'first', 'label' => 'A'], ['id' => 'second', 'label' => 'B']],
                'intel' => 'You have {supplies}.',
            ]),
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::storyCatalog());

        foreach ([
            'dialogue/bounties.json "board": {count} would show as written. The game fills in no placeholders here.',
            'dialogue/bounties.json "done": {enemy} would show as written. The game fills in no placeholders here.',
            'dialogue/holdout.json "contact": {hp} would show as written. The game fills in only {enemy} here.',
            'dialogue/big-boss.json "contact": {enemy} would show as written. The game fills in no placeholders here.',
            'dialogue/big-boss.json "attack": {dmg} would show as written. The game fills in no placeholders here.',
            'dialogue/night.json "shoot": {enemy} would show as written. The game fills in no placeholders here.',
            'dialogue/wind.json "used": {hp} would show as written. The game fills in no placeholders here.',
            'story/night.json: {enemy} would show as written. The game fills in no placeholders here.',
            'story/night.json: {xp} would show as written. The game fills in no placeholders here.',
            'story/night.json: {count} would show as written. The game fills in no placeholders here.',
            'events/tip-off.json: {supplies} would show as written. The game fills in no placeholders here.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        $placeholders = implode("\n", $problems);
        foreach (['"wins": {count}', '"no_bandage": {count}', '"contact": {enemy} would show as written. The game fills in only'] as $fine) {
            self::assertStringNotContainsString($fine, $placeholders, $fine . ' uses only what the game fills in.');
        }
    }

    public function testAJobThatAsksForMoreThanOneNeedsCountInEveryLine(): void
    {
        $dir = $this->content([
            'dialogue/bounties.json' => (string) json_encode(['id' => 'bounties', 'speaker' => 'S', 'lines' => [
                'wins' => ['Win {count} fights.', 'Win some fights.'],
                'no_bandage' => ['Win one without a Bandage.'],
            ]]),
        ]);
        $board = new BoardRules(
            self::storyCatalog()->story()->bounties,
            ['wins' => ['count' => 3, 'pay' => 10], 'no-bandage' => ['count' => 1, 'pay' => 10]],
            1,
            50,
            2,
            5,
        );

        self::assertSame(
            ['dialogue/bounties.json "wins": the job asks for 3, so each line needs {count}. One says "Win some fights.".'],
            ContentContract::boardProblems(new ContentLoader($dir), $board),
            'A job that asks for 1 needs no {count}.',
        );

        // The game's own counts, on the sample content. Since decision 60, events, russia-wins and
        // corredor-wins ask for 1, so their lines may leave out {count}, and the sample's do.
        $game = BoardRules::fromBalance(Balance::load(self::CONFIG . '/balance.php'), Catalog::load(self::CONFIG)->story());
        $sample = new ContentLoader(self::SAMPLE);
        self::assertSame([], ContentContract::boardProblems($sample, $game));
        foreach (['events', 'russia-wins', 'corredor-wins'] as $job) {
            self::assertSame(1, $game->count($job), $job);
            foreach ($sample->dialogueLines(ContentContract::BOUNTIES, ContentContract::bountyList($job)) as $line) {
                self::assertStringNotContainsString('{count}', $line, $job);
            }
        }
    }

    public function testTheLogicNamesThe24EnemiesAndTheBatchsGear(): void
    {
        $catalog = Catalog::load(self::CONFIG);

        self::assertCount(24, $catalog->enemies());
        self::assertSame([
            'dutch-weapons', 'dutch-armor', 'kit-scope', 'kit-trauma-kit', 'kit-insert', 'kit-radio',
            'drops-russia', 'drops-el-corredor', 'drops-china', 'drops-north-korea', 'drops-iran-cells', 'drops-la-llave',
        ], array_keys($catalog->gear()));
        foreach ($catalog->gear() as $id => $items) {
            $count = match (true) {
                str_starts_with($id, 'dutch-') => 5,
                str_starts_with($id, 'drops-') => 10,
                default => count($items),
            };
            self::assertCount($count, $items, $id . ': five tiers, and a weapon and an armor at each for a faction.');
        }
        self::assertCount(11, array_merge(...array_values(array_filter(
            $catalog->gear(),
            static fn (string $id): bool => str_starts_with($id, 'kit-'),
            ARRAY_FILTER_USE_KEY,
        ))), 'Four kinds of kit in two or three grades.');
    }

    public function testGearFilesMustMatchTheLogic(): void
    {
        $dir = $this->content([
            'gear/dutch-weapons.json' => '{"id": "dutch-weapons", "card": "C", "items": [{"id": "deer-rifle", "name": "N"}, {"id": "farm-shotgun", "name": "N"}]}',
            'gear/attic.json' => '{"id": "attic", "card": "C", "items": [{"id": "broom", "name": "N"}]}',
            'gear/kit-radio.json' => '{"id": "kit-radio", "items": [{"id": "walkie-talkie", "name": "Talkie {cost}", "card": "Channel {supplies}."}]}',
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        foreach ([
            'gear/drops-russia.json is missing. config/gear.php has it.',
            'gear/attic.json: config/gear.php has no "attic", so the game would never show it.',
            'gear/dutch-weapons.json: the items must be farm-shotgun, deer-rifle, in that order, as in config/gear.php. They are deer-rifle, farm-shotgun.',
            'gear/kit-radio.json: {cost} would show as written. The game fills in no placeholders here.',
            'gear/kit-radio.json: {supplies} would show as written. The game fills in no placeholders here.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        self::assertStringNotContainsString('gear/kit-radio.json is missing', implode("\n", $problems));
    }

    public function testTheNewListsGetOnlyTheirOwnPlaceholders(): void
    {
        $dir = $this->content([
            'dialogue/dutch.json' => (string) json_encode([
                'id' => 'dutch',
                'speaker' => 'Dutch',
                'lines' => [
                    'walk_in' => ['In, {cost}.'],
                    'buy' => ['Sold for {cost}.'],
                    'sell' => ['{supplies}. Take it.', 'Worth {cost}.'],
                    'cant_afford' => ['That is {cost}.', 'You have {supplies}.'],
                ],
            ]),
            'dialogue/aid-station.json' => (string) json_encode([
                'id' => 'aid-station',
                'speaker' => 'Reyes',
                'lines' => [
                    'partial_heal' => ['{heal} health for {cost} supplies.', 'At {hp} now.'],
                    'patrol_open' => ['Finish it, {heal}.'],
                ],
            ]),
            'dialogue/level-up.json' => '{"id": "level-up", "speaker": "L", "lines": {"banner": ["Level {xp}."]}}',
            'dialogue/safehouse.json' => '{"id": "safehouse", "speaker": "S", "lines": {"walk_in": ["A basement, {hp}."]}}',
            'dialogue/backgrounds.json' => '{"id": "backgrounds", "speaker": "B", "lines": {"cop": ["Badge {xp}."], "cop_bonus": ["Moves first, {enemy}."]}}',
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        foreach ([
            'dialogue/dutch.json "walk_in": {cost} would show as written. The game fills in no placeholders here.',
            'dialogue/dutch.json "sell": {cost} would show as written. The game fills in only {supplies} here.',
            'dialogue/dutch.json "cant_afford": {supplies} would show as written. The game fills in only {cost} here.',
            'dialogue/aid-station.json "partial_heal": {hp} would show as written. The game fills in only {heal}, {cost} here.',
            'dialogue/aid-station.json "patrol_open": {heal} would show as written. The game fills in no placeholders here.',
            'dialogue/level-up.json "banner": {xp} would show as written. The game fills in no placeholders here.',
            'dialogue/safehouse.json "walk_in": {hp} would show as written. The game fills in no placeholders here.',
            'dialogue/backgrounds.json "cop": {xp} would show as written. The game fills in no placeholders here.',
            'dialogue/backgrounds.json "cop_bonus": {enemy} would show as written. The game fills in no placeholders here.',
            'dialogue/dutch.json: no "walk_in_mechanic" lines. The game reads them.',
            'dialogue/backgrounds.json: no "nurse_bonus" lines. The game reads them.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        $placeholders = implode("\n", $problems);
        foreach (['"buy"', '"sell": {supplies}', '"cant_afford": {cost}', '"partial_heal": {heal}', '"partial_heal": {cost}'] as $fine) {
            self::assertStringNotContainsString($fine, $placeholders, $fine . ' uses only what the game fills in.');
        }
    }

    public function testEveryListOfDutchsLinesIsCheckedWithItsOwnPlaceholders(): void
    {
        // What the shop fills in each list: a price in buy and cant_afford, what Dutch pays in sell.
        $shopFills = [
            'walk_in' => [],
            'walk_in_mechanic' => [],
            'buy' => ['cost'],
            'sell' => ['supplies'],
            'cant_afford' => ['cost'],
            'level_locked' => [],
            'pack_full' => [],
            'new_stock' => [],
        ];

        // Dutch answers a refusal from a list the shop reads.
        foreach (ShopRefusal::cases() as $refusal) {
            $line = $refusal->line();
            if ($line !== null) {
                self::assertContains($line, ShopController::LINES, "Dutch's answer to " . $refusal->name);
            }
        }

        // Each list missing in turn: the check names it and nothing else, so it holds the content
        // to exactly the lists the shop reads.
        foreach (ShopController::LINES as $missing) {
            $lines = array_fill_keys(array_values(array_diff(ShopController::LINES, [$missing])), ['Fine.']);
            $dir = $this->content(['dialogue/dutch.json' => (string) json_encode(['id' => 'dutch', 'speaker' => 'Dutch', 'lines' => $lines])]);

            $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

            $dutch = array_values(array_filter($problems, static fn (string $problem): bool => str_starts_with($problem, 'dialogue/dutch.json')));
            self::assertSame([sprintf('dialogue/dutch.json: no "%s" lines. The game reads them.', $missing)], $dutch, 'Lines with no placeholders are fine.');
        }

        // Every list with a line that uses {cost}, {supplies} and {hp}: only what the shop fills in
        // passes, list by list. The sample content has every list: it passes the whole check.
        $lines = array_fill_keys(ShopController::LINES, ['{cost} and {supplies} at {hp}.']);
        $dir = $this->content(['dialogue/dutch.json' => (string) json_encode(['id' => 'dutch', 'speaker' => 'Dutch', 'lines' => $lines])]);
        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());
        $flagged = 0;

        foreach (ShopController::LINES as $key) {
            $fills = $shopFills[$key];
            foreach (['cost', 'supplies', 'hp'] as $name) {
                $expected = sprintf('dialogue/dutch.json "%s": {%s} would show as written. The game fills in %s here.', $key, $name, $fills === [] ? 'no placeholders' : 'only {' . implode('}, {', $fills) . '}');
                if (in_array($name, $fills, true)) {
                    self::assertStringNotContainsString(sprintf('"%s": {%s}', $key, $name), implode("\n", $problems), "{$key} fills {{$name}}.");
                } else {
                    self::assertContains($expected, $problems);
                    $flagged++;
                }
            }
        }
        self::assertSame(21, $flagged, 'Three placeholders in each of 8 lists, less the 3 the shop fills.');
        self::assertCount($flagged, array_filter($problems, static fn (string $problem): bool => str_starts_with($problem, 'dialogue/dutch.json "')), 'Nothing else is flagged.');
    }

    public function testReportsWhatAFolderIsMissing(): void
    {
        $dir = $this->content([
            'story/intro.json' => '{"id": "intro", "title": "T", "paragraphs": ["P"]}',
            'dialogue/harlan.json' => '{"id": "harlan", "speaker": "S", "lines": {"briefing": ["L"]}}',
            'dialogue/grunt.json' => '{"id": "grunt", "speaker": "S", "lines": {"card": ["C"], "contact": ["C"], "attack": ["A"], "down": ["D"]}}',
            'events/ambush.json' => self::event('ambush', ['hide' => ['L'], 'flee' => ['L']]),
            'events/stray.json' => self::event('stray', ['move-on' => []]),
        ]);

        $problems = implode("\n", ContentContract::problems(new ContentLoader($dir), self::catalog()));

        foreach ([
            'story/intercept.json is missing.',
            'filters/slurs.json is missing.',
            'filters/reserved-names.json is missing.',
            'dialogue/starikov.json is missing.',
            'dialogue/grunt.json: no "name_in_line". The game puts it in place of {enemy}',
            'dialogue/harlan.json: no "standing_orders" lines.',
            'events/quiet.json is missing. config/events.php has this event.',
            'events/stray.json: config/events.php and config/story.php have no event "stray"',
            'events/ambush.json: no choice "fight".',
            'events/ambush.json: choice "flee" is not in config/events.php.',
        ] as $expected) {
            self::assertStringContainsString($expected, $problems);
        }
    }

    public function testSometimesLinesNeedATwoWayChoice(): void
    {
        $dir = $this->content(['events/ambush.json' => (string) json_encode([
            'id' => 'ambush',
            'title' => 'T',
            'text' => ['P'],
            'choices' => [
                ['id' => 'fight', 'label' => 'A', 'sometimes' => ['Never shown']],
                ['id' => 'hide', 'label' => 'B', 'text' => ['L'], 'sometimes' => ['Shown a quarter of the time']],
            ],
        ])]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        self::assertContains(
            'events/ambush.json: choice "fight" has "sometimes" lines, but config/events.php says it always ends the same way.',
            $problems,
        );
        self::assertStringNotContainsString('choice "hide"', implode("\n", $problems));
    }

    public function testTheNetLogicAndTheSampleContentNameTheSameLists(): void
    {
        $content = new ContentLoader(self::SAMPLE);
        $fills = ContentContract::netFills(Catalog::load(self::CONFIG)->net());

        self::assertSame(
            ['radio-net', 'reactions', 'titles', 'event-posts', 'reports', 'settings', 'moderation', 'leaderboards', 'profile', 'about'],
            array_keys($fills),
        );
        foreach ($fills as $id => $lists) {
            self::assertSame(array_keys($lists), array_keys($content->dialogue($id)['lines']), 'dialogue/' . $id . '.json holds the lists the logic names, in order.');
        }
        self::assertSame(['ack', 'cheer', 'support'], array_keys($fills['reactions']));
        self::assertSame(['bakalar', 'bakalar_card', 'city_hall', 'city_hall_card', 'columbus', 'columbus_card'], array_keys($fills['titles']));
        self::assertSame(['level_up', 'bakalar_beaten', 'columbus_freed'], array_keys($fills['event-posts']));
        self::assertSame(
            ['hate', 'harassment', 'sexual', 'personal_info', 'spam', 'other', 'sent', 'block_ask', 'block_done'],
            array_keys($fills['reports']),
            'The report reasons first, in the order config/net.php gives them.',
        );
    }

    public function testEachNetListGetsOnlyItsOwnPlaceholders(): void
    {
        $lines = static fn (string $id, array $lines): string => (string) json_encode(['id' => $id, 'speaker' => 'S', 'lines' => $lines]);
        $dir = $this->content([
            'dialogue/event-posts.json' => $lines('event-posts', [
                'level_up' => ['Line one with {name} and {level}.', 'Line two with {level} and {name}.'],
                'bakalar_beaten' => ['Line with {name} and {level}.'],
                'columbus_freed' => ['Line with {name} and {title}.'],
            ]),
            'dialogue/reports.json' => $lines('reports', [
                'hate' => ['Line with {name}.'],
                'sent' => ['Line with {name}.'],
                'block_ask' => ['Line with {name}.'],
                'block_done' => ['Line with {name} and {date}.'],
            ]),
            'dialogue/moderation.json' => $lines('moderation', ['muted' => ['Line with {date}, {time} and {reason}.'], 'banned' => ['Line with {reason}.']]),
            'dialogue/leaderboards.json' => $lines('leaderboards', ['weekly' => ['Line with {date}.'], 'your_rank' => ['Line with {rank}, {total} and {value}.']]),
            'dialogue/profile.json' => $lines('profile', [
                'name_title' => ['Line with {name} and {title}.'],
                'level_background' => ['Line with {level} and {background}.'],
                'enlisted' => ['Line with {days}.'],
                'record' => ['Line with {wins} and {losses}.'],
                'freed' => ['Line with {days} and {level}.'],
                'follow' => ['Line with {name}.'],
            ]),
            'dialogue/about.json' => $lines('about', ['intro' => ['Line with {version}.'], 'version' => ['Line with {version}.']]),
            'dialogue/radio-net.json' => $lines('radio-net', ['write_box' => ['Line with {name}.'], 'too_fast' => ['Line with {count}.']]),
            'dialogue/titles.json' => $lines('titles', ['bakalar' => ['Line with {name}.'], 'bakalar_card' => ['Line with {level}.']]),
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), Catalog::load(self::CONFIG));

        foreach ([
            'dialogue/event-posts.json "bakalar_beaten": {level} would show as written. The game fills in only {name} here.',
            'dialogue/event-posts.json "columbus_freed": {title} would show as written. The game fills in only {name} here.',
            'dialogue/reports.json "hate": {name} would show as written. The game fills in no placeholders here.',
            'dialogue/reports.json "sent": {name} would show as written. The game fills in no placeholders here.',
            'dialogue/reports.json "block_done": {date} would show as written. The game fills in only {name} here.',
            'dialogue/moderation.json "banned": {reason} would show as written. The game fills in no placeholders here.',
            'dialogue/leaderboards.json "weekly": {date} would show as written. The game fills in no placeholders here.',
            'dialogue/profile.json "enlisted": {days} would show as written. The game fills in only {date} here.',
            'dialogue/profile.json "freed": {level} would show as written. The game fills in only {days} here.',
            'dialogue/profile.json "follow": {name} would show as written. The game fills in no placeholders here.',
            'dialogue/about.json "intro": {version} would show as written. The game fills in no placeholders here.',
            'dialogue/radio-net.json "write_box": {name} would show as written. The game fills in no placeholders here.',
            'dialogue/radio-net.json "too_fast": {count} would show as written. The game fills in no placeholders here.',
            'dialogue/titles.json "bakalar": {name} would show as written. The game fills in no placeholders here.',
            'dialogue/titles.json "bakalar_card": {level} would show as written. The game fills in no placeholders here.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        $placeholders = implode("\n", array_filter($problems, static fn (string $problem): bool => str_contains($problem, 'would show as written')));
        foreach (['"level_up"', '"block_ask"', '"muted"', '"your_rank"', '"name_title"', '"level_background"', '"record"', 'about.json "version"'] as $fine) {
            self::assertStringNotContainsString($fine, $placeholders, $fine . ' uses only what the game fills in.');
        }
    }

    public function testTheNetsFilesHoldOnlyTheListsTheGameReadsWithOneLineEach(): void
    {
        $dir = $this->content([
            'dialogue/reactions.json' => (string) json_encode(['id' => 'reactions', 'speaker' => 'R', 'lines' => ['ack' => ['A', 'B'], 'cheer' => ['C'], 'support' => ['S'], 'salute' => ['X']]]),
            'dialogue/event-posts.json' => (string) json_encode(['id' => 'event-posts', 'speaker' => 'E', 'lines' => ['level_up' => ['{name} one.', '{name} two.'], 'bakalar_beaten' => ['{name}.'], 'columbus_freed' => ['{name}.']]]),
            'dialogue/reports.json' => (string) json_encode(['id' => 'reports', 'speaker' => 'R', 'lines' => ['hate' => ['H'], 'personal' => ['P']]]),
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), Catalog::load(self::CONFIG));

        foreach ([
            'dialogue/reactions.json "ack": holds 2 lines. The game shows this list as written, so it holds one line.',
            'dialogue/reactions.json: the game reads no "salute" list, so it would never show. The lists named by ids come from config/net.php.',
            'dialogue/reports.json: the game reads no "personal" list, so it would never show. The lists named by ids come from config/net.php.',
            'dialogue/reports.json: no "personal_info" lines. The game reads them.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        self::assertStringNotContainsString('event-posts.json "level_up": holds', implode("\n", $problems), 'The game picks from the event posts\' lines.');
    }

    public function testTheNetsLinesSayItsNumbers(): void
    {
        $lines = array_fill_keys(ContentContract::RADIO_NET_LINES, ['L']);
        $lines['too_long'] = ['Line with no number.'];
        $lines['too_fast'] = ['Line with 30 in it.'];
        $lines['day_limit'] = ['Line with 500 in it.'];
        $dir = $this->content(['dialogue/radio-net.json' => (string) json_encode(['id' => 'radio-net', 'speaker' => 'Net', 'lines' => $lines])]);

        $problems = ContentContract::netNumberProblems(new ContentLoader($dir), NetRules::fromBalance(Balance::load(self::CONFIG . '/balance.php')));

        self::assertSame([
            'dialogue/radio-net.json "too_long": config/balance.php has net.max_length at 280, so the line needs 280. It says "Line with no number.".',
            'dialogue/radio-net.json "day_limit": config/balance.php has net.per_day at 50, so the line needs 50. It says "Line with 500 in it.".',
        ], $problems);
        self::assertSame([], ContentContract::netNumberProblems(new ContentLoader(self::SAMPLE), NetRules::fromBalance(Balance::load(self::CONFIG . '/balance.php'))));
    }

    public function testOnlyKnownPlaceholders(): void
    {
        $dir = $this->content([
            'dialogue/grunt.json' => (string) json_encode([
                'id' => 'grunt',
                'speaker' => 'S',
                'lines' => ['card' => ['C'], 'contact' => ['C'], 'attack' => ['Hits for {dmg}.', 'Hits for {damage}.'], 'down' => ['D']],
            ]),
            'events/quiet.json' => self::event('quiet', ['move-on' => []], 'Nothing for {weeks} weeks.'),
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        self::assertContains(
            'dialogue/grunt.json "attack": unknown placeholder {damage}. The game fills in only {enemy}, {dmg}, {heal}, {cost}, {hp}, {xp}, {supplies}, {count},'
            . ' {name}, {level}, {date}, {time}, {reason}, {rank}, {total}, {value}, {title}, {background}, {wins}, {losses}, {days}, {version}.',
            $problems,
        );
        self::assertStringContainsString('events/quiet.json: unknown placeholder {weeks}.', implode("\n", $problems));
        self::assertStringNotContainsString('placeholder {dmg}', implode("\n", $problems));
    }

    public function testEachListMayUseOnlyThePlaceholdersTheGameFillsThere(): void
    {
        $dir = $this->content([
            'dialogue/grunt.json' => (string) json_encode([
                'id' => 'grunt',
                'speaker' => 'S',
                'name_in_line' => 'the grunt',
                'lines' => ['card' => ['{enemy} waits.'], 'contact' => ['{enemy} at {hp}.'], 'attack' => ['Hit for {dmg}.', 'Costs {cost}.'], 'down' => ['D']],
            ]),
            'dialogue/combat-log.json' => (string) json_encode([
                'id' => 'combat-log',
                'speaker' => 'Log',
                'lines' => [
                    'attack_hit' => ['You hit {enemy} for {dmg}.'],
                    'attack_miss' => ['You miss {enemy} by {dmg}.'],
                    'bandage' => ['+{heal} for {cost}, {hp} now.'],
                    'bandage_empty' => ['Not enough: {cost}.', 'Healed {heal}.'],
                ],
            ]),
            'dialogue/after-the-fight.json' => (string) json_encode([
                'id' => 'after-the-fight',
                'speaker' => 'Result',
                'lines' => ['win' => ['{enemy} is down. {xp} XP, {supplies} supplies.'], 'lose' => ['Lost {supplies}.'], 'fell_back' => ['F'], 'out_until_reset' => ['O']],
            ]),
            'dialogue/starikov.json' => '{"id": "starikov", "speaker": "S", "lines": {"loudspeaker": ["Day {xp}."]}}',
            'dialogue/aid-station.json' => '{"id": "aid-station", "speaker": "S", "lines": {"healed": ["{heal} back for {cost}."], "full_health": ["Full at {hp}."]}}',
            'events/quiet.json' => self::event('quiet', ['move-on' => ['{enemy} runs off.']]),
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        foreach ([
            'dialogue/grunt.json "attack": {cost} would show as written. The game fills in only {enemy}, {hp}, {dmg} here.',
            'dialogue/combat-log.json "attack_miss": {dmg} would show as written. The game fills in only {enemy}, {hp} here.',
            'dialogue/combat-log.json "bandage_empty": {heal} would show as written. The game fills in only {enemy}, {hp}, {cost} here.',
            'dialogue/after-the-fight.json "lose": {supplies} would show as written. The game fills in only {enemy} here.',
            'dialogue/starikov.json "loudspeaker": {xp} would show as written. The game fills in no placeholders here.',
            'dialogue/aid-station.json "full_health": {hp} would show as written. The game fills in no placeholders here.',
            'events/quiet.json: {enemy} would show as written. The game fills in no placeholders here.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        $placeholders = implode("\n", array_filter($problems, static fn (string $problem): bool => str_contains($problem, 'would show as written')));
        foreach (['grunt.json "card"', 'grunt.json "contact"', '"attack_hit"', '"bandage":', 'after-the-fight.json "win"', 'aid-station.json "healed"'] as $fine) {
            self::assertStringNotContainsString($fine, $placeholders, $fine . ' uses only what the game fills in.');
        }
    }

    public function testTheFillsCoverEveryListTheScreensRead(): void
    {
        $fills = ContentContract::fills(self::catalog());

        self::assertSame(ContentContract::DIALOGUE['combat-log'], array_keys($fills['combat-log']));
        self::assertSame(ContentContract::DIALOGUE['after-the-fight'], array_keys($fills['after-the-fight']));
        self::assertSame(ContentContract::DIALOGUE['aid-station'], array_keys($fills['aid-station']));
        self::assertSame(ContentContract::ENEMY_LINES, array_keys($fills['grunt']));
        self::assertSame(['enemy', 'hp', 'dmg'], $fills['grunt']['attack']);
        self::assertSame(['enemy', 'xp', 'supplies'], $fills['after-the-fight']['win']);
        self::assertSame(['cost', 'heal'], $fills['aid-station']['healed']);
        self::assertSame(['heal', 'cost'], $fills['aid-station']['partial_heal']);
        self::assertSame([], $fills['aid-station']['hurt']);
        self::assertSame(ContentContract::DIALOGUE['dutch'], array_keys($fills['dutch']));
        self::assertSame(['supplies'], $fills['dutch']['sell']);
        self::assertSame(['cost'], $fills['dutch']['cant_afford']);
        self::assertSame(ContentContract::dialogue(self::catalog())['backgrounds'], array_keys($fills['backgrounds']));
    }

    public function testTheGameReadsTheEnemiesDialogueToo(): void
    {
        $files = ContentContract::dialogue(self::catalog());

        self::assertSame(ContentContract::ENEMY_LINES, $files['grunt']);
        self::assertSame(['loudspeaker'], $files['starikov']);
        self::assertSame(
            ['mechanic', 'mechanic_bonus', 'nurse', 'nurse_bonus', 'hunter', 'hunter_bonus', 'cop', 'cop_bonus',
                'veteran', 'veteran_bonus', 'farmer', 'farmer_bonus', 'firefighter', 'firefighter_bonus'],
            $files['backgrounds'],
        );
    }

    /**
     * A catalog with a small story: two story events in two sets, one briefing and one run.
     */
    private static function storyCatalog(): Catalog
    {
        return Catalog::fromArrays(
            ['grunt' => ['faction' => 'russia', 'role' => 'rifleman']],
            [
                'ambush' => [
                    'fight' => ['always' => ['fight' => 'grunt']],
                    'hide' => ['usually' => [], 'sometimes' => ['fight' => 'grunt']],
                ],
            ],
            ['dutch-weapons' => ['farm-shotgun' => ['slot' => 'weapon', 'tier' => 1]]],
            [
                'events' => [
                    'tip-off' => [
                        'first' => ['always' => []],
                        'second' => ['usually' => [], 'sometimes' => ['fight' => 'grunt']],
                    ],
                    'last-word' => ['first' => ['always' => ['gain_supplies' => 'small']]],
                ],
                'sets' => ['set-1' => ['tip-off'], 'set-2' => ['last-word']],
                'invasion_night' => ['cards' => 'night', 'fight_after' => 1, 'enemy' => 'grunt', 'lines' => 'night', 'steps' => ['shoot' => 'attack']],
                'briefings' => ['briefing'],
                'runs' => [
                    'first-run' => ['guards' => ['grunt', 'grunt'], 'boss' => 'big-boss', 'fights_after' => [1, 2, 2], 'signature' => 'warned-strike', 'gear' => 'boss-rifle'],
                ],
                'boss_gear' => ['boss-rifle' => 'weapon'],
                'closing' => 'the-end',
                'bounties' => ['wins' => ['kind' => 'wins'], 'no-bandage' => ['kind' => 'wins', 'without' => 'bandage']],
                'second_wind' => 'wind',
            ],
        );
    }

    private static function catalog(): Catalog
    {
        return Catalog::fromArrays(
            ['grunt' => ['faction' => 'russia', 'role' => 'rifleman']],
            [
                'ambush' => [
                    'fight' => ['always' => ['fight' => 'grunt']],
                    'hide' => ['usually' => [], 'sometimes' => ['fight' => 'grunt']],
                ],
                'quiet' => ['move-on' => ['always' => ['gain_health' => 'small']]],
            ],
            [
                'dutch-weapons' => [
                    'farm-shotgun' => ['slot' => 'weapon', 'tier' => 1],
                    'deer-rifle' => ['slot' => 'weapon', 'tier' => 2],
                ],
                'kit-radio' => ['walkie-talkie' => ['slot' => 'kit', 'kit' => 'radio', 'grade' => 1]],
                'drops-russia' => ['makarov-pm' => ['slot' => 'weapon', 'tier' => 1, 'faction' => 'russia']],
            ],
        );
    }

    /**
     * A content folder with a valid manifest, the five type folders and the given files.
     *
     * @param array<string, string> $files
     */
    private function content(array $files): string
    {
        $dir = $this->makeTempDirectory();
        $files += ['content.json' => '{"format": ' . ContentLoader::FORMAT . '}'];
        foreach (ContentLoader::TYPES as $type) {
            mkdir($dir . '/' . $type);
        }
        foreach ($files as $name => $json) {
            self::writeFile($dir . '/' . $name, $json);
        }

        return $dir;
    }

    /**
     * An event file. Each choice has the given "text" lines, or none.
     *
     * @param array<string, list<string>> $choices
     */
    private static function event(string $id, array $choices, string $text = 'P'): string
    {
        $list = [];
        foreach ($choices as $choiceId => $lines) {
            $list[] = ['id' => $choiceId, 'label' => 'Choice'] + ($lines === [] ? [] : ['text' => $lines]);
        }

        return (string) json_encode(['id' => $id, 'title' => 'T', 'text' => [$text], 'choices' => $list]);
    }
}
