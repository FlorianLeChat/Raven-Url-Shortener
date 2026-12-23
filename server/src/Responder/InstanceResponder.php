<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Shared\Caller;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Instance\ValueObject\InstanceSetup;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the response of the instance endpoints: the features the instance offers, the settings the website needs
 *  (CAPTCHA, analytics, version), and what the credential of the caller unlocks, so a client can tell an
 *  administrator API key from an access key without guessing, and whether the instance is set up, so the website
 *  shows its setup page to the first visitor of a new one.
 * The administrator also receives every other setting, under `settings`. No secret ever leaves the API: a client
 *  only learns whether one is set.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 *
 * @author Claude
 */
final readonly class InstanceResponder
{
    /**
     * @param string $version Version of the API (`VERSION`), shown by the website.
     */
    public function __construct(
        private string $version
    ) {
    }

    /**
     * Describes what every visitor may read: whether the instance is set up, its features and the settings of the
     *  website.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function normalize(InstanceSettings $settings, bool $initialized): array
    {
        $analytics = $settings->analytics;

        return [
            'initialized' => $initialized,
            'version' => $this->version,
            'features' => [
                'linkCreation' => $settings->linkCreation,
                'webhooks' => $settings->webhooks,
                'mqtt' => $settings->mqtt
            ],
            'captcha' => [
                'enabled' => $settings->captcha->enabled
            ],
            'analytics' => [
                'enabled' => $analytics->enabled,
                'endpoint' => $analytics->endpoint,
                'projectId' => $analytics->projectId,
                'environment' => $analytics->environment,
                'respectDnt' => $analytics->respectDnt
            ],
            'updatedAt' => $settings->updatedAt
        ];
    }

    /**
     * Describes the settings only the administrator reads, each secret replaced by whether it is set.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function normalizeAdminSettings(InstanceSettings $settings): array
    {
        $smtp = $settings->smtp;
        $webhook = $settings->operatorWebhook;
        $mqtt = $settings->operatorMqtt;

        return [
            'frontendUrl' => $settings->frontendUrl,
            'mqttTlsPortsOnly' => $settings->links->mqttTlsPortsOnly,
            'maxLinksPerKey' => $settings->links->maxLinksPerKey,
            'safeBrowsing' => [
                'enabled' => $settings->links->safeBrowsing->enabled,
                'hasApiKey' => $settings->links->safeBrowsing->apiKey !== null,
                'blockWhenUnavailable' => $settings->links->safeBrowsing->blockWhenUnavailable
            ],
            'privateApi' => [
                'enabled' => $settings->privateApi->enabled,
                'allowedOrigins' => $settings->privateApi->allowedOrigins,
                'hasKey' => $settings->privateApi->key !== null
            ],
            'rateLimits' => [
                'enabled' => $settings->rateLimits->enabled,
                'readApi' => $settings->rateLimits->readApi,
                'writeApi' => $settings->rateLimits->writeApi,
                'webhook' => $settings->rateLimits->webhook
            ],
            'smtp' => [
                'enabled' => $smtp->enabled,
                'host' => $smtp->host,
                'port' => $smtp->port,
                'implicitTls' => $smtp->implicitTls,
                'username' => $smtp->username,
                'hasPassword' => $smtp->password !== null
            ],
            'operatorWebhook' => [
                'enabled' => $webhook->enabled,
                'url' => $webhook->url,
                'format' => $webhook->format->value,
                'events' => $webhook->events,
                'hasSecret' => $webhook->secret !== null
            ],
            'operatorMqtt' => [
                'enabled' => $mqtt->enabled,
                'host' => $mqtt->host,
                'port' => $mqtt->port,
                'username' => $mqtt->username,
                'hasPassword' => $mqtt->password !== null,
                'tls' => $mqtt->tls,
                'tlsCaFile' => $mqtt->tlsCaFile,
                'topicPrefix' => $mqtt->topicPrefix,
                'qos' => $mqtt->qos,
                'retain' => $mqtt->retain,
                'events' => $mqtt->events
            ]
        ];
    }

    /**
     * Answers the settings of the instance and the rights of the caller, every setting for the administrator.
     *
     * @author Claude
     */
    public function settings(InstanceSettings $settings, bool $initialized, Caller $caller): JsonResponse
    {
        $body = $this->normalize($settings, $initialized) + [
            'caller' => [
                'admin' => $caller->isAdmin,
                'capabilities' => $caller->capabilities
            ]
        ];

        if ($caller->isAdmin) {
            $body['settings'] = self::normalizeAdminSettings($settings);
        }

        return new JsonResponse($body, Response::HTTP_OK);
    }

    /**
     * Answers the instance just set up, every setting included, and its administrator API key, with its clear value,
     *  never shown again, and a 201 status.
     *
     * @author Claude
     */
    public function setUp(InstanceSetup $setup): JsonResponse
    {
        $body = ['apiKey' => $setup->adminKey->plainKey] + $this->normalize($setup->settings, true) + [
            'settings' => self::normalizeAdminSettings($setup->settings)
        ];

        return new JsonResponse($body, Response::HTTP_CREATED);
    }

    /**
     * Answers a check that passed, of the setup token or of the mail server, with an empty 204 response.
     *
     * @author Claude
     */
    public function done(): Response
    {
        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
