<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\Board\SecondWindRefusal;
use FreeCountry\Game\Board\SecondWindRefused;
use FreeCountry\Game\Board\SecondWinds;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\BoardText;

/**
 * The second wind (decision 53): used while out until 0400 after a loss, from the loss's result,
 * the aid station or the town.
 *
 *   POST /second-wind  Use one. The form carries the game day and the second winds the page showed,
 *                      and where to go back to: the town or the aid station.
 *
 * It redirects, so a reload never uses another. A refused form uses nothing and the next page says
 * why. A form resent by a double tap says nothing more, so the next page shows what the first tap
 * did.
 */
final class SecondWindController
{
    public function __construct(
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly SecondWinds $secondWinds,
        private readonly BoardText $text,
        private readonly Flash $flash,
    ) {
    }

    public function use(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $back = BoardText::BACK[$request->postString('back') ?? ''] ?? '/town';
        $day = $request->postString('day');
        $held = Form::number($request->postString('held'));

        try {
            if ($day === null || $held === null) {
                throw new SecondWindRefused(SecondWindRefusal::Stale);
            }
            $state = $this->secondWinds->use($player->id, $day, $held, $now);
        } catch (SecondWindRefused $refused) {
            $refusal = $refused->refusal;
            if ($refusal !== SecondWindRefusal::Stale || !$this->flash->hasNotice()) {
                $this->flash->set(
                    $refusal === SecondWindRefusal::Stale ? Flash::INFO : Flash::ALERT,
                    $refusal === SecondWindRefusal::UsedToday ? $this->text->windLine('already_used') : $refusal->message(),
                );
            }

            return Response::redirect($back);
        }

        $this->flash->set(Flash::DONE, sprintf('%s Back on your feet at %d health.', $this->text->windLine('used'), $state->health));

        return Response::redirect($back);
    }
}
