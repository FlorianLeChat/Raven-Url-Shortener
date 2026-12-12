<?php

declare(strict_types=1);

namespace App\Action\Reminder;

use App\Responder\ReminderResponder;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Response;
use App\Action\Request\ConfirmReminderRequest;
use App\Domain\Link\Service\ConfirmReminderService;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint confirming the address an owner left to be reminded before the API key of their link expires,
 *  with the token of the email sent to it. The token is the only credential: no API key is needed.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/reminder-email/confirm',
    requirements: ['version' => '1'],
    methods: ['POST'],
    stateless: true
)]
final class ConfirmReminderEmailAction extends AbstractController
{
    public function __construct(
        private readonly ConfirmReminderService $service,
        private readonly ReminderResponder $responder
    ) {
    }

    /**
     * Confirms the address holding the token and answers with an empty 204 response.
     *
     * @author Claude
     */
    public function __invoke(
        #[MapRequestPayload(validationFailedStatusCode: 400)]
        ConfirmReminderRequest $input = new ConfirmReminderRequest()
    ): Response {
        $this->service->confirm($input->token);

        return $this->responder->confirmed();
    }
}
