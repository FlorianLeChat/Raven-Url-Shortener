<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Scheduler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use App\Infrastructure\Scheduler\RavenScheduleProvider;

/**
 * Tests of RavenScheduleProvider.
 */
final class RavenScheduleProviderTest extends TestCase
{
    public function testGetSchedule(): void
    {
        $cache = new ArrayAdapter();
        $schedule = new RavenScheduleProvider($cache)->getSchedule();

        self::assertSame($cache, $schedule->getState());
        self::assertTrue($schedule->shouldProcessOnlyLastMissedRun());
    }
}
