<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Domain\Instance\Enum\AssistantTool;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AssistantToolScope;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Tells which tools a connection may use: those the settings open (see McpSettings), within the limit of its access key
 *  (see AssistantToolScope).
 *
 * @author Claude
 */
final readonly class McpAccess
{
    public function __construct(private InstanceSettingsRepository $settings)
    {
    }

    /**
     * Tells whether the connection may call the tool. The route of a tool of the administrator still checks its key.
     *
     * @author Claude
     */
    public function isOpen(Request $request, AssistantTool $tool): bool
    {
        return $this->settings->get()->website->mcp->allows($tool) && AssistantToolScope::allows($request, $tool);
    }

    /**
     * Tells whether the tool is listed: open, and for one of the administrator, to a connection sending their key, since
     *  the others could not call it.
     *
     * @author Claude
     */
    public function isListed(Request $request, AssistantTool $tool): bool
    {
        $isAdmin = $request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN);

        return $this->isOpen($request, $tool) && ($isAdmin || !$tool->isAdministrator());
    }
}
