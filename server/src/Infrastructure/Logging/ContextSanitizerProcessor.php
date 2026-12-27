<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Throwable;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Monolog\Attribute\AsMonologProcessor;

/**
 * Passes every entry of the context of a record through LogSanitizer::value(), with its key, on every channel: a caller
 *  can hand a raw value to the logger and it still reaches the file masked. It runs before the handlers, so the
 *  placeholders of the message are replaced with sanitized values. A Throwable is left as it is, for LogLineFormatter
 *  to describe it, its message masked. The administrator chooses how much personal data it masks (see LogPrivacy).
 * A request or response body still goes through LogSanitizer::body(), which decodes JSON before sanitizing it.
 *
 * @author Claude
 */
#[AsMonologProcessor]
final readonly class ContextSanitizerProcessor implements ProcessorInterface
{
    public function __construct(private LoggedRequest $loggedRequest)
    {
    }

    /**
     * Returns the record with its context sanitized.
     *
     * @author Claude
     */
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = [];
        $masking = LogPrivacy::fromRequest($this->loggedRequest->get())->logMasking;

        foreach ($record->context as $key => $value) {
            $context[$key] = $value instanceof Throwable ? $value : LogSanitizer::value($value, $key, $masking);
        }

        return $record->with(context: $context);
    }
}
