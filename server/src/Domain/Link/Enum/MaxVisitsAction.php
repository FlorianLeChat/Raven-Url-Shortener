<?php

declare(strict_types=1);

namespace App\Domain\Link\Enum;

/**
 * What happens to a link once its visit limit is reached, as chosen by its creator.
 * `expire` keeps the link, answering `410 Gone` until its owner raises the limit,
 *  `delete` deletes it right after the last visit allowed.
 */
enum MaxVisitsAction: string
{
    case Expire = 'expire';
    case Delete = 'delete';
}
