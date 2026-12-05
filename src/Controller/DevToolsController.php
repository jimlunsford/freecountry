<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Player;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\Gear\PlayerGear;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\Support\Logger;
use FreeCountry\View\GearText;
use FreeCountry\View\View;

/**
 * Dev tools for testing the game day on the dev site: jump to the next 0400, set health,
 * patrols left, level, XP and the stash, give supplies, let time pass for natural healing, and set
 * or clear the out-until-0400 lock. For gear: give yourself any item by id, make your next win drop
 * gear, and empty your pack. The page also shows Attack, Defense, what you wear and the patrol in
 * progress, if there is one.
 *
 * Development only and admins only. config/routes.php adds these addresses only when app.env
 * is "development", so in production they don't exist. Anyone who isn't a logged-in admin gets
 * the same 404 as an address that doesn't exist. Every use is logged.
 */
final class DevToolsController
{
    /** Tools that take a number. */
    private const NUMBER_TOOLS = ['health', 'supplies', 'stashed', 'time', 'patrols', 'level', 'xp'];

    /** Tools without a number. */
    private const PLAIN_TOOLS = ['jump', 'clock', 'lock', 'unlock', 'drop-on', 'drop-off', 'empty-pack'];

    /** The tool that takes an item id. */
    private const GIVE = 'give';

    /**
     * @param \Closure(): Response $notFound The app's 404 page.
     */
    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly PlayerGear $gear,
        private readonly GearText $gearText,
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

        $state = $this->states->current($admin->id, $now);
        $clockDay = $this->clock->day($now);

        return Response::html($this->view->page('dev/tools', [
            'pageTitle' => 'Dev tools',
            'activeTab' => 'town',
            'state' => $state,
            'patrol' => $this->patrols->latest($admin->id),
            'clockDay' => $clockDay,
            'daysAhead' => GameClock::daysBetween($clockDay, $state->gameDay),
            'maxLevel' => $this->states->maxLevel(),
            'minutesToFull' => $this->states->healing()->naturalMinutesToFull,
            'fightOpen' => $this->patrols->latest($admin->id)?->status === PatrolStatus::Fight,
            'resetTime' => $this->clock->dailyReset(),
            'items' => $this->itemChoices(),
            'flash' => $this->flash->take(),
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
        $raw = trim($request->postString('value') ?? '');
        $value = preg_match('/\A-?\d{1,9}\z/', $raw) === 1 ? (int) $raw : null;

        if ($tool === self::GIVE) {
            return $this->give($admin, $raw, $now);
        }
        if (!in_array($tool, [...self::NUMBER_TOOLS, ...self::PLAIN_TOOLS], true)) {
            return $this->done($admin, $tool, null, Flash::ALERT, 'Unknown tool.');
        }
        if ($tool === 'empty-pack') {
            $left = $this->gear->emptyPack($admin->id, $now);

            return $this->done($admin, $tool, null, Flash::DONE, sprintf('Left %d %s behind. Your pack is empty. What you wear stays.', $left, $left === 1 ? 'item' : 'items'));
        }
        if (in_array($tool, self::NUMBER_TOOLS, true) && $value === null) {
            return $this->done($admin, $tool, $raw, Flash::ALERT, 'Enter a whole number.');
        }

        try {
            $state = match ($tool) {
                'jump' => $this->states->jumpToNextDay($admin->id, $now),
                'clock' => $this->states->backToTheClock($admin->id, $now),
                'health' => $this->states->setHealth($admin->id, $value, $now),
                'supplies' => $this->states->addSupplies($admin->id, $value, $now),
                'stashed' => $this->states->setStashed($admin->id, $value, $now),
                'time' => $this->states->letTimePass($admin->id, $value, $now),
                'patrols' => $this->states->setPatrolsLeft($admin->id, $value, $now),
                'level' => $this->states->setLevel($admin->id, $value, $now),
                'xp' => $this->states->setXp($admin->id, $value, $now),
                'lock' => $this->states->setOutUntilReset($admin->id, true, $now),
                'drop-on' => $this->states->setDropNextWin($admin->id, true, $now),
                'drop-off' => $this->states->setDropNextWin($admin->id, false, $now),
                default => $this->states->setOutUntilReset($admin->id, false, $now),
            };
        } catch (\InvalidArgumentException $exception) {
            return $this->done($admin, $tool, $raw, Flash::ALERT, $exception->getMessage());
        }

        $message = match ($tool) {
            'jump' => $this->patrols->latest($admin->id)?->status === PatrolStatus::Fight
                ? sprintf('Jumped to %s. Game day %s started: patrols refilled, lock lifted. Your fight is still open, so your health stays.', $this->clock->dailyReset(), $state->gameDay)
                : sprintf('Jumped to %s. Game day %s started: patrols refilled, health full, lock lifted.', $this->clock->dailyReset(), $state->gameDay),
            'clock' => sprintf('Back on the clock\'s day, %s. Nothing else changed.', $state->gameDay),
            'health' => sprintf('Health set to %d.', $state->health),
            'supplies' => sprintf('Added %d supplies. You carry %d.', $value, $state->supplies),
            'stashed' => sprintf('Stash set to %d.', $state->stashed),
            'time' => $this->timePassed($admin, $value, $state),
            'patrols' => sprintf('Patrols left set to %d.', $state->patrolsLeft),
            'level' => sprintf('Level set to %d, with XP at its mark, %d. Health is %d/%d, Attack %d, Defense %d.', $state->level, $state->xp, $state->health, $state->maxHealth, $state->stats->attack, $state->stats->defense),
            'xp' => sprintf('XP set to %d. That is level %d. Health is %d/%d, Attack %d, Defense %d.', $state->xp, $state->level, $state->health, $state->maxHealth, $state->stats->attack, $state->stats->defense),
            'lock' => sprintf('Out until %s.', $this->clock->dailyReset()),
            'drop-on' => 'Your next win drops gear: from the beaten enemy\'s side, at your level\'s tier, a weapon or armor at even odds.',
            'drop-off' => 'Your next win drops gear only by chance.',
            default => 'The lock is cleared.',
        };

        return $this->done($admin, $tool, $raw === '' ? null : $raw, Flash::DONE, $message);
    }

    /**
     * What letting time pass did. Health doesn't come back while it is full, a fight is open or
     * the player is out until 0400, so the message says when nothing changed and why.
     */
    private function timePassed(Player $admin, ?int $minutes, PlayerState $state): string
    {
        $passed = sprintf('Moved your healing clock back %d minutes.', $minutes ?? 0);

        return match (true) {
            $state->outUntilReset => $passed . ' You are out until ' . $this->clock->dailyReset() . ', so no health comes back.',
            $this->patrols->latest($admin->id)?->status === PatrolStatus::Fight => $passed . ' A fight is open, so no health comes back.',
            $state->health >= $state->maxHealth => $passed . ' Your health is full.',
            default => $passed . sprintf(' Health is now %d.', $state->health),
        };
    }

    /**
     * Put an item in the admin's pack, by id, at any level.
     */
    private function give(Player $admin, string $itemId, \DateTimeImmutable $now): Response
    {
        try {
            $inventory = $this->gear->give($admin->id, $itemId, $now);
        } catch (\InvalidArgumentException $exception) {
            return $this->done($admin, self::GIVE, $itemId, Flash::ALERT, $exception->getMessage());
        }
        $item = $this->gear->armory()->find($itemId);

        return $this->done($admin, self::GIVE, $itemId, Flash::DONE, sprintf(
            'Put %s in your pack. It holds %d of %d.',
            $item === null ? $itemId : $this->gearText->name($item),
            $inventory->packCount(),
            $inventory->packSize,
        ));
    }

    /**
     * Every item, for the give tool: grouped by content file, each with its name, what it adds
     * and its level.
     *
     * @return array<string, list<array{id: string, label: string}>>
     */
    private function itemChoices(): array
    {
        $groups = [];
        foreach ($this->gear->armory()->items() as $item) {
            $groups[$item->file][] = [
                'id' => $item->id,
                'label' => sprintf('%s: %s, level %d (%s)', $this->gearText->name($item), $this->gearText->adds($item), $item->level, $item->id),
            ];
        }

        return $groups;
    }

    /**
     * Log the use, carry the result to the next page and go back to the tools.
     */
    private function done(Player $admin, string $tool, ?string $value, string $kind, string $message): Response
    {
        $this->logger->info('Dev tool used', [
            'player_id' => $admin->id,
            'tool' => $tool,
            'value' => $value,
            'result' => $kind === Flash::DONE ? 'done' : $message,
        ]);
        $this->flash->set($kind, $message);

        return Response::redirect('/dev/tools');
    }

    private function admin(Request $request, \DateTimeInterface $now): ?Player
    {
        $player = $this->auth->player($request, $now);

        return $player !== null && $player->isAdmin ? $player : null;
    }
}
