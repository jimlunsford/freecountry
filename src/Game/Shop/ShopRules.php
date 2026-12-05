<?php

declare(strict_types=1);

namespace FreeCountry\Game\Shop;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\BackgroundBonuses;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\GearRules;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Support\SettingsException;

/**
 * Dutch's prices, from the shop section of config/balance.php: his weapon and his armor at each
 * tier, each kit grade, the captured piece's multiple, and the share of his price Dutch pays when
 * he buys.
 *
 * Dutch's price for an item is his list price: his weapon's or armor's at its tier, or its kit
 * grade's. A drop has the list price of Dutch's piece for its slot at its tier. The captured piece
 * costs captured_times its list price. Dutch pays sell_percent of an item's list price, whatever
 * it is and wherever it came from.
 *
 * The mechanic trades better (backgrounds.mechanic.trade_percent): they pay that many percent less
 * and get that many percent more. Each rounds to the nearest whole supply, halves up.
 *
 * Every number is checked when the rules load, so a typo stops the game loudly. That includes the
 * one that matters most: Dutch never pays a mechanic as much as he charges them, so no trade can
 * make supplies out of nothing.
 */
final class ShopRules
{
    /** The highest price the balance file may set. */
    private const MAX_PRICE = 1000000;

    /**
     * @param list<array{weapon: int, armor: int}> $tiers Dutch's prices for his weapon and armor
     *     at each tier, tier 1 first.
     * @param array<string, list<int>> $kit Each kind's grade prices, grade 1 first, keyed by kind.
     * @param int $capturedTimes The captured piece costs this many times its list price.
     * @param int $sellPercent What Dutch pays for an item, in percent of its list price.
     * @param int $tradePercent The mechanic's better trades, in percent. Checked against the rest.
     */
    public function __construct(
        private readonly array $tiers,
        private readonly array $kit,
        public readonly int $capturedTimes,
        public readonly int $sellPercent,
        GearRules $gear,
        int $tradePercent,
    ) {
        $problems = [];
        if (count($tiers) !== $gear->tiers()) {
            $problems[] = sprintf('shop.tiers has %d tiers. gear.tiers has %d: give each one its prices.', count($tiers), $gear->tiers());
        }
        $before = null;
        foreach ($tiers as $index => $prices) {
            foreach (['weapon', 'armor'] as $slot) {
                $key = sprintf('shop.tiers.%d.%s', $index + 1, $slot);
                self::check($problems, $key, $prices[$slot], $before === null ? 1 : $before[$slot], self::MAX_PRICE);
            }
            $before = $prices;
        }
        foreach (KitKind::cases() as $kind) {
            $prices = $kit[$kind->value] ?? [];
            if (count($prices) !== $gear->grades($kind)) {
                $problems[] = sprintf('shop.kit.%s has %d prices. gear.kit.%s has %d grades: give each one a price.', $kind->value, count($prices), $kind->value, $gear->grades($kind));
            }
            $low = 1;
            foreach ($prices as $index => $price) {
                self::check($problems, sprintf('shop.kit.%s.%d', $kind->value, $index + 1), $price, $low, self::MAX_PRICE);
                $low = $price;
            }
        }
        self::check($problems, 'shop.captured_times', $capturedTimes, 1, 100);
        self::check($problems, 'shop.sell_percent', $sellPercent, 1, 100);

        if ($problems === []) {
            foreach ($this->listPrices() as $price) {
                if (self::share($price, $sellPercent) < 1) {
                    $problems[] = sprintf('shop.sell_percent of a price of %d is less than 1 supply. Raise the price or the share.', $price);
                } elseif (self::sale($price, $sellPercent, $tradePercent) >= self::cost($price, $tradePercent)) {
                    $problems[] = sprintf(
                        'Dutch would pay a mechanic %d for an item he sells them for %d. Lower shop.sell_percent.',
                        self::sale($price, $sellPercent, $tradePercent),
                        self::cost($price, $tradePercent),
                    );
                }
            }
        }

        if ($problems !== []) {
            throw new SettingsException("The shop numbers in the balance file don't work:\n" . implode("\n", array_unique($problems)));
        }
    }

    public static function fromBalance(Balance $balance, GearRules $gear): self
    {
        $tiers = [];
        foreach (self::numbered($balance, 'shop.tiers') as $number) {
            $tiers[] = [
                'weapon' => $balance->int(sprintf('shop.tiers.%d.weapon', $number)),
                'armor' => $balance->int(sprintf('shop.tiers.%d.armor', $number)),
            ];
        }

        $kit = [];
        foreach (KitKind::cases() as $kind) {
            $kit[$kind->value] = array_map(
                static fn (int $number): int => $balance->int(sprintf('shop.kit.%s.%d', $kind->value, $number)),
                self::numbered($balance, 'shop.kit.' . $kind->value),
            );
        }

        return new self(
            $tiers,
            $kit,
            $balance->int('shop.captured_times'),
            $balance->int('shop.sell_percent'),
            $gear,
            $balance->int('backgrounds.mechanic.trade_percent'),
        );
    }

    /**
     * Dutch's list price for an item: his weapon's or armor's at its tier, or its kit grade's. A
     * drop has the list price of Dutch's piece for its slot at its tier.
     */
    public function listPrice(GearItem $item): int
    {
        if ($item->slot === Slot::Kit) {
            if ($item->kit === null || $item->grade === null) {
                throw new \InvalidArgumentException(sprintf('Kit item %s has no kind or grade.', $item->id));
            }

            return $this->kit[$item->kit->value][$item->grade - 1]
                ?? throw new \InvalidArgumentException(sprintf('No price for the %s, grade %d.', strtolower($item->kit->label()), $item->grade));
        }

        $prices = $this->tiers[($item->tier ?? 0) - 1] ?? throw new \InvalidArgumentException(sprintf('No price for tier %d.', $item->tier ?? 0));

        return $item->slot === Slot::Weapon ? $prices['weapon'] : $prices['armor'];
    }

    /**
     * What an item costs in Dutch's shop: its list price, captured_times that for the captured
     * piece (a faction's drop), less the trade percent.
     *
     * @param int $tradePercent The player's better trades, in percent: the mechanic's, or 0.
     */
    public function buyPrice(GearItem $item, int $tradePercent): int
    {
        $price = $this->listPrice($item) * ($item->isDrop() ? $this->capturedTimes : 1);

        return self::cost($price, $tradePercent);
    }

    /**
     * What Dutch pays for an item: sell_percent of its list price, plus the trade percent.
     *
     * @param int $tradePercent The player's better trades, in percent: the mechanic's, or 0.
     */
    public function sellPrice(GearItem $item, int $tradePercent): int
    {
        return self::sale($this->listPrice($item), $this->sellPercent, $tradePercent);
    }

    /**
     * Every list price, for the checks.
     *
     * @return list<int>
     */
    private function listPrices(): array
    {
        $prices = [];
        foreach ($this->tiers as $tier) {
            $prices[] = $tier['weapon'];
            $prices[] = $tier['armor'];
        }
        foreach ($this->kit as $grades) {
            $prices = [...$prices, ...$grades];
        }

        return $prices;
    }

    private static function cost(int $price, int $tradePercent): int
    {
        return BackgroundBonuses::plusPercent($price, -$tradePercent);
    }

    private static function sale(int $price, int $sellPercent, int $tradePercent): int
    {
        return BackgroundBonuses::plusPercent(self::share($price, $sellPercent), $tradePercent);
    }

    /**
     * A percent of a price, rounded to the nearest whole supply, halves up.
     */
    private static function share(int $price, int $percent): int
    {
        return BackgroundBonuses::plusPercent($price, $percent - 100);
    }

    /**
     * The keys of a list numbered from 1, in order.
     *
     * @return list<int>
     */
    private static function numbered(Balance $balance, string $key): array
    {
        $count = count($balance->array($key));
        if ($count === 0 || array_keys($balance->array($key)) !== range(1, $count)) {
            throw new SettingsException(sprintf('%s must list its entries from 1, in order.', $key));
        }

        return range(1, $count);
    }

    /**
     * @param list<string> $problems
     */
    private static function check(array &$problems, string $key, int $value, int $min, int $max): void
    {
        if ($value < $min || $value > $max) {
            $problems[] = sprintf('%s is %d. It must be %d to %d.', $key, $value, $min, $max);
        }
    }
}
