<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use JsonException;
use DateTimeImmutable;
use App\Domain\Shared\Message;
use AltchaOrg\Altcha\V1\Altcha;
use Symfony\Component\Lock\LockFactory;
use App\Domain\Shared\ValidationFailed;
use AltchaOrg\Altcha\V1\ChallengeOptions;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Creates the ALTCHA proof of work challenges and checks their solutions while the administrator keeps the CAPTCHA
 *  on (see CaptchaSettings), whether the API is private or public. The challenges are signed with the key of the
 *  settings, read at each call, so turning the CAPTCHA on or off applies at once. Scripts and integrations skip it
 *  with an access key granting the `captcha_bypass` capability.
 * The browser solves the challenge with `altcha-lib` and sends the base64 payload in the `captcha` body field.
 * A solution is accepted once: the first request acquires a lock on its challenge, never released,
 *  which expires with the challenge. The lock is atomic, so concurrent requests cannot both use it.
 * The lock lives in the database, shared by every server and already needed by the write requests: a store
 *  local to one server, such as files, would let each server accept the same solution once.
 *  When the database cannot be reached, the write requests answer a 503 error.
 *
 * @see https://altcha.org/docs/v2/security-recommendations/#replay-attacks
 */
final readonly class CaptchaVerifier
{
    /**
     * Attribute of the sub-request of an AI assistant the administrator lets create a link without the CAPTCHA (see
     *  McpToolCaller). ClientLinkCreationLimiter then holds it to fewer links.
     *
     * @author Claude
     */
    public const string IS_EXEMPT = '_captcha_exempt';

    public const int CHALLENGE_LIFETIME = 60;
    public const int CHALLENGE_MAX_NUMBER = 100_000;

    private const string FIELD_NAME = 'captcha';
    private const string LOCK_KEY_PREFIX = 'captcha.';

    public function __construct(
        private LockFactory $lockFactory,
        private TranslatorInterface $translator,
        private InstanceSettingsRepository $settings
    ) {
    }

    /**
     * Builds the ALTCHA client signing with the key of the settings. The key is drawn when the settings are first saved
     *  with the CAPTCHA on (see InstanceSettings::apply()), and the challenges are only created and checked while it is on.
     *
     * @author Claude
     */
    private function createAltcha(): Altcha
    {
        return new Altcha((string) $this->settings->get()->captcha->hmacKey);
    }

    /**
     * Tells whether the write requests of the front-end must carry a solved challenge.
     */
    public function isRequired(): bool
    {
        return $this->settings->get()->captcha->isActive();
    }

    /**
     * Creates a signed challenge expiring after `CHALLENGE_LIFETIME` seconds, with the keys `altcha-lib` reads.
     *
     * @param int $difficulty Times the highest number to try is multiplied by (see CaptchaDifficulty).
     * @return array{algorithm: string, challenge: string, maxnumber: int, salt: string, signature: string}
     */
    public function createChallenge(int $difficulty = 1): array
    {
        $expires = new DateTimeImmutable()->setTimestamp(time() + self::CHALLENGE_LIFETIME);
        $challenge = $this->createAltcha()->createChallenge(new ChallengeOptions(
            maxNumber: self::CHALLENGE_MAX_NUMBER * $difficulty,
            expires: $expires
        ));

        return [
            'algorithm' => $challenge->algorithm,
            'challenge' => $challenge->challenge,
            'maxnumber' => $challenge->maxNumber,
            'salt' => $challenge->salt,
            'signature' => $challenge->signature
        ];
    }

    /**
     * Checks the solution sent in the `captcha` field when the CAPTCHA is enabled, and marks it as used.
     * An administrator request needs none (see AdminApiKeyListener), nor does a request whose access key grants
     *  the `captcha_bypass` capability (see AccessKeyListener) or the one of an exempt AI assistant (see IS_EXEMPT).
     * The check runs before the action changes anything, so a refused request leaves no trace.
     * @throws ValidationFailed When the solution is missing, invalid, expired or already used.
     * @throws ServiceUnavailableHttpException When the lock store cannot be reached.
     */
    public function verifyRequest(Request $request): void
    {
        $isAdmin = $request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN);
        $isBypassed = AccessKeyListener::hasCapability($request, AccessKeyCapability::CaptchaBypass);

        $isExempt = $request->attributes->getBoolean(self::IS_EXEMPT);

        if ($isAdmin || $isBypassed || $isExempt || !$this->isRequired()) {
            return;
        }

        $payload = $request->getPayload()->get(self::FIELD_NAME);

        if (!is_string($payload) || $payload === '') {
            $this->throwViolation('CAPTCHA_MISSING_ERROR', 'missing');
        }

        try {
            $data = json_decode((string) base64_decode($payload, true), true, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->throwViolation('CAPTCHA_INVALID_ERROR', 'invalid');
        }

        $challenge = is_array($data) && is_string($data['challenge'] ?? null) ? $data['challenge'] : '';
        $isValidSolution = $this->createAltcha()->verifySolution($payload) && $this->lockChallenge($challenge);

        if (!$isValidSolution) {
            $this->throwViolation('CAPTCHA_INVALID_ERROR', 'invalid');
        }
    }

    /**
     * Acquires the lock marking the challenge as used, and tells whether no previous request held it.
     * @throws ServiceUnavailableHttpException When the lock store cannot be reached.
     */
    private function lockChallenge(string $challenge): bool
    {
        $lockKey = self::LOCK_KEY_PREFIX . hash('sha256', $challenge);

        try {
            return $this->lockFactory->createLock($lockKey, self::CHALLENGE_LIFETIME, false)->acquire();
        } catch (LockAcquiringException $exception) {
            $message = $this->translator->trans('unavailable', domain: 'captcha');

            throw new ServiceUnavailableHttpException(message: $message, previous: $exception);
        }
    }

    /**
     * @throws ValidationFailed Always, with one violation on the `captcha` field.
     */
    private function throwViolation(string $code, string $messageKey): never
    {
        throw ValidationFailed::single(self::FIELD_NAME, $code, null, new Message($messageKey, domain: 'captcha'));
    }
}
