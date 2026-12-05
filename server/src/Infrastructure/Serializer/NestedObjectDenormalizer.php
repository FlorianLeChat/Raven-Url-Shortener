<?php

declare(strict_types=1);

namespace App\Infrastructure\Serializer;

use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

/**
 * Refuses a value that is not an object where a request body nests one (see App\Action\Request), such as
 *  `"options": "none"`: the object normalizer would read it as an object without any property, and the body
 *  would pass for one leaving its options out. The error is a type violation of the field, like any other
 *  value of the wrong type. A whole body that is not an object stays with the object normalizer.
 */
final class NestedObjectDenormalizer implements DenormalizerInterface
{
    /**
     * Namespace of the objects read from a request body.
     */
    private const string REQUEST_NAMESPACE = 'App\\Action\\Request\\';

    /**
     * {@inheritDoc}
     * Always throws: supportsDenormalization() only accepts a value to refuse.
     *
     * @param array<string, mixed> $context
     * @throws NotNormalizableValueException
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): never
    {
        $path = $context['deserialization_path'] ?? null;
        $path = is_string($path) ? $path : null;

        throw NotNormalizableValueException::createForUnexpectedDataType(
            sprintf('The type of the "%s" attribute must be "object", "%s" given.', $path, get_debug_type($data)),
            $data,
            ['object'],
            $path,
            true
        );
    }

    /**
     * {@inheritDoc}
     * Accepts a value that is not an array, nested in a request body where an object of a request body is expected.
     *
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): bool {
        $isNested = isset($context['deserialization_path']);

        return $isNested && !is_array($data) && str_starts_with($type, self::REQUEST_NAMESPACE);
    }

    /**
     * {@inheritDoc}
     * Not cacheable: the support depends on the value.
     *
     * @return array<string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return ['object' => false];
    }
}
