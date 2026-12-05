<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

/**
 * The game turned down a story action. Nothing changed.
 */
final class StoryRefused extends \RuntimeException
{
    public function __construct(public readonly StoryRefusal $refusal)
    {
        parent::__construct('Story action refused: ' . $refusal->value);
    }
}
