<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Player;
use FreeCountry\Account\Players;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Net\EventPosts;
use FreeCountry\Net\Net;
use FreeCountry\Net\NetMissing;
use FreeCountry\Net\NetRefused;
use FreeCountry\Support\Flash;
use FreeCountry\Support\Logger;
use FreeCountry\View\NetText;
use FreeCountry\View\View;

/**
 * The radio net's dev tools, at /dev/net, so Jim can test replies, reactions, follows and alerts on
 * one phone:
 *
 * - post or reply as any player: it skips the first-briefing gate and the limits, and still checks
 *   the length and the filters;
 * - make an event post of any kind for any player, whatever their setting;
 * - clear a player's 30-second wait and the day's count;
 * - fill the net with a number of test posts across the players, for paging;
 * - clear the net: every post, reply and reaction. Follows and settings stay.
 *
 * Development only and admins only, like /dev/tools: config/routes.php adds these addresses only in
 * development, and anyone who isn't a logged-in admin gets the 404 page. Every use is logged.
 */
final class DevNetController
{
    /** The most players the pickers list, and the most test posts one fill makes. */
    private const MOST_PLAYERS = 500;

    private const MOST_FILL = 500;

    /**
     * @param \Closure(): Response $notFound The app's 404 page.
     */
    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly Net $net,
        private readonly EventPosts $eventPosts,
        private readonly Players $players,
        private readonly PlayerStates $states,
        private readonly NetText $text,
        private readonly Flash $flash,
        private readonly Logger $logger,
        private readonly \Closure $notFound,
    ) {
    }

    public function show(Request $request): Response
    {
        $now = $this->clock->now();
        $admin = $this->admin($request, $now);
        if ($admin === null) {
            return ($this->notFound)();
        }

        return Response::html($this->view->page('dev/net', [
            'pageTitle' => 'Radio net tools',
            'activeTab' => 'safehouse',
            'flash' => $this->flash->take(),
            'players' => $this->players->names(self::MOST_PLAYERS),
            'adminId' => $admin->id,
            'kinds' => array_keys($this->net->book()->eventKinds),
            'total' => $this->net->posts()->total(),
            'mostFill' => self::MOST_FILL,
            'wait' => $this->net->rules()->waitSeconds,
            'perDay' => $this->net->rules()->perDay,
        ]));
    }

    public function use(Request $request): Response
    {
        $now = $this->clock->now();
        $admin = $this->admin($request, $now);
        if ($admin === null) {
            return ($this->notFound)();
        }

        $tool = $request->postString('tool') ?? '';
        $playerId = Form::number($request->postString('player'));
        $player = $playerId === null ? null : $this->players->find($playerId);

        return match ($tool) {
            'send' => $this->send($admin, $player, $request, $now),
            'event' => $this->event($admin, $player, $request, $now),
            'limits' => $this->limits($admin, $player, $now),
            'fill' => $this->fill($admin, $request, $now),
            'clear' => $this->clear($admin, $now),
            default => $this->done($admin, $tool, null, Flash::ALERT, 'Unknown tool.'),
        };
    }

    private function send(Player $admin, ?Player $player, Request $request, \DateTimeImmutable $now): Response
    {
        if ($player === null) {
            return $this->done($admin, 'send', null, Flash::ALERT, 'Pick a player.');
        }

        $rawParent = trim($request->postString('parent') ?? '');
        $parent = $rawParent === '' ? null : Form::number($rawParent);
        if ($rawParent !== '' && $parent === null) {
            return $this->done($admin, 'send', $rawParent, Flash::ALERT, 'The post to reply to is a number, its id. Leave it empty for a post.');
        }

        try {
            $id = $this->net->sendAs($player->id, $parent, $request->postString('text') ?? '', $now);
        } catch (NetRefused $refused) {
            return $this->done($admin, 'send', (string) $player->id, Flash::ALERT, $this->text->refusal($refused->refusal));
        } catch (NetMissing) {
            return $this->done($admin, 'send', $rawParent, Flash::ALERT, sprintf('There is no post %s to reply to. Replies go under posts, not under replies.', $rawParent));
        }

        return $this->done($admin, 'send', (string) $player->id, Flash::DONE, $parent === null
            ? sprintf('Posted as %s: post %d.', $player->name, $id)
            : sprintf('Replied as %s under post %d: reply %d.', $player->name, $parent, $id));
    }

    private function event(Player $admin, ?Player $player, Request $request, \DateTimeImmutable $now): Response
    {
        $kind = $this->net->book()->eventKind($request->postString('kind') ?? '');
        if ($player === null || $kind === null) {
            return $this->done($admin, 'event', null, Flash::ALERT, 'Pick a player and a kind.');
        }

        $level = $this->states->current($player->id, $now)->level;
        $id = $this->eventPosts->make($player->id, $kind, $level, $now);

        return $this->done($admin, 'event', $kind->id, Flash::DONE, sprintf('Posted a %s event post for %s, post %d.', $kind->id, $player->name, $id));
    }

    private function limits(Player $admin, ?Player $player, \DateTimeImmutable $now): Response
    {
        if ($player === null) {
            return $this->done($admin, 'limits', null, Flash::ALERT, 'Pick a player.');
        }

        $this->net->posts()->clearLimits($player->id, $now);

        return $this->done($admin, 'limits', (string) $player->id, Flash::DONE, sprintf('%s can send again now, with the day\'s count back to 0.', $player->name));
    }

    private function fill(Player $admin, Request $request, \DateTimeImmutable $now): Response
    {
        $raw = trim($request->postString('count') ?? '');
        $count = Form::number($raw);
        if ($count === null || $count < 1 || $count > self::MOST_FILL) {
            return $this->done($admin, 'fill', $raw, Flash::ALERT, sprintf('Enter a number of posts from 1 to %d.', self::MOST_FILL));
        }

        $ids = array_keys($this->players->names(self::MOST_PLAYERS));
        if ($ids === []) {
            return $this->done($admin, 'fill', $raw, Flash::ALERT, 'There are no players to post as.');
        }

        $made = $this->net->posts()->fill($ids, $count, static fn (int $n, int $of): string => sprintf('Test post %d of %d.', $n, $of), $now);

        return $this->done($admin, 'fill', $raw, Flash::DONE, sprintf('Put up %d test posts across %d %s, one a minute up to now.', $made, count($ids), count($ids) === 1 ? 'player' : 'players'));
    }

    private function clear(Player $admin, \DateTimeImmutable $now): Response
    {
        $gone = $this->net->posts()->clear($now);

        return $this->done($admin, 'clear', null, Flash::DONE, sprintf('Cleared the net: %d posts and replies, with their reactions. Follows and settings stay.', $gone));
    }

    private function done(Player $admin, string $tool, ?string $value, string $kind, string $message): Response
    {
        $this->logger->info('Dev tool used', [
            'player_id' => $admin->id,
            'tool' => 'net-' . $tool,
            'value' => $value,
            'result' => $kind === Flash::DONE ? 'done' : $message,
        ]);
        $this->flash->set($kind, $message);

        return Response::redirect('/dev/net');
    }

    private function admin(Request $request, \DateTimeInterface $now): ?Player
    {
        $player = $this->auth->player($request, $now);

        return $player !== null && $player->isAdmin ? $player : null;
    }
}
