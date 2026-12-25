<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use Random\Randomizer;
use Random\RandomException;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Instance\Service\InstanceSettingsService;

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
     * Slugs drawn at most while the drawn one is in use, before SlugAvailability refuses the last one.
     */
    private const int SLUG_DRAWS = 5;

    public function __construct(
        private LinkRepository $repository,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Draws a random slug, with as many letters and digits as the administrator set (see LinkSettings), again while it
     *  is in use, SLUG_DRAWS times at most: the caller still checks the returned slug with SlugAvailability.
     * @throws RandomException
     */
    public function generate(): string
    {
        $length = $this->instanceSettings->getSettings()->links->randomSlugLength;
        $randomizer = new Randomizer();
        $draws = 0;

        do {
            $slug = $randomizer->getBytesFromString(self::SLUG_CHARACTERS, $length);
            $draws++;
        } while ($draws < self::SLUG_DRAWS && $this->repository->isSlugTaken($slug));

        return $slug;
    }
}
