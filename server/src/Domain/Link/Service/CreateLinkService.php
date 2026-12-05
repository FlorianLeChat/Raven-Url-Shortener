<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use Random\RandomException;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Factory\LinkFactory;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Link\ValueObject\OptionsInput;
use App\Domain\Link\Factory\LinkApiKeyFactory;
use App\Domain\Link\Factory\LinkWebhookFactory;
use App\Domain\Link\Factory\LinkMqttBrokerFactory;
use App\Domain\AccessKey\Enum\AccessKeyCapability;

/**
 * Creates a shortened link from the request body.
 */
final readonly class CreateLinkService
{
    public function __construct(
        private LinkFactory $factory,
        private LinkRepository $repository,
        private LinkCheck $linkCheck,
        private SlugAvailability $slugAvailability,
        private DestinationCheck $destinationCheck,
        private SlugGenerator $slugGenerator
    ) {
    }

    /**
     * Creates, validates and saves the link with the `options` of the request body (see LinkOptions),
     *  with an API key when `options.apiManagement` is set, and a webhook or an MQTT broker when
     *  `options.webhookUrl` or `options.mqttUrl` is also given.
     * The slug is random when none is given. An access key granting `trusted_links` marks the link as trusted.
     * @param OptionsInput $optionsInput The `options` object of the request body.
     * @throws RandomException
     */
    public function createLink(Caller $caller, string $url, ?string $slug, OptionsInput $optionsInput): Link
    {
        $slug ??= $this->slugGenerator->generate();
        $options = LinkOptions::fromInput($optionsInput);

        $link = $this->factory->create($url, $slug, $options);

        if ($caller->hasCapability(AccessKeyCapability::TrustedLinks)) {
            $link->trusted = true;
        }

        if ($options->apiManagement) {
            $link->apiKey = LinkApiKeyFactory::create($link);
        }

        LinkWebhookFactory::apply($link, $options);
        LinkMqttBrokerFactory::apply($link, $options->mqtt);

        $this->linkCheck->check($link);
        $this->slugAvailability->ensureAvailable($link->slug);
        $this->destinationCheck->check($link);

        $this->repository->save($link);

        return $link;
    }
}
