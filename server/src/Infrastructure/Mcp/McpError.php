<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refusal of a message of the Model Context Protocol, answered as a JSON-RPC error. A tool the API refuses is no such
 *  error: its result says so, for the assistant to correct its call (see McpToolCaller).
 *
 * @author Claude
 */
final class McpError extends RuntimeException
{
    public const int PARSE_ERROR = -32700;
    public const int INVALID_REQUEST = -32600;
    public const int METHOD_NOT_FOUND = -32601;
    public const int INVALID_PARAMS = -32602;
    public const int HEADER_MISMATCH = -32020;
    public const int UNSUPPORTED_VERSION = -32022;

    /**
     * @param int $errorCode Code of the JSON-RPC error, one of the constants.
     * @param int|string|null $id Identifier of the refused request, null when it could not be read.
     * @param int $status HTTP status of the response.
     * @param array<string, mixed> $data Details of the error, empty for none.
     *
     * @author Claude
     */
    public function __construct(
        public readonly int $errorCode,
        string $message,
        public readonly int|string|null $id = null,
        public readonly int $status = Response::HTTP_BAD_REQUEST,
        public readonly array $data = []
    ) {
        parent::__construct($message);
    }
}
