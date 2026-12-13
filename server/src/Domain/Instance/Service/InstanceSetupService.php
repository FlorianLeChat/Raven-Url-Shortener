<?php

declare(strict_types=1);

namespace App\Domain\Instance\Service;

use DateTimeImmutable;
use Random\RandomException;
use App\Domain\Shared\SecretKey;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Instance\ValueObject\InstanceSetup;
use App\Domain\AccessKey\Port\AccessKeyRepository;
use App\Domain\AccessKey\Service\AccessKeyService;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Domain\Instance\Exception\InvalidSetupToken;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Domain\Instance\Exception\InstanceAlreadyInitialized;

/**
 * Sets up a new instance: the console issues a setup token (see SetupTokenCommand), which the setup page of the
 *  website sends with the features chosen for the instance, and the API answers the first administrator API key,
 *  an access key granting `admin`, shown once. The instance counts as set up while an administrator key is active:
 *  it then accepts no setup token, and a lost administrator key is replaced from the console (see AccessKeyCommand).
 * The token is short-lived and kept as its hash only, so a copy of the database or of the logs discloses none.
 *
 * @author Claude
 */
final readonly class InstanceSetupService
{
    /**
     * Lifetime of a setup token, in minutes.
     *
     * @author Claude
     */
    public const int SETUP_TOKEN_MINUTES = 60;

    /**
     * Name of the administrator API key the setup creates, as the list of the access keys shows it.
     *
     * @author Claude
     */
    private const string ADMIN_KEY_NAME = 'Administrator';

    public function __construct(
        private InstanceSettingsRepository $repository,
        private AccessKeyService $accessKeyService,
        private AccessKeyRepository $accessKeyRepository
    ) {
    }

    /**
     * Tells whether the instance is set up: an access key granting `admin` is neither revoked nor expired.
     *
     * @author Claude
     */
    public function isSetUp(): bool
    {
        return $this->accessKeyRepository->hasActiveAdminKey();
    }

    /**
     * Reads the settings of an instance that has no administrator yet.
     *
     * @throws InstanceAlreadyInitialized When the instance is already set up.
     *
     * @author Claude
     */
    private function getSettingsToSetUp(): InstanceSettings
    {
        if ($this->isSetUp()) {
            throw new InstanceAlreadyInitialized();
        }

        return $this->repository->get();
    }

    /**
     * Issues a new setup token, valid for SETUP_TOKEN_MINUTES, which replaces the previous one.
     *
     * @return string The clear token, known only to the caller.
     * @throws InstanceAlreadyInitialized When the instance is already set up.
     * @throws RandomException
     *
     * @author Claude
     */
    public function issueSetupToken(): string
    {
        $settings = $this->getSettingsToSetUp();
        $token = SecretKey::generate();

        $settings->setupToken = SecretKey::hash($token);
        $settings->setupTokenExpiresAt = new DateTimeImmutable(sprintf('+%d minutes', self::SETUP_TOKEN_MINUTES));

        $this->repository->save($settings);

        return $token;
    }

    /**
     * Sets the instance up with the setup token: it opens or closes the features given and creates the first
     *  administrator API key.
     *
     * @param bool|null $linkCreation Whether links can be created, null to keep it open.
     * @param bool|null $webhooks Whether links can have a webhook, null to keep them open.
     * @param bool|null $mqtt Whether links can have an MQTT broker, null to keep them open.
     * @return InstanceSetup The settings and the administrator API key, holding its clear value.
     * @throws InstanceAlreadyInitialized When the instance is already set up.
     * @throws InvalidSetupToken When the token is wrong, expired or was never issued.
     * @throws ValidationFailed Never: the administrator key breaks no constraint of AccessKey.
     * @throws RandomException
     *
     * @author Claude
     */
    public function setUp(string $token, ?bool $linkCreation, ?bool $webhooks, ?bool $mqtt): InstanceSetup
    {
        $settings = $this->getSettingsToSetUp();
        $now = new DateTimeImmutable();

        if (!$this->repository->consumeSetupToken(SecretKey::hash($token), $now)) {
            throw new InvalidSetupToken();
        }

        $adminKey = $this->accessKeyService->createAccessKey(
            self::ADMIN_KEY_NAME,
            [AccessKeyCapability::Admin->value],
            [],
            ''
        );

        $settings->linkCreation = $linkCreation ?? $settings->linkCreation;
        $settings->webhooks = $webhooks ?? $settings->webhooks;
        $settings->mqtt = $mqtt ?? $settings->mqtt;
        $settings->setupToken = null;
        $settings->setupTokenExpiresAt = null;
        $settings->updatedAt = $now;

        $this->repository->save($settings);

        return new InstanceSetup($settings, $adminKey);
    }
}
