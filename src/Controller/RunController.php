<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Player;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Story\BossRun;
use FreeCountry\Game\Story\BossRuns;
use FreeCountry\Game\Story\PlayerRun;
use FreeCountry\Game\Story\RunRefusal;
use FreeCountry\Game\Story\RunRefused;
use FreeCountry\Game\Story\RunStatus;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\BoardText;
use FreeCountry\View\GearText;
use FreeCountry\View\PatrolText;
use FreeCountry\View\RunText;
use FreeCountry\View\StoryText;
use FreeCountry\View\View;

/**
 * The boss runs (decisions 48 to 50 and 62 to 64).
 *
 *   GET  /run          Where the player's run stands: a card, a fight, a won guard fight with Next,
 *                      or how the run ended. A loss shows the run's loss line, and a win what it
 *                      paid, the boss gear and the second wind.
 *   POST /run/start    Start the run the town's button names. It uses a patrol.
 *   POST /run/next     Next, from a card or a won guard fight.
 *   POST /run/move     Play a move in the run's fight.
 *   POST /run/gear     Wear or pack the boss gear a full pack held back.
 *   GET  /run/won      ?run=<id>&card=<n>: a beaten boss's win cards, one a screen. City Hall's lead
 *                      into the closing card. Reading them pays nothing, so Harlan's corner replays
 *                      them for free.
 *   GET  /run/closing  The closing card, once Columbus is freed.
 *
 * Every POST redirects, so a reload never sends a form again. Every form carries the run's serial,
 * which every run action moves on, and a move's form the round, so a double tap, a resent form or a
 * second tab changes nothing (BossRuns).
 */
final class RunController
{
    /** The placeholder scene for every card of a run, the patrol's. Each card can get its own later. */
    private const ART = 'scene-patrol';

    /** What scene-patrol shows, as the patrol screen says it. */
    private const ART_ALT = 'A county road at night, power lines running to the horizon.';

    /** Harlan's dialogue file: the name over the first win's order. */
    private const HARLAN = 'harlan';

    /** The take field of the boss gear's form. Boss gear can't be left behind. */
    private const TAKE = ['wear' => DropStatus::Worn, 'pack' => DropStatus::Packed];

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly BossRuns $runs,
        private readonly Catalog $catalog,
        private readonly Boards $boards,
        private readonly PatrolText $patrolText,
        private readonly StoryText $storyText,
        private readonly RunText $runText,
        private readonly GearText $gearText,
        private readonly BoardText $boardText,
        private readonly ContentLoader $content,
        private readonly Flash $flash,
    ) {
    }

    public function show(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $run = $this->runs->current($player->id);
        $boss = $run === null ? null : $this->runs->run($run->runId);
        if ($run === null || $boss === null) {
            return Response::redirect('/town', 302);
        }

        $state = $this->states->current($player->id, $now);
        $fight = $run->fight;
        if (!$run->isOpen()) {
            return $this->endPage($state, $run, $boss, $now);
        }
        if ($fight === null) {
            return $this->cardPage($player, $run, $boss, $now);
        }

        return $fight->isOpen() ? $this->fightPage($state, $run, $boss, $fight, $now) : $this->guardPage($state, $run, $boss, $fight, $now);
    }

    public function start(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $serial = Form::number($request->postString('serial'));
        $runId = $request->postString('run');
        if ($serial === null || $runId === null) {
            return $this->refused($player, RunRefusal::RunStale, $now);
        }

        try {
            $this->runs->start($player->id, $serial, $runId, $now);
        } catch (RunRefused $refused) {
            return $this->refused($player, $refused->refusal, $now);
        }

        return Response::redirect('/run');
    }

    public function next(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $serial = Form::number($request->postString('serial'));
        $step = Form::number($request->postString('step'));
        if ($serial === null || $step === null) {
            return $this->refused($player, RunRefusal::RunStale, $now);
        }

        try {
            $run = $this->runs->next($player->id, $serial, $step, $now);
        } catch (RunRefused $refused) {
            return $this->refused($player, $refused->refusal, $now);
        }

        return Response::redirect($run->fight === null ? '/run' : '/run#fight');
    }

    public function move(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $serial = Form::number($request->postString('serial'));
        $round = Form::number($request->postString('round'));
        $move = Move::tryFrom($request->postString('move') ?? '');
        if ($serial === null || $round === null) {
            return $this->refused($player, RunRefusal::RunStale, $now);
        }
        if ($move === null) {
            return $this->refused($player, RunRefusal::MoveNotAllowed, $now);
        }

        try {
            $run = $this->runs->move($player->id, $serial, $round, $move, $now);
        } catch (RunRefused $refused) {
            return $this->refused($player, $refused->refusal, $now);
        }

        return Response::redirect($run->isOpen() && ($run->fight?->isOpen() ?? false) ? '/run#fight' : '/run');
    }

    public function gear(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $serial = Form::number($request->postString('serial'));
        $worn = Form::number($request->postString('worn'));
        $take = self::TAKE[$request->postString('take') ?? ''] ?? null;
        if ($serial === null || $worn === null || $take === null) {
            return $this->refused($player, RunRefusal::RunStale, $now);
        }

        try {
            $run = $this->runs->takeGear($player->id, $serial, $take, $worn, $now);
        } catch (RunRefused $refused) {
            return $this->refused($player, $refused->refusal, $now);
        }

        $item = $this->states->armory()->find($run->gear->itemId ?? '');
        $name = $item === null ? 'the boss gear' : $this->gearText->name($item);
        $this->flash->set(Flash::DONE, $take === DropStatus::Worn ? sprintf('Now wearing: %s.', $name) : sprintf('Into your pack: %s.', $name));

        return Response::redirect('/run');
    }

    public function won(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        // Only a beaten boss's win cards can be read.
        $boss = $this->runs->run($request->queryString('run') ?? '');
        $story = $this->runs->stories()->current($player->id);
        if ($boss === null || !$this->runs->rules()->beaten($story, $boss)) {
            return Response::redirect('/town', 302);
        }

        $file = $boss->wonCards();
        $cards = $this->storyText->cards($file, $player->background);
        $count = count($cards);
        $at = min(max(Form::number($request->queryString('card')) ?? 1, 1), $count);
        $card = $cards[$at - 1];
        $last = $at === $count;
        $first = $this->runs->rules()->isFirstRun($boss);
        $order = $first ? $this->storyText->order($file) : null;
        $closing = !$first && $this->runs->rules()->book()->closing !== null;

        $actions = match (true) {
            !$last => [
                ['label' => 'Next', 'href' => self::wonUrl($boss, $at + 1), 'primary' => true],
                ['label' => 'Skip', 'href' => self::wonUrl($boss, $count), 'note' => 'To the last card'],
            ],
            $closing => [
                ['label' => 'Next', 'href' => '/run/closing', 'primary' => true],
            ],
            default => [
                ['label' => 'Town', 'href' => '/town', 'primary' => true],
                ['label' => 'Harlan\'s corner', 'href' => '/safehouse#harlan', 'note' => 'Every briefing and win scene'],
            ],
        };

        return Response::html($this->view->page('story/card', [
            'pageTitle' => RunText::name($boss),
            'activeTab' => 'town',
            'kicker' => sprintf('%d of %d', $at, $count),
            'heading' => RunText::name($boss),
            'art' => 'enemy-' . $boss->boss,
            'artAlt' => $this->patrolText->enemyName($boss->boss),
            'paragraphs' => $card['paragraphs'],
            'label' => $card['label'],
            'extraHtml' => $last && $order !== null ? $this->view->render('partials/voice', [
                'id' => 'order-title',
                'headingLevel' => 2,
                'title' => 'New order',
                'speaker' => $this->content->dialogue(self::HARLAN)['speaker'],
                'line' => $order,
                'art' => 'portrait-harlan',
            ]) : '',
            'actions' => $actions,
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    public function closing(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $rules = $this->runs->rules();
        $closing = $rules->book()->closing;
        if ($closing === null || !$rules->freed($this->runs->stories()->current($player->id))) {
            return Response::redirect('/town', 302);
        }

        $cards = $this->storyText->cards($closing, $player->background);
        $count = count($cards);
        $at = min(max(Form::number($request->queryString('card')) ?? 1, 1), $count);
        $card = $cards[$at - 1];

        return Response::html($this->view->page('story/card', [
            'pageTitle' => 'Columbus',
            'activeTab' => 'town',
            'kicker' => sprintf('%d of %d', $at, $count),
            'heading' => 'Columbus',
            'art' => 'scene-town-freed',
            'artAlt' => 'The town at first light.',
            'paragraphs' => $card['paragraphs'],
            'label' => $card['label'],
            'extraHtml' => '',
            'actions' => $at < $count
                ? [['label' => 'Next', 'href' => sprintf('/run/closing?card=%d', $at + 1), 'primary' => true]]
                : [
                    ['label' => 'Town', 'href' => '/town', 'primary' => true],
                    ['label' => 'Harlan\'s corner', 'href' => '/safehouse#harlan', 'note' => 'Every briefing and win scene'],
                ],
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * The address of a beaten boss's win card, counting from 1. Harlan's corner links to the first.
     */
    public static function wonUrl(BossRun $run, int $card): string
    {
        return sprintf('/run/won?run=%s&card=%d', rawurlencode($run->id), $card);
    }

    private function cardPage(Player $player, PlayerRun $run, BossRun $boss, \DateTimeImmutable $now): Response
    {
        $number = $boss->cardAt($run->step) ?? throw new \LogicException(sprintf('Run %s has no card at step %d.', $boss->id, $run->step));
        $cards = $this->storyText->cards($boss->id, $player->background);
        $card = $cards[$number - 1] ?? throw new \LogicException(sprintf('story/%s.json has no card %d.', $boss->id, $number));

        return Response::html($this->view->page('story/card', [
            'pageTitle' => RunText::name($boss),
            'activeTab' => 'town',
            'kicker' => sprintf('%d of %d', $number, count($cards)),
            'heading' => RunText::name($boss),
            'art' => self::ART,
            'artAlt' => self::ART_ALT,
            'paragraphs' => $card['paragraphs'],
            'label' => $card['label'],
            'extraHtml' => '',
            'actions' => [[
                'label' => 'Next',
                'post' => '/run/next',
                'fields' => ['serial' => (string) $run->serial, 'step' => (string) $run->step],
                'primary' => true,
                'note' => $boss->fightAt($run->step + 1) === null ? '' : 'A fight comes next',
            ]],
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    private function fightPage(PlayerState $state, PlayerRun $run, BossRun $boss, Fight $fight, \DateTimeImmutable $now): Response
    {
        $fighter = $state->fighter();
        $combat = $this->runs->combat();
        $rules = $combat->rules();
        $name = $this->patrolText->enemyName($fight->enemyId);

        $moves = [];
        foreach (Move::cases() as $move) {
            $moves[] = [
                'move' => $move,
                'allowed' => $combat->allows($fight, $move, $fighter),
                'note' => match ($move) {
                    Move::Attack => match ($fight->setup) {
                        Setup::Aimed => 'Aimed shot',
                        Setup::Steady => 'Steady shot',
                        Setup::None => '',
                    },
                    Move::Aim => 'Next attack hits harder',
                    Move::TakeCover => $fight->warned() ? 'Blocks most of the strike that is coming' : 'Blocks most of a hit, steadies next attack',
                    Move::Bandage => match (true) {
                        $state->health >= $state->maxHealth => 'Health is full',
                        $state->supplies < $rules->bandageCost => sprintf('Costs %d supplies. You carry %d.', $rules->bandageCost, $state->supplies),
                        default => sprintf('+%d health for %d supplies', $rules->bandageHeal($fighter->maxHealth, $fighter->bandageHealBonus), $rules->bandageCost),
                    },
                    Move::FallBack => 'No falling back in a run',
                    // Decision 67: off against a boss, so the player answers its signature move. The guards keep it.
                    Move::FightItOut => $fight->boss === null ? 'Attack until it ends' : 'No fighting it out with a boss',
                },
            ];
        }

        $paragraphs = [];
        if ($fight->guardLeft() > 0) {
            $paragraphs[] = sprintf('A guard fires too, for %d more %s. You can\'t target the guard.', $fight->guardLeft(), $fight->guardLeft() === 1 ? 'round' : 'rounds');
        }

        return Response::html($this->view->page('patrol/fight', [
            'pageTitle' => $name,
            'activeTab' => 'town',
            'kicker' => sprintf('%s, fight %d of %d, round %d', RunText::name($boss), $this->fightNumber($run, $boss), BossRun::FIGHTS, $fight->round + 1),
            'fight' => $fight,
            'enemyName' => $name,
            'role' => $fight->boss === null ? $this->catalog->enemy($fight->enemyId)->role->label() : 'Boss',
            'card' => $fight->boss === null ? $this->patrolText->card($fight) : '',
            'paragraphs' => $paragraphs,
            'health' => $state->health,
            'maxHealth' => $state->maxHealth,
            'lastRound' => $this->patrolText->lastRound($fight),
            'log' => $this->patrolText->log($fight),
            'controlsHtml' => $this->view->render('partials/moves', [
                'action' => '/run/move',
                'fields' => ['serial' => $run->serial, 'round' => $fight->round],
                'moves' => $moves,
            ]),
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * A guard fight won, with the run still on: the log, what it did on the board, and Next.
     */
    private function guardPage(PlayerState $state, PlayerRun $run, BossRun $boss, Fight $fight, \DateTimeImmutable $now): Response
    {
        return Response::html($this->view->page('run/result', [
            'pageTitle' => 'You won',
            'activeTab' => 'town',
            'run' => $run,
            'state' => $state,
            'kicker' => sprintf('%s, fight %d of %d', RunText::name($boss), $this->fightNumber($run, $boss), BossRun::FIGHTS),
            'heading' => 'You won',
            'lines' => [],
            'art' => 'enemy-' . $fight->enemyId,
            'artAlt' => $this->patrolText->enemyName($fight->enemyId),
            'lossLine' => '',
            'levelUp' => null,
            'gear' => null,
            'gearText' => $this->gearText,
            'windLine' => null,
            'log' => $this->patrolText->log($fight),
            'boardNews' => $this->boardText->news($run->board, $this->clock->day($run->updatedAt), $run->serial),
            'wind' => null,
            'next' => $boss->fightAt($run->step + 1) === null ? 'card' : 'fight',
            'wonUrl' => null,
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * How the run ended: a loss, with the run's loss line, or a win, with what it paid, the boss
     * gear and the second wind.
     */
    private function endPage(PlayerState $state, PlayerRun $run, BossRun $boss, \DateTimeImmutable $now): Response
    {
        $fight = $run->fight;
        $won = $run->status === RunStatus::Won;
        $art = 'enemy-' . ($fight->enemyId ?? $boss->boss);
        $enemyId = $fight->enemyId ?? $boss->boss;

        return Response::html($this->view->page('run/result', [
            'pageTitle' => $won ? 'You won' : 'You lost',
            'activeTab' => 'town',
            'run' => $run,
            'state' => $state,
            'kicker' => $won ? RunText::name($boss) : sprintf('%s, fight %d of %d', RunText::name($boss), $this->fightNumber($run, $boss), BossRun::FIGHTS),
            'heading' => $won ? 'You won' : 'You lost',
            'lines' => $fight === null ? [] : [$this->patrolText->fightHeadline($fight, $won ? 'win' : 'lose', $run->changes)],
            'art' => $art,
            'artAlt' => $this->patrolText->enemyName($enemyId),
            'lossLine' => $won ? '' : $this->runText->lossLine($boss, $fight),
            'levelUp' => $won ? $this->levelUp($state, $run) : null,
            'gear' => $won ? $this->gearPanel($run, $state) : null,
            'gearText' => $this->gearText,
            'windLine' => $run->wind === null ? null : $this->boardText->windLine($run->wind->lines(), $run->serial),
            'log' => $fight === null ? [] : $this->patrolText->log($fight),
            'boardNews' => $this->boardText->news($run->board, $this->clock->day($run->updatedAt), $run->serial),
            'wind' => $won ? null : $this->boardText->windPanel($state, $this->boards->current($state->playerId, $state->gameDay), 'town'),
            'next' => null,
            'wonUrl' => $won ? self::wonUrl($boss, 1) : null,
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * The level-up banner, when the win crossed a mark.
     *
     * @return array{level: int, line: string, growth: \FreeCountry\Game\Growth}|null
     */
    private function levelUp(PlayerState $state, PlayerRun $run): ?array
    {
        $levelUp = $run->levelUp;
        if ($levelUp === null) {
            return null;
        }

        return [
            'level' => $levelUp->to,
            'line' => $this->patrolText->levelUpLine($state->playerId, $levelUp),
            'growth' => $this->states->rules()->gained($levelUp->from, $levelUp->to, $state->background()),
        ];
    }

    /**
     * The boss gear the win gave: the item, where it went, what the player wears in its slot, what
     * wearing it would change and whether the pack has room.
     *
     * @return array{item: \FreeCountry\Game\Gear\GearItem, status: DropStatus, worn: \FreeCountry\Game\Gear\OwnedItem|null, changes: list<array{label: string, from: string, to: string, change: string, sign: int}>, packFull: bool}|null
     */
    private function gearPanel(PlayerRun $run, PlayerState $state): ?array
    {
        $gear = $run->gear;
        $item = $gear === null ? null : $this->states->armory()->find($gear->itemId);
        if ($gear === null || $item === null) {
            return null;
        }

        return [
            'item' => $item,
            'status' => $gear->status,
            'worn' => $state->inventory->worn($item->slot),
            'changes' => $gear->isWaiting() ? $this->gearText->changes($state->stats, $item) : [],
            'packFull' => $state->inventory->packFull(),
        ];
    }

    /**
     * The number of the run's fight the player stands on or ended on, from 1.
     */
    private function fightNumber(PlayerRun $run, BossRun $boss): int
    {
        return ($boss->fightAt($run->step) ?? 0) + 1;
    }

    /**
     * Say why, then go where the run stands: the run, once the player has one, or the town.
     */
    private function refused(Player $player, RunRefusal $refusal, \DateTimeImmutable $now): Response
    {
        $stale = $refusal === RunRefusal::RunStale;
        // A resent form, like a double tap, doesn't hide what the first one did.
        if (!$stale || !$this->flash->hasNotice()) {
            $this->flash->set($stale ? Flash::INFO : Flash::ALERT, $refusal->message(ClockData::reset($this->clock, $now)));
        }

        $run = $this->runs->current($player->id);
        $toRun = $run !== null && ($run->isOpen() || $run->gearWaiting() || in_array($refusal, [RunRefusal::RunStale, RunRefusal::MoveNotAllowed, RunRefusal::PackFull, RunRefusal::AboveLevel], true));

        return Response::redirect($toRun ? '/run' : '/town');
    }
}
