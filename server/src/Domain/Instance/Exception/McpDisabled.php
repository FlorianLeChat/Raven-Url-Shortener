<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

/**
 * Refusal of a message sent to the MCP server while the administrator has closed it.
 *
 * @author Claude
 */
final class McpDisabled extends FeatureDisabled
{
    public function __construct()
    {
        parent::__construct('mcp_disabled', translationDomain: 'instance');
    }
}
