<?php

declare(strict_types=1);

namespace App\Domain\Link\Enum;

/**
 * Who vouched for a trusted link: the list of trusted domains (see TrustedDomains), an administrator, or an access key
 *  granting `trusted_links`.
 *
 * @author Claude
 */
enum TrustSource: string
{
    case Domain = 'domain';
    case AccessKey = 'access_key';
    case Administrator = 'administrator';
}
