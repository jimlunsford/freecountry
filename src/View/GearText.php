<?php

declare(strict_types=1);

namespace FreeCountry\View;

use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\PlayerStats;

/**
 * The words and numbers on the gear screens: each item's name and card line, from the content
 * folder (gear/<file>.json), and what it adds.
 *
 * A drop's card line is its faction's: the drops files give one card for every item.
 */
final class GearText
{
    /** @var array<string, array<string, array{name: string, card: string}>> Each gear file's items by id, once read. */
    private array $files = [];

    public function __construct(
        private readonly ContentLoader $content,
        private readonly CombatRules $combat,
    ) {
    }

    /**
     * The item's name, from its gear file.
     */
    public function name(GearItem $item): string
    {
        return $this->text($item)['name'];
    }

    /**
     * The item's card line.
     */
    public function card(GearItem $item): string
    {
        return $this->text($item)['card'];
    }

    /**
     * What the item adds, in a few words: "+8 Attack", "+4 Defense", or what a kit does to its
     * move, like "Aimed shots +50% damage".
     */
    public function adds(GearItem $item): string
    {
        return match ($item->slot) {
            Slot::Weapon => sprintf('+%d Attack', $item->attack),
            Slot::Armor => sprintf('+%d Defense', $item->defense),
            Slot::Kit => match ($item->kit) {
                KitKind::Scope => sprintf('Aimed shots +%d%% damage', $item->kitBonus),
                KitKind::TraumaKit => sprintf('Bandage +%d%% of full health', $item->kitBonus),
                KitKind::Insert => sprintf('+%d Defense', $item->kitBonus),
                KitKind::Radio => sprintf('+%d%% events on patrol', $item->kitBonus),
                null => throw new \LogicException(sprintf('Kit item %s has no kind.', $item->id)),
            },
        };
    }

    /**
     * The badges under an item's name: its slot, or its kit's kind and grade, the level it needs,
     * and a drop's side or "Boss gear".
     *
     * @return list<string>
     */
    public function badges(GearItem $item): array
    {
        $badges = [$item->kit === null ? $item->slot->label() : sprintf('%s %d', $item->kit->label(), $item->grade ?? 0)];
        $badges[] = sprintf('Level %d', $item->level);
        if ($item->faction !== null) {
            $badges[] = $item->faction->label();
        }
        if ($item->isBoss()) {
            $badges[] = 'Boss gear';
        }

        return $badges;
    }

    /**
     * What wearing the item in place of what the player wears now changes, as numbers. A weapon
     * changes Attack and armor Defense. Kit changes its move's number, or Defense for a plate
     * carrier insert, and the number of the kit it replaces, when that is another kind.
     *
     * @return list<array{label: string, from: string, to: string, change: string, sign: int}>
     */
    public function changes(PlayerStats $stats, GearItem $on): array
    {
        $off = $stats->loadout->in($on->slot);

        return match ($on->slot) {
            Slot::Weapon => [self::row('Attack', $stats->attack, $stats->attack - ($off->attack ?? 0) + $on->attack, '%d')],
            Slot::Armor => [self::row('Defense', $stats->defense, $stats->defense - ($off->defense ?? 0) + $on->defense, '%d')],
            Slot::Kit => $this->kitChanges($stats, $off, $on),
        };
    }

    /**
     * What a kit's move does with this much from the kit: "+50%" aimed damage, "15 health" a
     * Bandage, "+0%" more events. An insert has no move: its number is Defense, which changes()
     * shows.
     *
     * @return array{string, int, string} The label, the number and its format.
     */
    public function kitNumber(KitKind $kind, int $maxHealth, int $bonus): array
    {
        return match ($kind) {
            KitKind::Scope => ['Aimed shot damage', $this->combat->aimDamagePercent + $bonus, '+%d%%'],
            KitKind::TraumaKit => ['Bandage heals', $this->combat->bandageHeal($maxHealth, $bonus), '%d health'],
            KitKind::Insert => ['Defense from the insert', $bonus, '+%d'],
            KitKind::Radio => ['More events on patrol', $bonus, '+%d%%'],
        };
    }

    /**
     * @return list<array{label: string, from: string, to: string, change: string, sign: int}>
     */
    private function kitChanges(PlayerStats $stats, ?GearItem $off, GearItem $on): array
    {
        $kinds = [];
        foreach ([$off?->kit, $on->kit] as $kind) {
            if ($kind !== null && !in_array($kind, $kinds, true)) {
                $kinds[] = $kind;
            }
        }

        $rows = [];
        foreach ($kinds as $kind) {
            if ($kind === KitKind::Insert) {
                // An insert adds to Defense, as armor does.
                $rows[] = self::row('Defense', $stats->defense, $stats->defense - ($off->defense ?? 0) + $on->defense, '%d');
                continue;
            }
            [$label, $from, $format] = $this->kitNumber($kind, $stats->maxHealth, $off?->kit === $kind ? $off->kitBonus : 0);
            [, $to] = $this->kitNumber($kind, $stats->maxHealth, $on->kit === $kind ? $on->kitBonus : 0);
            $rows[] = self::row($label, $from, $to, $format);
        }

        return $rows;
    }

    /**
     * @return array{label: string, from: string, to: string, change: string, sign: int}
     */
    private static function row(string $label, int $from, int $to, string $format): array
    {
        $change = $to - $from;

        return [
            'label' => $label,
            'from' => sprintf($format, $from),
            'to' => sprintf($format, $to),
            'change' => $change === 0 ? 'No change' : sprintf('%+d', $change),
            'sign' => $change <=> 0,
        ];
    }

    /**
     * @return array{name: string, card: string}
     */
    private function text(GearItem $item): array
    {
        if (!isset($this->files[$item->file])) {
            $this->files[$item->file] = [];
            foreach ($this->content->gear($item->file)['items'] as $entry) {
                $this->files[$item->file][$entry['id']] = ['name' => $entry['name'], 'card' => $entry['card']];
            }
        }

        return $this->files[$item->file][$item->id]
            ?? throw new \RuntimeException(sprintf('gear/%s.json has no item %s. Run bin/content-check.', $item->file, $item->id));
    }
}
