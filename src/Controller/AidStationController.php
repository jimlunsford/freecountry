<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Content\Lines;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\Heal;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Town\AidStation;
use FreeCountry\Game\Town\TownRefusal;
use FreeCountry\Game\Town\TownRefused;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\BoardText;
use FreeCountry\View\View;

/**
 * The aid station: Sgt. Ana Reyes, one heal, and what it costs.
 *
 *   GET  /aid-station       The station: Reyes's line for the moment and the heal on offer.
 *   POST /aid-station/heal  Heal to full, or as far as the supplies reach.
 *
 * Reyes's line comes from the moment: just healed, out until 0400, back after a loss, at full
 * health, short of supplies, or hurt. Which line of a list shows comes from the game day, so a
 * reload shows the same words. The POST redirects, so a reload never heals again. While the player
 * is out until 0400 after a loss, the second wind's button shows here too.
 */
final class AidStationController
{
    /** The aid station's dialogue file. */
    public const DIALOGUE = 'aid-station';

    /** The name of the heal's result, carried to the next page. */
    private const HEALED = 'heal';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly AidStation $aidStation,
        private readonly Boards $boards,
        private readonly ContentLoader $content,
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
        $blocked = $this->aidStation->blocked($state, $this->patrols->latest($player->id));
        $quote = $this->aidStation->quote($state);
        $healed = self::healed($this->flash->takeResult(self::HEALED));
        // The greeting after a loss is spent on the first visit of the day back, whatever shows.
        $returned = $healed === null && !$state->outUntilReset && $this->states->takeReturn($player->id, $state->gameDay);

        $moment = match (true) {
            $healed !== null => $healed->isPartial() ? 'partial_heal' : 'healed',
            in_array($blocked, [TownRefusal::FightOpen, TownRefusal::EventOpen], true) => 'patrol_open',
            $state->outUntilReset => 'out_until_reset',
            $returned && $state->health >= $state->maxHealth => 'after_reset',
            $state->health >= $state->maxHealth => 'full_health',
            $quote->health <= 0 => 'not_enough_supplies',
            $quote->isPartial() => 'partial_heal',
            default => 'hurt',
        };
        $heal = $healed ?? $quote;
        $values = in_array($moment, ['healed', 'partial_heal'], true) ? ['cost' => $heal->cost, 'heal' => $heal->health] : [];

        return Response::html($this->view->page('aid-station', [
            'pageTitle' => 'Aid station',
            'activeTab' => 'town',
            'state' => $state,
            'walkIn' => $this->line('walk_in', $state->gameDay, []),
            'speaker' => $this->content->dialogue(self::DIALOGUE)['speaker'],
            'line' => $this->line($moment, $state->gameDay, $values),
            'quote' => $quote,
            'healed' => $healed,
            'blocked' => $blocked,
            'wind' => $this->boardText->windPanel($state, $this->boards->current($player->id, $state->gameDay), 'aid-station'),
            'reset' => ClockData::reset($this->clock, $now),
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    public function heal(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $carried = Form::number($request->postString('carried'));
        $stashed = Form::number($request->postString('stashed'));
        $cost = Form::number($request->postString('cost'));
        if ($carried === null || $stashed === null || $cost === null) {
            return $this->refused(TownRefusal::HealStale, $now);
        }

        try {
            $heal = $this->aidStation->heal($player->id, $carried, $stashed, $cost, $now);
        } catch (TownRefused $refused) {
            return $this->refused($refused->refusal, $now);
        }

        $this->flash->setResult(self::HEALED, [
            'health' => $heal->health,
            'missing' => $heal->missing,
            'cost' => $heal->cost,
            'fromCarried' => $heal->fromCarried,
            'fromStash' => $heal->fromStash,
        ]);

        return Response::redirect('/aid-station');
    }

    /**
     * Say why, then show the station as it stands. A form resent by a double tap says nothing,
     * so the station shows the heal the first tap bought.
     */
    private function refused(TownRefusal $refusal, \DateTimeImmutable $now): Response
    {
        if (!$refusal->isStale() || !$this->flash->hasResult(self::HEALED)) {
            $this->flash->set($refusal->isStale() ? Flash::INFO : Flash::ALERT, $refusal->message(ClockData::reset($this->clock, $now)));
        }

        return Response::redirect('/aid-station');
    }

    /**
     * The line for the game day from one of the station's lists, placeholders filled.
     *
     * @param array<string, int> $values
     */
    private function line(string $key, string $day, array $values): string
    {
        return Lines::fill(DailyLine::pick($this->content->dialogueLines(self::DIALOGUE, $key), $day, self::DIALOGUE . ':' . $key), $values);
    }

    /**
     * The heal that just happened, from the result the POST left.
     *
     * @param array<string, int>|null $values
     */
    private static function healed(?array $values): ?Heal
    {
        if ($values === null || !isset($values['health'], $values['missing'], $values['cost'], $values['fromCarried'], $values['fromStash'])) {
            return null;
        }

        return new Heal($values['health'], $values['missing'], $values['cost'], $values['fromCarried'], $values['fromStash']);
    }
}
