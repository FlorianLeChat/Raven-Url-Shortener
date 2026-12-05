<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\ValueObject\WebhookPing;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the responses of the link endpoints, the link described by LinkNormalizer.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 */
final readonly class LinkResponder
{
    /**
     * Answers the new link with a 201 status.
     */
    public function created(Link $link): JsonResponse
    {
        return new JsonResponse(LinkNormalizer::normalize($link), Response::HTTP_CREATED);
    }

    /**
     * Answers the link read or changed.
     */
    public function link(Link $link): JsonResponse
    {
        return new JsonResponse(LinkNormalizer::normalize($link), Response::HTTP_OK);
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
