<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use Random\Randomizer;
use Random\RandomException;
use App\Domain\Link\Port\LinkRepository;

/**
 * Draws the random slug of a link created without one, or of a link whose owner asks for a new one.
 */
final readonly class SlugGenerator
{
    /**
     * Characters of a random slug.
     */
    private const string SLUG_CHARACTERS = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /**
     * Length of a random slug: 62^8 slugs, so a draw almost never meets a slug in use.
     */
    private const int SLUG_LENGTH = 8;

    /**
     * Slugs drawn at most while the drawn one is in use, before SlugAvailability refuses the last one.
     */
    private const int SLUG_DRAWS = 5;

    public function __construct(
        private LinkRepository $repository
    ) {
    }

    /**
     * Draws a random slug of SLUG_LENGTH letters and digits, again while it is in use, SLUG_DRAWS times at most:
     *  the caller still checks the returned slug with SlugAvailability.
     * @throws RandomException
     */
    public function generate(): string
    {
        $randomizer = new Randomizer();
        $draws = 0;

        do {
            $slug = $randomizer->getBytesFromString(self::SLUG_CHARACTERS, self::SLUG_LENGTH);
            $draws++;
        } while ($draws < self::SLUG_DRAWS && $this->repository->isSlugTaken($slug));

        return $slug;
    }
}
