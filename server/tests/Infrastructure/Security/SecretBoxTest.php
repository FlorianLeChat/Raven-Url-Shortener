<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use LogicException;
use UnexpectedValueException;
use PHPUnit\Framework\TestCase;
use App\Infrastructure\Security\SecretBox;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Tests of SecretBox and of EncryptedStringType, which stores its values.
 */
final class SecretBoxTest extends TestCase
{
    public function testEncryptAndDecrypt(): void
    {
        $box = new SecretBox(str_repeat('k', SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $encrypted = $box->encrypt('webhook_secret');

        self::assertStringStartsWith(SecretBox::PREFIX, $encrypted);
        self::assertNotSame($encrypted, $box->encrypt('webhook_secret'));
        self::assertSame('webhook_secret', $box->decrypt($encrypted));
        self::assertSame('stored in clear', $box->decrypt('stored in clear'));

        $otherBox = new SecretBox(str_repeat('o', SODIUM_CRYPTO_SECRETBOX_KEYBYTES));

        foreach ([$otherBox->encrypt('webhook_secret'), SecretBox::PREFIX . 'c2hvcnQ='] as $unreadable) {
            try {
                $box->decrypt($unreadable);
                self::fail('A value encrypted with another key, or truncated, should not be decrypted.');
            } catch (UnexpectedValueException $exception) {
                self::assertSame('The secret cannot be decrypted with ENCRYPTION_KEY.', $exception->getMessage());
            }
        }
    }

    public function testEncryptedStringType(): void
    {
        $type = new EncryptedStringType();
        $platform = new SQLitePlatform();

        self::assertSame('VARCHAR(255)', $type->getSQLDeclaration(['length' => 255], $platform));
        self::assertSame('CLOB', $type->getSQLDeclaration([], $platform));
        self::assertNull($type->convertToDatabaseValue(null, $platform));
        self::assertNull($type->convertToPHPValue(null, $platform));
        self::assertSame('stored in clear', $type->convertToPHPValue('stored in clear', $platform));

        EncryptedStringType::useSecretBox(null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ENCRYPTION_KEY must be set to store the link secrets.');

        $type->convertToDatabaseValue('webhook_secret', $platform);
    }
}
