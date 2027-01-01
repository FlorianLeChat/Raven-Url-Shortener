<?php

declare(strict_types=1);

namespace App\Action\Captcha;

use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint of the former CAPTCHA challenges, which relied on ALTCHA v1. It always answers `410 Gone`, whether the
 *  CAPTCHA is on or off, and points a client left on it to the current endpoint (see V2GetCaptchaChallengeAction).
 *
 * @author Claude
 */
#[Route(
    '/v{version}/captcha',
    requirements: ['version' => '1'],
    methods: ['GET'],
    stateless: true
)]
final class V1GetCaptchaChallengeAction extends AbstractController
{
    /**
     * Unix timestamp of the deprecation, 7 April 2026 at midnight UTC.
     *
     * @author Claude
     */
    private const int DEPRECATED_AT = 1_775_520_000;

    /**
     * Unix timestamp of the removal, 7 October 2026 at midnight UTC: six months after the deprecation.
     *
     * @author Claude
     */
    private const int REMOVED_AT = 1_791_331_200;

    /**
     * API documentation, relative to this endpoint: the API may be served under a path of its host.
     *
     * @author Claude
     */
    private const string DOCUMENTATION = '../docs';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /**
     * Refuses the request with the standard headers of a removed endpoint: `Deprecation` (RFC 9745), `Sunset`
     *  (RFC 8594) and `Link`, which gives the endpoint that replaces it (RFC 5829) and the documentation.
     * @throws GoneHttpException Always.
     *
     * @author Claude
     */
    public function __invoke(): JsonResponse
    {
        $successor = $this->generateUrl(
            V2GetCaptchaChallengeAction::class,
            ['version' => 2],
            UrlGeneratorInterface::RELATIVE_PATH
        );

        $links = [
            sprintf('<%s>; rel="successor-version"', $successor),
            sprintf('<%s>; rel="deprecation"; type="text/html"', self::DOCUMENTATION)
        ];

        throw new GoneHttpException($this->translator->trans('v1_removed', domain: 'captcha'), headers: [
            'Link' => implode(', ', $links),
            'Sunset' => gmdate('D, d M Y H:i:s \G\M\T', self::REMOVED_AT),
            'Deprecation' => '@' . self::DEPRECATED_AT
        ]);
    }
}
