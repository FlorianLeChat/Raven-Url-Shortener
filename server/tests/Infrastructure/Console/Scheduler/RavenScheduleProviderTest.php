<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Scheduler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use App\Infrastructure\Console\Scheduler\RavenScheduleProvider;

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
        self::assertSame(
            [RunCommandMessage::class . ' (cache:pool:prune)'],
            array_map(
                static fn (RecurringMessage $message): string => (string) $message->getProvider(),
                $schedule->getRecurringMessages()
            )
        );
    }
}
