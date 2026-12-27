<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Instance\Exception\WebsiteAddressMissing;

/**
 * Draws the QR codes of the short links.
 *
 * @author Claude
 */
interface QrCodeWriter
{
    /**
     * Draws the address of the short link as a PNG image.
     * @param string $identifier Slug or UUID the short link ends with.
     * @return string Bytes of the image.
     * @throws WebsiteAddressMissing When the short links have no address yet.
     *
     * @author Claude
     */
    public function draw(string $identifier): string;
}
