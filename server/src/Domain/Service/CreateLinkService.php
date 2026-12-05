<?php

declare(strict_types=1);

namespace App\Domain\Service;

use Random\Randomizer;
use App\Domain\Entity\Link;
use Random\RandomException;
use App\Domain\Factory\LinkFactory;
use App\Domain\ValueObject\LinkOptions;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\Factory\LinkApiKeyFactory;
use App\Action\Request\CreateLinkRequest;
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
     * Characters of a random slug.
     */
    private const string SLUG_CHARACTERS = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /**
     * Length of a random slug: 62^8 slugs, so a draw almost never meets a slug in use.
     */
    private const int SLUG_LENGTH = 8;

    /**
     * Slugs drawn at most while the drawn one is in use, before checkSlug() refuses the last one.
     */
    private const int SLUG_DRAWS = 5;

    /**
     * Draws a random slug of SLUG_LENGTH letters and digits, again while it is in use, SLUG_DRAWS times at most.
     * @throws RandomException
     */
    private function createRandomSlug(): string
    {
        $randomizer = new Randomizer();
        $draws = 0;

        do {
            $slug = $randomizer->getBytesFromString(self::SLUG_CHARACTERS, self::SLUG_LENGTH);
            $draws++;
        } while ($draws < self::SLUG_DRAWS && $this->repository->count(['slug' => $slug]) > 0);

        return $slug;
    }

    /**
     * Creates, validates and saves the link with the `options` of the request body (see LinkOptions),
     *  with an API key when `options.apiManagement` is set, and a webhook or an MQTT broker when
     *  `options.webhookUrl` or `options.mqttUrl` is also given.
     * The slug is random when none is given. An access key granting `trusted_links` marks the link as trusted.
     * @throws RandomException|UniqueConstraintViolationException|ORMException
     */
    public function createLink(Request $request, CreateLinkRequest $input): Link
    {
        $slug = $input->slug ?? $this->createRandomSlug();
        $options = LinkOptions::fromInput($input->options, $this->translator);

        $link = LinkFactory::create($input->url, $slug, $options);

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
