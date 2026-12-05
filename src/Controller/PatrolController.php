<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Player;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\PatrolRefused;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\BoardText;
use FreeCountry\View\GearText;
use FreeCountry\View\PatrolText;
use FreeCountry\View\StoryText;
use FreeCountry\View\View;

/**
 * The Patrol tab: pick a risk, play the event or the fight, read the result.
 *
 *   GET  /patrol         The open event or fight, or the risk picker.
 *   POST /patrol         Start a patrol.
 *   POST /patrol/choice  Make the event's choice.
 *   POST /patrol/move    Play a move in the fight.
 *   GET  /patrol/result  The latest patrol's result.
 *
 * Every POST redirects, so a reload never sends a form again. A refused form changes nothing
 * and the next page says why. The result shows what the patrol did on the safehouse board, and
 * after a loss, the second wind's button, if the player holds one.
 */
final class PatrolController
{
    /** What the placeholder event scene shows. */
    private const EVENT_ALT = 'A stalled car and scattered crates across a dark county road.';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly PatrolText $text,
        private readonly GearText $gearText,
        private readonly StoryText $storyText,
        private readonly Boards $boards,
        private readonly BoardText $boardText,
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

        $state = $this->states->current($player->id, $now);
        $patrol = $this->patrols->latest($player->id);

        return match ($patrol?->status) {
            PatrolStatus::Event => $this->eventPage($state, $patrol, $now),
            PatrolStatus::Fight => $this->fightPage($state, $patrol, $now),
            default => $this->pickPage($state, $patrol, $now),
        };
    }

    public function start(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $risk = Risk::tryFrom($request->postString('risk') ?? '');
        $serial = self::number($request->postString('patrol'));
        if ($risk === null || $serial === null) {
            return $this->refused($player, Refusal::PatrolStale, $now);
        }

        try {
            $this->patrols->start($player->id, $serial, $risk, $now);
        } catch (PatrolRefused $refused) {
            return $this->refused($player, $refused->refusal, $now);
        }

        return Response::redirect('/patrol');
    }

    public function choose(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $serial = self::number($request->postString('patrol'));
        if ($serial === null) {
            return $this->refused($player, Refusal::ChoiceStale, $now);
        }

        try {
            $patrol = $this->patrols->choose($player->id, $serial, $request->postString('choice') ?? '', $now);
        } catch (PatrolRefused $refused) {
            return $this->refused($player, $refused->refusal, $now);
        }

        return Response::redirect($patrol->isOpen() ? '/patrol' : '/patrol/result');
    }

    public function move(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $serial = self::number($request->postString('patrol'));
        $round = self::number($request->postString('round'));
        $move = Move::tryFrom($request->postString('move') ?? '');
        if ($serial === null || $round === null) {
            return $this->refused($player, Refusal::MoveStale, $now);
        }
        if ($move === null) {
            return $this->refused($player, Refusal::MoveNotAllowed, $now);
        }

        try {
            $patrol = $this->patrols->move($player->id, $serial, $round, $move, $now);
        } catch (PatrolRefused $refused) {
            return $this->refused($player, $refused->refusal, $now);
        }

        return Response::redirect($patrol->isOpen() ? '/patrol#fight' : '/patrol/result');
    }

    public function result(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $state = $this->states->current($player->id, $now);
        $patrol = $this->patrols->latest($player->id);
        if ($patrol === null || $patrol->isOpen()) {
            return Response::redirect('/patrol', 302);
        }

        $fight = $patrol->fight;
        $story = $this->patrols->stories()->current($player->id);
        $blocked = $this->patrols->blocked($state, $patrol, $story);

        if ($patrol->status === PatrolStatus::Done) {
            $event = $this->text->event($patrol->eventId ?? '');
            $heading = $event['title'];
            $lines = $this->text->choiceLines($patrol);
            $art = 'scene-event';
            $artAlt = self::EVENT_ALT;
            $kicker = $patrol->risk->title();
        } else {
            if ($fight === null) {
                throw new \LogicException('A finished fight has no fight stored.');
            }
            $heading = match ($patrol->status) {
                PatrolStatus::Won => 'You won',
                PatrolStatus::Lost => 'You lost',
                default => 'You fell back',
            };
            $lines = [$this->text->headline($patrol)];
            $art = 'enemy-' . $fight->enemyId;
            $artAlt = $this->text->enemyName($fight->enemyId);
            $kicker = $patrol->risk->title() . ': ' . $this->text->enemyName($fight->enemyId);
        }

        return Response::html($this->view->page('patrol/result', [
            'pageTitle' => $heading,
            'activeTab' => 'patrol',
            'patrol' => $patrol,
            'state' => $state,
            'kicker' => $kicker,
            'heading' => $heading,
            'lines' => $lines,
            'art' => $art,
            'artAlt' => $artAlt,
            'lossLine' => $patrol->status === PatrolStatus::Lost ? $this->text->lossLine($patrol) : '',
            'levelUp' => $this->levelUp($player->id, $patrol, $state),
            'drop' => $this->drop($patrol, $state),
            'gearText' => $this->gearText,
            'log' => $fight === null ? [] : $this->text->log($fight),
            'intel' => $patrol->story && $patrol->eventId !== null ? $this->storyText->intel($patrol->eventId) : null,
            'blocked' => $blocked,
            'briefing' => $this->briefing($state, $story, $blocked),
            // The job lines are the ones for the game day the patrol ended on, and the done lines come
            // from its serial, so a reload shows the same words.
            'boardNews' => $this->boardText->news($patrol->board, $this->clock->day($patrol->updatedAt), $patrol->serial),
            'wind' => $patrol->status === PatrolStatus::Lost
                ? $this->boardText->windPanel($state, $this->boards->current($player->id, $state->gameDay), 'town')
                : null,
            'flash' => $this->flash->take(),
        ] + $this->clockData($now)));
    }

    /**
     * The briefing that waits for the player, with the values its form carries: only when it is
     * what stops the next patrol.
     *
     * @return array{story: int, briefing: int}|null
     */
    private function briefing(PlayerState $state, PlayerStory $story, ?Refusal $blocked): ?array
    {
        $due = $this->patrols->stories()->rules()->dueBriefing($story, $state->level);

        return $blocked === Refusal::BriefingWaiting && $due !== null ? ['story' => $story->serial, 'briefing' => $due] : null;
    }

    /**
     * The level-up banner, when the win crossed a mark: the new level, its line and what grew.
     *
     * @return array{level: int, line: string, growth: \FreeCountry\Game\Growth}|null
     */
    private function levelUp(int $playerId, Patrol $patrol, PlayerState $state): ?array
    {
        $levelUp = $patrol->levelUp;
        if ($patrol->status !== PatrolStatus::Won || $levelUp === null) {
            return null;
        }

        return [
            'level' => $levelUp->to,
            'line' => $this->text->levelUpLine($playerId, $levelUp),
            'growth' => $this->states->rules()->gained($levelUp->from, $levelUp->to, $state->background()),
        ];
    }

    /**
     * The win's drop, when it has one: the item, how the player took it, what they wear in its
     * slot, what wearing it would change, and whether the pack has room.
     *
     * @return array{item: GearItem, status: DropStatus, worn: OwnedItem|null, changes: list<array{label: string, from: string, to: string, change: string, sign: int}>, packFull: bool}|null
     */
    private function drop(Patrol $patrol, PlayerState $state): ?array
    {
        $drop = $patrol->drop;
        $item = $drop === null ? null : $this->states->armory()->find($drop->itemId);
        if ($patrol->status !== PatrolStatus::Won || $drop === null || $item === null) {
            return null;
        }

        return [
            'item' => $item,
            'status' => $drop->status,
            'worn' => $state->inventory->worn($item->slot),
            'changes' => $drop->isWaiting() ? $this->gearText->changes($state->stats, $item) : [],
            'packFull' => $state->inventory->packFull(),
        ];
    }

    private function pickPage(PlayerState $state, ?Patrol $latest, \DateTimeImmutable $now): Response
    {
        $story = $this->patrols->stories()->current($state->playerId);
        $blocked = $this->patrols->blocked($state, $latest, $story);

        return Response::html($this->view->page('patrol/pick', [
            'pageTitle' => 'Patrol',
            'activeTab' => 'patrol',
            'state' => $state,
            'serial' => $latest->serial ?? 0,
            'blocked' => $blocked,
            'briefing' => $this->briefing($state, $story, $blocked),
            'flash' => $this->flash->take(),
        ] + $this->clockData($now)));
    }

    private function eventPage(PlayerState $state, Patrol $patrol, \DateTimeImmutable $now): Response
    {
        $event = $this->text->event($patrol->eventId ?? '');

        return Response::html($this->view->page('patrol/event', [
            'pageTitle' => $event['title'],
            'activeTab' => 'patrol',
            'state' => $state,
            'patrol' => $patrol,
            'event' => $event,
            'artAlt' => self::EVENT_ALT,
            'flash' => $this->flash->take(),
        ] + $this->clockData($now)));
    }

    private function fightPage(PlayerState $state, Patrol $patrol, \DateTimeImmutable $now): Response
    {
        $fight = $patrol->fight ?? throw new \LogicException('An open fight has no fight stored.');
        $enemy = $this->patrols->catalog()->enemy($fight->enemyId);
        $fighter = $this->patrols->fighter($state);
        $rules = $this->patrols->combat()->rules();
        $name = $this->text->enemyName($fight->enemyId);

        $moves = [];
        foreach (Move::cases() as $move) {
            $moves[] = [
                'move' => $move,
                'allowed' => $this->patrols->combat()->allows($fight, $move, $fighter),
                'note' => match ($move) {
                    Move::Attack => match ($fight->setup) {
                        Setup::Aimed => 'Aimed shot',
                        Setup::Steady => 'Steady shot',
                        Setup::None => '',
                    },
                    Move::Aim => 'Next attack hits harder',
                    Move::TakeCover => 'Blocks most of a hit, steadies next attack',
                    Move::Bandage => match (true) {
                        $state->health >= $state->maxHealth => 'Health is full',
                        $state->supplies < $rules->bandageCost => sprintf('Costs %d supplies. You carry %d.', $rules->bandageCost, $state->supplies),
                        default => sprintf('+%d health for %d supplies', $rules->bandageHeal($fighter->maxHealth, $fighter->bandageHealBonus), $rules->bandageCost),
                    },
                    Move::FallBack => 'Try to get away',
                    Move::FightItOut => 'Attack until it ends',
                },
            ];
        }

        return Response::html($this->view->page('patrol/fight', [
            'pageTitle' => $name,
            'activeTab' => 'patrol',
            'kicker' => $patrol->risk->title() . ', round ' . ($fight->round + 1),
            'fight' => $fight,
            'enemyName' => $name,
            'role' => $enemy->role->label(),
            'card' => $this->text->card($fight),
            'paragraphs' => $this->text->choiceLines($patrol),
            'health' => $state->health,
            'maxHealth' => $state->maxHealth,
            'lastRound' => $this->text->lastRound($fight),
            'log' => $this->text->log($fight),
            'controlsHtml' => $this->view->render('partials/moves', [
                'action' => '/patrol/move',
                'fields' => ['patrol' => $patrol->serial, 'round' => $fight->round],
                'moves' => $moves,
            ]),
            'flash' => $this->flash->take(),
        ] + $this->clockData($now)));
    }

    /**
     * Say why, then go where the patrol stands: the open patrol, the latest result or the picker.
     */
    private function refused(Player $player, Refusal $refusal, \DateTimeImmutable $now): Response
    {
        $stale = in_array($refusal, [Refusal::PatrolStale, Refusal::ChoiceStale, Refusal::MoveStale], true);
        $this->flash->set($stale ? Flash::INFO : Flash::ALERT, $refusal->message(ClockData::reset($this->clock, $now)));

        $latest = $this->patrols->latest($player->id);
        $where = match (true) {
            $latest === null => '/patrol',
            $latest->isOpen() => '/patrol',
            $stale => '/patrol/result',
            default => '/patrol',
        };

        return Response::redirect($where);
    }

    /**
     * The status strip's clock and the feed's time.
     *
     * @return array{resetTime: string, resetZone: string, secondsLeft: int, feedTime: string, feedZone: string}
     */
    private function clockData(\DateTimeImmutable $now): array
    {
        return ClockData::for($this->clock, $now);
    }

    /**
     * A whole number from a form, or null.
     */
    private static function number(?string $value): ?int
    {
        return $value !== null && preg_match('/\A\d{1,9}\z/', $value) === 1 ? (int) $value : null;
    }
}
