<?php

declare(strict_types=1);

namespace FreeCountry\View;

use FreeCountry\Content\ContentContract;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Content\Lines;
use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Board\PlayerBoard;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\PlayerState;

/**
 * The words on the safehouse board and the second wind, from the content folder: the board's line,
 * each job's line with its count filled in, the done lines, and the second wind's name, card and
 * lines. The numbers come from the board's rules.
 */
final class BoardText
{
    /** Where the second wind's form can send the player back to, by its "back" value. */
    public const BACK = ['town' => '/town', 'aid-station' => '/aid-station'];

    /**
     * @param string $windFile The second wind's dialogue file, from config/story.php.
     */
    public function __construct(
        private readonly ContentLoader $content,
        private readonly BoardRules $rules,
        private readonly string $windFile,
    ) {
    }

    /**
     * The board's name: its dialogue file's speaker.
     */
    public function name(): string
    {
        return $this->content->dialogue(ContentContract::BOUNTIES)['speaker'];
    }

    /**
     * The board's line for the game day.
     */
    public function boardLine(string $gameDay): string
    {
        return DailyLine::pick($this->content->dialogueLines(ContentContract::BOUNTIES, 'board'), $gameDay, 'bounties:board');
    }

    /**
     * A job's line for the game day, with its count filled in.
     */
    public function job(string $job, string $gameDay): string
    {
        $list = ContentContract::bountyList($job);

        return Lines::fill(
            DailyLine::pick($this->content->dialogueLines(ContentContract::BOUNTIES, $list), $gameDay, 'bounties:' . $list),
            ['count' => $this->rules->count($job)],
        );
    }

    /**
     * The day's jobs for the safehouse, in the board's order.
     *
     * @return list<array{line: string, progress: int, count: int, pay: int, done: bool}>
     */
    public function rows(PlayerBoard $board): array
    {
        $rows = [];
        foreach ($board->jobs as $job) {
            $rows[] = [
                'line' => $this->job($job, $board->gameDay),
                'progress' => $board->isDone($job) ? $this->rules->count($job) : $board->progress($job),
                'count' => $this->rules->count($job),
                'pay' => $this->rules->pay($job),
                'done' => $board->isDone($job),
            ];
        }

        return $rows;
    }

    /**
     * What an action did on the board, for the screen where it happened: each job it finished, with
     * one of the done lines and its pay, then the second wind's line when a full board gave one, or
     * would have. Null when it did nothing. $seed picks the done lines, so a reload shows the same.
     * News with no job, like a second wind from a boss, goes under the second wind's name.
     *
     * @return array{name: string, jobs: list<array{line: string, done: string, pay: int}>, pay: int, wind: string|null}|null
     */
    public function news(BoardNews $news, string $gameDay, int $seed): ?array
    {
        if ($news->isNothing()) {
            return null;
        }

        $jobs = [];
        foreach ($news->finished as $job) {
            if (!$this->rules->isJob($job)) {
                continue;
            }
            $jobs[] = [
                'line' => $this->job($job, $gameDay),
                'done' => Lines::pick($this->content->dialogueLines(ContentContract::BOUNTIES, 'done'), $seed, 'done:' . $job),
                'pay' => $this->rules->pay($job),
            ];
        }

        return [
            'name' => $jobs === [] ? $this->windName() : $this->name(),
            'jobs' => $jobs,
            'pay' => $news->pay,
            'wind' => $news->wind === null ? null : $this->windLine($news->wind->lines(), $seed),
        ];
    }

    /**
     * The second wind's name: its dialogue file's speaker.
     */
    public function windName(): string
    {
        return $this->content->dialogue($this->windFile)['speaker'];
    }

    /**
     * A line from the second wind's dialogue file, picked by $seed.
     */
    public function windLine(string $list, int $seed = 0): string
    {
        return Lines::pick($this->content->dialogueLines($this->windFile, $list), $seed, $list);
    }

    /**
     * The second wind's panel for a screen the player sees while out until 0400: the button when
     * they hold one and haven't used one today, or the "already used today" line. Null when it has
     * nothing to show: the player isn't out, or holds none.
     *
     * @param string $back Where the form sends the player back to: a key of BACK.
     * @return array{name: string, held: int, most: int, line: string|null, health: int, day: string, back: string}|null
     */
    public function windPanel(PlayerState $state, PlayerBoard $board, string $back): ?array
    {
        if (!$state->outUntilReset || (!$board->usedWindToday() && $board->secondWinds < 1)) {
            return null;
        }

        return [
            'name' => $this->windName(),
            'held' => $board->secondWinds,
            'most' => $this->rules->windsHeld,
            'line' => $board->usedWindToday() ? $this->windLine('already_used') : null,
            'health' => $this->rules->windHealth($state->stats->maxHealth),
            'day' => $state->gameDay,
            'back' => $back,
        ];
    }
}
