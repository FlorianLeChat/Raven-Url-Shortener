<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `GET /v1/link/{identifier}/qr-code`.
 *
 * @author Claude
 */
final class GetLinkQrCodeActionTest extends WebTestCase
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
     * The image is a square in one bit per pixel, with a white border around the dark corner of the code, and all its
     *  lines are there.
     */
    public function testQrCodeWithSuccess(): void
    {
        $this->client->request('GET', '/v1/link/test1/qr-code');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');

        $image = (string) $this->client->getResponse()->getContent();
        [$width, $height, $type] = getimagesizefromstring($image);

        self::assertSame(IMAGETYPE_PNG, $type);
        self::assertSame($width, $height);

        $length = unpack('N', $image, 33)[1];
        $pixels = (string) gzuncompress(substr($image, 41, $length));
        $lineLength = 1 + (int) ceil($width / 8);

        self::assertSame($height * $lineLength, strlen($pixels));
        self::assertSame("\0" . str_repeat("\xff", $lineLength - 1), substr($pixels, 0, $lineLength));
        self::assertSame("\0\xff\xff\xff\xff\xff\x00", substr($pixels, 40 * $lineLength, 7));
    }

    public function testQrCodeRefused(): void
    {
        $this->client->request('GET', '/v1/link/unknown/qr-code');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request('GET', '/v1/link/test2/qr-code');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->website->frontendUrl = '';
        });

        $this->client->request('GET', '/v1/link/test1/qr-code');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString(
            'has not set the address of the website',
            (string) $this->client->getResponse()->getContent()
        );
    }
}
