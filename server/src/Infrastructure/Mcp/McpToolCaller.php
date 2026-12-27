<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use stdClass;
use Exception;
use Psr\Cache\InvalidArgumentException;
use App\Infrastructure\Logging\ToolCall;
use App\Infrastructure\ShortLinkAddress;
use App\Domain\Instance\Enum\AssistantTool;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Runs a tool through the action of the API it names, in a sub-request (see McpRequestFactory): an assistant meets the
 *  same keys, CAPTCHA, quotas and validation as any other client, and reads the same bodies and errors.
 *
 * @author Claude
 */
final readonly class McpToolCaller
{
    public function __construct(
        private ShortLinkAddress $address,
        private HttpKernelInterface $kernel,
        private McpLinkBatch $batch,
        private McpKeyGuard $keyGuard,
        private McpRequestFactory $requests
    ) {
    }

    /**
     * Adds its short address to each link of the body, the one a search result, a report or a trust request names
     *  included, when the website has one.
     *
     * @author Claude
     */
    private function addAddresses(stdClass $body): void
    {
        $items = $body->items ?? null;

        foreach (is_array($items) ? $items : [$body] as $item) {
            $link = $item instanceof stdClass ? $item->link ?? $item : null;
            $slug = $link instanceof stdClass ? $link->slug ?? null : null;
            $address = is_string($slug) ? $this->address->build($slug) : '';

            if ($link instanceof stdClass && $address !== '') {
                $link->shortUrl = $address;
            }
        }
    }

    /**
     * Answers a text the assistant reads.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function createResult(string $text, bool $isError = false): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }

    /**
     * Answers a body, as an object and as text.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function createBodyResult(stdClass $body, bool $isError = false): array
    {
        $this->addAddresses($body);

        $text = (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return self::createResult($text, $isError) + ['structuredContent' => $body];
    }

    /**
     * Answers the response of the action: the body of the API, or its error for the assistant to correct its call. A
     *  body that is a list goes under `items`, since the protocol wants an object, and an image is shown as one.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function readResponse(Response $response): array
    {
        $content = (string) $response->getContent();

        if (!$response->isSuccessful()) {
            return self::createResult($content, true);
        }

        $type = $response->headers->get('Content-Type') ?? '';

        if (str_starts_with($type, 'image/')) {
            $image = ['type' => 'image', 'data' => base64_encode($content), 'mimeType' => $type];

            return ['content' => [$image], 'isError' => false];
        }

        $decoded = json_decode($content);
        $body = is_array($decoded) ? (object) ['items' => $decoded] : $decoded;

        return $body instanceof stdClass ? $this->createBodyResult($body) : self::createResult('Done.');
    }

    /**
     * Calls the tool and answers its result.
     *
     * @param array<array-key, mixed> $arguments
     * @return array<string, mixed>
     * @throws InvalidArgumentException When the cache refuses the key, which never happens with a hash.
     * @throws Exception
     *
     * @author Claude
     */
    public function call(Request $request, McpTool $tool, array $arguments): array
    {
        $isBatch = $tool->name === AssistantTool::CreateLinks;
        $problem = $tool->findProblem($arguments)
            ?? ($isBatch ? $this->batch->findProblem($arguments) : null)
            ?? $this->keyGuard->findProblem($request, $tool, $arguments);

        if ($problem !== null) {
            ToolCall::record($request, $tool->name, Response::HTTP_BAD_REQUEST);

            return self::createResult($problem, true);
        }

        if ($isBatch) {
            $body = $this->batch->create($request, $tool, $arguments);

            return $this->createBodyResult($body, $body->created === 0);
        }

        $toolRequest = $this->requests->create($request, $tool, $arguments);
        $response = $this->kernel->handle($toolRequest, HttpKernelInterface::SUB_REQUEST);
        ToolCall::record($request, $tool->name, $response->getStatusCode());

        return $this->readResponse($response);
    }
}
