<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

/**
 * Options of a link as the caller sent them, before LinkOptions reads them: only the options sent are present,
 *  so an option left out (kept on a replacement) can be told from one sent as `null` (turned off).
 */
final readonly class OptionsInput
{
    /**
     * @param array<string, mixed> $values Options sent, by name.
     */
    public function __construct(private array $values = [])
    {
    }

    /**
     * Copies the options with this one set, whatever the caller sent for it.
     *
     * @author Claude
     */
    public function with(string $option, mixed $value): self
    {
        return new self([$option => $value] + $this->values);
    }

    /**
     * Tells whether the caller sent the option, even as `null`.
     */
    public function has(string $option): bool
    {
        return array_key_exists($option, $this->values);
    }

    /**
     * Value of a text option the caller sent, `null` turned into the empty string that removes it,
     *  or null when the caller left it out.
     */
    public function getString(string $option): ?string
    {
        if (!$this->has($option)) {
            return null;
        }

        $value = $this->values[$option];

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Value of a list option, empty when the caller sent none or `null`.
     *
     * @return mixed[]
     */
    public function getList(string $option): array
    {
        $value = $this->values[$option] ?? [];

        return is_array($value) ? $value : [];
    }

    /**
     * Tells whether the caller sent `true` for the option.
     */
    public function isTrue(string $option): bool
    {
        return ($this->values[$option] ?? null) === true;
    }
}
