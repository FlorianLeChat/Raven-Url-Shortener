<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use App\Domain\Instance\Enum\AssistantTool;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tool an AI assistant called with the request, and the status the API gave it: the MCP server answers 200 even when
 *  the API refuses the call. RequestLogSubscriber writes both on the summary line of the request.
 *
 * @author Claude
 */
final class ToolCall
{
    private const string ATTRIBUTE = '_tool_call';

    /**
     * Records the outcome of the call on the request.
     *
     * @author Claude
     */
    public static function record(Request $request, AssistantTool $tool, int $statusCode): void
    {
        $request->attributes->set(self::ATTRIBUTE, ['tool' => $tool->value, 'tool_status' => $statusCode]);
    }

    /**
     * Name and status of the tool, null when the request called none.
     *
     * @return array{tool: string, tool_status: int}|null
     *
     * @author Claude
     */
    public static function fromRequest(Request $request): ?array
    {
        /** @var array{tool: string, tool_status: int}|null $call */
        $call = $request->attributes->get(self::ATTRIBUTE);

        return $call;
    }
}
