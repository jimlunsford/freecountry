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
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\PlayerStats;

/**
 * The fight simulator. It fights each enemy many times from full health, with Fight it out:
 * Attack every round, no supplies so no Bandage, and no falling back. Each fight at its plainest,
 * before any choice the player makes.
 *
 * It plays at one level: the player has that level's numbers, with no background, wearing the
 * careful player's gear for the level (CarefulGear: Dutch's weapon and armor and the best kit)
 * unless told otherwise, and the enemies have grown to it.
 *
 * Risk changes which enemies a patrol meets and what a win pays, not how a fight goes. So each
 * enemy is fought once for all three risks, and a risk's results weigh each enemy by how often a
 * patrol at that risk meets it. Enemies no patrol meets yet are left out.
 */
final class FightSimulator
{
    public function __construct(
        private readonly Combat $combat,
        private readonly PatrolRules $patrolRules,
        private readonly PlayerRules $players,
        private readonly Armory $armory,
        private readonly Catalog $catalog,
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
            PlayerRules::fromBalance($balance),
            Armory::fromBalance($balance, $catalog),
            $catalog,
        );
    }

    public function patrolRules(): PatrolRules
    {
        return $this->patrolRules;
    }

    public function players(): PlayerRules
    {
        return $this->players;
    }

    public function armory(): Armory
    {
        return $this->armory;
    }

    /**
     * Fight every enemy a patrol can meet $fights times, at a level, wearing $loadout: the careful
     * player's gear for the level (CarefulGear) when null.
     *
     * @return list<EnemyFights> In the order config/enemies.php lists the enemies.
     */
    public function enemies(int $fights, int $level = 1, ?Loadout $loadout = null): array
    {
        if ($fights < 1) {
            throw new \InvalidArgumentException('Fight each enemy at least once.');
        }

        $met = [];
        foreach (Risk::cases() as $risk) {
            $met += $this->patrolRules->enemyChances($risk, $this->catalog);
        }

        $stats = $this->players->stats($level, null, $loadout ?? CarefulGear::loadout($this->armory, $level));
        $results = [];
        foreach ($this->catalog->enemies() as $enemy) {
            if (isset($met[$enemy->id])) {
                $results[] = $this->fightMany($enemy, $stats, $fights);
            }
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

        $winRate = $rounds = $healthLost = $shareLost = $xp = $supplies = 0.0;
        foreach ($enemies as $result) {
            $chance = $chances[$result->enemy->id] ?? 0.0;
            $wins = $chance * $result->winRate();
            $reward = $this->patrolRules->reward($result->stats, $risk);
            $winRate += $wins;
            $rounds += $chance * $result->averageRounds();
            $healthLost += $chance * $result->averageHealthLost();
            $shareLost += $chance * $result->shareLost();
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
            $shareLost,
        );
    }

    private function fightMany(Enemy $enemy, PlayerStats $stats, int $fights): EnemyFights
    {
        $wins = 0;
        $rounds = 0;
        $healthLost = 0;
        for ($i = 0; $i < $fights; $i++) {
            $player = $stats->fighter($stats->maxHealth, 0);
            $result = $this->combat->play($this->combat->start($enemy, $player, 0), Move::FightItOut, $player, 0);
            $wins += $result->fight->status === FightStatus::Won ? 1 : 0;
            $rounds += $result->fight->round;
            $healthLost += $stats->maxHealth - $result->player->health;
        }

        return new EnemyFights(
            $enemy,
            $this->combat->rules()->enemy($enemy->role, $stats->level),
            max(1, $fights),
            $wins,
            $rounds,
            $healthLost,
            $stats->maxHealth,
        );
    }
}
