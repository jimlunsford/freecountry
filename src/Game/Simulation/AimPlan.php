<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Combat\CombatRules;

/**
 * When the day simulator's careful player, wearing a scope, aims: at each enemy health, Aim when
 * aiming and then shooting ends the fight after fewer enemy attacks, on average, than shooting now.
 *
 * Aim gives the enemy a round for nothing, so it only pays when the aimed shot saves a round
 * later: when one aimed hit finishes an enemy that would take three plain ones, say. Aiming
 * whenever an aimed shot outdoes two plain ones on average costs rounds instead, against weak
 * enemies and at the end of a fight.
 *
 * It is worked out once for a fight's numbers, from the enemy's health down: for each health, the
 * expected enemy attacks still to come if the player shoots now or aims now, every swing weighed
 * the same, and a miss leaving the enemy where it was. The plan picks the smaller.
 */
final class AimPlan
{
    /**
     * @param array<int, bool> $aim Keyed by enemy health: true where the player aims.
     */
    private function __construct(private readonly array $aim)
    {
    }

    /**
     * The plan for a player with this Attack, damage bonus and scope against an enemy with this
     * Defense and health.
     *
     * @param int $damagePercent The player's extra damage on every hit: the veteran's.
     * @param int $scopePercent What the scope adds to an aimed shot's extra damage.
     */
    public static function for(CombatRules $rules, int $attack, int $damagePercent, int $scopePercent, int $defense, int $health): self
    {
        [$low, $high] = $rules->swingRange();
        $swings = $high - $low + 1;
        $plainHit = $rules->hitChance($attack, $defense) / 100;
        $aimedHit = $rules->hitChance($attack, $defense, $rules->aimHitBonus) / 100;
        $plain = [];
        $aimed = [];
        for ($swing = $low; $swing <= $high; $swing++) {
            $plain[] = $rules->damage($attack, $defense, $swing, $damagePercent);
            $aimed[] = $rules->damage($attack, $defense, $swing, $rules->aimDamagePercent + $scopePercent + $damagePercent);
        }

        // $attacks[$h]: the enemy attacks still to come at health $h, playing the plan.
        $attacks = [0 => 0.0];
        $aim = [];
        for ($h = 1; $h <= $health; $h++) {
            // Shoot now: a hit that doesn't finish the enemy takes its answer and goes on from
            // what is left. A miss takes the answer and starts again from $h.
            $afterPlain = self::after($plain, $h, $attacks) / $swings;
            $shoot = $afterPlain + (1 - $plainHit) / $plainHit;
            // Aim now: the answer to Aim, then the aimed shot. A miss is back where it started.
            $afterAimed = self::after($aimed, $h, $attacks) / $swings;
            $aimFirst = (2 - $aimedHit + $aimedHit * $afterAimed) / $aimedHit;

            $aim[$h] = $aimFirst < $shoot;
            $attacks[$h] = min($shoot, $aimFirst);
        }

        return new self($aim);
    }

    /**
     * True when the player aims against an enemy with this much health left.
     */
    public function aimsAt(int $enemyHealth): bool
    {
        return $this->aim[$enemyHealth] ?? false;
    }

    /**
     * The enemy attacks still to come after a hit, added up over every swing's damage: none when
     * the hit finishes the enemy, else its answer and the attacks from what is left.
     *
     * @param list<int> $damages
     * @param array<int, float> $attacks
     */
    private static function after(array $damages, int $health, array $attacks): float
    {
        $total = 0.0;
        foreach ($damages as $damage) {
            $total += $damage >= $health ? 0.0 : 1 + ($attacks[$health - $damage] ?? 0.0);
        }

        return $total;
    }
}
