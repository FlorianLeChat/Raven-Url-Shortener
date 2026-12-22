<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\ValueObject\LinkPage;
use App\Domain\Link\ValueObject\WebhookPing;
use App\Domain\Link\ValueObject\ManagedLink;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Domain\Link\ValueObject\ManagementKeyDetails;

/**
 * Builds the responses of the link endpoints, the link described by LinkNormalizer. The responses to the owner of the
 *  link, who sent its API key, and to the administrator also tell when that key expires (see LinkNormalizer).
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 */
final readonly class LinkResponder
{
    /**
     * Answers the new link with a 201 status.
     */
    public function created(Link $link): JsonResponse
    {
        return new JsonResponse(LinkNormalizer::normalize($link, true), Response::HTTP_CREATED);
    }

    /**
     * Answers the link read by anyone, without the expiration date of its API key.
     */
    public function link(Link $link): JsonResponse
    {
        return new JsonResponse(LinkNormalizer::normalize($link), Response::HTTP_OK);
    }

    /**
     * Answers the link changed by its owner or by the administrator.
     *
     * @author Claude
     */
    public function owned(Link $link): JsonResponse
    {
        return new JsonResponse(LinkNormalizer::normalize($link, true), Response::HTTP_OK);
    }

    /**
     * Answers the link read by its owner with its latest trust request, `null` when it has none.
     *
     * @author Claude
     */
    public function managed(ManagedLink $managedLink): JsonResponse
    {
        $trustRequest = $managedLink->trustRequest;
        $body = LinkNormalizer::normalize($managedLink->link, true) + [
            'trustRequest' => $trustRequest !== null ? TrustRequestResponder::summarize($trustRequest) : null
        ];

        return new JsonResponse($body, Response::HTTP_OK);
    }

    /**
     * Answers a page of links searched by an administrator, with the number of links matching on every page.
     *
     * @author Claude
     */
    public function page(LinkPage $linkPage): JsonResponse
    {
        $normalize = static fn (Link $link): array => LinkNormalizer::normalize($link, true);

        return new JsonResponse([
            'items' => array_map($normalize, $linkPage->links),
            'total' => $linkPage->total,
            'page' => $linkPage->page,
            'pageSize' => $linkPage->pageSize
        ], Response::HTTP_OK);
    }

    /**
     * Answers what the holder of a management key learns of it.
     *
     * @author Claude
     */
    public function managementKey(ManagementKeyDetails $details): JsonResponse
    {
        return new JsonResponse([
            'links' => $details->links,
            'maxLinks' => $details->maxLinks,
            'latestSlug' => $details->latestSlug,
            'expiresAt' => $details->expiresAt
        ], Response::HTTP_OK);
    }

    /**
     * Answers a deleted link with an empty body.
     */
    public function deleted(): Response
    {
        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * Answers whether no link uses the slug yet.
     */
    public function slugAvailability(bool $isAvailable): JsonResponse
    {
        return new JsonResponse(['available' => $isAvailable], Response::HTTP_OK);
    }

    /**
     * Answers whether the webhook accepted the ping, with its status code and the webhook.
     */
    public function webhookTested(Link $link, WebhookPing $ping): JsonResponse
    {
        $webhook = $link->apiKey?->webhook;

        return new JsonResponse([
            'delivered' => $ping->delivered,
            'statusCode' => $ping->statusCode,
            'webhook' => $webhook !== null ? LinkNormalizer::normalizeWebhook($webhook) : null
        ], Response::HTTP_OK);
    }

    /**
     * Answers whether the MQTT broker acknowledged the ping, with the broker.
     */
    public function mqttTested(Link $link, bool $isDelivered): JsonResponse
    {
        $broker = $link->apiKey?->mqttBroker;

        return new JsonResponse([
            'delivered' => $isDelivered,
            'mqtt' => $broker !== null ? LinkNormalizer::normalizeMqttBroker($broker) : null
        ], Response::HTTP_OK);
    }
}
