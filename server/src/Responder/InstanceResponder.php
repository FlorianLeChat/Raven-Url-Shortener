<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Shared\Caller;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Instance\ValueObject\InstanceSetup;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the response of the instance endpoints: the features the instance offers, and what the credential of the
 *  caller unlocks, so a client can tell an administrator API key from an access key without guessing, and whether
 *  the instance is set up, so the website shows its setup page to the first visitor of a new one.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 *
 * @author Claude
 */
final readonly class InstanceResponder
{
    /**
     * Describes the features of the instance and whether it is set up.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function normalize(InstanceSettings $settings, bool $initialized): array
    {
        return [
            'initialized' => $initialized,
            'features' => [
                'linkCreation' => $settings->linkCreation,
                'webhooks' => $settings->webhooks,
                'mqtt' => $settings->mqtt
            ],
            'updatedAt' => $settings->updatedAt
        ];
    }

    /**
     * Answers the features of the instance and the rights of the caller.
     *
     * @author Claude
     */
    public function settings(InstanceSettings $settings, bool $initialized, Caller $caller): JsonResponse
    {
        return new JsonResponse(self::normalize($settings, $initialized) + [
            'caller' => [
                'admin' => $caller->isAdmin,
                'capabilities' => $caller->capabilities
            ]
        ], Response::HTTP_OK);
    }

    /**
     * Answers the instance just set up and its administrator API key, with its clear value, never shown again, and
     *  a 201 status.
     *
     * @author Claude
     */
    public function setUp(InstanceSetup $setup): JsonResponse
    {
        $body = ['apiKey' => $setup->adminKey->plainKey] + self::normalize($setup->settings, true);

        return new JsonResponse($body, Response::HTTP_CREATED);
    }
}
