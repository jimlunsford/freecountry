<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

/**
 * The four kinds of kit. Each grade adds its number in gear.kit in config/balance.php:
 *
 *   scope       Aim hits harder: added to an aimed shot's extra damage, in percent.
 *   trauma-kit  Bandage heals more: added to a Bandage's heal, in percent of full health.
 *   insert      More Defense: added to the player's Defense in every round, as armor's is.
 *   radio       More events on patrol: added to every risk's event chance, in percent.
 *
 * The insert used to add to the Defense Take cover gives. Back then cover only gave up a shot, so
 * it never paid, whatever it added: Phase 3, prompt 3 gave the insert Defense in every round
 * instead. Decision 46 made cover pay on its own, with a steady shot after it.
 */
enum KitKind: string
{
    case Scope = 'scope';
    case TraumaKit = 'trauma-kit';
    case Insert = 'insert';
    case Radio = 'radio';

    /**
     * The kind's name, like "Plate carrier insert".
     */
    public function label(): string
    {
        return match ($this) {
            self::Scope => 'Scope',
            self::TraumaKit => 'Trauma kit',
            self::Insert => 'Plate carrier insert',
            self::Radio => 'Radio',
        };
    }

    /**
     * What the kind does, in plain words.
     */
    public function does(): string
    {
        return match ($this) {
            self::Scope => 'Aim hits harder',
            self::TraumaKit => 'Bandage heals more',
            self::Insert => 'More Defense',
            self::Radio => 'More events on patrol',
        };
    }

    /**
     * The name of a grade's number in gear.kit.
     */
    public function key(): string
    {
        return match ($this) {
            self::Scope => 'aim_damage_percent',
            self::TraumaKit => 'bandage_heal_percent',
            self::Insert => 'defense',
            self::Radio => 'event_percent',
        };
    }

    /**
     * The most a grade can add: a percent chance can't go past 100.
     */
    public function maxBonus(): int
    {
        return match ($this) {
            self::TraumaKit, self::Radio => 100,
            default => 1000,
        };
    }
}
