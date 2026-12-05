<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use SodiumException;
use SensitiveParameter;
use Random\RandomException;
use UnexpectedValueException;

/**
 * Encrypts the secrets the API must read back in clear, such as the webhook secrets and the MQTT broker
 *  passwords of the links, with `sodium_crypto_secretbox()` and the `ENCRYPTION_KEY` of the server.
 *  A database dump without that key discloses none of them.
 * An encrypted value is `enc:v1:` followed by the base64 of the nonce and the cipher text. A value without
 *  this prefix was stored before the encryption and is read as it is, until `app:link-secrets-encrypt`
 *  encrypts it.
 */
final readonly class SecretBox
{
    /**
     * Prefix of an encrypted value, naming the version of its format.
     */
    public const string PREFIX = 'enc:v1:';

    /**
     * @param string $key 32 random bytes.
     */
    public function __construct(#[SensitiveParameter] private string $key)
    {
    }

    /**
     * Tells whether the stored value is encrypted, rather than stored in clear before the encryption.
     */
    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    /**
     * Encrypts the value with a new random nonce.
     * @throws RandomException|SodiumException
     */
    public function encrypt(#[SensitiveParameter] string $value): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, $this->key));
    }

    /**
     * Decrypts an encrypted value; returns a value stored in clear as it is.
     * @throws UnexpectedValueException When the value was altered or encrypted with another key.
     * @throws SodiumException
     */
    public function decrypt(string $value): string
    {
        if (!self::isEncrypted($value)) {
            return $value;
        }

        $payload = (string) base64_decode(substr($value, strlen(self::PREFIX)), true);
        $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipherText = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $isComplete = strlen($nonce) === SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $clearValue = $isComplete ? sodium_crypto_secretbox_open($cipherText, $nonce, $this->key) : false;

        if ($clearValue === false) {
            throw new UnexpectedValueException('The secret cannot be decrypted with ENCRYPTION_KEY.');
        }

        return $clearValue;
    }
}
