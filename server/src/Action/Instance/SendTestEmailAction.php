<?php

declare(strict_types=1);

namespace App\Action\Instance;

use App\Responder\InstanceResponder;
use App\Infrastructure\Http\OriginListener;
use App\Action\Request\SendTestEmailRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\Instance\Service\TestEmailService;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting the administrator try the mail server saved in the settings of the instance.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/instance/test-email',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class SendTestEmailAction extends AbstractController
{
    public function __construct(
        private readonly TestEmailService $service,
        private readonly InstanceResponder $responder
    ) {
    }

    /**
     * Sends the test email in the language of the request and answers an empty 204 response once the mail server
     *  accepted it.
     *
     * @author Claude
     */
    public function __invoke(
        Request $request,
        #[MapRequestPayload(validationFailedStatusCode: 400)]
        SendTestEmailRequest $input = new SendTestEmailRequest()
    ): Response {
        $this->service->sendTestEmail($input->email, $request->getLocale());

        return $this->responder->done();
    }
}
