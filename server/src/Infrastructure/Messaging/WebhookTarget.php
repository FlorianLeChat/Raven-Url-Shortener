<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Enum\WebhookFormat;

/**
 * Endpoint a webhook request goes to: the webhook of a link, or the one of the operator (see OperatorWebhookSettings).
 * Its URL and secret are copied when the event is queued: the link and its webhook may be deleted
 *  before the request runs.
 */
final readonly class WebhookTarget
{
    /**
     * @param Uuid|null $webhookId Webhook of the link whose failures are counted, null for the operator one.
     * @param int $failures Failures in a row of the webhook when the event was queued.
     * @param WebhookFormat $format Body the endpoint expects.
     * @param string|null $locale Language of the messages of a service, null for the default one of the API.
     */
    public function __construct(
        public string $url,
        public string $secret,
        public ?Uuid $webhookId = null,
        public int $failures = 0,
        public WebhookFormat $format = WebhookFormat::Generic,
        public ?string $locale = null
    ) {
    }

    /**
     * Reads a target from the queue. One queued by a version of the API older than the formats holds neither its format
     *  nor its language, which take the default values of the constructor.
     *
     * @param array{
     *     url: string,
     *     secret: string,
     *     webhookId: Uuid|null,
     *     failures: int,
     *     format?: WebhookFormat,
     *     locale?: string|null
     * } $data
     *
     * @author Claude
     */
    public function __unserialize(array $data): void
    {
        $this->__construct(...$data);
    }

    /**
     * Copies the endpoint of the webhook of a link.
     */
    public static function fromWebhook(LinkWebhook $webhook): self
    {
        return new self(
            $webhook->url,
            $webhook->secret,
            $webhook->id,
            $webhook->failures,
            $webhook->format,
            $webhook->locale
        );
    }

    /**
     * Tells whether the endpoint is the operator one: it may sit on the private network, such as a Node-RED
     *  instance next to the API, and its requests are not limited.
     */
    public function isOperator(): bool
    {
        return $this->webhookId === null;
    }

    /**
     * Hash of the endpoint, the same for every webhook pointing at it: the port, the query, the case of the host, the
     *  encoding of the path and its last slash are left out, since they often lead to the same place. Hashed, since the
     *  path may carry a token.
     *
     * @author Claude
     */
    public function getEndpointKey(): string
    {
        $path = rawurldecode((string) parse_url($this->url, PHP_URL_PATH));

        return hash('sha256', strtolower($this->getHost()) . rtrim($path, '/'));
    }

    /**
     * Host of the endpoint, the only part of its URL the logs show: its path or query may carry a token.
     */
    public function getHost(): string
    {
        return (string) parse_url($this->url, PHP_URL_HOST);
    }
}
