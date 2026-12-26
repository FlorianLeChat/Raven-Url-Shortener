<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/slug/release`, on the slug `test1` gives up when it is deleted.
 *
 * @author Claude
 */
final class ReleaseSlugActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array ADMIN_SERVER = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Tells whether the API offers the slug.
     *
     * @author Claude
     */
    private function isAvailable(string $slug): bool
    {
        $this->client->request('POST', '/v1/slug', ['slug' => $slug]);

        return $this->client->getResponse()->getContent() === '{"available":true}';
    }

    public function testReleaseSlug(): void
    {
        $this->client->request('DELETE', '/v1/link/test1', server: self::ADMIN_SERVER);

        self::assertFalse($this->isAvailable('test1'));

        $this->client->request('POST', '/v1/slug/release', ['slug' => 'test1'], server: self::ADMIN_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertTrue($this->isAvailable('test1'));

        $this->client->request('POST', '/v1/slug/release', ['slug' => 'test1'], server: self::ADMIN_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody(
            '{"code":409,"message":"No link gave up this ending: it is free, or a link uses it."}',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testRefusedRequest(): void
    {
        $this->client->request('POST', '/v1/slug/release', ['slug' => 'test1']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('POST', '/v1/slug/release', ['slug' => 'not a slug'], server: self::ADMIN_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testReuseWithoutRelease(): void
    {
        $this->client->request('DELETE', '/v1/link/test1', server: self::ADMIN_SERVER);

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->customSlugs->reuse = true;
        });

        self::assertTrue($this->isAvailable('test1'));
        self::assertFalse($this->isAvailable('test2'));
    }
}
