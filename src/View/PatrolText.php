<?php

declare(strict_types=1);

namespace FreeCountry\View;

use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Content\Lines;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\LogEntry;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Patrol\Changes;
use FreeCountry\Game\Patrol\LevelUp;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\PatrolStatus;

/**
 * The words on the patrol screens, from the content folder: the enemy's names and card line,
 * the fight's log, the result headlines, the level-up line and an event choice's lines.
 *
 * Which line of a list shows comes from the fight's seed, so a reload shows the same words.
 */
final class PatrolText
{
    /** The result headlines. */
    public const AFTER_THE_FIGHT = 'after-the-fight';

    /** The lines under the level-up banner. */
    public const LEVEL_UP = 'level-up';

    /** The holdouts' contact lines, after City Hall. */
    public const HOLDOUT = 'holdout';

    public function __construct(
        private readonly ContentLoader $content,
        private readonly GameClock $clock,
    ) {
    }

    /**
     * The enemy's shown name, like "Recon scout".
     */
    public function enemyName(string $enemyId): string
    {
        return $this->content->dialogue($enemyId)['speaker'];
    }

    /**
     * The enemy's name for use inside a line, like "the recon scout".
     */
    public function enemyInLine(string $enemyId): string
    {
        $dialogue = $this->content->dialogue($enemyId);

        return $dialogue['name_in_line'] ?? $dialogue['speaker'];
    }

    /**
     * The line on the enemy's card.
     */
    public function card(Fight $fight): string
    {
        return $this->line($fight->enemyId, 'card', $fight->seed, 'card', ['enemy' => $this->enemyInLine($fight->enemyId)]);
    }

    /**
     * The whole log, oldest first, as the player reads it: with the cop's line when they moved first.
     * A holdout's contact line comes from the holdouts' file, and a boss's warning is marked.
     *
     * @param array<string, array{string, string}> $own Lines to show in place of the usual ones, by log
     *     line: the dialogue file and its list. Invasion night's guided fight has its own contact and
     *     down lines.
     * @return list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>, warning: bool}>
     */
    public function log(Fight $fight, array $own = []): array
    {
        if ($fight->holdout) {
            $own += [LogLine::Contact->value => [self::HOLDOUT, 'contact']];
        }
        $rows = [];
        $name = $this->enemyInLine($fight->enemyId);
        foreach ($fight->shownLog() as $index => $entry) {
            $rows[] = [
                'time' => $this->clock->time(new \DateTimeImmutable('@' . $entry->at)),
                'round' => $entry->round,
                'text' => $this->entryText($fight, $index, $entry, $name, $own),
                'values' => self::values($entry),
                'warning' => $entry->line === LogLine::Warning,
            ];
        }

        return $rows;
    }

    /**
     * The lines of the latest round: what just happened. Before the first move, the contact line.
     *
     * @param array<string, array{string, string}> $own See log().
     * @return list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>, warning: bool}>
     */
    public function lastRound(Fight $fight, array $own = []): array
    {
        return array_values(array_filter($this->log($fight, $own), static fn (array $row): bool => $row['round'] === $fight->round));
    }

    /**
     * The headline over a fight's result.
     */
    public function headline(Patrol $patrol): string
    {
        $fight = $patrol->fight;
        $key = match ($patrol->status) {
            PatrolStatus::Won => 'win',
            PatrolStatus::Lost => 'lose',
            PatrolStatus::FellBack => 'fell_back',
            default => null,
        };
        if ($fight === null || $key === null) {
            throw new \LogicException('Only a finished fight has a headline.');
        }

        return $this->fightHeadline($fight, $key, $patrol->changes);
    }

    /**
     * A finished fight's headline, from the after-the-fight lines: "win", "lose" or "fell_back", with
     * the enemy's name and what the win paid filled in. A boss run's results use it too.
     */
    public function fightHeadline(Fight $fight, string $key, Changes $changes): string
    {
        return $this->line(self::AFTER_THE_FIGHT, $key, $fight->seed, 'headline', [
            'enemy' => $this->enemyInLine($fight->enemyId),
            'xp' => $changes->xp,
            'supplies' => $changes->supplies,
        ]);
    }

    /**
     * The line under the level-up banner. See levelUpPick() for which one.
     */
    public function levelUpLine(int $playerId, LevelUp $levelUp): string
    {
        $lines = $this->content->dialogueLines(self::LEVEL_UP, 'banner');

        return $lines[self::levelUpPick($playerId, $levelUp, count($lines))];
    }

    /**
     * Which of $count level-up lines goes with a level-up. The lines rotate: each level has the
     * next line, starting from a place that depends on the player, so one level-up never shows
     * the line of the one before. A win that jumps a whole round of lines would land on the line
     * of the level it started from, so it takes the line before instead.
     */
    public static function levelUpPick(int $playerId, LevelUp $levelUp, int $count): int
    {
        if ($count < 1) {
            throw new \InvalidArgumentException('No level-up lines.');
        }
        $place = $levelUp->to;
        if ($count > 1 && ($levelUp->to - $levelUp->from) % $count === 0) {
            $place--;
        }

        return (abs($playerId) + $place) % $count;
    }

    /**
     * The line that goes under every loss.
     */
    public function lossLine(Patrol $patrol): string
    {
        return $this->line(self::AFTER_THE_FIGHT, 'out_until_reset', $patrol->fight->seed ?? 0, 'loss', [
            'enemy' => $patrol->fight === null ? '' : $this->enemyInLine($patrol->fight->enemyId),
        ]);
    }

    /**
     * The event as the content tells it: title, scene and choices.
     *
     * @return array{id: string, title: string, text: list<string>, choices: list<array{id: string, label: string, text: list<string>, sometimes: list<string>}>}
     */
    public function event(string $eventId): array
    {
        return $this->content->event($eventId);
    }

    /**
     * What the player reads after their choice: the choice's lines, or its "sometimes" lines.
     * Either may be empty.
     *
     * @return list<string>
     */
    public function choiceLines(Patrol $patrol): array
    {
        if ($patrol->eventId === null || $patrol->choiceId === null) {
            return [];
        }

        foreach ($this->event($patrol->eventId)['choices'] as $choice) {
            if ($choice['id'] === $patrol->choiceId) {
                return $patrol->sometimes ? $choice['sometimes'] : $choice['text'];
            }
        }

        return [];
    }

    /**
     * @param array<string, array{string, string}> $own
     */
    private function entryText(Fight $fight, int $index, LogEntry $entry, string $name, array $own): string
    {
        [$file, $list] = $own[$entry->line->value] ?? [$entry->line->isEnemys() ? $fight->enemyId : LogLine::COMBAT_LOG, $entry->line->value];

        return $this->line($file, $list, $fight->seed, 'log-' . $index, ['enemy' => $name] + $entry->values());
    }

    /**
     * @param array<string, string|int> $values
     */
    private function line(string $file, string $key, int $seed, string $salt, array $values): string
    {
        return Lines::fill(Lines::pick($this->content->dialogueLines($file, $key), $seed, $salt), $values);
    }

    /**
     * The numbers shown beside a line: damage, health back, supplies spent. Each with its sign
     * and unit, so color is never the only signal.
     *
     * @return list<array{text: string, kind: string}>
     */
    private static function values(LogEntry $entry): array
    {
        $values = [];
        if ($entry->dmg !== null && ($entry->line->hurtsThePlayer() || $entry->line->hurtsTheEnemy())) {
            $values[] = ['text' => sprintf('-%d HP', $entry->dmg), 'kind' => 'damage'];
        }
        if ($entry->line === LogLine::Bandage) {
            $values[] = ['text' => sprintf('+%d HP', $entry->heal ?? 0), 'kind' => 'heal'];
            // Invasion night's bandage is free: it shows no cost.
            if (($entry->cost ?? 0) > 0) {
                $values[] = ['text' => sprintf('-%d supplies', $entry->cost ?? 0), 'kind' => 'loot'];
            }
        }

        return $values;
    }
}
