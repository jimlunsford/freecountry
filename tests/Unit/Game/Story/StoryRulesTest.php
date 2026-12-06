<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Story;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\PatrolEvent;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Story\RunWait;
use FreeCountry\Game\Story\StoryBook;
use FreeCountry\Game\Story\StoryRules;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * The story path's rules (decisions 47 and 54), with config/story.php and the numbers in
 * config/balance.php: the sets open in order, the briefings come at their levels after their sets,
 * one at a time, and the share of story events rises while a step waits for its set.
 */
final class StoryRulesTest extends TestCase
{
    private const CONFIG = __DIR__ . '/../../../../config';

    public function testTheBalanceFileGivesEachBriefingItsLevelAndASmallDrop(): void
    {
        $rules = self::rules();

        self::assertSame(4, $rules->briefingCount());
        self::assertSame(['briefing-1', 'briefing-2', 'briefing-3', 'briefing-4'], array_map($rules->briefingId(...), [1, 2, 3, 4]));
        self::assertSame([2, 4, 6, 8], array_map($rules->briefingLevel(...), [1, 2, 3, 4]), 'Decision 47.');
        self::assertSame(10, $rules->cityHallLevel);
        self::assertSame([2, 4, 6, 8, 10], array_map($rules->gateLevel(...), [1, 2, 3, 4, 5]), 'Set 5 waits on City Hall.');
        self::assertSame([25, 50, 75, 100], array_map($rules->drop(...), [1, 2, 3, 4]));
        self::assertSame(75, $rules->sharePercent);
    }

    public function testNothingOpensBeforeInvasionNight(): void
    {
        $rules = self::rules();
        $story = PlayerStory::fresh(1);

        self::assertNull($rules->openSet($story));
        self::assertSame([], $rules->openEvents($story));
        self::assertSame(0, $rules->share($story));
        self::assertNull($rules->dueBriefing($story, 9));
        self::assertNull($rules->currentOrder($story));
        self::assertFalse($rules->bakalarOpen($story));
    }

    public function testTheSetsOpenInOrderEachAfterTheStepBeforeIt(): void
    {
        $rules = self::rules();

        self::assertSame(1, $rules->openSet(self::story()), 'Set 1 opens after invasion night.');
        self::assertSame(['story-1', 'story-2', 'story-3'], self::ids($rules->openEvents(self::story())));
        self::assertSame(['story-3'], self::ids($rules->openEvents(self::story(found: ['story-2', 'story-1']))), 'Within a set, any order.');

        // Set 1 found: set 2 waits for the first briefing.
        self::assertNull($rules->openSet(self::story(found: self::sets(1))));
        self::assertSame(1, $rules->setsFound(self::story(found: self::sets(1))));
        self::assertSame(2, $rules->openSet(self::story(1, self::sets(1))));
        self::assertNull($rules->openSet(self::story(1, self::sets(2))));
        self::assertSame(3, $rules->openSet(self::story(2, self::sets(2))));
        self::assertSame(4, $rules->openSet(self::story(3, self::sets(3))));

        // Set 5 waits for Bakalar, after the last briefing.
        self::assertNull($rules->openSet(self::story(4, self::sets(4))));
        self::assertNull($rules->openSet(self::story(3, self::sets(4), bakalar: true)), 'The flag alone opens nothing before the last briefing.');
        self::assertSame(5, $rules->openSet(self::story(4, self::sets(4), bakalar: true)));
        self::assertNull($rules->openSet(self::story(4, self::sets(5), bakalar: true)), 'Every set found.');
        self::assertSame(5, $rules->setsFound(self::story(4, self::sets(5), bakalar: true)));
    }

    public function testASetNeverOpensBeforeTheOneBeforeItIsFound(): void
    {
        $rules = self::rules();

        // Every briefing had, but set 2 is missing an event: set 2 stays the open set.
        $story = self::story(4, array_values(array_diff(self::sets(4), ['story-5'])), bakalar: true);

        self::assertSame(2, $rules->openSet($story));
        self::assertSame(['story-5'], self::ids($rules->openEvents($story)));
        self::assertSame(1, $rules->setsFound($story));
    }

    public function testABriefingIsDueAtItsLevelOnceItsSetIsFoundOneAtATime(): void
    {
        $rules = self::rules();

        self::assertNull($rules->dueBriefing(self::story(), 2), 'Level 2, but set 1 is open.');
        self::assertNull($rules->dueBriefing(self::story(found: self::sets(1)), 1), 'Set 1 found, but level 1.');
        self::assertSame(1, $rules->dueBriefing(self::story(found: self::sets(1)), 2));

        // A player past several milestones gets them one at a time, in order, each after its set.
        self::assertSame(1, $rules->dueBriefing(self::story(found: self::sets(1)), 9));
        self::assertNull($rules->dueBriefing(self::story(1, self::sets(1)), 9), 'Briefing 2 waits for set 2.');
        self::assertSame(2, $rules->dueBriefing(self::story(1, self::sets(2)), 9));
        self::assertSame(3, $rules->dueBriefing(self::story(2, self::sets(3)), 9));
        self::assertNull($rules->dueBriefing(self::story(2, self::sets(3)), 5), 'Briefing 3 is at level 6.');
        self::assertSame(4, $rules->dueBriefing(self::story(3, self::sets(4)), 8));
        self::assertNull($rules->dueBriefing(self::story(4, self::sets(5), bakalar: true), 10), 'Four briefings in all.');

        self::assertNull($rules->dueBriefing(self::story(night: false, found: self::sets(1)), 2), 'Invasion night comes first.');
    }

    public function testTheLatestBriefingGivesTheCurrentOrderAndTheLastOneOpensBakalar(): void
    {
        $rules = self::rules();

        self::assertNull($rules->currentOrder(self::story()));
        foreach ([1, 2, 3] as $had) {
            self::assertSame($had, $rules->currentOrder(self::story($had)));
            self::assertFalse($rules->bakalarOpen(self::story($had)));
        }
        self::assertSame(4, $rules->currentOrder(self::story(4)));
        self::assertTrue($rules->bakalarOpen(self::story(4)));
    }

    public function testBakalarOpensWithTheLastBriefingAndCityHallWaitsForItsLevelBakalarAndTheLastSet(): void
    {
        $rules = self::rules();
        $runs = Catalog::load(self::CONFIG)->story()->runs;
        $bakalar = $runs['bakalar'];
        $cityHall = $runs['city-hall'];
        self::assertSame([8, 10], [$rules->runLevel($bakalar), $rules->runLevel($cityHall)], 'The last briefing\'s level, then story.city_hall_level.');
        self::assertSame([true, false], [$rules->isFirstRun($bakalar), $rules->isFirstRun($cityHall)]);

        // Before the last briefing: no boss button, and Bakalar waits for it.
        $three = self::story(3, self::sets(3));
        self::assertNull($rules->townRun($three));
        self::assertSame([RunWait::Briefing], $rules->runWaits($three, 8, $bakalar));
        self::assertNull($rules->townRun(self::story(4, self::sets(4), night: false)), 'Invasion night comes first.');

        // The last briefing opens Bakalar. City Hall says all it waits on, in order.
        $four = self::story(4, self::sets(4));
        self::assertSame('bakalar', $rules->townRun($four)?->id);
        self::assertSame([], $rules->runWaits($four, 8, $bakalar));
        self::assertSame([RunWait::Level, RunWait::Bakalar, RunWait::Set], $rules->runWaits($four, 9, $cityHall));
        self::assertFalse($rules->beaten($four, $bakalar));

        // Bakalar beaten: one button at a time, now City Hall's.
        $beaten = self::story(4, self::sets(4), bakalar: true);
        self::assertTrue($rules->beaten($beaten, $bakalar));
        self::assertSame('city-hall', $rules->townRun($beaten)?->id);
        self::assertSame([RunWait::Level, RunWait::Set], $rules->runWaits($beaten, 9, $cityHall));
        self::assertSame([RunWait::Set], $rules->runWaits($beaten, 10, $cityHall));
        self::assertSame([RunWait::Level], $rules->runWaits(self::story(4, self::sets(5), bakalar: true), 9, $cityHall));
        self::assertSame([], $rules->runWaits(self::story(4, self::sets(5), bakalar: true), 10, $cityHall));
        self::assertFalse($rules->freed($beaten));

        // City Hall beaten: Columbus is freed, with no boss button.
        $freed = new PlayerStory(1, 0, 0, null, true, 4, true, false, self::sets(5), true);
        self::assertTrue($rules->freed($freed));
        self::assertTrue($rules->beaten($freed, $cityHall));
        self::assertNull($rules->townRun($freed));
    }

    public function testBakalarsWinGivesTheCurrentOrderAndFreedColumbusHasNone(): void
    {
        $rules = self::rules();

        self::assertNull($rules->currentOrderFile(self::story()));
        self::assertSame('briefing-4', $rules->currentOrderFile(self::story(4, self::sets(4))));
        self::assertSame('bakalar-won', $rules->currentOrderFile(self::story(4, self::sets(4), bakalar: true)));
        self::assertNull($rules->currentOrderFile(new PlayerStory(1, 0, 0, null, true, 4, true, false, self::sets(5), true)));
    }

    public function testEveryPatrolIsAStoryEventWhileAStepWaitsForItsSet(): void
    {
        $rules = self::rules();

        self::assertFalse($rules->waiting(self::story(), 1));
        self::assertSame(75, $rules->share(self::story()), 'Set 1 open.');
        self::assertFalse($rules->chance(self::story(), 1)->certain(), 'Below level 2: the share.');
        self::assertTrue($rules->waiting(self::story(), 2));
        self::assertTrue($rules->chance(self::story(), 2)->certain(), 'Briefing 1 waits for set 1: decision 59.');
        self::assertTrue($rules->chance(self::story(found: ['story-1', 'story-2']), 3)->certain(), 'Until the last of it is found.');
        self::assertSame(0, $rules->share(self::story(found: self::sets(1))), 'Set 1 found and set 2 not open: no story event.');
        self::assertFalse($rules->chance(self::story(found: self::sets(1)), 3)->certain());

        self::assertFalse($rules->chance(self::story(1, self::sets(1)), 3)->certain());
        self::assertTrue($rules->chance(self::story(1, self::sets(1)), 4)->certain());

        // The last set waits on City Hall's level.
        $five = self::story(4, self::sets(4), bakalar: true);
        self::assertFalse($rules->chance($five, 9)->certain());
        self::assertTrue($rules->chance($five, 10)->certain(), 'City Hall waits for set 5 the same way.');
        self::assertFalse($rules->chance(self::story(4, self::sets(5), bakalar: true), 10)->certain(), 'Every set found.');
    }

    public function testTheShareComesFromTheBalanceFile(): void
    {
        $book = Catalog::load(self::CONFIG)->story();
        $rules = new StoryRules($book, self::briefings($book), 10, 40, 40, 20, 5);

        self::assertSame(40, $rules->share(self::story()));
        self::assertSame(40, $rules->chance(self::story(), 2)->share);
    }

    public function testTheChanceCarriesTheOpenEventsTheShareAndTheDevToolsNext(): void
    {
        $rules = self::rules();

        $chance = $rules->chance(self::story(found: ['story-1'], next: true), 1);
        self::assertSame(['story-2', 'story-3'], self::ids($chance->events));
        self::assertSame(75, $chance->share);
        self::assertTrue($chance->next);
        self::assertFalse($chance->waiting);
        self::assertTrue($chance->certain());

        $none = $rules->chance(self::story(found: self::sets(1), next: true), 3);
        self::assertSame([], $none->events);
        self::assertSame(0, $none->share);
        self::assertFalse($none->next, 'The next patrol is a story event only when one is open.');
        self::assertFalse($none->waiting);
        self::assertFalse($none->certain());
    }

    public function testStoryNumbersThatDontWorkAreRefused(): void
    {
        $book = Catalog::load(self::CONFIG)->story();
        $good = self::briefings($book);

        $cases = [
            'in its order' => [[$good[1], $good[0], $good[2], $good[3]], 10, 75],
            'a higher level than the one before' => [[$good[0], ['level' => 2] + $good[1], $good[2], $good[3]], 10, 75],
            'above the last briefing' => [$good, 8, 75],
            'story.share_percent is 0. It must be 1 to 100.' => [$good, 10, 0],
            'story.share_percent is 101. It must be 1 to 100.' => [$good, 10, 101],
            'story.briefings.briefing-2.drop is -1.' => [[$good[0], ['drop' => -1] + $good[1], $good[2], $good[3]], 10, 75],
        ];
        foreach ($cases as $expected => [$briefings, $cityHall, $share]) {
            try {
                new StoryRules($book, $briefings, $cityHall, $share, 40, 20, 5);
                self::fail('Expected a refusal: ' . $expected);
            } catch (SettingsException $exception) {
                self::assertStringContainsString($expected, $exception->getMessage());
            }
        }
    }

    /**
     * Where a player stands: invasion night done unless $night is false, $briefings had and the
     * story events $found.
     *
     * @param list<string> $found
     */
    private static function story(int $briefings = 0, array $found = [], bool $night = true, bool $bakalar = false, bool $next = false): PlayerStory
    {
        return new PlayerStory(1, 0, 0, null, $night, $briefings, $bakalar, $next, $found);
    }

    /**
     * Every event of the first $count sets.
     *
     * @return list<string>
     */
    private static function sets(int $count): array
    {
        return array_merge(...array_slice(array_values(Catalog::load(self::CONFIG)->story()->sets), 0, $count));
    }

    /**
     * @param list<PatrolEvent> $events
     * @return list<string>
     */
    private static function ids(array $events): array
    {
        return array_map(static fn (PatrolEvent $event): string => $event->id, $events);
    }

    /**
     * @return list<array{id: string, level: int, drop: int}>
     */
    private static function briefings(StoryBook $book): array
    {
        return array_map(
            static fn (string $id, int $level): array => ['id' => $id, 'level' => $level, 'drop' => 10],
            $book->briefings,
            [2, 4, 6, 8],
        );
    }

    private static function rules(): StoryRules
    {
        return StoryRules::fromBalance(Balance::load(self::CONFIG . '/balance.php'), Catalog::load(self::CONFIG)->story());
    }
}
