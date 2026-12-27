<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Instance\Enum\AssistantTool;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Security\CachedAccessKey;

/**
 * Tools the access keys of a connection leave to an AI assistant, kept in the attributes of the request. A connection may
 *  carry two of them, an administrator one and another in `X-RVN-Api-Key`: a tool must then be open to both.
 *
 * @author Claude
 */
final class AssistantToolScope
{
    private const string ATTRIBUTE = '_assistant_tools';

    /**
     * Applies the limit of an access key, if it has one.
     *
     * @author Claude
     */
    public static function restrict(Request $request, CachedAccessKey $accessKey): void
    {
        $tools = $accessKey->assistantTools;

        if ($tools === []) {
            return;
        }

        $current = $request->attributes->get(self::ATTRIBUTE);
        $isShared = static fn (string $tool): bool => !is_array($current) || in_array($tool, $current, true);
        $request->attributes->set(self::ATTRIBUTE, array_filter($tools, $isShared));
    }

    /**
     * Tells whether the access keys of the request leave the tool open.
     *
     * @author Claude
     */
    public static function allows(Request $request, AssistantTool $tool): bool
    {
        $tools = $request->attributes->get(self::ATTRIBUTE);

        return !is_array($tools) || in_array($tool->value, $tools, true);
    }
}
