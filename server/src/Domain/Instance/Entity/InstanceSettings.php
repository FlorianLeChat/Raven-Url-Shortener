<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use DateTimeImmutable;
use Random\RandomException;
use Doctrine\DBAL\Types\Types;
use App\Domain\Shared\Message;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Shared\SecretKey;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Instance\ValueObject\InstanceSettingsUpdate;

/**
 * Settings the administrator changes at runtime, from the setup page then the administration page, in place of the
 *  environment variables: the features open to the visitors (creation of links, webhooks and MQTT brokers of the
 *  links), the ports the brokers of the links may use, the address of the website, the CAPTCHA, the private API, the
 *  rate limits, the mail server, the destinations of the administrator receiving the events of every link, and the
 *  analytics of the website.
 * A single row holds them; an instance that never saved it runs with every feature open and every other setting
 *  off. Closing a feature keeps the existing destinations, which receive no event until it opens again.
 *  The administrator API key goes through every closed feature (see InstanceSettingsService).
 * The secrets are stored encrypted (see EncryptedStringType) and never sent back by the API.
 * The row also keeps the setup token of an instance without administrator key (see SetupToken).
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

    /**
     * Ports a broker of a link may listen on while `mqttTlsPortsOnly` is on: 8883 of MQTT over TLS, and 443 of HTTPS,
     *  which some hosted brokers also open to MQTT over TLS.
     *
     * @author Claude
     */
    public const array LINK_BROKER_TLS_PORTS = [443, 8883];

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
     * Whether the brokers of the links must listen on one of LINK_BROKER_TLS_PORTS. The API resolves the host of a
     *  broker again each time it connects, so on any other port a DNS answer changed in between could make it probe a
     *  service of the private network. Turning it off accepts that risk to reach brokers on other ports.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $mqttTlsPortsOnly = true;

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

    #[ORM\Embedded(class: SetupToken::class, columnPrefix: false)]
    public SetupToken $setupToken;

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
        $this->setupToken = new SetupToken();
    }

    /**
     * Tells whether a broker of a link may listen on the port (see `mqttTlsPortsOnly`).
     *
     * @author Claude
     */
    public function allowsLinkBrokerPort(int $port): bool
    {
        return !$this->mqttTlsPortsOnly || in_array($port, self::LINK_BROKER_TLS_PORTS, true);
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
     * Gives the password of a server to store, as mergeSecret() does, but keeps the stored one only while the server
     *  and its account stay the same: the API sends that password to the server, so a holder of the administrator key
     *  who points the settings to their own server must know it already.
     * @throws ValidationFailed When the server changed and the request keeps the stored password without sending it.
     *
     * @author Claude
     */
    private static function mergeServerPassword(
        string $field,
        ?string $sent,
        ?string $current,
        bool $isSameServer
    ): ?string {
        if ($sent === null && $current !== null && !$isSameServer) {
            $message = new Message('password_required_again', domain: 'instance');

            throw ValidationFailed::single($field, 'PASSWORD_REQUIRED_ERROR', null, $message);
        }

        return self::mergeSecret($sent, $current);
    }

    /**
     * Applies the changes of the administrator: a null value keeps the current setting, a group given replaces the
     *  whole group, its secret merged (see mergeSecret()). The password of the mail server or of the MQTT broker is
     *  kept only while their host, port and username stay the same (see mergeServerPassword()). The key signing the
     *  CAPTCHA challenges never comes from a request: it is kept, or drawn the first time the CAPTCHA is turned on.
     *
     * @throws RandomException
     * @throws ValidationFailed When the mail server or the MQTT broker changed without its password.
     *
     * @author Claude
     */
    public function apply(InstanceSettingsUpdate $update): void
    {
        $this->linkCreation = $update->linkCreation ?? $this->linkCreation;
        $this->webhooks = $update->webhooks ?? $this->webhooks;
        $this->mqtt = $update->mqtt ?? $this->mqtt;
        $this->mqttTlsPortsOnly = $update->mqttTlsPortsOnly ?? $this->mqttTlsPortsOnly;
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
            $smtp = $update->smtp;
            $isSameServer = $smtp->host === $this->smtp->host && $smtp->port === $this->smtp->port
                && $smtp->username === $this->smtp->username;
            $smtp->password = self::mergeServerPassword(
                'smtp.password',
                $smtp->password,
                $this->smtp->password,
                $isSameServer
            );
            $this->smtp = $smtp;
        }

        if ($update->operatorWebhook !== null) {
            $secret = self::mergeSecret($update->operatorWebhook->secret, $this->operatorWebhook->secret);
            $update->operatorWebhook->secret = $secret;
            $this->operatorWebhook = $update->operatorWebhook;
        }

        if ($update->operatorMqtt !== null) {
            $mqtt = $update->operatorMqtt;
            $isSameServer = $mqtt->host === $this->operatorMqtt->host && $mqtt->port === $this->operatorMqtt->port
                && $mqtt->username === $this->operatorMqtt->username;
            $mqtt->password = self::mergeServerPassword(
                'operatorMqtt.password',
                $mqtt->password,
                $this->operatorMqtt->password,
                $isSameServer
            );
            $this->operatorMqtt = $mqtt;
        }

        $this->rateLimits = $update->rateLimits ?? $this->rateLimits;
        $this->analytics = $update->analytics ?? $this->analytics;
    }
}
