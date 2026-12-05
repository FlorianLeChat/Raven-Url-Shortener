<?php

declare(strict_types=1);

namespace App\Infrastructure\EventListener;

use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Reports the activity of the Messenger worker of a container, the `scheduler` service running the periodic tasks
 *  or a `worker` service delivering the queued events and emails: the touched file, in the temporary directory
 *  of the container, is watched by its Docker health check.
 */
final readonly class WorkerHeartbeatListener implements EventSubscriberInterface
{
    private string $file;

    /**
     * @param string|null $file File touched on each loop, in the temporary directory by default.
     */
    public function __construct(?string $file = null)
    {
        $this->file = $file ?? sys_get_temp_dir() . '/worker.heartbeat';
    }

    /**
     * Updates the modification date of the heartbeat file.
     */
    public function onWorkerRunning(): void
    {
        touch($this->file);
    }

    /**
     * Listens to every loop of the Messenger worker.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            WorkerRunningEvent::class => 'onWorkerRunning',
        ];
    }
}
