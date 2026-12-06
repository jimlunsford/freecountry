<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Design\Palette;
use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Board\PlayerBoard;
use FreeCountry\Game\Board\WindNews;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\Inventory;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\PlayerState;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\View\BoardText;
use FreeCountry\View\GearText;
use FreeCountry\View\PatrolText;
use FreeCountry\View\View;

/**
 * Every interface component on one page. Development only.
 *
 * config/routes.php registers this page only when app.env is "development",
 * so in production the address does not exist and returns 404.
 */
final class StyleGuideController
{
    /** What each color token is for. Shown next to its swatch. */
    public const ROLES = [
        'color-bg' => 'Page background. Near-black olive.',
        'color-surface' => 'Panels, the tab bar, the combat log.',
        'color-surface-raised' => 'Raised panels and HUD labels.',
        'color-line' => 'Dividers and unlit bar segments.',
        'color-line-strong' => 'Input and secondary button borders.',
        'color-text' => 'Smoke white. Story text, headings, focus ring.',
        'color-text-muted' => 'Labels, captions, inactive tabs.',
        'color-action' => 'Rust. The main action button.',
        'color-action-edge' => 'Button edge and the active tab marker.',
        'color-action-pressed' => 'The main action button while pressed.',
        'color-action-text' => 'Rust text: links and highlights.',
        'color-threat' => 'Red. Threats and damage, as text.',
        'color-threat-fill' => 'Red. Enemy bar segments.',
        'color-player' => 'Olive. The player and health.',
        'color-loot' => 'Muted gold. Loot and rewards.',
        'color-disabled-bg' => 'Disabled button background.',
        'color-disabled-text' => 'Disabled button label.',
    ];

    public function __construct(
        private readonly View $view,
        private readonly ContentLoader $content,
        private readonly GameClock $clock,
        private readonly PlayerRules $players,
        private readonly Armory $armory,
        private readonly CombatRules $combat,
        private readonly BoardRules $boardRules,
        private readonly string $windFile,
        private readonly string $cssFile,
        private readonly bool $testErrorButton = false,
    ) {
    }

    public function show(Request $request): Response
    {
        $palette = Palette::fromFile($this->cssFile);
        $now = $this->clock->now();
        $nextReset = $this->clock->nextReset($now);

        $colors = [];
        foreach ($palette->all() as $token => $hex) {
            $colors[] = ['token' => $token, 'hex' => $hex, 'role' => self::ROLES[$token] ?? ''];
        }

        return Response::html($this->view->page('styleguide', [
            'pageTitle' => 'Style guide',
            'styles' => ['css/styleguide.css'],
            'colors' => $colors,
            'textPairs' => self::pairs($palette, Palette::TEXT_PAIRS, Palette::TEXT_MINIMUM),
            'nonTextPairs' => self::pairs($palette, Palette::NON_TEXT_PAIRS, Palette::NON_TEXT_MINIMUM),
            'textMinimum' => Palette::TEXT_MINIMUM,
            'nonTextMinimum' => Palette::NON_TEXT_MINIMUM,
            'story' => $this->content->story('intro'),
            'event' => $this->content->event('checkpoint'),
            'dialogue' => $this->content->dialogue('sample-contact'),
            'harlan' => $this->content->dialogue('harlan'),
            'sampleState' => $this->sampleState($now),
            'topState' => $this->topState($now),
            'levelUpLine' => $this->content->dialogueLines(PatrolText::LEVEL_UP, 'banner')[0],
            'levelUpGrowth' => $this->players->gained(3, 4, null),
            'gearText' => new GearText($this->content, $this->combat),
            'gearSample' => $this->armory->drop(Faction::Russia, Slot::Weapon, $this->armory->rules()->tier(3)),
            'fullPack' => $this->fullPack(),
            'bossGearSample' => $this->bossGear(),
            'boardSamples' => $this->boardSamples($this->sampleState($now), ClockData::reset($this->clock, $now)),
            'resetTime' => $this->clock->dailyReset(),
            'resetZone' => $this->clock->zoneLabel($nextReset),
            'secondsLeft' => $nextReset->getTimestamp() - $now->getTimestamp(),
            'feedTime' => $this->clock->time($now),
            'feedZone' => $this->clock->zoneLabel($now),
            'checkPassed' => $request->queryString('check') === 'passed',
            'testErrorButton' => $this->testErrorButton,
            'activeTab' => 'town',
        ]));
    }

    /**
     * A made-up player for the HUD samples: level 3, partway to level 4, a little hurt.
     */
    private function sampleState(\DateTimeImmutable $now): PlayerState
    {
        $levels = $this->players->levels();
        $stats = $this->players->stats(3, null, $this->armory->dutchLoadout(3));
        $xp = intdiv($levels->mark(3) + $levels->mark(4), 2);

        return new PlayerState(0, $this->clock->day($now), 0, $stats, intdiv(2 * $stats->maxHealth, 3), 50, 9, 15, false, $xp);
    }

    /**
     * The safehouse board and the second wind, for a made-up player on today's board: the first job
     * done, the second partway, three full-board days and one second wind held.
     *
     * @return array{
     *     board: array{name: string, line: string, jobs: list<array{line: string, progress: int, count: int, pay: int, done: bool}>, reset: string},
     *     news: array{name: string, jobs: list<array{line: string, done: string, pay: int}>, pay: int, wind: string|null}|null,
     *     link: array{name: string, done: int, jobs: int},
     *     wind: array{name: string, held: int, most: int, line: string|null, health: int, day: string, back: string}|null,
     *     winds: array{name: string, card: string, held: int, most: int, fullBoards: int, every: int},
     * }
     */
    private function boardSamples(PlayerState $state, string $reset): array
    {
        $text = new BoardText($this->content, $this->boardRules, $this->windFile);
        $rules = $this->boardRules;
        $jobs = $rules->board($state->gameDay);
        $board = new PlayerBoard(
            0,
            $state->gameDay,
            $jobs,
            [$jobs[0] => $rules->count($jobs[0]), $jobs[1] => min(1, $rules->count($jobs[1]) - 1)],
            [$jobs[0]],
            3,
            1,
        );

        return [
            'board' => ['name' => $text->name(), 'line' => $text->boardLine($state->gameDay), 'jobs' => $text->rows($board), 'reset' => $reset],
            'news' => $text->news(new BoardNews([$jobs[0]], $rules->pay($jobs[0]), WindNews::FromBoard), $state->gameDay, 1),
            'link' => ['name' => $text->name(), 'done' => $board->doneCount(), 'jobs' => count($jobs)],
            'wind' => $text->windPanel($state->with(health: 0, outUntilReset: true), $board, 'town'),
            'winds' => [
                'name' => $text->windName(),
                'card' => $text->windLine('card'),
                'held' => $board->secondWinds,
                'most' => $rules->windsHeld,
                'fullBoards' => $board->fullBoards,
                'every' => $rules->windEvery,
            ],
        ];
    }

    /**
     * The first piece of boss gear, for its sample: its art, its badge and a Leave that's off. Null
     * when config/gear.php has none.
     */
    private function bossGear(): ?GearItem
    {
        foreach ($this->armory->items() as $item) {
            if ($item->isBoss()) {
                return $item;
            }
        }

        return null;
    }

    /**
     * A small full pack for the drop panel's sample: three of Dutch's pieces in a pack of three.
     */
    private function fullPack(): Inventory
    {
        $items = [
            new OwnedItem(1, $this->armory->dutch(Slot::Weapon, 1), false),
            new OwnedItem(2, $this->armory->dutch(Slot::Armor, 1), false),
            new OwnedItem(3, $this->armory->dutch(Slot::Armor, 2), false),
        ];

        return new Inventory($items, count($items));
    }

    /**
     * A made-up player at the top level, for the level meter's top-level sample.
     */
    private function topState(\DateTimeImmutable $now): PlayerState
    {
        $levels = $this->players->levels();
        $stats = $this->players->stats($levels->maxLevel, null, $this->armory->dutchLoadout($levels->maxLevel));

        return new PlayerState(0, $this->clock->day($now), 0, $stats, $stats->maxHealth, 50, 15, 15, false, $levels->mark($levels->maxLevel) + 250);
    }

    /**
     * Handles the CSRF demo form. The app has already checked the token by the time this runs.
     */
    public function check(Request $request): Response
    {
        return Response::redirect('/styleguide?check=passed#forms');
    }

    /**
     * The "Force a test error" button. Throws on purpose, so the error page and the log can be
     * checked on a real server. config/routes.php adds this address only when app.env is
     * "development" and app.test_error_button is true.
     */
    public function testError(Request $request): never
    {
        throw new \RuntimeException('Test error from the style guide button. Nothing is broken.');
    }

    /**
     * @param list<array{string, string, string}> $pairs
     * @return list<array{fg: string, bg: string, fgHex: string, bgHex: string, use: string, ratio: string, passes: bool}>
     */
    private static function pairs(Palette $palette, array $pairs, float $minimum): array
    {
        $rows = [];
        foreach ($pairs as [$fg, $bg, $use]) {
            $ratio = $palette->contrast($fg, $bg);
            $rows[] = [
                'fg' => $fg,
                'bg' => $bg,
                'fgHex' => $palette->hex($fg),
                'bgHex' => $palette->hex($bg),
                'use' => $use,
                'ratio' => number_format($ratio, 2),
                'passes' => $ratio >= $minimum,
            ];
        }

        return $rows;
    }
}
