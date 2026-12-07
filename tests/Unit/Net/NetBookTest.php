<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Net;

use FreeCountry\Game\Catalog;
use FreeCountry\Net\EventKind;
use FreeCountry\Net\Moment;
use FreeCountry\Net\NetBook;
use FreeCountry\Net\Title;
use PHPUnit\Framework\TestCase;

/**
 * config/net.php: the radio net's logic by id, and how a mistake in it is reported.
 */
final class NetBookTest extends TestCase
{
    private const CONFIG = __DIR__ . '/../../../config';

    private const RUNS = ['bakalar', 'city-hall'];

    public function testTheFileNamesTheIdsThePromptGives(): void
    {
        $net = Catalog::load(self::CONFIG)->net();

        self::assertSame(['ack', 'cheer', 'support'], $net->reactions, 'In the order posts show them.');
        self::assertSame(
            [
                'bakalar' => ['columbus', 'won', 'bakalar'],
                'city-hall' => ['columbus', 'won', 'city-hall'],
                'columbus' => ['columbus', 'freed', null],
            ],
            array_map(static fn (Title $title): array => [$title->town, $title->when->value, $title->run], $net->titles),
            'Each title with its town and what earns it (decision 72).',
        );
        self::assertSame(
            [
                'level-up' => ['level-up', null],
                'bakalar-beaten' => ['won', 'bakalar'],
                'columbus-freed' => ['won', 'city-hall'],
            ],
            array_map(static fn (EventKind $kind): array => [$kind->when->value, $kind->run], $net->eventKinds),
            'The City Hall win frees Columbus: one post for both.',
        );
        self::assertSame(['hate', 'harassment', 'sexual', 'personal-info', 'spam', 'other'], $net->reportReasons, 'In the order the report button shows them.');
        self::assertContains('com', $net->linkDomains);
        foreach (['it', 'is', 'me', 'be', 'in', 'at', 'to', 'us', 'so', 'no'] as $word) {
            self::assertNotContains($word, $net->linkDomains, 'A common word is no domain, so a missed space reads as words: ' . $word);
        }
    }

    public function testFindsTheKindForEachMoment(): void
    {
        $net = Catalog::load(self::CONFIG)->net();

        self::assertSame('level-up', $net->levelUp()?->id);
        self::assertSame('bakalar-beaten', $net->runWon('bakalar')?->id);
        self::assertSame('columbus-freed', $net->runWon('city-hall')?->id);
        self::assertNull($net->runWon('nowhere'));
        self::assertSame('level_up', $net->levelUp()->lines(), 'Its list in the content, with an underscore.');
        self::assertSame('personal_info', NetBook::listName('personal-info'));
        self::assertTrue($net->isReaction('cheer'));
        self::assertFalse($net->isReaction('salute'));
        self::assertTrue(NetBook::none()->isEmpty());
    }

    public function testReportsEachMistake(): void
    {
        $problems = [];
        NetBook::from([
            'reactions' => ['ack', 'Ack', 'ack'],
            'titles' => [
                'bakalar' => ['town' => 'columbus', 'when' => 'won', 'run' => 'nowhere'],
                'first-card' => ['town' => 'columbus', 'when' => 'freed'],
                'freed' => ['town' => 'columbus', 'when' => 'freed'],
                'again' => ['town' => 'columbus', 'when' => 'freed'],
                'level' => ['town' => 'columbus', 'when' => 'level-up'],
            ],
            'event_posts' => [
                'won' => ['when' => 'won', 'run' => 'bakalar'],
                'also-won' => ['when' => 'won', 'run' => 'bakalar'],
                'freed' => ['when' => 'freed'],
            ],
            'report_reasons' => 'hate',
            'link_domains' => ['com', '.net', 'com'],
        ], self::RUNS, $problems);

        foreach ([
            'net.php: reactions holds "Ack", which is not an id.',
            'net.php: reactions holds ack twice.',
            'net.php: title bakalar: "won" needs "run", a run in config/story.php: bakalar, city-hall.',
            'net.php: title first-card: its id can\'t end in "-card": its name\'s list would be another title\'s card line.',
            'net.php: titles freed and again are earned by the same thing.',
            'net.php: title level: "when" must be "won" or "freed".',
            'net.php: event post also-won: won makes it too. One moment makes one post.',
            'net.php: event post freed: "when" must be "level-up" or "won".',
            'net.php: event_posts needs a kind for "level-up".',
            'net.php: report_reasons must be a list of ids.',
            'net.php: link_domains holds ".net". Write each in lowercase letters, without the dot.',
            'net.php: link_domains holds com twice.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
    }

    public function testTheFileHoldsItsFiveListsInOrder(): void
    {
        $problems = [];
        $net = NetBook::from(['reactions' => ['ack'], 'titles' => []], self::RUNS, $problems);

        self::assertTrue($net->isEmpty());
        self::assertSame(['net.php: must hold reactions, titles, event_posts, report_reasons, link_domains, in that order, nothing else.'], $problems);
    }
}
