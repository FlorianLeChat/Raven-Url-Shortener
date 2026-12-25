<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Fixture;

use Doctrine\Persistence\ObjectManager;
use Doctrine\Bundle\FixturesBundle\Fixture;
use App\Domain\Instance\Entity\InstanceSettings;

/**
 * Settings of the instance of the tests: every feature open, the address of the website, a limit of 5 events a minute
 *  for each destination of a link, and the webhook and the MQTT broker of the operator, which receive every event.
 *  The CAPTCHA, the private API, the API limits and SMTP stay off; the tests turn them on where they check them.
 *
 * @author Claude
 */
final class InstanceSettingsFixture extends Fixture
{
    /**
     * Address of the website in the tests.
     *
     * @author Claude
     */
    public const string FRONTEND_URL = 'https://raven.example.org/shortener';

    /**
     * Webhook of the operator in the tests.
     *
     * @author Claude
     */
    public const string OPERATOR_WEBHOOK = 'https://operator.example.com/webhook';

    /**
     * Secret signing the requests of the operator webhook in the tests.
     *
     * @author Claude
     */
    public const string OPERATOR_SECRET = 'operator_secret';

    /**
     * MQTT broker of the operator in the tests.
     *
     * @author Claude
     */
    public const string OPERATOR_BROKER = 'mosquitto';

    public function load(ObjectManager $manager): void
    {
        $settings = new InstanceSettings();

        $settings->website->frontendUrl = self::FRONTEND_URL;
        $settings->captcha->enabled = false;
        $settings->rateLimits->enabled = false;
        $settings->rateLimits->webhook = 5;
        $settings->operatorWebhook->enabled = true;
        $settings->operatorWebhook->url = self::OPERATOR_WEBHOOK;
        $settings->operatorWebhook->secret = self::OPERATOR_SECRET;
        $settings->operatorMqtt->enabled = true;
        $settings->operatorMqtt->host = self::OPERATOR_BROKER;

        $manager->persist($settings);
        $manager->flush();
    }
}
