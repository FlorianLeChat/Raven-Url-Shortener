<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Fixture;

use DateTimeImmutable;
use App\Domain\Shared\SecretKey;
use Doctrine\Persistence\ObjectManager;
use App\Domain\AccessKey\Entity\AccessKey;
use Doctrine\Bundle\FixturesBundle\Fixture;
use App\Domain\AccessKey\Enum\AccessKeyCapability;

/**
 * Access keys of the tests, found by their name. Tests send the clear values hashed here.
 */
final class AccessKeyFixture extends Fixture
{
    /**
     * Clear value of the administrator API key the tests send as `Authorization: Bearer <key>`.
     *
     * @author Claude
     */
    public const string ADMIN_KEY = '+w44rodX5PxRpWVfAg9LsgyiRRgR/47kGABc0Edg9tg=';

    /**
     * Builds a key from its clear value.
     *
     * @param list<string> $capabilities
     */
    private function createAccessKey(string $name, string $plainKey, array $capabilities): AccessKey
    {
        $accessKey = new AccessKey();
        $accessKey->name = $name;
        $accessKey->key = SecretKey::hash($plainKey);
        $accessKey->capabilities = $capabilities;

        return $accessKey;
    }

    /**
     * Saves five keys: the administrator API key, granting `admin`, one granting every other capability without
     *  expiration date, one granting only `trusted_links`, one expired and one revoked, both granting every other
     *  capability. Each of the full, trusted and expired keys declares a browser origin named after it.
     */
    public function load(ObjectManager $manager): void
    {
        $capabilities = array_values(array_diff(AccessKeyCapability::values(), [AccessKeyCapability::Admin->value]));

        $adminKey = $this->createAccessKey('admin', self::ADMIN_KEY, [AccessKeyCapability::Admin->value]);

        $fullKey = $this->createAccessKey('full', 'ysvT1q67SCh7h+jAqC/gbrISbIMsuCBONZL4sK8/Urs=', $capabilities);
        $fullKey->allowedOrigins = ['https://full.example.com'];

        $trustedKey = $this->createAccessKey('trusted', '91NknkOqck0+Jv0/7NUBBfixUKEjPwfY4ADVG4EmJpw=', [
            AccessKeyCapability::TrustedLinks->value
        ]);
        $trustedKey->allowedOrigins = ['https://trusted.example.com'];
        $trustedKey->expiresAt = new DateTimeImmutable('+6 months');

        $expiredKey = $this->createAccessKey('expired', 'hbUS0gq8vnS1We2OZXeEntKRHcIfyTxV6daeVYLg2IA=', $capabilities);
        $expiredKey->allowedOrigins = ['https://expired.example.com'];
        $expiredKey->expiresAt = new DateTimeImmutable('2014-01-01 00:00:00');

        $revokedKey = $this->createAccessKey('revoked', '8Tn5q3RP4gg//sM0VrmKpAjDnacq0VfYxXWvB1db81I=', $capabilities);
        $revokedKey->revokedAt = new DateTimeImmutable('2020-01-01 00:00:00');

        $manager->persist($adminKey);
        $manager->persist($fullKey);
        $manager->persist($trustedKey);
        $manager->persist($expiredKey);
        $manager->persist($revokedKey);
        $manager->flush();
    }
}
