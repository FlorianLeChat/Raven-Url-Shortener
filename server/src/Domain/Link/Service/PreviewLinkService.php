<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\QrCodeWriter;
use App\Domain\Link\Exception\LinkExpired;
use App\Domain\Link\Exception\LinkDisabled;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Exception\LinkPreviewRefused;
use App\Domain\Instance\Exception\WebsiteAddressMissing;

/**
 * Tells anyone about a link without opening it: no visit is counted and no event is sent.
 *
 * @author Claude
 */
final readonly class PreviewLinkService
{
    public function __construct(private QrCodeWriter $qrCodeWriter)
    {
    }

    /**
     * Answers the link once its address may be told. A password or a visit limit guards the address: reading it here
     *  would go around them. That refusal comes before the one of an expired link, so a protected link never tells that
     *  it expired (see GetLinkDetailsService).
     * @throws LinkDisabled|LinkReported When the link is closed (see LinkAccessGuard::checkState()).
     * @throws LinkPreviewRefused When the link has a password or a visit limit.
     * @throws LinkExpired When the expiration date of the link has passed.
     *
     * @author Claude
     */
    public function preview(Link $link): Link
    {
        LinkAccessGuard::checkState($link);

        if (!empty($link->password) || $link->maxVisits !== null) {
            throw new LinkPreviewRefused();
        }

        if ($link->expiresAt !== null && $link->expiresAt <= new DateTimeImmutable()) {
            throw new LinkExpired();
        }

        return $link;
    }

    /**
     * Draws the QR code of the link, under the identifier the caller knows it by: a caller who only has its UUID does
     *  not learn its slug.
     * @return string Bytes of a PNG image.
     * @throws LinkDisabled|LinkReported When the link is closed (see LinkAccessGuard::checkState()).
     * @throws WebsiteAddressMissing When the short links have no address yet.
     *
     * @author Claude
     */
    public function drawQrCode(Link $link, string $identifier): string
    {
        LinkAccessGuard::checkState($link);

        return $this->qrCodeWriter->draw($identifier);
    }
}
