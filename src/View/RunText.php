<?php

declare(strict_types=1);

namespace FreeCountry\View;

use FreeCountry\Content\ContentLoader;
use FreeCountry\Content\Lines;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Story\BossRun;
use FreeCountry\Game\Story\RunWait;
use FreeCountry\Game\Story\StoryRules;

/**
 * The words on the boss run screens and the town after each boss. The story's words come from the
 * content folder: the runs' cards and win cards, the bosses' lines, the closing card and the town's
 * lines after each boss. The rest are plain interface words: a run's name on its button comes from
 * its id, and what it waits on is said in a few words.
 */
final class RunText
{
    /** Each boss's dialogue file holds its loss lines: one shows on a run's loss in place of the usual. */
    private const LOSS = 'lose';

    public function __construct(
        private readonly ContentLoader $content,
        private readonly StoryRules $rules,
    ) {
    }

    /**
     * The run's name, from its id: "bakalar" is "Bakalar" and "city-hall" is "City Hall".
     */
    public static function name(BossRun $run): string
    {
        return ucwords(str_replace('-', ' ', $run->id));
    }

    /**
     * What a run waits on, for under its button, like "Level 10 needed, Bakalar beaten first".
     *
     * @param list<RunWait> $waits
     */
    public function waits(array $waits, BossRun $run): string
    {
        $first = $this->rules->book()->firstRun();
        $parts = array_map(fn (RunWait $wait): string => match ($wait) {
            RunWait::Briefing => 'after the last briefing',
            RunWait::Level => sprintf('level %d needed', $this->rules->runLevel($run)),
            RunWait::Bakalar => sprintf('%s beaten first', $first === null ? 'the first boss' : self::name($first)),
            RunWait::Set => 'the last intel first',
        }, $waits);

        return $parts === [] ? 'Not open yet' : ucfirst(implode(', ', $parts));
    }

    /**
     * The run's loss line, from its boss's file, picked by the fight's seed, so a reload shows the
     * same line.
     */
    public function lossLine(BossRun $run, ?Fight $fight): string
    {
        return Lines::pick($this->content->dialogueLines($run->boss, self::LOSS), $fight->seed ?? 0, 'run-loss');
    }

    /**
     * The closing card's label, on its last card: the button that's off on the freed town. Null when
     * there is no closing card or it has no label.
     */
    public function closingLabel(): ?string
    {
        $closing = $this->rules->book()->closing;
        if ($closing === null) {
            return null;
        }
        $cards = $this->content->cards($closing)['cards'];

        return $cards[count($cards) - 1]['label'];
    }
}
