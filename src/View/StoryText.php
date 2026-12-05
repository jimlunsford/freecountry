<?php

declare(strict_types=1);

namespace FreeCountry\View;

use FreeCountry\Account\Background;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Content\Lines;

/**
 * The words on the story screens, from the content folder: scene cards with the player's
 * background line, a briefing's order, the guided fight's lines and a story event's intel line.
 */
final class StoryText
{
    public function __construct(private readonly ContentLoader $content)
    {
    }

    /**
     * A story file's scene cards, in order. A card with a line for each background shows the
     * player's line after its paragraphs.
     *
     * @return non-empty-list<array{paragraphs: list<string>, label: string|null}>
     */
    public function cards(string $id, Background $background): array
    {
        $cards = [];
        foreach ($this->content->cards($id)['cards'] as $card) {
            $paragraphs = $card['paragraphs'];
            $line = $card['backgrounds'][$background->value] ?? null;
            if ($line !== null) {
                $paragraphs[] = $line;
            }
            $cards[] = ['paragraphs' => $paragraphs, 'label' => $card['label']];
        }

        return $cards;
    }

    /**
     * The new order a scene card file ends with, like a briefing's, or null.
     */
    public function order(string $id): ?string
    {
        return $this->content->cards($id)['order'];
    }

    /**
     * A line from a dialogue file's list, picked by $seed, so a reload shows the same line.
     */
    public function line(string $file, string $list, int $seed): string
    {
        return Lines::pick($this->content->dialogueLines($file, $list), $seed, $list);
    }

    /**
     * The intel line that ends every result of a story event.
     */
    public function intel(string $eventId): string
    {
        return $this->content->event($eventId)['intel'] ?? '';
    }
}
