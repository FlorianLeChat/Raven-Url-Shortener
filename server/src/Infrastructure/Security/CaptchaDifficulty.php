<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Shared\Caller;
use App\Domain\Link\Port\LinkCreationPace;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Makes the CAPTCHA challenges harder while links are created in a rush: the work grows by one share every LINKS_PER_STEP
 *  links of the last hour, up to MAXIMUM shares. The links are counted by a limiter that refuses nothing (see
 *  `config/packages/rate_limiter.php`). While no store answers, the count reads empty and the challenges stay easy.
 *
 * @author Claude
 */
final readonly class CaptchaDifficulty implements LinkCreationPace
{
    /**
     * Links created in an hour that make the challenges harder by one share.
     *
     * @author Claude
     */
    public const int LINKS_PER_STEP = 50;

    /**
     * Highest difficulty: a slow phone must still solve the challenge before it expires (see
     *  CaptchaVerifier::CHALLENGE_LIFETIME).
     *
     * @author Claude
     */
    public const int MAXIMUM = 5;

    /**
     * Key of the count, one for the whole instance.
     *
     * @author Claude
     */
    private const string INSTANCE_KEY = 'instance';

    public function __construct(private RateLimiterFactoryInterface $creationPaceLimiter)
    {
    }

    public function record(Caller $caller): void
    {
        if (!$caller->isAdmin && $caller->capabilities === []) {
            $this->creationPaceLimiter->create(self::INSTANCE_KEY)->consume();
        }
    }

    /**
     * Reads the difficulty of the next challenge: 1 at the usual pace, MAXIMUM at most.
     *
     * @author Claude
     */
    public function get(): int
    {
        $limit = $this->creationPaceLimiter->create(self::INSTANCE_KEY)->consume(0);
        $links = $limit->getLimit() - $limit->getRemainingTokens();

        return min(self::MAXIMUM, 1 + intdiv($links, self::LINKS_PER_STEP));
    }
}
