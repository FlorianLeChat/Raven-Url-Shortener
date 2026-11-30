<?php

namespace App\Domain\Service;

use App\Kernel;
use App\Domain\Entity\Link;
use Random\RandomException;
use App\Domain\Factory\LinkFactory;
use App\Domain\ValueObject\LinkOptions;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\Factory\LinkApiKeyFactory;
use App\Domain\Factory\LinkWebhookFactory;
use App\Domain\Factory\LinkMqttBrokerFactory;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Service\Abstract\BaseLinkService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Creates a shortened link from the request body.
 */
final class CreateLinkService extends BaseLinkService
{
    /**
     * Generates a random alphanumeric slug of 5 to 20 characters.
     * @throws RandomException
     */
    private function createRandomSlug(): string
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $slug = '';
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

        for ($i = 0; $i < random_int(5, 20); $i++) {
            $slug .= $characters[random_int(0, strlen($characters) - 1)];
        }

        return $slug;
    }

    /**
     * Creates, validates and saves the link with the `options` of the request body (see LinkOptions),
     *  with an API key when `options.apiManagement` is set, and a webhook or an MQTT broker when
     *  `options.webhookUrl` or `options.mqttUrl` is also given.
     * The slug is random when none is given. An access key granting `trusted_links` marks the link as trusted.
     * @throws RandomException|UniqueConstraintViolationException|ORMException
     */
    public function createLink(Request $request): Link
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $payload = $request->getPayload();

        $url = $payload->getString('url');
        $slug = $payload->getString('slug', $this->createRandomSlug());
        $options = LinkOptions::fromRequest($request, $this->translator);

        $link = LinkFactory::create($url, $slug, $options);

        $this->applyAccessKeyTrust($request, $link);

        if ($options->apiManagement) {
            $link->apiKey = LinkApiKeyFactory::create($link);
        }

        LinkWebhookFactory::apply($link, $options);
        LinkMqttBrokerFactory::apply($link, $options->mqtt);

        $this->validateLink($link);
        $this->checkUrl($link->url);
        $this->checkSlug($link->slug);
        $this->checkEventDestinations($link);

        $this->repository->save($link, true);

        return $link;
    }
}
