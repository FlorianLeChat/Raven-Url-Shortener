<?php

declare(strict_types=1);

namespace App\Infrastructure\QrCode;

use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Encoder\ByteMatrix;
use App\Domain\Link\Port\QrCodeWriter;
use App\Infrastructure\ShortLinkAddress;
use BaconQrCode\Common\ErrorCorrectionLevel;
use App\Domain\Instance\Exception\WebsiteAddressMissing;

/**
 * Draws the QR codes as PNG images. The library computes the modules and this class writes the image, one bit per
 *  pixel: the image renderers of the library need the Imagick or GD extension, which the server does not have.
 *
 * @author Claude
 */
final readonly class PngQrCodeWriter implements QrCodeWriter
{
    /**
     * Side of a module, in pixels.
     *
     * @author Claude
     */
    private const int SCALE = 10;

    /**
     * Width of the white border the standard requires, in modules.
     *
     * @author Claude
     */
    private const int MARGIN = 4;

    private const string SIGNATURE = "\x89PNG\r\n\x1a\n";

    public function __construct(private ShortLinkAddress $address)
    {
    }

    /**
     * Writes a chunk of the image: its length, its type, its data and their checksum.
     *
     * @author Claude
     */
    private static function writeChunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }

    /**
     * Writes the lines of pixels, a bit each, 1 for white. Each line starts with a byte naming its filter, none here.
     *
     * @author Claude
     */
    private static function writePixels(ByteMatrix $matrix): string
    {
        $pixels = '';
        $width = $matrix->getWidth();

        for ($row = -self::MARGIN; $row < $width + self::MARGIN; $row++) {
            $bits = '';

            for ($column = -self::MARGIN; $column < $width + self::MARGIN; $column++) {
                $isInside = min($row, $column) >= 0 && max($row, $column) < $width;
                $isDark = $isInside && $matrix->get($column, $row) === 1;
                $bits .= str_repeat($isDark ? '0' : '1', self::SCALE);
            }

            $bytes = array_map(
                static fn (string $byte): string => chr((int) bindec(str_pad($byte, 8, '1'))),
                str_split($bits, 8)
            );

            $pixels .= str_repeat("\0" . implode('', $bytes), self::SCALE);
        }

        return $pixels;
    }

    public function draw(string $identifier): string
    {
        $address = $this->address->build($identifier);

        if ($address === '') {
            throw new WebsiteAddressMissing();
        }

        $matrix = Encoder::encode($address, ErrorCorrectionLevel::M())->getMatrix();
        $side = ($matrix->getWidth() + 2 * self::MARGIN) * self::SCALE;

        return self::SIGNATURE
            . self::writeChunk('IHDR', pack('NNC5', $side, $side, 1, 0, 0, 0, 0))
            . self::writeChunk('IDAT', (string) gzcompress(self::writePixels($matrix)))
            . self::writeChunk('IEND', '');
    }
}
