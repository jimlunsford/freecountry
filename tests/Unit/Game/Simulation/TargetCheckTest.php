<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Simulation;

use FreeCountry\Game\Simulation\TargetCheck;
use PHPUnit\Framework\TestCase;

final class TargetCheckTest extends TestCase
{
    public function testAMissThatIsOutOfReachShowsSoAndDoesNotCount(): void
    {
        $holds = new TargetCheck('A', 'Goal', '90%', true);
        $missed = new TargetCheck('B', 'Goal', '80%', false);
        $outOfReach = new TargetCheck('C', 'Goal', '50%', false, true);
        $reached = new TargetCheck('D', 'Goal', '90%', true, true);

        self::assertSame(['Yes', 'No', 'Out of reach', 'Yes'], [$holds->verdict(), $missed->verdict(), $outOfReach->verdict(), $reached->verdict()]);
        self::assertSame([false, true, false, false], [$holds->missed(), $missed->missed(), $outOfReach->missed(), $reached->missed()]);
    }
}
