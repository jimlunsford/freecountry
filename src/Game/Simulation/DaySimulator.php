<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Board\JobKind;
use FreeCountry\Game\Board\Tally;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\MoveResult;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Dice;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\HealingRules;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\Shop\ShopRules;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Story\StoryRules;

/**
 * The day simulator. A careful player plays day after day, each day's patrols in one sitting with
 * no natural healing (the worst case, which the targets use), or in two sittings with natural
 * healing in the gap between them. A day ends early at a lost fight.
 *
 * run() plays at one level, wearing Dutch's weapon and armor for it and the best kit for it
 * (CarefulGear, decision 44), unless told otherwise, against enemies grown to that level. It never
 * shops and never finds a drop: it counts the drops a player would find, by each win's drop chance.
 *
 * career() starts at level 1 in the starting gear, Dutch's tier 1 weapon and armor, and grows: a
 * win that crosses a mark levels the player up on the spot, as in the game. It plays the economy:
 *
 * - Back in town, after the aid station, they shop at Dutch's: the tier's weapon, then its armor,
 *   then the best kit for their level, each when it beats what they wear. They buy in that order,
 *   each only when it leaves them a full heal and their bandage reserve, and save for the next one
 *   before buying anything after it. They sell what comes off.
 * - A win drops gear one time in gear.drop_one_in, as in the game. They wear a drop that beats
 *   what they wear and sell what comes off, or sell the drop.
 *
 * It still counts the drops by each win's chance too, so the drop pace has no dice in it.
 *
 * A career plays the story path too (decisions 47 and 54), by the game's own story rules
 * (StoryRules): invasion night is done before the first patrol, and from then on a patrol's event
 * can be a story event from the open set, at the story share. Back in town, before the aid station,
 * they open Harlan's briefing as soon as it is due and carry its supply drop. Until Phase 4, prompt 3
 * builds the Bakalar run, the Bakalar win comes story.simulated_bakalar_days after the last briefing.
 * A career that reaches the top level before the last set is found plays on, to see how long City
 * Hall waits for it, but none of those days count toward anything else.
 *
 * A career plays the safehouse board too (decisions 52 and 53), by the game's own board rules
 * (BoardRules): each day's board comes from its game day, and the jobs count what the day does, as
 * in the game. A job pays into carried supplies when it finishes, and the careers count the pay as
 * earned. The careful player plays as before. When an open job asks for a move, they make it once a
 * fight until the job is done: an aimed shot (Aim, then Attack) or a steady shot (Take cover, then
 * Attack), each only at or above the low-health line, and a fight with no Bandage. They never use a
 * second wind: the targets are measured without it. BoardResults works out from the full-board days
 * how often one would come, and the lost days they would save, for information.
 *
 * Each day starts at full health, after the 0400 reset. Supplies carry over from day to day: the
 * first day starts with the starting supplies and an empty stash. Careful means:
 *
 * - Back in town before each patrol, with health under half, they heal at the aid station: to
 *   full, or as far as their supplies reach, paying from what they carry first, then the stash.
 * - Back in town, they keep a bandage reserve on hand: they stash what they carry above it, and
 *   take out what they need to make it up, as far as the stash goes. At the end of the day too.
 * - In a fight they Bandage when health is under the low-health line and they carry a bandage's
 *   cost. Never twice in a row: a bandage heals less than most hits, so bandaging every round only
 *   spends supplies and puts off the end. And never once set up: a Bandage would lose the setup.
 * - Otherwise they Attack, Aim or Take cover by the fight plan (FightPlan, decision 46): the move
 *   that leaves them the most health on average, with a loss counted as worse than any health.
 *   Aim pays when the aimed shot saves a round and the enemy's full answer can't end the fight.
 *   Cover pays when they are hurt: it blocks most of the answer and steadies the next shot. Once
 *   set up, they take the shot, even under the low-health line. Without a scope they never aim.
 * - They never fall back.
 * - At an event they take any choice, each as likely as the next.
 *
 * A loss takes what they carry. The stash is safe. A background's bonus counts wherever the game
 * counts it: in fights, at the aid station, on a win's supplies, in events and at Dutch's. So does
 * kit: a trauma kit in every Bandage, an insert in every enemy hit, and a radio in every patrol's
 * event chance.
 *
 * It runs the game's own rules: the same encounter, event, fight, level, healing and price code
 * the screens use.
 */
final class DaySimulator
{
    /**
     * The careful player's bandage reserve: they carry this many bandages' worth of supplies on
     * patrol and stash the rest.
     */
    public const BANDAGE_RESERVE = 2;

    /**
     * The game day of the first career's first day. It picks the board, so any day will do. The
     * career simulator starts each career after the first a day later than the one before.
     */
    public const FIRST_DAY = '2027-01-01';

    /**
     * No fight lasts this long. It only stops a loop if the balance file ever breaks that.
     */
    private const ROUND_LIMIT = 1000;

    private const TOTALS = [
        'lost' => 0, 'patrols' => 0, 'fights' => 0, 'wins' => 0, 'events' => 0, 'xp' => 0, 'earned' => 0, 'heals' => 0,
        'healCost' => 0, 'bandages' => 0, 'bandageCost' => 0, 'suppliesLost' => 0, 'carriedAtEnd' => 0, 'stashGrowth' => 0,
        'rounds' => 0, 'firstMoves' => 0, 'aims' => 0, 'covers' => 0, 'coverFights' => 0, 'coverHealth' => 0,
        'coversHurt' => 0, 'planned' => 0, 'plannedHurt' => 0, 'boardDays' => 0, 'fullBoards' => 0, 'bountyPay' => 0,
    ];

    /** @var array<string, FightPlan> Fight plans by fight numbers, worked out once each. */
    private array $plans = [];

    /** False when the careful player never takes cover: to see what cover saves. */
    private bool $covers = true;

    public function __construct(
        private readonly Combat $combat,
        private readonly PatrolRules $patrolRules,
        private readonly HealingRules $healing,
        private readonly PlayerRules $players,
        private readonly Armory $armory,
        private readonly Catalog $catalog,
        private readonly Dice $dice,
        private readonly int $patrolsPerDay,
        private readonly int $startingSupplies,
        private readonly ShopRules $shop,
        private readonly ?StoryRules $story = null,
        private readonly ?BoardRules $board = null,
    ) {
    }

    /**
     * Built from the balance file, rolling every die with $dice.
     */
    public static function fromBalance(Balance $balance, Catalog $catalog, Dice $dice): self
    {
        $armory = Armory::fromBalance($balance, $catalog);

        return new self(
            new Combat(CombatRules::fromBalance($balance), $dice),
            PatrolRules::fromBalance($balance),
            HealingRules::fromBalance($balance),
            PlayerRules::fromBalance($balance),
            $armory,
            $catalog,
            $dice,
            $balance->int('patrol.per_day'),
            $balance->int('economy.starting_supplies'),
            ShopRules::fromBalance($balance, $armory->rules()),
            StoryRules::fromBalance($balance, $catalog->story()),
            BoardRules::fromBalance($balance, $catalog->story()),
        );
    }

    public function players(): PlayerRules
    {
        return $this->players;
    }

    /**
     * The same simulator, with a careful player who never takes cover: their fight plan picks only
     * Attack and Aim. What cover saves is the difference.
     */
    public function withoutCover(): self
    {
        $copy = clone $this;
        $copy->covers = false;
        $copy->plans = [];

        return $copy;
    }

    public function armory(): Armory
    {
        return $this->armory;
    }

    public function shop(): ShopRules
    {
        return $this->shop;
    }

    /**
     * The story rules a career plays by, or null for a simulator without the story.
     */
    public function story(): ?StoryRules
    {
        return $this->story;
    }

    /**
     * The board rules a career plays by, or null for a simulator without the board.
     */
    public function board(): ?BoardRules
    {
        return $this->board;
    }

    /**
     * Supplies the careful player carries on patrol.
     */
    public function reserve(): int
    {
        return self::BANDAGE_RESERVE * $this->combat->rules()->bandageCost;
    }

    /**
     * Supplies the careful player keeps after a buy at Dutch's: a full heal and the bandage reserve.
     */
    public function keep(): int
    {
        return $this->healing->aidStationFullHeal + $this->reserve();
    }

    /**
     * Play $days days in a row at one level, in this style, with a background (null for none),
     * wearing $loadout: the careful player's gear for the level (CarefulGear: Dutch's weapon and
     * armor and the best kit) when null. XP adds up, but the level stays.
     */
    public function run(
        PlayStyle $style,
        int $days,
        Sittings $sittings = Sittings::One,
        int $level = 1,
        ?Background $background = null,
        ?Loadout $loadout = null,
    ): DayResults {
        if ($days < 1) {
            throw new \InvalidArgumentException('Play at least one day.');
        }

        $loadout ??= CarefulGear::loadout($this->armory, $level);
        $player = new SimulatedPlayer($this->players->stats($level, $background, $loadout), $this->startingSupplies);
        $totals = self::TOTALS;
        for ($day = 1; $day <= $days; $day++) {
            $player->day = $day;
            $this->day($style, $sittings, $player, $totals, false);
        }

        return new DayResults(
            $style,
            $sittings,
            max(1, $days),
            $totals['lost'],
            $totals['patrols'],
            $totals['fights'],
            $totals['wins'],
            $totals['events'],
            $totals['xp'],
            $totals['earned'],
            $totals['heals'],
            $totals['healCost'],
            $totals['bandages'],
            $totals['bandageCost'],
            $totals['suppliesLost'],
            $totals['carriedAtEnd'],
            $totals['stashGrowth'],
            $player->stats->level,
            $background,
            $player->stats->loadout->weapon->tier ?? 0,
            $totals['rounds'],
            $totals['firstMoves'],
            array_sum($player->drops),
            $totals['aims'],
            $totals['covers'],
            $totals['coverFights'],
            $totals['coverHealth'],
            $totals['coversHurt'],
            $totals['planned'],
            $totals['plannedHurt'],
        );
    }

    /**
     * One career: from level 1 in the starting gear, day after day, until the top level or
     * $maxDays. A win that crosses a mark levels the player up on the spot. They shop at Dutch's.
     * With $drops, a win can drop gear as in the game: they wear a drop that beats what they wear
     * and sell the rest. Without, no drop falls, and they buy all their gear from Dutch (decision
     * 44). Either way it counts the drops they would find in each tier, by each win's chance, and
     * the day they first wear each tier's weapon and armor and each kit level's kit. Its first day is
     * the game day $firstDay, which picks each day's board.
     */
    public function career(
        PlayStyle $style,
        int $maxDays,
        ?Background $background = null,
        Sittings $sittings = Sittings::One,
        bool $drops = true,
        string $firstDay = self::FIRST_DAY,
    ): Career {
        if ($maxDays < 1) {
            throw new \InvalidArgumentException('Play at least one day.');
        }

        $player = new SimulatedPlayer($this->players->stats(1, $background, $this->armory->dutchLoadout(1)), $this->startingSupplies);
        $player->findsDrops = $drops;
        $player->firstDay = $this->board === null ? null : $firstDay;
        // Invasion night is done before the first patrol. It pays nothing.
        $player->story = $this->story === null ? null : PlayerStory::fresh(0)->with(nightDone: true);
        $this->noteGear($player);
        $reached = [1 => 0];
        $totals = self::TOTALS;
        $top = $this->players->levels()->maxLevel;
        while ($player->day < $maxDays && $player->stats->level < $top) {
            $player->day++;
            $this->day($style, $sittings, $player, $totals, true);
            for ($level = 2; $level <= $player->stats->level; $level++) {
                $reached[$level] ??= $player->day;
            }
        }

        $career = new Career(
            $style,
            $background,
            $reached,
            $player->day,
            $totals['xp'],
            $totals['lost'],
            $player->drops,
            $player->weaponDays,
            $player->armorDays,
            $player->kitDays,
            $player->spent,
            $player->sold,
            $player->bought,
            $player->dropsWorn,
            $player->dropsSold,
            $totals['earned'] - $totals['healCost'] - $totals['bandageCost'] - $totals['suppliesLost'],
        );
        if ($this->board !== null) {
            $career = $career->withBoard($this->boardPace($totals));
        }
        if ($this->story === null) {
            return $career;
        }

        // The story plays on past the top level until the last set is found, to see how long City
        // Hall waits for it. Nothing after the top level counts toward the career's other numbers.
        $after = self::TOTALS;
        $sets = count($this->story->book()->sets);
        while ($player->day < $maxDays && count($player->setClocks) < $sets) {
            $player->day++;
            $this->day($style, $sittings, $player, $after, true);
        }

        $gates = [];
        for ($step = 1; $step <= $sets; $step++) {
            $clock = $player->levelClocks[$this->story->gateLevel($step)] ?? null;
            if ($clock !== null) {
                $gates[$step] = $clock;
            }
        }

        return $career->withStory(new StoryPace(
            $player->setClocks,
            $gates,
            $player->briefingClocks,
            $player->bakalarClock,
            $player->day,
            $player->storyDrops,
        ));
    }

    /**
     * @param array<string, int> $totals Added to.
     * @param bool $career True in a career: a win that crosses a mark levels the player up, a win
     *     can drop gear, and they shop at Dutch's.
     */
    private function day(PlayStyle $style, Sittings $sittings, SimulatedPlayer $player, array &$totals, bool $career): void
    {
        $stashedBefore = $player->stashed;
        $player->health = $player->stats->maxHealth;
        $secondSitting = $sittings->secondStartsAt($this->patrolsPerDay);
        $bonuses = $this->players->bonuses();
        $background = $player->stats->background;
        if ($career) {
            $this->newBoard($player, $totals);
        }

        for ($patrol = 1; $patrol <= $this->patrolsPerDay; $patrol++) {
            $player->clock = $player->day - 1 + ($patrol - 1) / $this->patrolsPerDay;
            if ($patrol === $secondSitting) {
                $maxHealth = $player->stats->maxHealth;
                $player->health = min($maxHealth, $player->health + $this->healing->naturalHealing(Sittings::GAP_MINUTES * 60, $maxHealth));
            }
            $this->inTown($player, $totals, $career);

            $totals['patrols']++;
            $risk = $style->risk($patrol);
            $radio = $player->stats->loadout->kitBonus(KitKind::Radio);
            $chance = $player->story === null || $this->story === null ? null : $this->story->chance($player->story, $player->stats->level);
            $encounter = $this->patrolRules->encounter($risk, $this->catalog, $this->dice, $radio, $chance);
            $enemy = $encounter->enemy;
            if ($encounter->event !== null) {
                $totals['events']++;
                if ($encounter->story) {
                    $this->found($player, $encounter->event->id);
                }
                $choice = $this->patrolRules->choose($this->dice->one($encounter->event->choices), $this->dice);
                if ($choice->outcome->fight === null) {
                    $changes = $this->patrolRules->apply($choice->outcome, $risk, $player->health, $player->stats->maxHealth, $player->carried);
                    $player->health += $changes->health;
                    $player->carried += $changes->supplies;
                    $totals['earned'] += max(0, $changes->supplies);
                    $totals['suppliesLost'] += max(0, -$changes->supplies);
                    $this->countJobs($player, Tally::event(), $totals);
                    continue;
                }
                $enemy = $this->catalog->enemy($choice->outcome->fight);
            }
            if ($enemy === null) {
                throw new \LogicException('A patrol ran into neither an event nor an enemy.');
            }

            $totals['fights']++;
            $moves = $this->jobMoves($player);
            $result = $this->fight($enemy, $player->stats->fighter($player->health, $player->carried), $totals, $moves['aim'], $moves['cover'], $moves['noBandage']);
            $player->health = $result->player->health;
            $player->carried = $result->player->supplies;
            $tally = Tally::fight($result->fight, $enemy);
            if ($result->fight->status !== FightStatus::Won) {
                $totals['lost']++;
                $totals['suppliesLost'] += $player->carried;
                $player->carried = 0;
                // A loss takes what they carry, then the board pays, as in the game. The careful player
                // never uses a second wind: the day ends here.
                $this->countJobs($player, $tally, $totals);
                $totals['stashGrowth'] += $player->stashed - $stashedBefore;

                return;
            }

            $reward = $this->patrolRules->reward($result->fight->enemy, $risk, $bonuses->suppliesPercent($background));
            $totals['wins']++;
            $totals['xp'] += $reward->xp;
            $totals['earned'] += $reward->supplies;
            $player->carried += $reward->supplies;
            $player->xp += $reward->xp;
            $this->countJobs($player, $tally, $totals);
            if ($career) {
                $this->levelUp($player);
                if ($player->findsDrops) {
                    $this->drop($player, $enemy, $risk);
                }
            }
            // The drop a win would bring, at the tier for the level after it: its chance, so the count
            // is exact and no die is rolled.
            $tier = $this->armory->rules()->tier($player->stats->level);
            $player->drops[$tier] = ($player->drops[$tier] ?? 0.0) + $this->armory->rules()->dropChance($risk);
        }

        $this->countJobs($player, Tally::stash($this->keepReserve($player)), $totals);
        $totals['carriedAtEnd'] += $player->carried;
        $totals['stashGrowth'] += $player->stashed - $stashedBefore;
    }

    /**
     * Level the player up when their XP has crossed a mark: full health grows, and current health
     * by the same amount. They keep what they wear until they buy better.
     */
    private function levelUp(SimulatedPlayer $player): void
    {
        $level = $this->players->levels()->level($player->xp);
        if ($level <= $player->stats->level) {
            return;
        }

        for ($crossed = $player->stats->level + 1; $crossed <= $level; $crossed++) {
            $player->levelClocks[$crossed] ??= $player->clock;
        }
        $stats = $this->players->stats($level, $player->stats->background, $player->stats->loadout);
        $player->health = min($stats->maxHealth, $player->health + $stats->maxHealth - $player->stats->maxHealth);
        $player->stats = $stats;
    }

    /**
     * A story event found: note it, and the time its set was complete, if it was the last of it.
     */
    private function found(SimulatedPlayer $player, string $eventId): void
    {
        if ($player->story === null || $this->story === null) {
            return;
        }

        $player->story = $player->story->with(found: [...$player->story->found, $eventId]);
        for ($set = 1; $set <= count($this->story->book()->sets); $set++) {
            if (!isset($player->setClocks[$set]) && $this->story->isSetFound($player->story, $set)) {
                $player->setClocks[$set] = $player->clock;
            }
        }
    }

    /**
     * Harlan's side of town, in a career: the Bakalar stand-in's win once its days have passed,
     * then the briefing that is due, opened at once, with its drop carried.
     *
     * @param array<string, int> $totals Added to.
     */
    private function atHarlans(SimulatedPlayer $player, array &$totals): void
    {
        $story = $player->story;
        $rules = $this->story;
        if ($story === null || $rules === null) {
            return;
        }

        if ($player->bakalarClock === null && $rules->bakalarOpen($story)) {
            $opened = $player->briefingClocks[$rules->briefingCount()] ?? $player->clock;
            if ($player->clock >= $opened + $rules->simulatedBakalarDays) {
                $player->bakalarClock = $player->clock;
                $story = $story->with(bakalarBeaten: true);
            }
        }

        while (($due = $rules->dueBriefing($story, $player->stats->level)) !== null) {
            $story = $story->with(briefingsHad: $due);
            $player->briefingClocks[$due] = $player->clock;
            $drop = $rules->drop($due);
            $player->carried += $drop;
            $player->storyDrops += $drop;
            $totals['earned'] += $drop;
        }
        $player->story = $story;
    }

    /**
     * A win's drop, in a career: one win in gear.drop_one_in at the risk, the beaten enemy's side's
     * weapon or armor at even odds, at the tier for the level after the win, as in the game. They
     * wear it when it beats what they wear and sell what comes off, or sell it.
     */
    private function drop(SimulatedPlayer $player, Enemy $enemy, Risk $risk): void
    {
        $rules = $this->armory->rules();
        $oneIn = $rules->dropOneIn($risk);
        if ($oneIn <= 0 || $this->dice->roll(1, $oneIn) !== 1) {
            return;
        }

        $slot = $this->dice->one([Slot::Weapon, Slot::Armor]);
        $item = $this->armory->drop($enemy->faction, $slot, $rules->tier($player->stats->level));
        if ($this->beats($player->stats->loadout, $item)) {
            $this->wear($player, $item);
            $player->dropsWorn++;
        } else {
            $this->sell($player, $item);
            $player->dropsSold++;
        }
    }

    /**
     * At Dutch's, in a career: the tier's weapon, then its armor, then the best kit for the level,
     * each when it beats what they wear. They buy in that order, each only when it leaves them a
     * full heal and their bandage reserve, and save for the next one before buying anything after
     * it. They pay from what they carry first, then the stash, as in the game.
     */
    private function atDutchs(SimulatedPlayer $player): void
    {
        $level = $player->stats->level;
        $tier = $this->armory->rules()->tier($level);
        $wants = [$this->armory->dutch(Slot::Weapon, $tier), $this->armory->dutch(Slot::Armor, $tier), CarefulGear::kit($this->armory, $level)];
        $trade = $this->players->bonuses()->tradePercent($player->stats->background);
        foreach ($wants as $item) {
            if ($item === null || !$this->beats($player->stats->loadout, $item)) {
                continue;
            }
            $price = $this->shop->buyPrice($item, $trade);
            if ($player->carried + $player->stashed - $price < $this->keep()) {
                return;
            }

            $fromCarried = min($player->carried, $price);
            $player->carried -= $fromCarried;
            $player->stashed -= $price - $fromCarried;
            $player->spent += $price;
            $player->bought++;
            $this->wear($player, $item);
        }
    }

    /**
     * True when the item beats what the player wears in its slot: more Attack for a weapon, more
     * Defense for armor, and for kit, the best kit for their level in place of another.
     */
    private function beats(Loadout $loadout, GearItem $item): bool
    {
        $worn = $loadout->in($item->slot);

        return match ($item->slot) {
            Slot::Weapon => $item->attack > ($worn->attack ?? 0),
            Slot::Armor => $item->defense > ($worn->defense ?? 0),
            Slot::Kit => $worn?->id !== $item->id,
        };
    }

    /**
     * Wear an item in place of what the player wears in its slot, and sell what comes off.
     */
    private function wear(SimulatedPlayer $player, GearItem $item): void
    {
        $off = $player->stats->loadout->in($item->slot);
        $player->stats = $this->players->stats($player->stats->level, $player->stats->background, $player->stats->loadout->with($item));
        if ($off !== null) {
            $this->sell($player, $off);
        }
        $this->noteGear($player);
    }

    /**
     * Sell an item to Dutch. What he pays goes to carried supplies.
     */
    private function sell(SimulatedPlayer $player, GearItem $item): void
    {
        $price = $this->shop->sellPrice($item, $this->players->bonuses()->tradePercent($player->stats->background));
        $player->carried += $price;
        $player->sold += $price;
    }

    /**
     * Note the day the player first wears each tier's weapon and armor, or better, and each kit
     * level's kit: the best kit for that level, or a newer one.
     */
    private function noteGear(SimulatedPlayer $player): void
    {
        $loadout = $player->stats->loadout;
        foreach (range(1, $this->armory->rules()->tiers()) as $tier) {
            if ($loadout->attack() >= $this->armory->dutch(Slot::Weapon, $tier)->attack) {
                $player->weaponDays[$tier] ??= $player->day;
            }
            if (($loadout->armor->defense ?? 0) >= $this->armory->dutch(Slot::Armor, $tier)->defense) {
                $player->armorDays[$tier] ??= $player->day;
            }
        }
        $kit = $loadout->kit;
        if ($kit !== null) {
            foreach (CarefulGear::kitLevels($this->armory) as $level) {
                if ($level <= $kit->level) {
                    $player->kitDays[$level] ??= $player->day;
                }
            }
        }
    }

    /**
     * Back in town: heal under half health, shop at Dutch's in a career, then keep the bandage
     * reserve on hand.
     *
     * @param array<string, int> $totals Added to.
     */
    private function inTown(SimulatedPlayer $player, array &$totals, bool $career): void
    {
        $maxHealth = $player->stats->maxHealth;
        if ($player->health * 2 < $maxHealth) {
            $heal = $this->healing->aidStationHeal(
                $maxHealth - $player->health,
                $maxHealth,
                $player->carried,
                $player->stashed,
                $this->players->bonuses()->healPercent($player->stats->background),
            );
            if ($heal->health > 0) {
                $player->health += $heal->health;
                $player->carried -= $heal->fromCarried;
                $player->stashed -= $heal->fromStash;
                $totals['heals']++;
                $totals['healCost'] += $heal->cost;
            }
        }

        if ($career) {
            $this->atHarlans($player, $totals);
            $this->atDutchs($player);
        }
        $this->countJobs($player, Tally::stash($this->keepReserve($player)), $totals);
    }

    /**
     * Stash what is carried above the bandage reserve, or take out what it is short, as far as
     * the stash goes.
     *
     * @return int Supplies stashed, or taken out when below 0.
     */
    private function keepReserve(SimulatedPlayer $player): int
    {
        $toStash = $player->carried - $this->reserve();
        if ($toStash < 0) {
            $toStash = -min(-$toStash, $player->stashed);
        }

        $player->carried -= $toStash;
        $player->stashed += $toStash;

        return $toStash;
    }

    /**
     * The day's board, in a career: its jobs from the game day, nothing counted yet.
     *
     * @param array<string, int> $totals Added to.
     */
    private function newBoard(SimulatedPlayer $player, array &$totals): void
    {
        if ($this->board === null || $player->firstDay === null) {
            return;
        }

        $player->jobs = $this->board->board(GameClock::addDays($player->firstDay, $player->day - 1));
        $player->progress = [];
        $player->done = [];
        $totals['boardDays']++;
        foreach ($player->jobs as $job) {
            $totals['on:' . $job] = ($totals['on:' . $job] ?? 0) + 1;
        }
    }

    /**
     * Count what a patrol, a fight or a stash move did toward the day's open jobs, as the game does
     * (Boards::count()): progress stays between 0 and the count, a job that reaches its count is
     * done and pays into carried supplies, and the day's last job makes a full board.
     *
     * @param array<string, int> $totals Added to.
     */
    private function countJobs(SimulatedPlayer $player, Tally $tally, array &$totals): void
    {
        $board = $this->board;
        if ($board === null || $player->jobs === [] || count($player->done) === count($player->jobs)) {
            return;
        }

        foreach ($player->jobs as $job) {
            if (isset($player->done[$job])) {
                continue;
            }
            $gain = $board->job($job)->gain($tally);
            if ($gain === 0) {
                continue;
            }
            $count = $board->count($job);
            $player->progress[$job] = max(0, min($count, ($player->progress[$job] ?? 0) + $gain));
            if ($player->progress[$job] < $count) {
                continue;
            }
            $player->done[$job] = true;
            $pay = $board->pay($job);
            $player->carried += $pay;
            $totals['earned'] += $pay;
            $totals['bountyPay'] += $pay;
            $totals['done:' . $job] = ($totals['done:' . $job] ?? 0) + 1;
        }

        if (count($player->done) === count($player->jobs)) {
            $totals['fullBoards']++;
        }
    }

    /**
     * The moves the day's open jobs ask for: an aimed shot, a steady shot, a fight with no Bandage.
     *
     * @return array{aim: bool, cover: bool, noBandage: bool}
     */
    private function jobMoves(SimulatedPlayer $player): array
    {
        $moves = ['aim' => false, 'cover' => false, 'noBandage' => false];
        if ($this->board === null) {
            return $moves;
        }

        foreach ($player->jobs as $id) {
            if (isset($player->done[$id])) {
                continue;
            }
            $job = $this->board->job($id);
            if ($job->kind === JobKind::Hits && $job->setup === Setup::Aimed) {
                $moves['aim'] = true;
            } elseif ($job->kind === JobKind::Hits && $job->setup === Setup::Steady) {
                $moves['cover'] = true;
            } elseif ($job->kind === JobKind::Wins && $job->without === Move::Bandage) {
                $moves['noBandage'] = true;
            }
        }

        return $moves;
    }

    /**
     * The career's board, from its totals.
     *
     * @param array<string, int> $totals
     */
    private function boardPace(array $totals): BoardPace
    {
        $onBoard = [];
        $done = [];
        foreach (array_keys($this->board?->jobs() ?? []) as $job) {
            $onBoard[$job] = $totals['on:' . $job] ?? 0;
            $done[$job] = $totals['done:' . $job] ?? 0;
        }

        return new BoardPace(
            $onBoard,
            $done,
            $totals['boardDays'],
            $totals['fullBoards'],
            $totals['bountyPay'],
            $totals['earned'] - $totals['bountyPay'],
            $totals['lost'],
        );
    }

    /**
     * One fight, played the careful way. $aim and $cover: an open job asks for an aimed or a steady
     * shot, so they set it up once, at or above the low-health line, and take the shot. $noBandage:
     * an open job asks for a win with no Bandage, so they never bandage.
     *
     * @param array<string, int> $totals Added to.
     */
    private function fight(Enemy $enemy, Fighter $player, array &$totals, bool $aim = false, bool $cover = false, bool $noBandage = false): MoveResult
    {
        $rules = $this->combat->rules();
        $low = $rules->lowHealth($player->maxHealth);
        $result = new MoveResult($this->combat->start($enemy, $player, 0), $player);
        $totals['firstMoves'] += $result->fight->firstMove ? 1 : 0;
        $plan = $this->plan($player, $result->fight->enemy);
        $bandaged = false;
        $covered = false;
        // The setup a job's move made, whose shot comes next.
        $forced = null;

        while ($result->fight->isOpen()) {
            if ($result->fight->round >= self::ROUND_LIMIT) {
                throw new \LogicException(sprintf('A simulated fight ran past %d rounds. Check the fight numbers in the balance file.', self::ROUND_LIMIT));
            }

            $now = $result->player;
            $setup = $result->fight->setup;
            // Once set up, they take the shot: a Bandage would lose the setup.
            $bandage = !$noBandage && $setup === Setup::None && !$bandaged && $now->health < $low && $now->supplies >= $rules->bandageCost;
            // A job's move, once a fight: set up its shot, then take it.
            $jobMove = null;
            if (!$bandage && $setup === Setup::None && $now->health >= $low && $aim) {
                [$jobMove, $forced, $aim] = [Move::Aim, Setup::Aimed, false];
            } elseif (!$bandage && $setup === Setup::None && $now->health >= $low && $cover) {
                [$jobMove, $forced, $cover] = [Move::TakeCover, Setup::Steady, false];
            } elseif (!$bandage && $forced !== null && $setup === $forced) {
                [$jobMove, $forced] = [Move::Attack, null];
            }
            $move = $bandage ? Move::Bandage : ($jobMove ?? $plan->move($now->health, $result->fight->enemyHealth, $setup));
            $hurt = 2 * $now->health < $now->maxHealth;
            if (!$bandage) {
                $totals['planned']++;
                $totals['plannedHurt'] += $hurt ? 1 : 0;
            }
            if ($move === Move::TakeCover) {
                $totals['covers']++;
                $totals['coverHealth'] += intdiv(100 * $now->health, $now->maxHealth);
                $totals['coversHurt'] += $hurt ? 1 : 0;
                $covered = true;
            }
            $totals['aims'] += $move === Move::Aim ? 1 : 0;
            $result = $this->combat->play($result->fight, $move, $now, 0);
            $bandaged = $bandage;
            $totals['bandages'] += $bandage ? 1 : 0;
            $totals['bandageCost'] += $bandage ? $now->supplies - $result->player->supplies : 0;
        }
        $totals['rounds'] += $result->fight->round;
        $totals['coverFights'] += $covered ? 1 : 0;

        return $result;
    }

    /**
     * The fight plan for a player against an enemy: they aim only with a scope, and take cover
     * unless told never to. Worked out once for each set of fight numbers.
     */
    private function plan(Fighter $player, EnemyStats $enemy): FightPlan
    {
        $aims = $player->aimDamageBonus > 0;
        $key = implode(':', [
            $player->attack,
            $player->defense,
            $player->maxHealth,
            $player->damagePercent,
            $player->damageTakenPercent,
            $player->aimDamageBonus,
            $enemy->attack,
            $enemy->defense,
            $enemy->health,
            $aims ? 1 : 0,
            $this->covers ? 1 : 0,
        ]);

        return $this->plans[$key] ??= FightPlan::for($this->combat->rules(), $player, $enemy, $aims, $this->covers);
    }
}
