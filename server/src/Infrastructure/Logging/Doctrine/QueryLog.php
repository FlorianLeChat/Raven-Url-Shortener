<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging\Doctrine;

use Closure;
use Throwable;
use Monolog\Level;
use Monolog\Logger;
use Doctrine\DBAL\Driver\Result;
use Symfony\Component\Stopwatch\Stopwatch;
use App\Infrastructure\Logging\LogSanitizer;

/**
 * Writes the SQL log of the API: each statement at `debug` with its flattened SQL, its sanitized parameters,
 *  its duration and its row count; each failure at `error` with its parameters, whatever the level; the start,
 *  the commit and the rollback of a transaction, the rollback at `warning`.
 * Positional parameters are named after the column they fill or are compared with, so the sanitizer masks
 *  the secrets and the hashes the API stores (`secret`, `password`, `key`) like any other secret of the logs.
 * A successful statement costs nothing when no handler takes `debug` records.
 */
final readonly class QueryLog
{
    /**
     * Columns of `INSERT INTO <table> (<columns>) VALUES`.
     */
    private const string INSERT_PATTERN = '/^\s*INSERT\s+INTO\s+\S+\s*\(([^)]+)\)/i';

    /**
     * A column compared with or assigned a placeholder, at the end of the SQL before the placeholder: `t0.key = `.
     */
    private const string COMPARED_COLUMN_PATTERN = '/([\w"]+)\s*(?:=|<>|!=|<=|>=|<|>)\s*$/';

    /**
     * A positional placeholder.
     */
    private const string PLACEHOLDER_PATTERN = '/\?/';

    /**
     * Characters around a quoted column name.
     */
    private const string QUOTES = " \"";

    public function __construct(private Logger $logger)
    {
    }

    /**
     * Names of the columns the positional parameters of the statement fill, in order, null for a placeholder
     *  that names no column (`LIMIT ?`, `IN (?, ?)`): the columns of an `INSERT`, or the column compared with
     *  or assigned each placeholder.
     *
     * @return array<int, string|null>
     */
    private static function getColumns(string $sql): array
    {
        if (preg_match(self::INSERT_PATTERN, $sql, $matches) === 1) {
            $columns = explode(',', $matches[1]);

            return array_map(static fn (string $column): string => trim($column, self::QUOTES), $columns);
        }

        $columns = [];
        preg_match_all(self::PLACEHOLDER_PATTERN, $sql, $placeholders, PREG_OFFSET_CAPTURE);

        foreach ($placeholders[0] as [, $offset]) {
            $isNamed = preg_match(self::COMPARED_COLUMN_PATTERN, substr($sql, 0, $offset), $matches) === 1;
            $columns[] = $isNamed ? trim($matches[1], self::QUOTES) : null;
        }

        return $columns;
    }

    /**
     * Sanitized parameters of the statement, the positional ones named after their column when known.
     *
     * @param array<int|string, mixed> $params
     * @return array<int|string, mixed>
     */
    private static function describeParams(string $sql, array $params): array
    {
        $columns = self::getColumns($sql);
        $named = [];

        foreach ($params as $position => $value) {
            $column = is_int($position) ? ($columns[$position - 1] ?? null) : null;
            $isFree = $column !== null && !array_key_exists($column, $named);
            $named[$isFree ? $column : $position] = $value;
        }

        return (array) LogSanitizer::value($named);
    }

    /**
     * Runs the statement, then logs it; logs its failure and throws it again.
     *
     * @template T
     * @param array<int|string, mixed> $params
     * @param Closure(): T $operation
     * @return T
     * @throws Throwable The failure of the statement, unchanged.
     */
    public function measure(string $sql, array $params, Closure $operation): mixed
    {
        $timer = new Stopwatch(true)->start('sql');

        try {
            $result = $operation();
        } catch (Throwable $exception) {
            $this->logger->error('SQL statement failed', [
                'sql' => LogSanitizer::text($sql),
                'params' => self::describeParams($sql, $params),
                'error' => LogSanitizer::text($exception->getMessage()),
                'duration_ms' => $timer->getDuration()
            ]);

            throw $exception;
        }

        if ($this->logger->isHandling(Level::Debug)) {
            $this->logger->debug('SQL statement', [
                'sql' => LogSanitizer::text($sql),
                'params' => self::describeParams($sql, $params),
                'duration_ms' => $timer->getDuration(),
                'rows' => $result instanceof Result ? $result->rowCount() : $result
            ]);
        }

        return $result;
    }

    /**
     * Logs a step of a transaction: `begin` and `commit` at `debug`, `rollback` at `warning`.
     */
    public function transaction(string $step): void
    {
        $this->logger->log($step === 'rollback' ? Level::Warning : Level::Debug, 'SQL transaction: {step}', [
            'step' => $step
        ]);
    }
}
