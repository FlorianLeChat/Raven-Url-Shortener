<?php

declare(strict_types=1);

namespace App\Tests\Action\AccessKey;

use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\AccessKey\Entity\AccessKey;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `PATCH /v1/access-key/{id}`.
 *
 * @author Claude
 */
final class UpdateAccessKeyActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    private const string TRUSTED_KEY = '91NknkOqck0+Jv0/7NUBBfixUKEjPwfY4ADVG4EmJpw=';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Changes the key of the fixtures named, as the administrator or with the headers given.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $server
     *
     * @author Claude
     */
    private function updateAccessKey(string $name, array $body, array $server = self::ADMIN_HEADERS): void
    {
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $accessKey = $entityManager->getRepository(AccessKey::class)->findOneBy(['name' => $name]);

        $this->client->request(
            'PATCH',
            '/v1/access-key/' . $accessKey?->id,
            server: $server + self::JSON_HEADERS,
            content: json_encode($body, JSON_THROW_ON_ERROR)
        );
    }

    public function testUpdateAccessKey(): void
    {
        $this->updateAccessKey('trusted', ['capabilities' => ['admin', 'trusted_links'], 'expiresAt' => '']);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertIsArray($body);
        self::assertSame(['admin', 'trusted_links'], $body['capabilities']);
        self::assertSame(['https://trusted.example.com'], $body['allowedOrigins']);
        self::assertNull($body['expiresAt']);
        self::assertFalse($body['current']);

        $this->client->request('GET', '/v1/instance', server: ['HTTP_Authorization' => 'Bearer ' . self::TRUSTED_KEY]);

        self::assertStringContainsString('"admin":true', (string) $this->client->getResponse()->getContent());

        foreach ([['get_link', 'list_links'], null, []] as $tools) {
            $this->updateAccessKey('trusted', $tools !== null ? ['assistantTools' => $tools] : ['expiresAt' => '']);

            $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

            self::assertSame($tools ?? ['get_link', 'list_links'], $body['assistantTools']);
        }

        $this->updateAccessKey('trusted', ['capabilities' => ['superuser']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    /**
     * The key of the request takes a new name, since that locks nobody out, but nothing else along with it.
     */
    public function testRenameAccessKey(): void
    {
        foreach (['trusted' => false, 'admin' => true] as $name => $isCurrent) {
            $this->updateAccessKey($name, ['name' => '  Renamed ' . $name . ' ']);

            self::assertResponseIsSuccessful();

            $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

            self::assertSame('Renamed ' . $name, $body['name']);
            self::assertSame($isCurrent, $body['current']);
        }

        $this->updateAccessKey('Renamed admin', ['name' => 'Admin', 'capabilities' => ['trusted_links']]);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);

        foreach ([' ', str_repeat('a', 101)] as $name) {
            $this->updateAccessKey('Renamed trusted', ['name' => $name]);

            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
            self::assertStringContainsString('"name"', (string) $this->client->getResponse()->getContent());
        }
    }

    public function testRefusedUpdates(): void
    {
        $this->updateAccessKey('admin', ['capabilities' => ['trusted_links']]);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);

        $this->updateAccessKey('expired', ['expiresAt' => '']);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertStringContainsString('has expired', (string) $this->client->getResponse()->getContent());

        $this->updateAccessKey('trusted', ['capabilities' => ['admin']], ['HTTP_X-RVN-Api-Key' => self::TRUSTED_KEY]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
