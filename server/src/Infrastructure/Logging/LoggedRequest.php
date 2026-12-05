<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Main request the log processors describe, from its start to the end of `kernel.terminate`. The request stack
 *  is already empty when the summary line of RequestLogSubscriber is written, once the response is sent: the
 *  processors read the request here instead.
 * The request is forgotten after `kernel.terminate` and when the container resets, so a FrankenPHP worker never
 *  describes a request with the one before it.
 */
final class LoggedRequest implements EventSubscriberInterface, ResetInterface
{
    private ?Request $request = null;

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['start', 8192],
            KernelEvents::TERMINATE => ['reset', -8192]
        ];
    }

    /**
     * Keeps the main request.
     */
    public function start(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->request = $event->getRequest();
        }
    }

    /**
     * The main request being handled, null outside a request.
     */
    public function get(): ?Request
    {
        return $this->request;
    }

    /**
     * Forgets the request.
     */
    public function reset(): void
    {
        $this->request = null;
    }
}
