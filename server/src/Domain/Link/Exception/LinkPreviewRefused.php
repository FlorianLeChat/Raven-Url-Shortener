<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal to tell where a link leads without opening it: its password or its visit limit guards that address.
 *
 * @author Claude
 */
final class LinkPreviewRefused extends LinkLocked
{
    public function __construct()
    {
        parent::__construct('preview_refused', translationDomain: 'link');
    }
}
