<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Monolog\LogRecord;
use Random\RandomException;
use Monolog\Processor\ProcessorInterface;
use Monolog\Attribute\AsMonologProcessor;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Adds `extra.request_id`, the identifier of the request (see RequestIdentifier), to every record written
 *  during a request, and `extra.run_id` to every record of a console command, such as a scheduled task:
 *  a search on either finds everything one request or one run wrote.
 */
#[AsMonologProcessor]
final class RequestIdProcessor implements ProcessorInterface
{
    /**
     * Identifier of the running console command, null outside a command.
     */
    private ?string $runId = null;

    public function __construct(private readonly LoggedRequest $loggedRequest)
    {
    }

    /**
     * Draws the identifier of a console command when it starts.
     * @throws RandomException When the system has no source of randomness.
     */
    #[AsEventListener(event: ConsoleCommandEvent::class)]
    public function startRun(): void
    {
        $this->runId = RequestIdentifier::generate();
    }

    /**
     * Forgets the identifier once the command ends.
     */
    #[AsEventListener(event: ConsoleTerminateEvent::class, priority: -1024)]
    public function endRun(): void
    {
        $this->runId = null;
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $request = $this->loggedRequest->get();
        $requestId = $request !== null ? RequestIdentifier::fromRequest($request) : null;

        if ($requestId !== null) {
            return $record->with(extra: ['request_id' => $requestId] + $record->extra);
        }

        if ($this->runId !== null) {
            return $record->with(extra: ['run_id' => $this->runId] + $record->extra);
        }

        return $record;
    }
}
