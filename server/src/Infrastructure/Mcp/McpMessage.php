<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use JsonException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Message a client of the Model Context Protocol sends: a request, or a notification when it has no identifier.
 * The protocol has two eras. Since `2026-07-28`, each request names its version and its client in `params._meta`, and
 *  repeats its version, its method and its tool or prompt in headers. The versions before open with an `initialize` request; the
 *  API keeps no session for them, which these versions allow.
 *
 * @see https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning
 *
 * @author Claude
 */
final readonly class McpMessage
{
    /**
     * Version whose requests describe themselves.
     *
     * @author Claude
     */
    public const string MODERN_VERSION = '2026-07-28';

    /**
     * Versions opening with `initialize`, the most recent first.
     *
     * @author Claude
     */
    public const array LEGACY_VERSIONS = ['2025-11-25', '2025-06-18'];

    private const string VERSION_KEY = 'io.modelcontextprotocol/protocolVersion';
    private const string CAPABILITIES_KEY = 'io.modelcontextprotocol/clientCapabilities';

    /**
     * Header value a client encodes, when its text does not fit a header.
     *
     * @author Claude
     */
    private const string ENCODED_HEADER_PATTERN = '/^=\?base64\?(.*)\?=$/D';

    /**
     * @param int|string|null $id Identifier of the request, null for a notification.
     * @param array<array-key, mixed> $params
     *
     * @author Claude
     */
    private function __construct(
        public int|string|null $id,
        public string $method,
        public array $params,
        public bool $isModern
    ) {
    }

    /**
     * Reads the message of the body, and checks the headers and the metadata its version requires.
     * @throws McpError When the body holds no valid message, or when the API does not speak its version.
     *
     * @author Claude
     */
    public static function fromRequest(Request $request): self
    {
        try {
            $body = json_decode($request->getContent(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new McpError(McpError::PARSE_ERROR, 'The body is not valid JSON.');
        }

        $body = is_array($body) ? $body : [];
        $id = $body['id'] ?? null;
        $method = $body['method'] ?? null;
        $params = $body['params'] ?? [];

        $hasValidId = is_int($id) || is_string($id) || !array_key_exists('id', $body);
        $isValid = ($body['jsonrpc'] ?? null) === '2.0' && $hasValidId;

        if (!$isValid || !is_string($method) || !is_array($params)) {
            throw new McpError(McpError::INVALID_REQUEST, 'The body is not a single JSON-RPC 2.0 request.');
        }

        $meta = $params['_meta'] ?? [];
        $meta = is_array($meta) ? $meta : [];
        $version = $meta[self::VERSION_KEY] ?? $request->headers->get('MCP-Protocol-Version');
        $isModern = $version !== null && !in_array($version, self::LEGACY_VERSIONS, true);
        $message = new self(is_int($id) || is_string($id) ? $id : null, $method, $params, $isModern);

        if ($isModern && !$message->isNotification()) {
            $message->checkMetadata($request, $meta, $version);
        }

        return $message;
    }

    /**
     * Tells whether the client expects no answer.
     *
     * @author Claude
     */
    public function isNotification(): bool
    {
        return $this->id === null;
    }

    /**
     * Name of the tool or of the prompt the request asks for, empty when it gives none.
     *
     * @author Claude
     */
    public function getName(): string
    {
        $name = $this->params['name'] ?? null;

        return is_string($name) ? $name : '';
    }

    /**
     * Checks what a request describing itself carries: a version the API speaks, the capabilities of its client, and
     *  headers matching its body.
     * @param array<array-key, mixed> $meta Metadata of the request, `params._meta`.
     * @param mixed $version Version of the metadata, or of the header when they give none.
     * @throws McpError
     *
     * @author Claude
     */
    private function checkMetadata(Request $request, array $meta, mixed $version): void
    {
        if ($version !== self::MODERN_VERSION) {
            throw new McpError(McpError::UNSUPPORTED_VERSION, 'Unsupported protocol version', $this->id, data: [
                'supported' => [self::MODERN_VERSION, ...self::LEGACY_VERSIONS],
                'requested' => $version
            ]);
        }

        if (!isset($meta[self::VERSION_KEY]) || !is_array($meta[self::CAPABILITIES_KEY] ?? null)) {
            $text = sprintf('params._meta must hold "%s" and "%s".', self::VERSION_KEY, self::CAPABILITIES_KEY);

            throw new McpError(McpError::INVALID_PARAMS, $text, $this->id);
        }

        $expected = ['MCP-Protocol-Version' => self::MODERN_VERSION, 'Mcp-Method' => $this->method];

        if (in_array($this->method, ['tools/call', 'prompts/get'], true)) {
            $expected['Mcp-Name'] = $this->getName();
        }

        foreach ($expected as $name => $value) {
            if (self::readHeader($request, $name) !== $value) {
                $text = sprintf('Header mismatch: %s does not match the body.', $name);

                throw new McpError(McpError::HEADER_MISMATCH, $text, $this->id);
            }
        }
    }

    /**
     * Reads a header, decoded when the client had to encode it.
     *
     * @author Claude
     */
    private static function readHeader(Request $request, string $name): string
    {
        $value = $request->headers->get($name) ?? '';

        return preg_match(self::ENCODED_HEADER_PATTERN, $value, $matches) === 1
            ? (string) base64_decode($matches[1], true)
            : $value;
    }
}
