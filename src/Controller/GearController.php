<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Player;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\Gear\GearRefusal;
use FreeCountry\Game\Gear\GearRefused;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Gear\PlayerGear;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\GearText;
use FreeCountry\View\View;

/**
 * The Gear tab, and what a player does with a win's drop.
 *
 *   GET  /gear           Who the player is, their stats, what they wear and what their pack holds.
 *   GET  /gear/swap      ?slot=weapon, armor or kit: the pack's items for that slot, each with
 *                        what wearing it changes, as numbers, and a button to wear it.
 *   POST /gear/wear      Wear an item from the pack. What was worn goes in the pack.
 *   POST /gear/take-off  Take the worn kit off, into the pack.
 *   GET  /gear/leave     ?item=<row id>: the confirm before an item is left behind. &back=result
 *                        comes back to the result screen, to make room for a drop, and &back=run
 *                        to the boss run's, to make room for the boss gear. Boss gear can't be
 *                        left.
 *   POST /gear/leave     Leave an item from the pack behind.
 *   POST /gear/drop      Wear, pack or leave the drop on the result screen.
 *
 * Every POST redirects, so a reload never moves gear again. Each form carries what its page
 * showed (PlayerGear checks it), so a resent form, a double tap or a second tab changes nothing
 * and the next page says why. A form resent by a double tap says nothing more, so the next page
 * shows what the first tap did.
 */
final class GearController
{
    /** Where a leave sends the player back to, by the form's "back" value. */
    private const BACK = ['gear' => '/gear', 'result' => '/patrol/result', 'run' => '/run'];

    /** What a drop's form can ask for. */
    private const TAKE = ['wear' => DropStatus::Worn, 'pack' => DropStatus::Packed, 'leave' => DropStatus::Left];

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly PlayerGear $gear,
        private readonly GearText $text,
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

        return Response::html($this->view->page('gear', [
            'pageTitle' => 'Gear',
            'activeTab' => 'gear',
            'player' => $player,
            'state' => $state,
            'text' => $this->text,
            'blocked' => $this->gear->blocked($state, $this->patrols->latest($player->id)),
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    public function swap(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $slot = Slot::tryFrom($request->queryString('slot') ?? '');
        if ($slot === null) {
            return Response::redirect('/gear');
        }

        $state = $this->states->current($player->id, $now);

        return Response::html($this->view->page('gear-swap', [
            'pageTitle' => 'Swap ' . strtolower($slot->label()),
            'activeTab' => 'gear',
            'player' => $player,
            'state' => $state,
            'slot' => $slot,
            'text' => $this->text,
            'blocked' => $this->gear->blocked($state, $this->patrols->latest($player->id)),
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    public function wear(Request $request): Response
    {
        return $this->act($request, '/gear', function (Player $player, \DateTimeImmutable $now) use ($request): string {
            $row = Form::number($request->postString('item'));
            $worn = Form::number($request->postString('worn'));
            $itemId = $request->postString('id');
            if ($row === null || $worn === null || $itemId === null) {
                throw new GearRefused(GearRefusal::GearStale);
            }
            $after = $this->gear->wear($player->id, $row, $itemId, $worn, $now);

            // What came off keeps its row id, in the pack now.
            return $this->wornMessage($after->find($row), $after->find($worn));
        });
    }

    public function takeOff(Request $request): Response
    {
        return $this->act($request, '/gear', function (Player $player, \DateTimeImmutable $now) use ($request): string {
            $row = Form::number($request->postString('item'));
            $itemId = $request->postString('id');
            if ($row === null || $itemId === null) {
                throw new GearRefused(GearRefusal::GearStale);
            }
            $after = $this->gear->takeOff($player->id, $row, $itemId, $now);
            $kit = $after->find($row) ?? throw new GearRefused(GearRefusal::GearStale);

            return sprintf('Took off: %s. Your pack holds %d of %d.', $this->text->name($kit->item), $after->packCount(), $after->packSize);
        });
    }

    public function confirmLeave(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $back = self::back($request->queryString('back'));
        $state = $this->states->current($player->id, $now);
        $item = $state->inventory->find(Form::number($request->queryString('item')) ?? 0);
        if ($item === null || $item->worn) {
            $this->flash->set(Flash::INFO, GearRefusal::GearStale->message($state->inventory->packSize));

            return Response::redirect(self::BACK[$back]);
        }
        if ($item->item->isBoss()) {
            $this->flash->set(Flash::INFO, GearRefusal::BossGear->message($state->inventory->packSize));

            return Response::redirect(self::BACK[$back]);
        }

        return Response::html($this->view->page('gear-leave', [
            'pageTitle' => 'Leave it behind?',
            'activeTab' => match ($back) {
                'result' => 'patrol',
                'run' => 'town',
                default => 'gear',
            },
            'player' => $player,
            'state' => $state,
            'item' => $item,
            'back' => $back,
            'text' => $this->text,
            'blocked' => $this->gear->blocked($state, $this->patrols->latest($player->id)),
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    public function leave(Request $request): Response
    {
        $back = self::BACK[self::back($request->postString('back'))];

        return $this->act($request, $back, function (Player $player, \DateTimeImmutable $now) use ($request): string {
            $row = Form::number($request->postString('item'));
            $itemId = $request->postString('id');
            if ($row === null || $itemId === null) {
                throw new GearRefused(GearRefusal::GearStale);
            }
            $after = $this->gear->leave($player->id, $row, $itemId, $now);
            $left = $this->gear->armory()->find($itemId) ?? throw new GearRefused(GearRefusal::GearStale);

            return sprintf('Left behind: %s. Your pack holds %d of %d.', $this->text->name($left), $after->packCount(), $after->packSize);
        });
    }

    public function takeDrop(Request $request): Response
    {
        return $this->act($request, '/patrol/result', function (Player $player, \DateTimeImmutable $now) use ($request): string {
            $serial = Form::number($request->postString('patrol'));
            $worn = Form::number($request->postString('worn'));
            $itemId = $request->postString('id');
            $take = self::TAKE[$request->postString('take') ?? ''] ?? null;
            if ($serial === null || $worn === null || $itemId === null || $take === null) {
                throw new GearRefused(GearRefusal::DropStale);
            }
            $after = $this->gear->takeDrop($player->id, $serial, $itemId, $take, $worn, $now);
            $item = $this->gear->armory()->find($itemId) ?? throw new GearRefused(GearRefusal::DropStale);
            $name = $this->text->name($item);

            return match ($take) {
                DropStatus::Worn => $this->wornMessage($after->worn($item->slot), $after->find($worn)),
                DropStatus::Packed => sprintf('Into your pack: %s. It holds %d of %d.', $name, $after->packCount(), $after->packSize),
                default => sprintf('Left behind: %s.', $name),
            };
        });
    }

    /**
     * Run a gear action and say what happened or why not, then go back.
     *
     * @param \Closure(Player, \DateTimeImmutable): string $action Throws GearRefused. Returns the message.
     */
    private function act(Request $request, string $back, \Closure $action): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        try {
            $message = $action($player, $now);
        } catch (GearRefused $refused) {
            $refusal = $refused->refusal;
            // A resent form, like a double tap, doesn't hide what the first one did.
            if (!$refusal->isStale() || !$this->flash->hasNotice()) {
                $packSize = $this->gear->armory()->rules()->packSize;
                $this->flash->set($refusal->isStale() ? Flash::INFO : Flash::ALERT, $refusal->message($packSize));
            }

            return Response::redirect($back);
        }

        $this->flash->set(Flash::DONE, $message);

        return Response::redirect($back);
    }

    /**
     * "Now wearing: X. Into your pack: Y."
     */
    private function wornMessage(?OwnedItem $on, ?OwnedItem $off): string
    {
        $message = sprintf('Now wearing: %s.', $on === null ? 'the item' : $this->text->name($on->item));
        if ($off !== null) {
            $message .= sprintf(' Into your pack: %s.', $this->text->name($off->item));
        }

        return $message;
    }

    /**
     * Where a leave goes back to: "result", "run" or "gear".
     */
    private static function back(?string $value): string
    {
        return in_array($value, ['result', 'run'], true) ? $value : 'gear';
    }
}
