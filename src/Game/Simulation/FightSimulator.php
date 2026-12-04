<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Dice;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Risk;

/**
 * The fight simulator. It fights each enemy many times from full health, with Fight it out:
 * Attack every round, no supplies so no Bandage, and no falling back. Each fight at its plainest,
 * before any choice the player makes.
 *
 * Risk changes which enemies a patrol meets and what a win pays, not how a fight goes. So each
 * enemy is fought once for all three risks, and a risk's results weigh each enemy by how often a
 * patrol at that risk meets it.
 */
final class FightSimulator
{
    public function __construct(
        private readonly Combat $combat,
        private readonly PatrolRules $patrolRules,
        private readonly Catalog $catalog,
        private readonly int $maxHealth,
    ) {
    }

    /**
     * Built from the balance file, rolling every die with $dice.
     */
    public static function fromBalance(Balance $balance, Catalog $catalog, Dice $dice): self
    {
        return new self(
            new Combat(CombatRules::fromBalance($balance), $dice),
            PatrolRules::fromBalance($balance),
            $catalog,
            $balance->int('player.max_health'),
        );
    }

    public function patrolRules(): PatrolRules
    {
        return $this->patrolRules;
    }

    /**
     * Fight every enemy $fights times.
     *
     * @return list<EnemyFights> In the order config/enemies.php lists the enemies.
     */
    public function enemies(int $fights): array
    {
        if ($fights < 1) {
            throw new \InvalidArgumentException('Fight each enemy at least once.');
        }

        $results = [];
        foreach ($this->catalog->enemies() as $enemy) {
            $results[] = $this->fightMany($enemy, $fights);
        }

        return $results;
    }

    /**
     * One risk's results, from every enemy's.
     *
     * @param list<EnemyFights> $enemies
     */
    public function risk(Risk $risk, array $enemies): RiskFights
    {
        $chances = $this->patrolRules->enemyChances($risk, $this->catalog);

        $winRate = $rounds = $healthLost = $xp = $supplies = 0.0;
        foreach ($enemies as $result) {
            $chance = $chances[$result->enemy->id] ?? 0.0;
            $wins = $chance * $result->winRate();
            $reward = $this->patrolRules->reward($result->stats, $risk);
            $winRate += $wins;
            $rounds += $chance * $result->averageRounds();
            $healthLost += $chance * $result->averageHealthLost();
            $xp += $wins * $reward->xp;
            $supplies += $wins * $reward->supplies;
        }

        return new RiskFights(
            $risk,
            $winRate,
            $rounds,
            $healthLost,
            $winRate > 0 ? $xp / $winRate : 0.0,
            $winRate > 0 ? $supplies / $winRate : 0.0,
        );
    }

    private function fightMany(Enemy $enemy, int $fights): EnemyFights
    {
        $rules = $this->combat->rules();
        $wins = 0;
        $rounds = 0;
        $healthLost = 0;
        for ($i = 0; $i < $fights; $i++) {
            $player = $rules->fighter($this->maxHealth, $this->maxHealth, 0);
            $result = $this->combat->play($this->combat->start($enemy, $player, 0), Move::FightItOut, $player, 0);
            $wins += $result->fight->status === FightStatus::Won ? 1 : 0;
            $rounds += $result->fight->round;
            $healthLost += $this->maxHealth - $result->player->health;
        }

        return new EnemyFights($enemy, $rules->enemy($enemy->role), max(1, $fights), $wins, $rounds, $healthLost);
    }
}
