<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use Symfony\Component\Messenger\Worker;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Plays the `worker` service of production in the test environment: at the end of each request and command,
 *  once the events and emails are queued, a Messenger worker handles the `emails` queue, then the `async` one, both
 *  kept in memory, until they are empty. The retries of a delivery wait no delay in the test environment, so they are handled in the same run.
 */
final readonly class MessengerWorkerRunner implements EventSubscriberInterface
{
    public function __construct(
        private TransportInterface $emails,
        private TransportInterface $deliveries,
        private MessageBusInterface $bus,
        private EventDispatcherInterface $dispatcher
    ) {
    }

    /**
     * Handles the queued messages until the queues are empty.
     */
    public function consume(): void
    {
        $stopWhenIdle = static function (WorkerRunningEvent $event): void {
            if ($event->isWorkerIdle()) {
                $event->getWorker()->stop();
            }
        };

        $this->dispatcher->addListener(WorkerRunningEvent::class, $stopWhenIdle);

        try {
            $receivers = ['emails' => $this->emails, 'async' => $this->deliveries];

            new Worker($receivers, $this->bus, $this->dispatcher)->run(['sleep' => 0]);
        } finally {
            $this->dispatcher->removeListener(WorkerRunningEvent::class, $stopWhenIdle);
        }
    }

    /**
     * Runs after the services that queue the messages on `kernel.terminate` and `console.terminate`.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => ['consume', -1024],
            ConsoleEvents::TERMINATE => ['consume', -1024],
        ];
    }
}
