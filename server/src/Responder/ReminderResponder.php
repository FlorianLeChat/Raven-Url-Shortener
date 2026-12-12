<?php

declare(strict_types=1);

namespace App\Responder;

use Symfony\Component\HttpFoundation\Response;

/**
 * Builds the responses of the reminder endpoints. It holds no state: a FrankenPHP worker keeps it from one request
 *  to the next.
 *
 * @author Claude
 */
final readonly class ReminderResponder
{
    /**
     * Answers a confirmed reminder address with an empty body.
     *
     * @author Claude
     */
    public function confirmed(): Response
    {
        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
