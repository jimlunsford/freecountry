<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Story\StoryBook;
use FreeCountry\Support\SettingsException;

/**
 * Every gear item with its numbers. config/gear.php gives each item its slot and its tier or kit
 * grade, and the gear section of config/balance.php gives each tier and grade its level and what it
 * adds (GearRules). The boss gear comes from config/story.php's boss_gear, with its numbers from
 * the gear section's boss list, and its words from gear/boss-gear.json.
 *
 * Dutch has a weapon and an armor at every tier, every faction has a weapon and an armor drop at
 * every tier, and every kit grade has one item. The armory checks all of it when it loads, so a gap
 * stops the game loudly instead of leaving a win with nothing to drop.
 */
final class Armory
{
    /**
     * @param array<string, GearItem> $items Keyed by id, in config/gear.php's order.
     * @param array<string, GearItem> $byKey The same items, keyed by key().
     */
    private function __construct(
        private readonly GearRules $rules,
        private readonly array $items,
        private readonly array $byKey,
    ) {
    }

    public static function fromBalance(Balance $balance, Catalog $catalog): self
    {
        return self::build(GearRules::fromBalance($balance), $catalog);
    }

    public static function build(GearRules $rules, Catalog $catalog): self
    {
        $problems = [];
        $items = [];
        $byKey = [];
        foreach ($catalog->gearItems() as $id => $spec) {
            $item = self::item($spec, $rules, $problems);
            if ($item === null) {
                continue;
            }
            $key = self::key($item->slot, $item->faction, $item->kit, $item->tier ?? $item->grade ?? 0);
            if (isset($byKey[$key])) {
                $problems[] = sprintf('%s and %s are both %s.', $byKey[$key]->id, $id, self::describe($item));
                continue;
            }
            $items[$id] = $item;
            $byKey[$key] = $item;
        }

        $bossNumbers = $rules->boss();
        foreach ($catalog->story()->bossGear as $id => $slot) {
            $numbers = $bossNumbers[$id] ?? null;
            if ($numbers === null) {
                $problems[] = sprintf('%s: boss gear needs its numbers in the gear section\'s boss list.', $id);
                continue;
            }
            if ($slot === Slot::Kit || ($slot === Slot::Weapon ? $numbers['attack'] : $numbers['defense']) < 1 || ($slot === Slot::Weapon ? $numbers['defense'] : $numbers['attack']) !== 0) {
                $problems[] = sprintf('%s: a boss weapon adds only Attack and boss armor only Defense, 1 or more.', $id);
                continue;
            }
            if (isset($items[$id])) {
                $problems[] = sprintf('%s is in config/gear.php and in config/story.php\'s boss gear.', $id);
                continue;
            }
            $items[$id] = new GearItem(
                $id,
                StoryBook::BOSS_GEAR_FILE,
                $slot,
                $numbers['level'],
                attack: $numbers['attack'],
                defense: $numbers['defense'],
                boss: true,
            );
        }
        foreach (array_diff(array_keys($bossNumbers), array_keys($catalog->story()->bossGear)) as $id) {
            $problems[] = sprintf('gear.boss.%s: config/story.php has no boss gear "%s".', $id, $id);
        }

        foreach (range(1, $rules->tiers()) as $tier) {
            foreach ([Slot::Weapon, Slot::Armor] as $slot) {
                foreach ([null, ...Faction::cases()] as $faction) {
                    if (!isset($byKey[self::key($slot, $faction, null, $tier)])) {
                        $problems[] = sprintf('No item is %s.', self::describeSlot($slot, $faction, $tier));
                    }
                }
            }
        }
        foreach (KitKind::cases() as $kind) {
            foreach (range(1, $rules->grades($kind)) as $grade) {
                if (!isset($byKey[self::key(Slot::Kit, null, $kind, $grade)])) {
                    $problems[] = sprintf('No item is the %s, grade %d.', strtolower($kind->label()), $grade);
                }
            }
        }

        if ($problems !== []) {
            throw new SettingsException("config/gear.php and the gear numbers in config/balance.php don't match:\n" . implode("\n", $problems));
        }

        return new self($rules, $items, $byKey);
    }

    public function rules(): GearRules
    {
        return $this->rules;
    }

    /**
     * Every item, keyed by id, in config/gear.php's order.
     *
     * @return array<string, GearItem>
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * The item with this id, or null for an id the game doesn't know.
     */
    public function find(string $id): ?GearItem
    {
        return $this->items[$id] ?? null;
    }

    /**
     * Dutch's weapon or armor at a tier.
     */
    public function dutch(Slot $slot, int $tier): GearItem
    {
        return $this->byKey[self::key($slot, null, null, $tier)]
            ?? throw new \InvalidArgumentException(sprintf('No item is %s.', self::describeSlot($slot, null, $tier)));
    }

    /**
     * A faction's weapon or armor drop at a tier.
     */
    public function drop(Faction $faction, Slot $slot, int $tier): GearItem
    {
        return $this->byKey[self::key($slot, $faction, null, $tier)]
            ?? throw new \InvalidArgumentException(sprintf('No item is %s.', self::describeSlot($slot, $faction, $tier)));
    }

    /**
     * A kit grade.
     */
    public function kit(KitKind $kind, int $grade): GearItem
    {
        return $this->byKey[self::key(Slot::Kit, null, $kind, $grade)]
            ?? throw new \InvalidArgumentException(sprintf('No item is the %s, grade %d.', strtolower($kind->label()), $grade));
    }

    /**
     * Dutch's weapon and armor for a level: the tier that has come in by then. No kit. What a new
     * player starts in. The simulators' careful player wears it with the best kit for the level
     * (CarefulGear).
     */
    public function dutchLoadout(int $level): Loadout
    {
        $tier = $this->rules->tier($level);

        return new Loadout($this->dutch(Slot::Weapon, $tier), $this->dutch(Slot::Armor, $tier));
    }

    /**
     * The item with its numbers, or null with a problem noted.
     *
     * @param list<string> $problems
     */
    private static function item(GearSpec $spec, GearRules $rules, array &$problems): ?GearItem
    {
        if ($spec->slot === Slot::Kit) {
            if ($spec->kit === null || $spec->grade === null) {
                $problems[] = sprintf('%s: kit needs its kind and grade.', $spec->id);

                return null;
            }
            if ($spec->grade > $rules->grades($spec->kit)) {
                $problems[] = sprintf('%s is grade %d, but gear.kit.%s has %d.', $spec->id, $spec->grade, $spec->kit->value, $rules->grades($spec->kit));

                return null;
            }

            $bonus = $rules->gradeBonus($spec->kit, $spec->grade);

            return new GearItem(
                $spec->id,
                $spec->file,
                Slot::Kit,
                $rules->gradeLevel($spec->kit, $spec->grade),
                // A plate carrier insert adds its number to Defense, as armor does.
                defense: $spec->kit === KitKind::Insert ? $bonus : 0,
                kit: $spec->kit,
                grade: $spec->grade,
                kitBonus: $bonus,
            );
        }

        if ($spec->tier === null) {
            $problems[] = sprintf('%s: a weapon or armor needs its tier.', $spec->id);

            return null;
        }
        if ($spec->tier > $rules->tiers()) {
            $problems[] = sprintf('%s is tier %d, but gear.tiers has %d.', $spec->id, $spec->tier, $rules->tiers());

            return null;
        }
        $bonus = $spec->faction === null ? 0 : $rules->dropBonus;

        return new GearItem(
            $spec->id,
            $spec->file,
            $spec->slot,
            $rules->tierLevel($spec->tier),
            attack: $spec->slot === Slot::Weapon ? $rules->tierAttack($spec->tier) + $bonus : 0,
            defense: $spec->slot === Slot::Armor ? $rules->tierDefense($spec->tier) + $bonus : 0,
            tier: $spec->tier,
            faction: $spec->faction,
        );
    }

    private static function key(Slot $slot, ?Faction $faction, ?KitKind $kind, int $number): string
    {
        return implode(':', [$slot->value, $faction->value ?? '', $kind->value ?? '', $number]);
    }

    private static function describe(GearItem $item): string
    {
        return $item->kit !== null
            ? sprintf('the %s, grade %d', strtolower($item->kit->label()), $item->grade ?? 0)
            : self::describeSlot($item->slot, $item->faction, $item->tier ?? 0);
    }

    private static function describeSlot(Slot $slot, ?Faction $faction, int $tier): string
    {
        return sprintf(
            '%s tier %d %s',
            $faction === null ? "Dutch's" : $faction->label() . "'s",
            $tier,
            $slot === Slot::Weapon ? 'weapon' : 'armor',
        );
    }
}
