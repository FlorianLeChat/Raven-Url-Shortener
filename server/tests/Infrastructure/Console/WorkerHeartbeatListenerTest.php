<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console;

use PHPUnit\Framework\TestCase;
use App\Infrastructure\Console\WorkerHeartbeatListener;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

/**
 * Tests of WorkerHeartbeatListener.
 */
final class WorkerHeartbeatListenerTest extends TestCase
{
    public function testSubscribedEvents(): void
    {
        self::assertSame(
            [WorkerRunningEvent::class => 'onWorkerRunning'],
            WorkerHeartbeatListener::getSubscribedEvents()
        );
    }

    public function testWorkerRunning(): void
    {
        $file = sys_get_temp_dir() . '/worker-heartbeat-test';

        if (is_file($file)) {
            unlink($file);
        }

        new WorkerHeartbeatListener($file)->onWorkerRunning();

        self::assertFileExists($file);
        self::assertGreaterThanOrEqual(time() - 5, filemtime($file));

        unlink($file);
    }

    public function testDefaultFile(): void
    {
        $file = sys_get_temp_dir() . '/worker.heartbeat';

        new WorkerHeartbeatListener()->onWorkerRunning();

        self::assertFileExists($file);
    }
}
