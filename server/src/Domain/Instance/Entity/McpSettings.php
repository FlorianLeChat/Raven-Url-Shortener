<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Instance\Enum\AssistantTool;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the AI assistants may do through the MCP server: whether it answers, the tools it opens, and whether an assistant,
 *  which cannot solve a CAPTCHA, creates links without one. A new instance opens the tools of the links and keeps
 *  those of the administrator closed: a text an assistant reads, such as the reason of a report, may trick it into
 *  calling them.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class McpSettings
{
    /**
     * Tools open on a new instance.
     *
     * @author Claude
     */
    public const array DEFAULT_TOOLS = [
        AssistantTool::CreateLink->value,
        AssistantTool::CheckSlug->value,
        AssistantTool::ReportLink->value,
        AssistantTool::GetLink->value,
        AssistantTool::ListLinks->value,
        AssistantTool::GetLinkStatistics->value,
        AssistantTool::UpdateLink->value,
        AssistantTool::SetLinkState->value,
        AssistantTool::RotateKey->value,
        AssistantTool::DeleteLink->value,
        AssistantTool::CreateLinks->value,
        AssistantTool::InspectLink->value,
        AssistantTool::GetQrCode->value,
        AssistantTool::GetManagementKey->value,
        AssistantTool::CompareStatistics->value,
        AssistantTool::AttachLink->value,
        AssistantTool::DetachLink->value,
        AssistantTool::RegenerateSlug->value,
        AssistantTool::RegenerateId->value,
        AssistantTool::RequestTrust->value,
        AssistantTool::TestWebhook->value,
        AssistantTool::TestMqtt->value
    ];

    /**
     * Whether the MCP server answers. Off, it refuses everyone, the administrator included.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $enabled = true;

    /**
     * Names of the open tools (see AssistantTool).
     *
     * @var string[]
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\All([new Assert\Choice(callback: [AssistantTool::class, 'values'])])]
    public array $tools = self::DEFAULT_TOOLS;

    /**
     * Whether an assistant only reads. On, the tools that write are closed, whatever `tools` holds, and open again once
     *  it is off.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $readOnly = false;

    /**
     * Whether an assistant creates links without the CAPTCHA, up to `dailyLinks`. Off, it needs an access key granting
     *  `captcha_bypass` while the CAPTCHA is on.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $captchaFree = false;

    /**
     * Links a client creates in 24 hours without the CAPTCHA. They count among those of LinkQuotaSettings too.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 3])]
    #[Assert\Range(min: 1, max: LinkQuotaSettings::MAX_QUOTA)]
    public int $dailyLinks = 3;

    /**
     * Tells whether an assistant may call the tool.
     *
     * @author Claude
     */
    public function allows(AssistantTool $tool): bool
    {
        $isClosedByMode = $this->readOnly && !$tool->isReadOnly();

        return $this->enabled && !$isClosedByMode && in_array($tool->value, $this->tools, true);
    }
}
