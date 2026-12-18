<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Tests\TestHelperTrait;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Infrastructure\Security\AccessKeyCache;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of AccessKeyListener for a private API, on the keys of AccessKeyFixture.
 */
final class AccessKeyListenerTest extends KernelTestCase
{
    use TestHelperTrait;

    private AccessKeyListener $listener;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $container = self::getContainer();

        self::loadFixtures($kernel->getProjectDir());

        $container->get(CacheItemPoolInterface::class)->deleteItem('access_key_origins');

        $settings = new InMemoryInstanceSettingsRepository();
        $settings->settings->privateApi->enabled = true;

        $this->listener = new AccessKeyListener($container->get(AccessKeyCache::class), $settings);
    }

    /**
     * Runs the listener and answers the origins it allowed.
     *
     * @param array<string, string> $headers
     * @return string[]
     */
    private function getAllowedOrigins(string $method, array $headers): array
    {
        $request = Request::create('/v1/link', $method);
        $request->headers->add($headers);

        $this->listener->onKernelRequest(new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST
        ));

        return AccessKeyListener::getAllowedOrigins($request);
    }

    public function testPreflightFromDeclaredOrigins(): void
    {
        $fullOrigin = 'https://full.example.com';

        self::assertSame([$fullOrigin], $this->getAllowedOrigins('OPTIONS', ['Origin' => $fullOrigin]));
        self::assertSame([], $this->getAllowedOrigins('OPTIONS', ['Origin' => 'https://trusted.example.com']));
        self::assertSame([], $this->getAllowedOrigins('OPTIONS', ['Origin' => 'https://expired.example.com']));
        self::assertSame([], $this->getAllowedOrigins('OPTIONS', []));
    }

    public function testAccessKeyOrigins(): void
    {
        $fullKey = ['X-RVN-Api-Key' => 'ysvT1q67SCh7h+jAqC/gbrISbIMsuCBONZL4sK8/Urs='];
        $trustedKey = ['X-RVN-Api-Key' => '91NknkOqck0+Jv0/7NUBBfixUKEjPwfY4ADVG4EmJpw='];

        self::assertSame(['https://full.example.com'], $this->getAllowedOrigins('GET', $fullKey));
        self::assertSame([], $this->getAllowedOrigins('GET', $trustedKey));
    }
}
