<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Messaging;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;
use App\Tests\Mock\MessengerWorkerRunner;
use App\Infrastructure\Messaging\PublishLinkEvents;
use App\Infrastructure\Messaging\SendReportOutcome;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Infrastructure\Messaging\SendApiKeyReminder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use App\Infrastructure\Messaging\SendReminderConfirmation;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;

/**
 * Tests that every email goes through the `emails` queue, handled before the deliveries queued ahead of it.
 *
 * @author Claude
 */
final class EmailPriorityTest extends KernelTestCase
{
    public function testEmailsAreHandledBeforeDeliveries(): void
    {
        $container = self::getContainer();
        $handled = [];

        $container->get(EventDispatcherInterface::class)->addListener(
            WorkerMessageHandledEvent::class,
            static function (WorkerMessageHandledEvent $event) use (&$handled): void {
                $handled[] = [$event->getReceiverName(), $event->getEnvelope()->getMessage()::class];
            }
        );

        $bus = $container->get(MessageBusInterface::class);
        $bus->dispatch(new PublishLinkEvents(null, []));
        $bus->dispatch(new SendReportOutcome(Uuid::v7()));
        $bus->dispatch(new SendApiKeyReminder(Uuid::v7(), new DateTimeImmutable()));
        $bus->dispatch(new SendReminderConfirmation(Uuid::v7(), 'token'));

        $container->get(MessengerWorkerRunner::class)->consume();

        self::assertSame([
            ['emails', SendReportOutcome::class],
            ['emails', SendApiKeyReminder::class],
            ['emails', SendReminderConfirmation::class],
            ['async', PublishLinkEvents::class]
        ], $handled);
    }
}
