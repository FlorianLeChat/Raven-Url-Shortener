<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

/**
 * What a client learns of the effects of a tool (`annotations` of the protocol), to choose when to ask its user first.
 *
 * @see https://modelcontextprotocol.io/specification/2026-07-28/server/tools
 *
 * @author Claude
 */
final readonly class McpHints
{
    /**
     * @param bool $isReadOnly Whether the tool changes nothing.
     * @param bool $isDestructive Whether the tool may lose something for good.
     * @param bool $isIdempotent Whether calling the tool again with the same arguments changes nothing more.
     * @param bool $isOpenWorld Whether the tool reaches something outside the instance, such as a website or a mailbox.
     *
     * @author Claude
     */
    private function __construct(
        private bool $isReadOnly,
        private bool $isDestructive,
        private bool $isIdempotent,
        private bool $isOpenWorld
    ) {
    }

    /**
     * Hints of a tool that only reads the instance.
     *
     * @author Claude
     */
    public static function reading(): self
    {
        return new self(true, false, true, false);
    }

    /**
     * Hints of a tool that writes.
     *
     * @author Claude
     */
    public static function writing(
        bool $isDestructive = false,
        bool $isIdempotent = false,
        bool $isOpenWorld = false
    ): self {
        return new self(false, $isDestructive, $isIdempotent, $isOpenWorld);
    }

    /**
     * Describes the hints as `tools/list` answers them.
     *
     * @return array<string, bool>
     *
     * @author Claude
     */
    public function describe(): array
    {
        return [
            'readOnlyHint' => $this->isReadOnly,
            'destructiveHint' => $this->isDestructive,
            'idempotentHint' => $this->isIdempotent,
            'openWorldHint' => $this->isOpenWorld
        ];
    }
}
