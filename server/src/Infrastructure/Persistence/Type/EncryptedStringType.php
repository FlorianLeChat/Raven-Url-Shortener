<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Type;

use LogicException;
use SodiumException;
use Random\RandomException;
use Doctrine\DBAL\Types\Type;
use App\Infrastructure\Security\SecretBox;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Platforms\AbstractPlatform;

/**
 * Doctrine type of a string encrypted at rest (see SecretBox): the entity holds the clear value,
 *  the database the encrypted one. A column with a `length` is a `VARCHAR`, a column without one a `TEXT`.
 * DBAL builds its types itself, with no service injected: Kernel::boot() hands the type its box,
 *  built from `ENCRYPTION_KEY`. Without that key, a value stored in clear is still read, but nothing
 *  can be encrypted or decrypted.
 */
final class EncryptedStringType extends Type
{
    public const string NAME = 'encrypted_string';

    private static ?SecretBox $secretBox = null;

    /**
     * Sets the box encrypting the values, null when `ENCRYPTION_KEY` is empty.
     */
    public static function useSecretBox(?SecretBox $secretBox): void
    {
        self::$secretBox = $secretBox;
    }

    /**
     * Tells whether the type can encrypt and decrypt, that is whether `ENCRYPTION_KEY` is set.
     */
    public static function hasSecretBox(): bool
    {
        return self::$secretBox !== null;
    }

    /**
     * @throws LogicException When `ENCRYPTION_KEY` is empty.
     */
    private static function getSecretBox(): SecretBox
    {
        return self::$secretBox ?? throw new LogicException('ENCRYPTION_KEY must be set to store the link secrets.');
    }

    /**
     * @param array<string, mixed> $column
     */
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return isset($column['length'])
            ? $platform->getStringTypeDeclarationSQL($column)
            : $platform->getClobTypeDeclarationSQL($column);
    }

    /**
     * Encrypts a string, then hands it to the conversion of DBAL.
     * @throws RandomException|SodiumException|ConversionException
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): mixed
    {
        $encryptedValue = is_string($value) ? self::getSecretBox()->encrypt($value) : null;

        return parent::convertToDatabaseValue($encryptedValue, $platform);
    }

    /**
     * Decrypts the value DBAL read; returns a value stored in clear as it is.
     * @throws SodiumException|ConversionException
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?string
    {
        $value = parent::convertToPHPValue($value, $platform);

        if (!is_string($value)) {
            return null;
        }

        return SecretBox::isEncrypted($value) ? self::getSecretBox()->decrypt($value) : $value;
    }
}
