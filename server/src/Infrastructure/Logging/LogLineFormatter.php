<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Throwable;
use Monolog\Formatter\LineFormatter;

/**
 * Writes a record on the line of the log file. An exception keeps its class, its code and its place, and its message
 *  goes through LogSanitizer::text() like the rest of the context: a mail server quotes the address it refused, for
 *  example. The exceptions it holds are described the same way.
 *
 * @author Claude
 */
final class LogLineFormatter extends LineFormatter
{
    /**
     * @param string $format Line of a record, which `docker/configuration/config.alloy` parses.
     *
     * @author Claude
     */
    public function __construct(private readonly LoggedRequest $loggedRequest, string $format, string $dateFormat)
    {
        parent::__construct($format, $dateFormat, true, true);
    }

    /**
     * Describes an exception and those it holds, their messages masked as the administrator chose (see LogPrivacy).
     *
     * @param int $depth Depth of the exception in the context, up to the limit of Monolog.
     *
     * @author Claude
     */
    protected function normalizeException(Throwable $e, int $depth = 0): string
    {
        $masking = LogPrivacy::fromRequest($this->loggedRequest->get())->logMasking;
        $descriptions = [];

        for ($exception = $e; $exception !== null && $depth <= $this->maxNormalizeDepth; $depth++) {
            $descriptions[] = sprintf(
                '[object] (%s(code: %s): %s at %s:%d)',
                $exception::class,
                $exception->getCode(),
                LogSanitizer::text($exception->getMessage(), $masking),
                strtr($exception->getFile(), DIRECTORY_SEPARATOR, '/'),
                $exception->getLine()
            );
            $exception = $exception->getPrevious();
        }

        return implode("\n[previous exception] ", $descriptions);
    }
}
