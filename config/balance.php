<?php

declare(strict_types=1);

/**
 * The balance file. Every game number lives here and nowhere else.
 *
 * Code reads these by name, for example $balance->int('patrol.per_day').
 * Change a number here and the whole game follows. Never hard-code a game number in code.
 *
 * The balance pass in Phase 2, prompt 3, checked every number the simulators play against the
 * Phase 2 targets and kept them. Phase 3, prompt 1 added levels, the gear budget, enemy growth and
 * the background bonuses, and tuned them to the Phase 3 targets. Phase 3, prompt 2 added drops,
 * the pack, kit and the faction mix. Phase 3, prompt 3 added Dutch's prices, played the economy in
 * the career simulator, and retuned enemy growth, the enemies' Attack and Quiet's pay for a careful
 * player who wears Dutch's gear and the best kit for their level (decision 44). docs/decisions.md
 * has the targets and the results. The Phase 3 close-out made Take cover pay: it blocks most of a
 * hit and steadies the next Attack, and the careful player takes cover when it pays (decision 46).
 * After changing a number, run bin/simulate. "Starter" still marks the first guesses no target
 * checks: Aim, Fall back and the starting supplies.
 * Use the 24-hour clock for times, written as four digits: "0400", not "4 a.m.".
 */

return [
    'clock' => [
        // The game's time zone. Every time a player sees is in this zone.
        'timezone' => 'America/New_York',
        // When the new game day starts, in game time. Patrols refill, health goes to full and
        // the out-until-0400 lock lifts.
        'daily_reset' => '0400',
    ],

    'patrol' => [
        // Patrols a player can run each game day. Fifteen keeps a day of play to 10 to 15 minutes.
        'per_day' => 15,
        // The three risks a player picks from. For each one:
        //   event_percent  The chance, in percent, that a patrol is an event instead of a fight.
        //   pay_percent    What a win pays in supplies, in percent of the enemy's supplies below.
        //                  Supplies found in events are paid the same way. Losses are never scaled.
        //   xp_percent     What a win pays in XP, in percent of the enemy's XP below. Quiet's is a
        //                  little over half, so a Quiet day earns about half a Patrol day's XP.
        //                  Quiet's pay_percent is higher, so a Quiet player, levelling at half
        //                  the pace, still buys each tier's gear around the day they reach it.
        //   roles          How often each enemy role shows up, by weight. A weight of 0
        //                  means never. The weights don't need to add up to 100.
        'risks' => [
            // Safer and pays less: three quarters of the supplies and 60 percent of the XP. Mostly
            // scouts. At 70 percent of the supplies a Quiet player still keeps up with Dutch's
            // prices; at 66 they fall behind by days. The Phase 3 close-out moved a point from
            // scouts to heavies: with cover (decision 46), Quiet's level 1 had come down to the
            // floor of its target. Most of Quiet's lost days come from its few heavies.
            'quiet' => [
                'event_percent' => 25,
                'pay_percent' => 75,
                'xp_percent' => 60,
                'roles' => ['scout' => 54, 'rifleman' => 25, 'specialist' => 15, 'heavy' => 6],
            ],
            // The middle: riflemen and specialists most.
            'patrol' => [
                'event_percent' => 20,
                'pay_percent' => 100,
                'xp_percent' => 100,
                'roles' => ['scout' => 22, 'rifleman' => 36, 'specialist' => 28, 'heavy' => 14],
            ],
            // Harder and pays double: mostly heavies.
            'hunt' => [
                'event_percent' => 15,
                'pay_percent' => 200,
                'xp_percent' => 200,
                'roles' => ['scout' => 5, 'rifleman' => 15, 'specialist' => 30, 'heavy' => 50],
            ],
        ],
        // Which side a patrol's fight is with, by weight. Russia and El Corredor hold Columbus: two
        // thirds of fights, a third each. The other four share the last third evenly, a twelfth
        // each, so each turns up about once a day on Patrol. Every side has one enemy of each role,
        // so the mix changes who a player fights, never how hard.
        'factions' => [
            'russia' => 4,
            'el-corredor' => 4,
            'china' => 1,
            'north-korea' => 1,
            'iran-cells' => 1,
            'la-llave' => 1,
        ],
    ],

    'player' => [
        // Full health at level 1. Each level adds levels.health, and the farmer gets a little more.
        // Everyone is back to full at the daily reset.
        'max_health' => 100,
        // The highest level a player can reach. This is the cap for chapter one.
        // It rises with each chapter. Past it, XP keeps counting.
        'max_level' => 10,
        // The player's Attack and Defense with no gear, at level 1. Levels and gear add to them.
        // With tier 1 gear (gear.tiers below) a level 1 player has Phase 2's 12 and 6.
        'attack' => 5,
        'defense' => 3,
    ],

    'levels' => [
        // The XP a player needs to reach each level, from level 1 to player.max_level. A fast
        // start, then a slower finish: a careful Patrol player reaches level 2 on day one, level 4
        // in the first week and level 10 around day 25. bin/simulate has the career pace.
        'xp' => [
            1 => 0,
            2 => 100,
            3 => 400,
            4 => 1000,
            5 => 1600,
            6 => 2200,
            7 => 2850,
            8 => 3500,
            9 => 4150,
            10 => 4800,
        ],
        // What each level above 1 adds. Full health rises, and current health rises by the same
        // amount: a level-up is not a full heal.
        'health' => 10,
        'attack' => 1,
        'defense' => 1,
    ],

    'gear' => [
        // config/gear.php gives every item its slot and its tier or grade. Its level and numbers
        // come from here.
        // The gear budget: Dutch's weapon and armor at each of the five tiers. A tier comes in at
        // its level: Dutch gets a new weapon and armor every 2 levels. attack is what the weapon
        // adds to Attack, and defense what the armor adds to Defense. Tier 5 together adds 18,
        // the same Attack and Defense the levels from 1 to 10 add. Each tier adds 1 Attack and
        // 1 Defense to the one before, and enemy_growth takes bigger Attack steps at the tier
        // levels to match. The targets assume a player wears Dutch's tier for their level.
        'tiers' => [
            1 => ['level' => 1, 'attack' => 7, 'defense' => 3],
            2 => ['level' => 3, 'attack' => 8, 'defense' => 4],
            3 => ['level' => 5, 'attack' => 9, 'defense' => 5],
            4 => ['level' => 7, 'attack' => 10, 'defense' => 6],
            5 => ['level' => 9, 'attack' => 11, 'defense' => 7],
        ],
        // A drop is a little better than Dutch's piece at its tier: a weapon adds this much more
        // Attack, and armor this much more Defense.
        'drop_bonus' => 1,
        // How often a win drops gear, at each risk: one win in this many. 0 never drops. About one
        // drop a tier on Patrol, one every five days or so, about three a tier on Hunt, and almost
        // none on Quiet. bin/simulate has the pace.
        'drop_one_in' => [
            'quiet' => 500,
            'patrol' => 55,
            'hunt' => 7,
        ],
        // How many items the pack holds, besides what the player wears.
        'pack_size' => 10,
        // Kit: each kind's grades, lowest first. level is the level a player needs to wear the
        // grade. Three grades come in at levels 1, 5 and 9, two at levels 3 and 7, so every gear
        // level is a tier's level. The other number is what the grade adds:
        //   scope       aim_damage_percent    to an aimed shot's extra damage (combat.aim_damage_percent)
        //   trauma-kit  bandage_heal_percent  to a Bandage's heal, in percent of full health
        //   insert      defense               to Defense, in every round, as armor's does
        //   radio       event_percent         to every risk's event chance, in percent
        // The targets assume the best kit for the level (decision 44): a scope at levels 1 and 2,
        // 5 and 6, and 9 and 10, and an insert at 3 and 4, and 7 and 8, the newest grade at each.
        // With no kit a careful Patrol player loses about 6, 6 and 11 points more of their days
        // at levels 1, 5 and 10. The trauma kit is next best, and the radio trades a little XP
        // for a little safety. bin/simulate gear has the tables.
        'kit' => [
            'scope' => [
                1 => ['level' => 1, 'aim_damage_percent' => 50],
                2 => ['level' => 5, 'aim_damage_percent' => 75],
                3 => ['level' => 9, 'aim_damage_percent' => 90],
            ],
            'trauma-kit' => [
                1 => ['level' => 1, 'bandage_heal_percent' => 1],
                2 => ['level' => 5, 'bandage_heal_percent' => 2],
                3 => ['level' => 9, 'bandage_heal_percent' => 3],
            ],
            'insert' => [
                1 => ['level' => 3, 'defense' => 1],
                2 => ['level' => 7, 'defense' => 2],
            ],
            'radio' => [
                1 => ['level' => 1, 'event_percent' => 5],
                2 => ['level' => 5, 'event_percent' => 10],
                3 => ['level' => 9, 'event_percent' => 15],
            ],
        ],
        // The boss gear (decisions 51 and 64), by the ids config/story.php gives it: the level a
        // player needs to wear it and what it adds. A boss win puts it in the pack. Dutch doesn't
        // sell it or buy it, and it can't be left behind. Bakalar's weapon has a tier 5 drop's
        // numbers (tier 5's Attack and the drop bonus) and comes at level 8, a step ahead. City
        // Hall's armor is the best in Columbus, above any tier 5 drop.
        'boss' => [
            'bakalar-weapon' => ['level' => 8, 'attack' => 12],
            'city-hall-armor' => ['level' => 10, 'defense' => 9],
        ],
    ],

    'backgrounds' => [
        // Each background's small bonus. None should be the obvious pick: bin/simulate checks
        // days lost, XP and supplies for each one. The fight bonuses are the smallest because a
        // fight edge cuts days lost fast: 10 percent would cut them by about 2 in 5.
        // Mechanic: better trades with Dutch, this many percent both ways: they pay this many
        // percent less for what they buy and get this many percent more for what they sell, each
        // rounded to the nearest whole supply, halves up. Dutch still never pays a mechanic as
        // much as he charges, so no trade makes supplies.
        'mechanic' => ['trade_percent' => 10],
        // Nurse: the aid station heals this many percent more for the same supplies.
        'nurse' => ['heal_percent' => 20],
        // Hunter: this many percent more supplies from every win.
        'hunter' => ['supplies_percent' => 10],
        // Cop: sees trouble first (decision 43). In this many percent of fights, patrol fights and
        // fights from events alike, the cop moves first: the enemy doesn't act in round one,
        // whatever the cop's move. It's rolled when the fight starts and stored with it. About 1
        // fight in 7: at 1 in 4 the cop lost the fewest days of any background by a clear margin.
        'cop' => ['first_move_percent' => 15],
        // Veteran: hits do this many percent more damage.
        'veteran' => ['damage_percent' => 2],
        // Farmer: this many percent more full health, at every level.
        'farmer' => ['health_percent' => 2],
        // Firefighter: hits on them do this many percent less damage.
        'firefighter' => ['damage_taken_percent' => 2],
    ],

    'combat' => [
        // docs/decisions.md has these formulas in plain words.
        // The chance to hit, in percent, when Attack equals Defense.
        'hit_percent' => 75,
        // Each point of Attack above the target's Defense adds this much to the chance to
        // hit, and each point below takes it off.
        'hit_per_point' => 2,
        // The chance to hit never goes below or above these, so every shot can hit or miss.
        'min_hit_percent' => 40,
        'max_hit_percent' => 95,
        // A hit's damage swings up to this many percent either way, at random.
        'damage_spread_percent' => 25,
        // How Defense soaks up a hit: the share that gets through is armor / (armor + Defense).
        'armor' => 20,
        // Starter. Aim, the risky setup (decision 46): the next Attack gets this much added to its
        // chance to hit and does this many percent more damage. A scope adds to the damage. The
        // bonus is lost if the next move isn't Attack, and the enemy's answer to Aim comes in full.
        'aim_hit_bonus' => 30,
        'aim_damage_percent' => 50,
        // Take cover, the safe setup (decision 46): Defense added against the enemy's answer that
        // round. At 45 a hit that lands does under half its damage at every level, and most
        // enemies' chance to hit falls to min_hit_percent. All told, cover blocks more than three
        // fifths of what the answer would do, at every level. A test checks this.
        'cover_defense' => 45,
        // Cover also steadies the next Attack: this much added to its chance to hit and this many
        // percent more damage, each smaller than Aim's. The bonus is lost if the next move isn't
        // Attack.
        'steady_hit_bonus' => 15,
        'steady_damage_percent' => 10,
        // Bandage: health back, in percent of full health, so it keeps pace with level, and its
        // cost in carried supplies, which stays put because a win's supplies do. With fewer
        // supplies carried, it heals nothing and the enemy still gets its turn.
        'bandage_heal_percent' => 15,
        'bandage_cost' => 20,
        // Starter. Fall back: the chance, in percent, to get away. A failure gives the enemy a hit
        // that can't miss.
        'fall_back_percent' => 60,
        // The low-health line shows when health drops under this percent of full health.
        'low_health_percent' => 30,
    ],

    'enemies' => [
        // Each role's numbers against a level 1 player. Every enemy of a role uses them: roles
        // differ only in their numbers. XP and supplies are what a win pays on Patrol, at every
        // level. Quiet and Hunt scale them by their xp_percent and pay_percent. Phase 3, prompt 3
        // raised the scout's, the specialist's and the heavy's Attack by 1, for the kit the
        // careful player now wears.
        'scout' => ['health' => 24, 'attack' => 9, 'defense' => 2, 'xp' => 10, 'supplies' => 30],
        'rifleman' => ['health' => 30, 'attack' => 13, 'defense' => 3, 'xp' => 15, 'supplies' => 45],
        'specialist' => ['health' => 32, 'attack' => 16, 'defense' => 4, 'xp' => 20, 'supplies' => 55],
        'heavy' => ['health' => 36, 'attack' => 21, 'defense' => 5, 'xp' => 30, 'supplies' => 70],
    ],

    'enemy_growth' => [
        // Enemies grow with the player's level. Against a player of each level, every enemy has
        // that level's percent of its level 1 health and Attack (enemies above), rounded to the
        // nearest whole number, halves up. Defense, XP and supplies stay. One table serves every
        // role. It runs from level 2 to player.max_level, and no number is below the level
        // before's. bin/simulate shows each role's numbers at each level.
        // The player's health and Defense multiply each other, so they get tougher faster with
        // each level, and enemy Attack has to climb faster too: to 3 times by level 10.
        // Its steps are bigger at the levels where a new gear tier comes in (3, 5, 7 and 9),
        // because the player gets more there. Health keeps a fight at about the same number of
        // rounds. Tuned with bin/simulate, for a careful player in Dutch's gear and the best kit
        // for the level, so no level above 1 runs harder than level 1, and most run a little
        // easier: a step of 1 in a heavy's Attack moves days lost by about a sixth, so small
        // changes here matter.
        2 => ['health' => 115, 'attack' => 108],
        3 => ['health' => 131, 'attack' => 134],
        4 => ['health' => 142, 'attack' => 149],
        5 => ['health' => 155, 'attack' => 178],
        6 => ['health' => 164, 'attack' => 197],
        7 => ['health' => 177, 'attack' => 226],
        8 => ['health' => 191, 'attack' => 240],
        9 => ['health' => 207, 'attack' => 278],
        10 => ['health' => 220, 'attack' => 300],
    ],

    'economy' => [
        // Supplies are the only currency. There is no money.
        // Starter. Supplies a new player starts with, carried.
        'starting_supplies' => 50,
    ],

    'shop' => [
        // Dutch's prices, in supplies (decision 45). Tuned with bin/simulate careers: a careful
        // player on any risk, saving from day one, buys each tier's weapon and armor within about
        // a day of reaching its level, and the best kit within about 2 days of its level.
        // His weapon and his armor at each tier of gear.tiers.
        'tiers' => [
            1 => ['weapon' => 100, 'armor' => 100],
            2 => ['weapon' => 250, 'armor' => 250],
            3 => ['weapon' => 600, 'armor' => 600],
            4 => ['weapon' => 700, 'armor' => 700],
            5 => ['weapon' => 850, 'armor' => 850],
        ],
        // Each kit grade, by kind, lowest grade first, as in gear.kit.
        'kit' => [
            'scope' => [1 => 50, 2 => 350, 3 => 550],
            'trauma-kit' => [1 => 50, 2 => 350, 3 => 550],
            'insert' => [1 => 200, 2 => 450],
            'radio' => [1 => 50, 2 => 350, 3 => 550],
        ],
        // The captured piece: this many times Dutch's price for its slot at its tier. A saving
        // goal, not an every-tier buy: at tier 3 and up it costs a careful Patrol player about 10
        // to 14 days of what they keep, and a Quiet player 16 to 23.
        'captured_times' => 4,
        // What Dutch pays for an item, in percent of his price for its tier or grade, for the
        // gear a player outgrows and the drops they don't wear. A drop has the price of Dutch's
        // piece for its slot at its tier.
        'sell_percent' => 30,
    ],

    'events' => [
        // The chance, in percent, that a two-way event choice ends the less likely way:
        // its "sometimes" result instead of its "usually" result. config/events.php has the choices.
        'sometimes_percent' => 25,
        // Supplies an event gives or takes, by size.
        'supplies' => [
            'small' => 5,
            'medium' => 12,
        ],
        // Health an event gives or takes, by size, in percent of full health.
        // An event never drops a player below 1 health.
        'health_percent' => [
            'small' => 10,
            'medium' => 25,
        ],
    ],

    'healing' => [
        // The aid station's price for a heal from empty to full, at every level. A full heal costs
        // about what 2 Patrol wins bring in, and a part heal its share. It takes carried supplies
        // first, then stashed ones.
        'aid_station_full_heal' => 100,
        // Natural healing: minutes from empty to full health. Health comes back at this rate
        // except while a fight is open or the player is out until the daily reset.
        'natural_minutes_to_full' => 240,
    ],

    'story' => [
        // Harlan's briefings, by id, in the order config/story.php gives them (decision 47): the level
        // each calls the player in at, and its supply drop, paid once into carried supplies when the
        // player opens it. Each briefing also waits for its set of story events (decision 54). The drops
        // are small: about a Quiet day's keep at most, so the price pace targets hold with them.
        'briefings' => [
            'briefing-1' => ['level' => 2, 'drop' => 25],
            'briefing-2' => ['level' => 4, 'drop' => 50],
            'briefing-3' => ['level' => 6, 'drop' => 75],
            'briefing-4' => ['level' => 8, 'drop' => 100],
        ],
        // City Hall opens at this level, once Bakalar is beaten (decision 47). It waits for the last set
        // the way a briefing waits for its set. Bakalar opens with the last briefing, at its level.
        'city_hall_level' => 10,
        // The chance, in percent, that a patrol's event is a story event, while the open set has events
        // the player hasn't found. A story event takes the place of a normal event: it never adds one.
        // While a briefing, or City Hall, waits for its set (the player has the level but not yet the
        // set), every patrol is a story event until the set is found, with no roll (decision 59).
        'share_percent' => 75,
        // Invasion night's guided fight. It is scripted, never rolled: the first Attack takes this much
        // of the scout's health, in percent, and the scout's answer this much of the player's full
        // health. Take cover takes the cover hit. Bandage, from the soldier's kit, costs nothing and
        // puts the player back to full. The last step's Attack finishes the scout.
        'night' => [
            'attack_percent' => 40,
            'hit_percent' => 20,
            'cover_hit_percent' => 5,
        ],
    ],

    'bosses' => [
        // Each boss's own numbers, by the ids config/story.php gives them (decisions 48 and 66). A boss
        // doesn't grow with the player's level: its run opens at its level, the last briefing's for
        // the first run and story.city_hall_level for the second, and the targets put a careful player
        // at that level against it. Only a win pays (decision 62): win_xp and win_supplies, each about
        // what a careful player earns in a day on Patrol at the boss's level (bin/simulate levels),
        // with the boss gear and a second wind. The hunter's bonus adds to the supplies, as on any win.
        // The guards pay nothing, and a loss anywhere in the run pays nothing.
        // Decision 66 gives each boss numbers of its own, and bin/simulate checks them as targets.
        // bakalar-boss hits harder than either of its guards at level 8 (38 and 50 Attack, grown, before
        // the run's guard share), so its warned strike is the one to answer.
        // city-hall-boss has more health than any other enemy in Columbus (79 at most at level 10, and
        // bakalar-boss's) and hits softer than either of its guards at level 10 (41 and 54 Attack at
        // the run's guard share), so its threat is the guard it calls. No two bosses share a number.
        // Tuned with the runs section and the signatures with bin/simulate runs, so a careful player at
        // the boss's level wins about 1 run in 2, with no background and with each.
        'bakalar-boss' => ['health' => 62, 'attack' => 54, 'defense' => 5, 'win_xp' => 200, 'win_supplies' => 560],
        'city-hall-boss' => ['health' => 130, 'attack' => 26, 'defense' => 7, 'win_xp' => 200, 'win_supplies' => 555],
    ],

    'runs' => [
        // Each boss run's guards (decision 66), by the run ids config/story.php gives them. A run's
        // two guards are their roles' numbers grown to the player's level, as on patrol, at
        // guard_percent of their health and Attack. Defense stays. It eases the guards so each run is
        // still won about 1 time in 2 with the bosses' own numbers, without touching the enemies'
        // numbers on patrol. At 86 the guards still cost health that carries into the boss fight, but
        // they rarely end a run: the boss does. Tuned with bin/simulate runs.
        'bakalar' => ['guard_percent' => 86],
        'city-hall' => ['guard_percent' => 86],
    ],

    'signatures' => [
        // The bosses' signature moves, by the ids config/story.php gives them. Tuned with the bosses'
        // numbers in bin/simulate runs, so the careful player who answers them wins about 1 run in 2
        // and one who ignores the warnings clearly fewer.
        // warned-strike: on each of the boss's turns, warn_percent is the chance it warns in place of
        // its attack. On its next turn it strikes: a hit that can't miss, with strike_percent of a
        // hit's damage. Take cover on that round blocks cover_block_percent of it, in place of
        // cover's Defense. Against bakalar-boss's Attack, a strike taken in the open ends most runs,
        // and one taken in cover costs less than a plain hit, so the warnings come often.
        'warned-strike' => ['warn_percent' => 45, 'strike_percent' => 300, 'cover_block_percent' => 80],
        // extra-guard: the first time the boss is under below_percent of its full health on its turn,
        // it calls a guard in place of its attack, once a fight. Each round after, the guard fires
        // too, after the boss, for guard_rounds rounds: guard_damage each, a hit that can't miss and
        // that cover doesn't stop, less the firefighter's share. Then the guard leaves. It can't be
        // targeted. The guard is city-hall-boss's threat: its shots do more than the boss's hits.
        'extra-guard' => ['below_percent' => 50, 'guard_damage' => 26, 'guard_rounds' => 3],
    ],

    'holdouts' => [
        // After City Hall (decisions 56, 63 and 65), a freed player's patrol fights are holdouts: the
        // same enemies, grown to the player's level as always, at fight_percent of their health and
        // Attack, and a win pays pay_percent of the enemy's XP and supplies before the risk's pay.
        // Defense stays. They fight at two-thirds, so a careful player loses clearly fewer days. A
        // win pays 88%, not two-thirds: decision 65 amends decision 63's pay. The days a careful
        // player no longer loses add only a few more wins, so at two-thirds a freed day would earn
        // about 70% to 85% of a day before. At 88% a day's XP and supplies land within 10% of what
        // they were at level 10 before City Hall, on every risk. Tuned with bin/simulate runs
        // (docs/decisions.md, Phase 4, prompt 3).
        'fight_percent' => 67,
        'pay_percent' => 88,
    ],

    // The safehouse board (decision 52). This many jobs go up at 0400 each game day, the same for
    // everyone, from the jobs in config/story.php. Each job asks for its count, counted for that game
    // day, and pays its pay, in supplies, once, into carried supplies when it finishes. No XP: XP stays
    // with fights. A job whose lines have no {count} must ask for 1, and bin/content-check holds the
    // rest to it. Each count is the smallest its lines allow, but for three jobs. The lines for wins
    // and no-fall-back count fights in the plural, and they ask for 3, which leaves room over 85% of
    // days on every risk. The stash asks for 100, a little over half what a careful Quiet player keeps
    // a day.
    // Since decision 60, events, russia-wins and corredor-wins have lines that read at 1. On Hunt,
    // riflemen, scouts and events can't finish on 85% of days at any count (docs/decisions.md, Phase 4,
    // prompt 2). Every job pays the same small sum: for three jobs, about 8% of what a Quiet day earns
    // besides, 5% of a Patrol day's and 2.5% of a Hunt day's.
    'bounties' => [
        'board_size' => 3,
        'jobs' => [
            'riflemen' => ['count' => 1, 'pay' => 10],
            'scouts' => ['count' => 1, 'pay' => 10],
            'russia-wins' => ['count' => 1, 'pay' => 10],
            'corredor-wins' => ['count' => 1, 'pay' => 10],
            'wins' => ['count' => 3, 'pay' => 10],
            'events' => ['count' => 1, 'pay' => 10],
            'no-bandage' => ['count' => 1, 'pay' => 10],
            'aimed-shot' => ['count' => 1, 'pay' => 10],
            'steady-shot' => ['count' => 1, 'pay' => 10],
            'no-fall-back' => ['count' => 3, 'pay' => 10],
            'stash' => ['count' => 100, 'pay' => 10],
            'other-wins' => ['count' => 1, 'pay' => 10],
        ],
    ],

    // The second wind (decision 53). Used while out until 0400 after a loss, it puts the player back on
    // their feet at this percent of full health and lifts the lock. Carried supplies stay lost. One a
    // game day. Every full_boards-th day the player finishes every job on the board gives one, every
    // tenth since decision 61, and each boss win gives one (decision 62). A player holds at
    // most most_held. The balance targets are measured without it.
    'second_wind' => [
        'health_percent' => 50,
        'most_held' => 2,
        'full_boards' => 10,
    ],

    // The radio net (decision 73). A post or reply runs up to max_length characters after trimming,
    // counted the way a person counts them. A player sends at most one every wait_seconds, and per_day
    // a game day from 0400, posts and replies counted together, deleted ones too. Event posts don't
    // count. The net's lines in the content name these three numbers, and bin/content-check holds them
    // to it: change a number and its line together. page_size is the posts on a page of the net, the
    // Following tab and a player's page, newest first.
    'net' => [
        'max_length' => 280,
        'wait_seconds' => 30,
        'per_day' => 50,
        'page_size' => 20,
    ],
];
