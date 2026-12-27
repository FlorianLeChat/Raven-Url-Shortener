<?php

declare(strict_types=1);

namespace App\Domain\Instance\Service;

use DateTimeImmutable;
use Random\RandomException;
use App\Domain\Shared\Caller;
use App\Domain\Shared\Message;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Instance\Exception\McpDisabled;
use App\Domain\Instance\Exception\MqttDisabled;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Instance\Exception\WebhooksDisabled;
use App\Domain\Instance\Exception\ExpirationDisabled;
use App\Domain\Instance\Exception\LinkCreationDisabled;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Domain\Instance\ValueObject\InstanceSettingsUpdate;

/**
 * Reads and changes the settings of the instance, and refuses a request using a closed feature. The administrator
 *  goes through every closed feature but the MCP server, so they can still create a link or set a destination while the
 *  others cannot.
 *
 * @author Claude
 */
final readonly class InstanceSettingsService
{
    public function __construct(
        private InstanceSettingsRepository $repository,
        private LinkRepository $linkRepository,
        private SafeBrowsingKeyCheck $safeBrowsingKeyCheck
    ) {
    }

    /**
     * Reads the settings of the instance.
     *
     * @author Claude
     */
    public function getSettings(): InstanceSettings
    {
        return $this->repository->get();
    }

    /**
     * Applies the changes of the administrator, keeps the other settings, and saves them (see
     *  InstanceSettings::apply()), once Google accepted a new Safe Browsing key. New rules of the reports then lock or
     *  release the links that hold some.
     *
     * @throws ValidationFailed
     * @throws RandomException
     *
     * @author Claude
     */
    public function updateSettings(InstanceSettingsUpdate $update): InstanceSettings
    {
        $this->safeBrowsingKeyCheck->check($update);

        $settings = $this->repository->get();
        $settings->apply($update);
        $settings->updatedAt = new DateTimeImmutable();

        $this->repository->save($settings);

        if ($update->reports !== null) {
            $this->linkRepository->updateReported();
        }

        return $settings;
    }

    /**
     * Refuses the creation of a link while it is closed, except to the administrator.
     *
     * @throws LinkCreationDisabled
     *
     * @author Claude
     */
    public function ensureLinkCreation(Caller $caller): void
    {
        if (!$caller->isAdmin && !$this->repository->get()->linkCreation) {
            throw new LinkCreationDisabled();
        }
    }

    /**
     * Refuses a webhook test while the webhooks are closed, except to the administrator.
     *
     * @throws WebhooksDisabled
     *
     * @author Claude
     */
    public function ensureWebhooks(Caller $caller): void
    {
        if (!$caller->isAdmin && !$this->repository->get()->webhooks) {
            throw new WebhooksDisabled();
        }
    }

    /**
     * Refuses an MQTT broker test while the brokers are closed, except to the administrator.
     *
     * @throws MqttDisabled
     *
     * @author Claude
     */
    public function ensureMqtt(Caller $caller): void
    {
        if (!$caller->isAdmin && !$this->repository->get()->mqtt) {
            throw new MqttDisabled();
        }
    }

    /**
     * Refuses the messages of the AI assistants while the MCP server is closed, those of the administrator too: closing
     *  it is how they keep an assistant holding their key away.
     *
     * @throws McpDisabled
     *
     * @author Claude
     */
    public function ensureMcp(): void
    {
        if (!$this->repository->get()->website->mcp->enabled) {
            throw new McpDisabled();
        }
    }

    /**
     * Refuses to give a link an expiration date while the expiration is closed, or one further than the administrator
     *  allows (see LinkSettings::$expirationDays), except to the administrator. Removing a date stays possible, and the
     *  links that hold one still expire.
     *
     * @throws ExpirationDisabled
     * @throws ValidationFailed When the date is too far.
     *
     * @author Claude
     */
    public function ensureExpiration(Caller $caller, ?DateTimeImmutable $expiresAt): void
    {
        if ($expiresAt === null || $caller->isAdmin) {
            return;
        }

        $links = $this->repository->get()->links;

        if (!$links->expiration) {
            throw new ExpirationDisabled();
        }

        if ($expiresAt->getTimestamp() > time() + $links->expirationDays * 86_400) {
            $message = new Message('expiration_too_far', ['%days%' => $links->expirationDays], 'instance');

            throw ValidationFailed::single('expiresAt', 'NOT_IN_RANGE_ERROR', $expiresAt, $message);
        }
    }

    /**
     * Refuses options giving a link a webhook, a webhook format or an MQTT broker address while that destination is
     *  closed, except to the administrator. Options removing a destination, or leaving its address out, are always
     *  accepted: an owner can still drop a destination that receives nothing.
     *
     * @throws WebhooksDisabled|MqttDisabled
     *
     * @author Claude
     */
    public function ensureDestinations(Caller $caller, LinkOptions $options): void
    {
        $hasWebhookOption = $options->webhookUrl !== null || $options->webhookFormat !== null;
        $isSettingWebhook = $hasWebhookOption && $options->webhookUrl !== '';
        $isSettingBroker = $options->mqtt->url !== null && $options->mqtt->url !== '';

        if ($isSettingWebhook) {
            $this->ensureWebhooks($caller);
        }

        if ($isSettingBroker) {
            $this->ensureMqtt($caller);
        }
    }
}
