<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Monolog\Attribute\AsMonologProcessor;
use App\Infrastructure\EventListener\AdminApiKeyListener;

/**
 * Adds the credential the request presented to every record written after it was checked: `extra.credential`
 *  (`admin`, `access_key`, `private_api_key` or `link_api_key`), `extra.credential_status` (`accepted`
 *  or `rejected`) and, for an access key, `extra.access_key`, its identifier (see Credential).
 *  A request with the administrator API key is an `admin` one, whatever else it sends.
 */
#[AsMonologProcessor]
final readonly class CredentialProcessor implements ProcessorInterface
{
    public function __construct(private LoggedRequest $loggedRequest)
    {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $request = $this->loggedRequest->get();

        if ($request === null) {
            return $record;
        }

        $credential = $request->attributes->get(Credential::ATTRIBUTE);

        if ($request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN)) {
            $credential = ['credential' => Credential::ADMIN, 'credential_status' => Credential::ACCEPTED];
        }

        return is_array($credential) ? $record->with(extra: $record->extra + $credential) : $record;
    }
}
