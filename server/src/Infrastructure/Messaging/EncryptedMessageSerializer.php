<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use SodiumException;
use SensitiveParameter;
use Random\RandomException;
use UnexpectedValueException;
use Symfony\Component\Messenger\Envelope;
use App\Infrastructure\Security\SecretBox;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

/**
 * Serializes the messages of the queues like PhpSerializer, then encrypts their body with the `ENCRYPTION_KEY`
 *  of the server (see SecretBox): an event copies the webhook secret or the MQTT password of its link, encrypted
 *  at rest in the link tables, and must not lie in clear in the queue table.
 */
final readonly class EncryptedMessageSerializer implements SerializerInterface
{
    private PhpSerializer $serializer;

    /**
     * @param string $encryptionKey `ENCRYPTION_KEY`, 32 bytes encoded in base64 (checked by the kernel).
     */
    public function __construct(#[SensitiveParameter] private string $encryptionKey)
    {
        $this->serializer = new PhpSerializer();
    }

    /**
     * Builds the box of the key when a message goes through a queue: the kernel boots without any key
     *  to warm the cache of the Docker image.
     */
    private function getSecretBox(): SecretBox
    {
        return new SecretBox((string) base64_decode($this->encryptionKey, true));
    }

    /**
     * {@inheritDoc}
     * A body that is not encrypted is refused rather than unserialized: only this serializer writes the queues.
     *
     * @param array{body: string, headers?: array<string, string>} $encodedEnvelope
     * @throws MessageDecodingFailedException When the body is not encrypted, altered or encrypted with another key.
     * @throws SodiumException When the key is not 32 bytes long.
     */
    public function decode(array $encodedEnvelope): Envelope
    {
        if (!SecretBox::isEncrypted($encodedEnvelope['body'])) {
            throw new MessageDecodingFailedException('The message is not encrypted.');
        }

        try {
            $encodedEnvelope['body'] = $this->getSecretBox()->decrypt($encodedEnvelope['body']);
        } catch (UnexpectedValueException $exception) {
            throw new MessageDecodingFailedException($exception->getMessage(), 0, $exception);
        }

        return $this->serializer->decode($encodedEnvelope);
    }

    /**
     * {@inheritDoc}
     * @return array{body: string, headers?: array<string, string>}
     * @throws RandomException|SodiumException
     */
    public function encode(Envelope $envelope): array
    {
        $encodedEnvelope = $this->serializer->encode($envelope);
        $encodedEnvelope['body'] = $this->getSecretBox()->encrypt($encodedEnvelope['body']);

        return $encodedEnvelope;
    }
}
