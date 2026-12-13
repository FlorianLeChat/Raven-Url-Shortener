<?php

declare(strict_types=1);

namespace App\Domain\Instance\Service;

use DateTimeImmutable;
use App\Domain\Shared\Caller;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Instance\Exception\MqttDisabled;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Instance\Exception\WebhooksDisabled;
use App\Domain\Instance\Exception\LinkCreationDisabled;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Reads and changes the features of the instance, and refuses a request using a closed one. The administrator
 *  goes through every closed feature, so they can still create a link or set a destination while the others cannot.
 *
 * @author Claude
 */
final readonly class InstanceSettingsService
{
    public function __construct(
        private InstanceSettingsRepository $repository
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
     * Opens or closes the features given, keeps the others, and saves the settings.
     *
     * @param bool|null $linkCreation Whether links can be created, null to keep the current value.
     * @param bool|null $webhooks Whether links can have a webhook, null to keep the current value.
     * @param bool|null $mqtt Whether links can have an MQTT broker, null to keep the current value.
     *
     * @author Claude
     */
    public function updateSettings(?bool $linkCreation, ?bool $webhooks, ?bool $mqtt): InstanceSettings
    {
        $settings = $this->repository->get();
        $settings->linkCreation = $linkCreation ?? $settings->linkCreation;
        $settings->webhooks = $webhooks ?? $settings->webhooks;
        $settings->mqtt = $mqtt ?? $settings->mqtt;
        $settings->updatedAt = new DateTimeImmutable();

        $this->repository->save($settings);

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
     * Refuses options giving a link a webhook or an MQTT broker address while that destination is closed, except
     *  to the administrator. Options removing a destination, or leaving its address out, are always accepted: an owner
     *  can still drop a destination that receives nothing.
     *
     * @throws WebhooksDisabled|MqttDisabled
     *
     * @author Claude
     */
    public function ensureDestinations(Caller $caller, LinkOptions $options): void
    {
        $isSettingWebhook = $options->webhookUrl !== null && $options->webhookUrl !== '';
        $isSettingBroker = $options->mqtt->url !== null && $options->mqtt->url !== '';

        if ($isSettingWebhook) {
            $this->ensureWebhooks($caller);
        }

        if ($isSettingBroker) {
            $this->ensureMqtt($caller);
        }
    }
}
