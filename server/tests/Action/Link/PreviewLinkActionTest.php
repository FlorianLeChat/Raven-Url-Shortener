<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `GET /v1/link/{identifier}/preview`.
 *
 * @author Claude
 */
final class PreviewLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Changes `test1` in the database.
     *
     * @param callable(Link): void $change
     */
    private function changeLink(callable $change): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $change($entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']));
        $entityManager->flush();
    }

    /**
     * A closed link is refused, and one guarded by a password or a visit limit does not tell its address, even expired.
     */
    public function testPreviewRefused(): void
    {
        foreach (['test2' => 403, 'test3' => 403, 'test5' => 403, 'unknown' => 404] as $slug => $status) {
            $this->client->request('GET', sprintf('/v1/link/%s/preview', $slug));

            self::assertResponseStatusCodeSame($status, $slug);
            self::assertStringNotContainsString('youtube', (string) $this->client->getResponse()->getContent());
        }

        $this->changeLink(static function (Link $link): void {
            $link->expiresAt = new DateTimeImmutable('-1 day');
        });

        $this->client->request('GET', '/v1/link/test1/preview');
        self::assertResponseStatusCodeSame(Response::HTTP_GONE);

        $this->changeLink(static function (Link $link): void {
            $link->maxVisits = 1;
        });

        $this->client->request('GET', '/v1/link/test1/preview');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('open it to see', (string) $this->client->getResponse()->getContent());
    }

    /**
     * Nothing is counted, nor sent to the webhook of the link.
     */
    public function testPreviewWithSuccess(): void
    {
        $this->client->request('GET', '/v1/link/test1/preview');

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(['slug', 'url', 'trusted', 'expiresAt', 'createdAt'], array_keys($body));
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $body['url']);
        self::assertSame([], self::getWebhookEvents(self::LINK_WEBHOOK));

        $this->changeLink(static fn (Link $link) => self::assertSame(0, $link->visits));
    }
}
