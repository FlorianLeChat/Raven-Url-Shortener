<?php

declare(strict_types=1);

namespace App\Domain\Link\Enum;

/**
 * Body a webhook receives: the event of Raven in JSON (`generic`), or a message in the format of a service. Each
 *  service has its own address, which a link creator must give: most services answer the verification without any proof that
 *  its caller owns the endpoint, so the address itself, which holds a secret of the service, stands for that proof.
 *
 * @author Claude
 */
enum WebhookFormat: string
{
    case Generic = 'generic';
    case Discord = 'discord';
    case Slack = 'slack';
    case Teams = 'teams';
    case Mattermost = 'mattermost';
    case Ntfy = 'ntfy';

    /**
     * Name of the service, the same in every language.
     *
     * @author Claude
     */
    public function label(): string
    {
        return match ($this) {
            self::Teams => 'Microsoft Teams',
            self::Ntfy => 'ntfy',
            default => $this->name
        };
    }

    /**
     * Pattern of the host and path of the addresses of the service. Mattermost and ntfy may be hosted anywhere, so only
     *  their path is known.
     *
     * @author Claude
     */
    private function pattern(): string
    {
        return match ($this) {
            self::Generic => '#^#',
            self::Discord => '#^((canary|ptb)\.)?discord(app)?\.com/api/(v\d+/)?webhooks/\d+/[\w-]+$#D',
            self::Slack => '#^hooks\.slack(-gov)?\.com/services/\w+/\w+/\w+$#D',
            self::Teams => '#^[\w.-]+\.(logic\.azure|api\.powerplatform)\.com/.#',
            self::Mattermost => '#^[^/]+(/.+)?/hooks/[a-z0-9]{26}$#D',
            self::Ntfy => '#^[^/]+/[\w-]{1,64}$#D'
        };
    }

    /**
     * Tells whether the URL has the shape of an address of the service.
     *
     * @author Claude
     */
    public function accepts(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return preg_match($this->pattern(), $host . parse_url($url, PHP_URL_PATH)) === 1;
    }
}
