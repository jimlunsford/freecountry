<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

/**
 * What one action did on the player's board: the jobs it finished, what they paid into carried
 * supplies, and what a full board did about a second wind. The screen where it happens shows it.
 */
final class BoardNews
{
    /**
     * @param list<string> $finished The jobs finished, by id, in the board's order.
     * @param int $pay Supplies paid into carried supplies, every finished job's pay together.
     * @param WindNews|null $wind What the full board did about a second wind, on a fifth full-board day.
     */
    public function __construct(
        public readonly array $finished = [],
        public readonly int $pay = 0,
        public readonly ?WindNews $wind = null,
    ) {
    }

    public static function none(): self
    {
        return new self();
    }

    public function isNothing(): bool
    {
        return $this->finished === [] && $this->wind === null;
    }

    /**
     * The news as whole numbers by name, to carry to the next page (Flash::setResult()): the pay, the
     * second wind's news by its place in WindNews, and a 1 for each finished job, in order.
     *
     * @return array<string, int>
     */
    public function toValues(): array
    {
        $values = ['pay' => $this->pay, 'wind' => $this->wind === null ? -1 : (int) array_search($this->wind, WindNews::cases(), true)];
        foreach ($this->finished as $job) {
            $values['job:' . $job] = 1;
        }

        return $values;
    }

    /**
     * The news back from toValues().
     *
     * @param array<string, int> $values
     */
    public static function fromValues(array $values): self
    {
        $finished = [];
        foreach (array_keys($values) as $key) {
            if (str_starts_with($key, 'job:')) {
                $finished[] = substr($key, 4);
            }
        }

        return new self($finished, max(0, $values['pay'] ?? 0), WindNews::cases()[$values['wind'] ?? -1] ?? null);
    }
}
