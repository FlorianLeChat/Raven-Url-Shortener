<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Throwable;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Monolog\Attribute\AsMonologProcessor;

/**
 * Passes every entry of the context of a record through LogSanitizer::value(), with its key, on every channel:
 *  a caller can hand a raw value to the logger and it still reaches the file masked. It runs before the handlers,
 *  so the placeholders of the message are replaced with sanitized values. A Throwable is left as it is, for the
 *  formatter to describe it.
 * A request or response body still goes through LogSanitizer::body(), which decodes JSON before sanitizing it.
 *
 * @author Claude
 */
#[AsMonologProcessor]
final class ContextSanitizerProcessor implements ProcessorInterface
{
    /**
     * Returns the record with its context sanitized.
     *
     * @author Claude
     */
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = [];

        foreach ($record->context as $key => $value) {
            $context[$key] = $value instanceof Throwable ? $value : LogSanitizer::value($value, $key);
        }

        return $record->with(context: $context);
    }
}
