<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\Solution;
use PHPUnit\Framework\TestCase;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use Symfony\Component\Lock\LockFactory;
use App\Domain\Shared\ValidationFailed;
use AltchaOrg\Altcha\SolveChallengeOptions;
use AltchaOrg\Altcha\CreateChallengeOptions;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use Symfony\Component\Lock\Store\InMemoryStore;
use App\Infrastructure\Security\CaptchaVerifier;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\Lock\PersistingStoreInterface;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Lock\Exception\LockStorageException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Tests of CaptchaVerifier, with the CAPTCHA disabled and enabled.
 */
final class CaptchaVerifierTest extends TestCase
{
    private const string HMAC_KEY = 'captcha-hmac-key';

    private function createVerifier(
        bool $isEnabled,
        string $hmacKey = self::HMAC_KEY,
        PersistingStoreInterface $lockStore = new InMemoryStore()
    ): CaptchaVerifier {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $settings = new InMemoryInstanceSettingsRepository();
        $settings->settings->captcha->enabled = $isEnabled;
        $settings->settings->captcha->hmacKey = $hmacKey;

        return new CaptchaVerifier(new LockFactory($lockStore), $translator, $settings);
    }

    /**
     * Creates a challenge solved at the first counter, so a test that is not about the work does none.
     *
     * @author Claude
     */
    private function createEasyChallenge(int $expiresAt): Challenge
    {
        return new Altcha(self::HMAC_KEY)->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2(),
            cost: 1,
            counter: 0,
            expiresAt: $expiresAt
        ));
    }

    /**
     * Solves a challenge as `altcha-lib` does in the browser and encodes the payload sent in the `captcha` field.
     */
    private function solve(Challenge $challenge): string
    {
        $solution = new Altcha()->solveChallenge(new SolveChallengeOptions($challenge, new Pbkdf2()));

        self::assertNotNull($solution);

        return new Payload($challenge, $solution)->toBase64();
    }

    /**
     * Runs the check on a request carrying the payload and returns the code of the violation, if any.
     */
    private function getViolationCode(CaptchaVerifier $verifier, ?string $payload): ?string
    {
        $body = $payload !== null ? ['captcha' => $payload] : [];

        try {
            $verifier->verifyRequest(new Request(request: $body));
        } catch (ValidationFailed $exception) {
            return $exception->violations['captcha'][0]->code;
        }

        return null;
    }

    public function testDisabledCaptcha(): void
    {
        $verifier = $this->createVerifier(false);

        self::assertFalse($verifier->isRequired());
        self::assertNull($this->getViolationCode($verifier, null));
    }

    public function testValidAndReplayedSolution(): void
    {
        $verifier = $this->createVerifier(true);
        $challenge = Challenge::fromArray($verifier->createChallenge());
        $payload = $this->solve($challenge);
        $counter = Payload::fromBase64($payload)->solution->counter;

        self::assertTrue($verifier->isRequired());
        self::assertSame(CaptchaVerifier::CHALLENGE_COST, $challenge->parameters->cost);
        self::assertGreaterThanOrEqual(CaptchaVerifier::CHALLENGE_MIN_COUNTER, $counter);
        self::assertLessThanOrEqual(CaptchaVerifier::CHALLENGE_MAX_COUNTER, $counter);
        self::assertNull($this->getViolationCode($verifier, $payload));
        self::assertSame('CAPTCHA_INVALID_ERROR', $this->getViolationCode($verifier, $payload));
    }

    public function testMissingSolution(): void
    {
        $verifier = $this->createVerifier(true);
        $adminRequest = new Request(attributes: [AdminApiKeyListener::IS_ADMIN => true]);
        $bypassRequest = new Request(attributes: [
            AccessKeyListener::CAPABILITIES => [AccessKeyCapability::CaptchaBypass->value]
        ]);

        $verifier->verifyRequest($adminRequest);
        $verifier->verifyRequest($bypassRequest);

        self::assertSame('CAPTCHA_MISSING_ERROR', $this->getViolationCode($verifier, null));
        self::assertSame('CAPTCHA_MISSING_ERROR', $this->getViolationCode($verifier, ''));
    }

    public function testInvalidSolution(): void
    {
        $verifier = $this->createVerifier(true);
        $otherKeyVerifier = $this->createVerifier(true, 'another-hmac-key');

        $challenge = $this->createEasyChallenge(time() + CaptchaVerifier::CHALLENGE_LIFETIME);
        $payload = $this->solve($challenge);
        $expiredPayload = $this->solve($this->createEasyChallenge(time() - 1));
        $unsolvedPayload = new Payload($challenge, new Solution(1, str_repeat('0', 64)))->toBase64();

        self::assertSame('CAPTCHA_INVALID_ERROR', $this->getViolationCode($verifier, 'not base64'));
        self::assertSame('CAPTCHA_INVALID_ERROR', $this->getViolationCode($verifier, $expiredPayload));
        self::assertSame('CAPTCHA_INVALID_ERROR', $this->getViolationCode($verifier, $unsolvedPayload));
        self::assertSame('CAPTCHA_INVALID_ERROR', $this->getViolationCode($otherKeyVerifier, $payload));
        self::assertNull($this->getViolationCode($verifier, $payload));
    }

    public function testUnavailableLockStore(): void
    {
        $lockStore = $this->createStub(PersistingStoreInterface::class);
        $lockStore->method('save')->willThrowException(new LockStorageException('Connection refused'));
        $verifier = $this->createVerifier(true, lockStore: $lockStore);

        $challenge = $this->createEasyChallenge(time() + CaptchaVerifier::CHALLENGE_LIFETIME);

        $this->expectException(ServiceUnavailableHttpException::class);
        $this->expectExceptionMessage('unavailable');

        $verifier->verifyRequest(new Request(request: ['captcha' => $this->solve($challenge)]));
    }
}
