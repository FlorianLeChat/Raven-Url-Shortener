<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use DateTimeImmutable;
use Random\RandomException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Shared\SecretKey;
use App\Domain\Instance\ValueObject\InstanceSettingsUpdate;

/**
 * Settings the administrator changes at runtime, from the setup page then the administration page, in place of the
 *  environment variables: the features open to the visitors (creation of links, webhooks and MQTT brokers of the
 *  links), the address of the website, the CAPTCHA, the private API, the rate limits, the mail server, the
 *  destinations of the administrator receiving the events of every link, and the analytics of the website.
 * A single row holds them; an instance that never saved it runs with every feature open and every other setting
 *  off. Closing a feature keeps the existing destinations, which receive no event until it opens again.
 *  The administrator API key goes through every closed feature (see InstanceSettingsService).
 * The secrets are stored encrypted (see EncryptedStringType) and never sent back by the API.
 * The row also keeps the setup token of an instance without administrator key, issued by the console, as its
 *  SHA-256 hash until it expires or is used (see InstanceSetupService).
 *
 * @author Claude
 */
#[ORM\Entity]
class InstanceSettings
{
    /**
     * Identifier of the single row.
     *
     * @author Claude
     */
    public const int ID = 1;

    #[ORM\Id]
    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $id = self::ID;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $linkCreation = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $webhooks = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $mqtt = true;

    /**
     * Address of the website, linked in the emails and listed among the addresses of the shortener, empty for none.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 2048, options: ['default' => ''])]
    public string $frontendUrl = '';

    #[ORM\Embedded(class: CaptchaSettings::class)]
    public CaptchaSettings $captcha;

    #[ORM\Embedded(class: PrivateApiSettings::class)]
    public PrivateApiSettings $privateApi;

    #[ORM\Embedded(class: RateLimitSettings::class)]
    public RateLimitSettings $rateLimits;

    #[ORM\Embedded(class: SmtpSettings::class)]
    public SmtpSettings $smtp;

    #[ORM\Embedded(class: OperatorWebhookSettings::class)]
    public OperatorWebhookSettings $operatorWebhook;

    #[ORM\Embedded(class: OperatorMqttSettings::class)]
    public OperatorMqttSettings $operatorMqtt;

    #[ORM\Embedded(class: AnalyticsSettings::class)]
    public AnalyticsSettings $analytics;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    public ?string $setupToken = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $setupTokenExpiresAt = null;

    /**
     * Starts every group of settings at its defaults. Doctrine fills the groups of a stored row without calling it.
     *
     * @author Claude
     */
    public function __construct()
    {
        $this->captcha = new CaptchaSettings();
        $this->privateApi = new PrivateApiSettings();
        $this->rateLimits = new RateLimitSettings();
        $this->smtp = new SmtpSettings();
        $this->operatorWebhook = new OperatorWebhookSettings();
        $this->operatorMqtt = new OperatorMqttSettings();
        $this->analytics = new AnalyticsSettings();
    }

    /**
     * Gives the secret to store from the one a request sends: null keeps the current secret, an empty string
     *  removes it.
     *
     * @author Claude
     */
    private static function mergeSecret(?string $sent, ?string $current): ?string
    {
        return match ($sent) {
            null => $current,
            '' => null,
            default => $sent
        };
    }

    /**
     * Applies the changes of the administrator: a null value keeps the current setting, a group given replaces the
     *  whole group, its secret merged (see mergeSecret()). The key signing the CAPTCHA challenges never comes from a
     *  request: it is kept, or drawn the first time the CAPTCHA is turned on.
     *
     * @throws RandomException
     *
     * @author Claude
     */
    public function apply(InstanceSettingsUpdate $update): void
    {
        $this->linkCreation = $update->linkCreation ?? $this->linkCreation;
        $this->webhooks = $update->webhooks ?? $this->webhooks;
        $this->mqtt = $update->mqtt ?? $this->mqtt;
        $this->frontendUrl = $update->frontendUrl ?? $this->frontendUrl;

        if ($update->captcha !== null) {
            $update->captcha->hmacKey = $this->captcha->hmacKey;

            if ($update->captcha->enabled && $update->captcha->hmacKey === null) {
                $update->captcha->hmacKey = SecretKey::generate();
            }

            $this->captcha = $update->captcha;
        }

        if ($update->privateApi !== null) {
            $update->privateApi->key = self::mergeSecret($update->privateApi->key, $this->privateApi->key);
            $update->privateApi->allowedOrigins = array_values(array_unique($update->privateApi->allowedOrigins));
            $this->privateApi = $update->privateApi;
        }

        if ($update->smtp !== null) {
            $update->smtp->password = self::mergeSecret($update->smtp->password, $this->smtp->password);
            $this->smtp = $update->smtp;
        }

        if ($update->operatorWebhook !== null) {
            $secret = self::mergeSecret($update->operatorWebhook->secret, $this->operatorWebhook->secret);
            $update->operatorWebhook->secret = $secret;
            $this->operatorWebhook = $update->operatorWebhook;
        }

        if ($update->operatorMqtt !== null) {
            $password = self::mergeSecret($update->operatorMqtt->password, $this->operatorMqtt->password);
            $update->operatorMqtt->password = $password;
            $this->operatorMqtt = $update->operatorMqtt;
        }

        $this->rateLimits = $update->rateLimits ?? $this->rateLimits;
        $this->analytics = $update->analytics ?? $this->analytics;
    }
}
