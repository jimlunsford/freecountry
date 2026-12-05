<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Town\Stash;
use FreeCountry\Game\Town\TownRefusal;
use FreeCountry\Game\Town\TownRefused;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\StoryText;
use FreeCountry\View\View;

/**
 * The Safehouse tab: the stash, then Harlan's corner, with every briefing the player has had to
 * replay and every intel line they have found, in order. The radio net and the rest come in
 * Phase 5.
 *
 *   GET  /safehouse            The stash, what is carried and what is stashed, and Harlan's corner.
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

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly Stash $stash,
        private readonly ContentLoader $content,
        private readonly StoryText $storyText,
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

        return Response::html($this->view->page('safehouse', [
            'pageTitle' => 'Safehouse',
            'activeTab' => 'safehouse',
            'state' => $state,
            'walkIn' => DailyLine::pick($this->content->dialogueLines(self::DIALOGUE, 'walk_in'), $state->gameDay, self::DIALOGUE . ':walk_in'),
            'blocked' => $this->stash->blocked($this->patrols->latest($player->id)),
            'briefingsHad' => $story->briefingsHad,
            'firstBriefingLevel' => $this->patrols->stories()->rules()->briefingLevel(1),
            'intel' => array_map($this->storyText->intel(...), $story->found),
            'reset' => ClockData::reset($this->clock, $now),
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    public function stashAll(Request $request): Response
    {
        $back = self::BACK[$request->postString('back') ?? ''] ?? '/safehouse';

        return $this->act($request, $back, fn (int $playerId, int $carried, int $stashed, \DateTimeImmutable $now): PlayerState
            => $this->stash->stashAll($playerId, $carried, $stashed, $now), static fn (int $stashed, PlayerState $after): string
            => sprintf('Stashed %d supplies. Your stash holds %d.', $after->stashed - $stashed, $after->stashed));
    }

    public function stashSome(Request $request): Response
    {
        $amount = Form::number($request->postString('amount'));

        return $this->act($request, '/safehouse', fn (int $playerId, int $carried, int $stashed, \DateTimeImmutable $now): PlayerState
            => $this->stash->stash($playerId, $carried, $stashed, $amount ?? throw new TownRefused(TownRefusal::NotAnAmount), $now), static fn (int $stashed, PlayerState $after): string
            => sprintf('Stashed %d supplies. You carry %d, and your stash holds %d.', $after->stashed - $stashed, $after->supplies, $after->stashed));
    }

    public function takeOut(Request $request): Response
    {
        $amount = Form::number($request->postString('amount'));

        return $this->act($request, '/safehouse', fn (int $playerId, int $carried, int $stashed, \DateTimeImmutable $now): PlayerState
            => $this->stash->takeOut($playerId, $carried, $stashed, $amount ?? throw new TownRefused(TownRefusal::NotAnAmount), $now), static fn (int $stashed, PlayerState $after): string
            => sprintf('Took out %d supplies. You carry %d, and your stash holds %d.', $stashed - $after->stashed, $after->supplies, $after->stashed));
    }

    /**
     * Read the supplies the form was shown with, move, and say what happened or why not.
     *
     * @param \Closure(int, int, int, \DateTimeImmutable): PlayerState $move Throws TownRefused.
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

        $this->flash->set(Flash::DONE, $done($stashed, $after));

        return Response::redirect($back);
    }
}
