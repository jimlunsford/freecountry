<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * One patrol event's game logic: its choices and what each one does. Its words live in the
 * content folder, in events/<id>.json, under the same event and choice ids.
 */
final class PatrolEvent
{
    /**
     * @param non-empty-list<Choice> $choices In the order config/events.php lists them.
     */
    public function __construct(
        public readonly string $id,
        public readonly array $choices,
    ) {
    }

    public function choice(string $id): ?Choice
    {
        foreach ($this->choices as $choice) {
            if ($choice->id === $id) {
                return $choice;
            }
        }

        return null;
    }

    /**
     * @return non-empty-list<string>
     */
    public function choiceIds(): array
    {
        return array_map(static fn (Choice $choice): string => $choice->id, $this->choices);
    }
}
