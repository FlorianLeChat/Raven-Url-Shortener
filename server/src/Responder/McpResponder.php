<?php

declare(strict_types=1);

namespace App\Responder;

use App\Infrastructure\Mcp\McpError;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the JSON-RPC responses of the Model Context Protocol endpoint.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 *
 * @author Claude
 */
final readonly class McpResponder
{
    /**
     * Answers the result of a request.
     *
     * @param array<string, mixed> $result
     *
     * @author Claude
     */
    public function result(int|string|null $id, array $result): JsonResponse
    {
        return new JsonResponse(['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) $result]);
    }

    /**
     * Accepts a notification, which gets no answer.
     *
     * @author Claude
     */
    public function accepted(): Response
    {
        return new Response(status: Response::HTTP_ACCEPTED);
    }

    /**
     * Answers the refusal of a message, without identifier when it could not be read.
     *
     * @author Claude
     */
    public function error(McpError $error): JsonResponse
    {
        $body = ['jsonrpc' => '2.0'];

        if ($error->id !== null) {
            $body['id'] = $error->id;
        }

        $body['error'] = ['code' => $error->errorCode, 'message' => $error->getMessage()];

        if ($error->data !== []) {
            $body['error']['data'] = $error->data;
        }

        return new JsonResponse($body, $error->status);
    }
}
