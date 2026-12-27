<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Shared\Caller;
use App\Domain\Instance\Entity\LinkSettings;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Instance\ValueObject\InstanceSetup;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the response of the instance endpoints: the features the instance offers, the settings the website needs
 *  (CAPTCHA, analytics, legal facts, privacy, version), and what the credential of the caller unlocks, so a client can tell an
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
     * Describes what every visitor may read: whether the instance is set up, its features, the limits the website
     *  shows and the settings it needs.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function normalize(InstanceSettings $settings, bool $initialized): array
    {
        $analytics = $settings->website->analytics;
        $legal = $settings->website->legal;
        $privacy = $settings->website->privacy;
        $unvisitedLinks = $settings->links->unvisitedLinks;

        return [
            'initialized' => $initialized,
            'version' => $this->version,
            'features' => [
                'linkCreation' => $settings->linkCreation,
                'webhooks' => $settings->webhooks,
                'mqtt' => $settings->mqtt,
                'mcp' => $settings->website->mcp->enabled,
                'expiration' => $settings->links->expiration
            ],
            'limits' => [
                'batchSize' => $settings->links->quotas->batchSize,
                'slugMinLength' => $settings->links->customSlugs->minLength,
                'slugMaxLength' => $settings->links->customSlugs->maxLength,
                'expirationDays' => $settings->links->expirationDays,
                'passwordFailures' => $settings->rateLimits->passwordFailures,
                'reportEmailDays' => $settings->links->reports->emailDays,
                'reportDays' => $settings->links->reports->retentionDays,
                'trustDelayDays' => $settings->trustRequests->delayDays,
                'trustDays' => $settings->trustRequests->retentionDays,
                'keyValidityMonths' => $settings->links->managementKeys->validityMonths,
                'keyGraceDays' => $settings->links->managementKeys->graceDays,
                'statisticsDays' => $settings->links->statistics->retentionDays,
                'unvisitedDays' => $unvisitedLinks->enabled ? $unvisitedLinks->days : 0
            ],
            'captcha' => [
                'enabled' => $settings->captcha->isActive()
            ],
            'analytics' => [
                'enabled' => $analytics->enabled,
                'endpoint' => $analytics->endpoint,
                'projectId' => $analytics->projectId,
                'environment' => $analytics->environment,
                'respectDnt' => $analytics->respectDnt
            ],
            'legal' => [
                'publisher' => $legal->publisher,
                'contact' => $legal->contact,
                'host' => $legal->host,
                'country' => $legal->country,
                'jurisdiction' => $legal->jurisdiction
            ],
            'privacy' => [
                'hostedInEurope' => $privacy->hostedInEurope,
                'gdpr' => $privacy->gdpr,
                'fullIpAddresses' => $privacy->fullIpAddresses,
                'logMasking' => $privacy->logMasking->value
            ],
            'updatedAt' => $settings->updatedAt
        ];
    }

    /**
     * Describes the rules of the links only the administrator reads (see LinkSettings).
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function normalizeLinkSettings(LinkSettings $links): array
    {
        return [
            'expirationDays' => $links->expirationDays,
            'mqttTlsPortsOnly' => $links->mqttTlsPortsOnly,
            'maxLinksPerKey' => $links->maxLinksPerKey,
            'randomSlugLength' => $links->randomSlugLength,
            'reservedSlugs' => $links->reservedSlugs,
            'trustedDomains' => $links->trustedDomains,
            'linkQuotas' => [
                'perClient' => $links->quotas->perClient,
                'perBlock' => $links->quotas->perBlock,
                'perSite' => $links->quotas->perSite,
                'perClientSite' => $links->quotas->perClientSite,
                'checksPerClient' => $links->quotas->checksPerClient,
                'checksPerBlock' => $links->quotas->checksPerBlock,
                'batchSize' => $links->quotas->batchSize
            ],
            'targetCheck' => [
                'enabled' => $links->targetCheck->enabled,
                'acceptedStatuses' => $links->targetCheck->acceptedStatuses,
                'maxRedirects' => $links->targetCheck->maxRedirects
            ],
            'customSlugs' => [
                'minLength' => $links->customSlugs->minLength,
                'maxLength' => $links->customSlugs->maxLength,
                'reuse' => $links->customSlugs->reuse
            ],
            'managementKeys' => [
                'validityMonths' => $links->managementKeys->validityMonths,
                'graceDays' => $links->managementKeys->graceDays
            ],
            'reports' => [
                'clientDays' => $links->reports->clientDays,
                'perClientDaily' => $links->reports->perClientDaily,
                'lockingReports' => $links->reports->lockingReports,
                'trustedMax' => $links->reports->trustedMax,
                'lockOnThreat' => $links->reports->lockOnThreat,
                'freezeLinks' => $links->reports->freezeLinks,
                'emailDays' => $links->reports->emailDays,
                'retentionDays' => $links->reports->retentionDays
            ],
            'statistics' => [
                'retentionDays' => $links->statistics->retentionDays,
                'referrerHosts' => $links->statistics->referrerHosts
            ],
            'unvisitedLinks' => [
                'enabled' => $links->unvisitedLinks->enabled,
                'days' => $links->unvisitedLinks->days
            ],
            'safeBrowsing' => [
                'enabled' => $links->safeBrowsing->enabled,
                'hasApiKey' => $links->safeBrowsing->apiKey !== null,
                'blockWhenUnavailable' => $links->safeBrowsing->blockWhenUnavailable,
                'checksPerClient' => $links->safeBrowsing->checksPerClient
            ]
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
            'frontendUrl' => $settings->website->frontendUrl,
            'privateApi' => [
                'enabled' => $settings->privateApi->enabled,
                'allowedOrigins' => $settings->privateApi->allowedOrigins,
                'hasKey' => $settings->privateApi->key !== null
            ],
            'rateLimits' => [
                'enabled' => $settings->rateLimits->enabled,
                'readApi' => $settings->rateLimits->readApi,
                'writeApi' => $settings->rateLimits->writeApi,
                'webhook' => $settings->rateLimits->webhook,
                'passwordChecks' => $settings->rateLimits->passwordChecks,
                'passwordFailures' => $settings->rateLimits->passwordFailures,
                'linkPasswordFailures' => $settings->rateLimits->linkPasswordFailures
            ],
            'trustRequests' => [
                'delayDays' => $settings->trustRequests->delayDays,
                'retentionDays' => $settings->trustRequests->retentionDays
            ],
            'mcp' => [
                'enabled' => $settings->website->mcp->enabled,
                'readOnly' => $settings->website->mcp->readOnly,
                'tools' => $settings->website->mcp->tools,
                'captchaFree' => $settings->website->mcp->captchaFree,
                'dailyLinks' => $settings->website->mcp->dailyLinks
            ],
            'smtp' => [
                'enabled' => $smtp->enabled,
                'host' => $smtp->host,
                'port' => $smtp->port,
                'tls' => $smtp->tls->value,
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
        ] + self::normalizeLinkSettings($settings->links);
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
