<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * Every line a fight's log can show, named by its line list in the content. Three come from the
 * enemy's own dialogue file, and a boss's signature move's lines from the boss's; the rest come
 * from dialogue/combat-log.json.
 *
 * The signature move's lines only ever go in a boss fight, which is stored with the player's run,
 * never with a patrol, so the release before them never reads one.
 */
enum LogLine: string
{
    // From the enemy's file, dialogue/<enemy id>.json.
    case Contact = 'contact';
    case EnemyAttack = 'attack';
    case Down = 'down';

    // From a boss's file, dialogue/<boss id>.json: its signature move (SignatureMove).
    // warned-strike: the warning, then the strike, in the open or in cover.
    case Warning = 'warning';
    case StrikeOpen = 'hit_open';
    case StrikeCover = 'hit_cover';
    // extra-guard: the call, the guard's shots and the guard leaving.
    case GuardCall = 'call';
    case GuardFires = 'guard_fires';
    case GuardLeaves = 'guard_leaves';

    // From dialogue/combat-log.json.
    case AttackHit = 'attack_hit';
    case AttackMiss = 'attack_miss';
    case Aim = 'aim';
    case AimedShotHit = 'aimed_shot_hit';
    case AimedShotMiss = 'aimed_shot_miss';
    case TakeCover = 'take_cover';
    case CoverHit = 'cover_hit';
    case Bandage = 'bandage';
    case BandageEmpty = 'bandage_empty';
    case FallBack = 'fall_back';
    case FallBackCaught = 'fall_back_caught';
    case EnemyMiss = 'enemy_miss';
    case FightItOut = 'fight_it_out';
    case LowHealth = 'low_health';
    case Win = 'win';
    case Lose = 'lose';
    // The cop's line when they move first, right after the contact line. It's never stored:
    // Fight::shownLog() adds it from the fight's first move.
    case CopFirst = 'cop_first';

    /** The combat log's own dialogue file. */
    public const COMBAT_LOG = 'combat-log';

    /**
     * True for the lines that come from the enemy's own file.
     */
    public function isEnemys(): bool
    {
        return in_array($this, [self::Contact, self::EnemyAttack, self::Down], true) || $this->isSignature();
    }

    /**
     * True for the lines of a boss's signature move.
     */
    public function isSignature(): bool
    {
        return in_array($this, [self::Warning, self::StrikeOpen, self::StrikeCover, self::GuardCall, self::GuardFires, self::GuardLeaves], true);
    }

    /**
     * True for a hit on the player.
     */
    public function hurtsThePlayer(): bool
    {
        return in_array($this, [self::EnemyAttack, self::CoverHit, self::FallBackCaught, self::StrikeOpen, self::StrikeCover, self::GuardFires], true);
    }

    /**
     * True for a hit on the enemy.
     */
    public function hurtsTheEnemy(): bool
    {
        return in_array($this, [self::AttackHit, self::AimedShotHit], true);
    }

    /**
     * The placeholders the game fills in this line: the enemy's in-line name and the player's
     * health left, always, and the numbers the line is about. bin/content-check refuses any other
     * placeholder in the line's list, because it would show as written, braces and all.
     *
     * @return non-empty-list<string>
     */
    public function fills(): array
    {
        return match ($this) {
            self::EnemyAttack, self::AttackHit, self::AimedShotHit, self::CoverHit, self::FallBackCaught, self::StrikeOpen, self::StrikeCover, self::GuardFires => ['enemy', 'hp', 'dmg'],
            self::Bandage => ['enemy', 'hp', 'heal', 'cost'],
            self::BandageEmpty => ['enemy', 'hp', 'cost'],
            default => ['enemy', 'hp'],
        };
    }
}
