<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `POST /v1/slug`.
 *
 * @author Florian Trayon
 */
final class CheckSlugActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testSlugIsAvailable(): void
    {
        $this->client->request('POST', '/v1/slug', ['slug' => 'free-slug']);

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString('{"available":true}', $this->client->getResponse()->getContent());
    }

    public function testSlugIsNotAvailable(): void
    {
        $this->client->request('POST', '/v1/slug', ['slug' => 'test1']);

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString('{"available":false}', $this->client->getResponse()->getContent());

        $this->client->request('POST', '/v1/slug', ['slug' => 'not a slug']);

        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString(
            '"slug":[{"code":"REGEX_FAILED_ERROR"',
            (string) $this->client->getResponse()->getContent()
        );

        $this->client->request('POST', '/v1/slug', ['slug' => 'paypal-login']);

        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString(
            '"slug":[{"code":"RESERVED_SLUG_ERROR","value":"paypal-login"',
            (string) $this->client->getResponse()->getContent()
        );

        $this->client->request('POST', '/v1/slug');

        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString(
            '"slug":[{"code":"TOO_SHORT_ERROR"',
            (string) $this->client->getResponse()->getContent()
        );
    }

    /**
     * Only a form body can hold invalid UTF-8: the decoder refuses it in JSON.
     */
    public function testSlugIsNotUtf8(): void
    {
        $this->client->request('POST', '/v1/slug', ['slug' => "\xFF\xFE"]);

        self::assertResponseStatusCodeSame(400);
        self::assertJson((string) $this->client->getResponse()->getContent());
    }
}
