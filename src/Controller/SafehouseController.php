<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Town\Stash;
use FreeCountry\Game\Town\StashMove;
use FreeCountry\Game\Town\TownRefusal;
use FreeCountry\Game\Town\TownRefused;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\BoardText;
use FreeCountry\View\RunText;
use FreeCountry\View\StoryText;
use FreeCountry\View\View;

/**
 * The Safehouse tab: the Radio net button, the stash, the board with the day's jobs, the second winds
 * the player holds, then Harlan's corner, with every briefing the player has had to replay, the win
 * scene of every boss they have beaten and the closing card once Columbus is free, and every intel
 * line they have found, in order. The radio net has its own screen (NetController).
 *
 *   GET  /safehouse            The stash, what is carried and what is stashed, the board, the second
 *                              winds and Harlan's corner.
 *   POST /safehouse/stash-all  Stash everything carried. The town has this button too.
 *   POST /safehouse/stash      Stash an amount.
 *   POST /safehouse/take-out   Take an amount out, to carry.
 *
 * Every POST redirects, so a reload never moves supplies again. A refused form changes nothing
 * and the next page says why. A form resent by a double tap says nothing more, so the next page
 * shows what the first tap did.
 */
final class SafehouseController
{
    /** Where Stash all can send the player back to, by the form's "back" value. */
    private const BACK = ['town' => '/town', 'safehouse' => '/safehouse'];

    /** The safehouse's dialogue file. */
    private const DIALOGUE = 'safehouse';

    /** The flash result that carries what a stash move did on the board to the next page. */
    public const BOARD = 'board';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly Stash $stash,
        private readonly Boards $boards,
        private readonly ContentLoader $content,
        private readonly StoryText $storyText,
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
        $story = $this->patrols->stories()->current($player->id);
        $board = $this->boards->current($player->id, $state->gameDay);
        $rules = $this->boards->rules();
        $reset = ClockData::reset($this->clock, $now);

        return Response::html($this->view->page('safehouse', [
            'pageTitle' => 'Safehouse',
            'activeTab' => 'safehouse',
            'state' => $state,
            'walkIn' => DailyLine::pick($this->content->dialogueLines(self::DIALOGUE, 'walk_in'), $state->gameDay, self::DIALOGUE . ':walk_in'),
            'board' => [
                'name' => $this->boardText->name(),
                'line' => $this->boardText->boardLine($state->gameDay),
                'jobs' => $this->boardText->rows($board),
                'reset' => $reset,
            ],
            'boardNews' => self::news($this->flash, $this->boardText, $state->gameDay),
            'winds' => [
                'name' => $this->boardText->windName(),
                'card' => $this->boardText->windLine('card'),
                'held' => $board->secondWinds,
                'most' => $rules->windsHeld,
                'fullBoards' => $board->fullBoards,
                'every' => $rules->windEvery,
            ],
            'blocked' => $this->stash->blocked($state, $this->patrols->latest($player->id)),
            'briefingsHad' => $story->briefingsHad,
            'firstBriefingLevel' => $this->patrols->stories()->rules()->briefingLevel(1),
            'replays' => $this->replays($story),
            'intel' => array_map($this->storyText->intel(...), $story->found),
            'reset' => $reset,
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * The win scenes of the bosses the player has beaten, and the closing card once Columbus is free,
     * for Harlan's corner. A replay pays nothing.
     *
     * @return list<array{label: string, href: string, note: string}>
     */
    private function replays(PlayerStory $story): array
    {
        $rules = $this->patrols->stories()->rules();
        $replays = [];
        foreach ($rules->book()->runs as $run) {
            if ($rules->beaten($story, $run)) {
                $replays[] = ['label' => RunText::name($run), 'href' => RunController::wonUrl($run, 1), 'note' => 'Replay the win.'];
            }
        }
        if ($rules->freed($story) && $rules->book()->closing !== null) {
            $replays[] = ['label' => 'Columbus', 'href' => '/run/closing', 'note' => 'Replay the closing card.'];
        }

        return $replays;
    }

    /**
     * What the last stash move did on the board, carried in the flash, for the page it lands on: the
     * safehouse or the town. Reading it removes it.
     *
     * @return array{name: string, jobs: list<array{line: string, done: string, pay: int}>, pay: int, wind: string|null}|null
     */
    public static function news(Flash $flash, BoardText $text, string $gameDay): ?array
    {
        $values = $flash->takeResult(self::BOARD);

        return $values === null ? null : $text->news(BoardNews::fromValues($values), $gameDay, GameClock::dayNumber($gameDay));
    }

    public function stashAll(Request $request): Response
    {
        $back = self::BACK[$request->postString('back') ?? ''] ?? '/safehouse';

        return $this->act($request, $back, fn (int $playerId, int $carried, int $stashed, \DateTimeImmutable $now): StashMove
            => $this->stash->stashAll($playerId, $carried, $stashed, $now), static fn (int $stashed, PlayerState $after): string
            => sprintf('Stashed %d supplies. Your stash holds %d.', $after->stashed - $stashed, $after->stashed));
    }

    public function stashSome(Request $request): Response
    {
        $amount = Form::number($request->postString('amount'));

        return $this->act($request, '/safehouse', fn (int $playerId, int $carried, int $stashed, \DateTimeImmutable $now): StashMove
            => $this->stash->stash($playerId, $carried, $stashed, $amount ?? throw new TownRefused(TownRefusal::NotAnAmount), $now), static fn (int $stashed, PlayerState $after): string
            => sprintf('Stashed %d supplies. You carry %d, and your stash holds %d.', $after->stashed - $stashed, $after->supplies, $after->stashed));
    }

    public function takeOut(Request $request): Response
    {
        $amount = Form::number($request->postString('amount'));

        return $this->act($request, '/safehouse', fn (int $playerId, int $carried, int $stashed, \DateTimeImmutable $now): StashMove
            => $this->stash->takeOut($playerId, $carried, $stashed, $amount ?? throw new TownRefused(TownRefusal::NotAnAmount), $now), static fn (int $stashed, PlayerState $after): string
            => sprintf('Took out %d supplies. You carry %d, and your stash holds %d.', $stashed - $after->stashed, $after->supplies, $after->stashed));
    }

    /**
     * Read the supplies the form was shown with, move, and say what happened or why not.
     *
     * @param \Closure(int, int, int, \DateTimeImmutable): StashMove $move Throws TownRefused.
     * @param \Closure(int, PlayerState): string $done The message, from the stash the form was shown
     *     with and the state after the move.
     */
    private function act(Request $request, string $back, \Closure $move, \Closure $done): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $carried = Form::number($request->postString('carried'));
        $stashed = Form::number($request->postString('stashed'));

        try {
            if ($carried === null || $stashed === null) {
                throw new TownRefused(TownRefusal::StashStale);
            }
            $after = $move($player->id, $carried, $stashed, $now);
        } catch (TownRefused $refused) {
            $refusal = $refused->refusal;
            // A resent form, like a double tap, doesn't hide what the first one did.
            if (!$refusal->isStale() || !$this->flash->hasNotice()) {
                $this->flash->set($refusal->isStale() ? Flash::INFO : Flash::ALERT, $refusal->message(ClockData::reset($this->clock, $now)));
            }

            return Response::redirect($back);
        }

        $this->flash->set(Flash::DONE, $done($stashed, $after->state));
        if (!$after->board->isNothing()) {
            $this->flash->setResult(self::BOARD, $after->board->toValues());
        }

        return Response::redirect($back);
    }
}
