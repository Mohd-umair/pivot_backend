<?php

declare(strict_types=1);

namespace App\Services\Qr;

use App\Contracts\Qr\QrCodeGenerator;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;

/**
 * endroid/qr-code. Error correction "quartile" (25%) because helmet stickers
 * get scratched and dirty on site.
 */
final class EndroidQrCodeGenerator implements QrCodeGenerator
{
    public function pngDataUri(string $data, int $pixels = 300): string
    {
        return (new Builder(
            writer: new PngWriter,
            data: $data,
            errorCorrectionLevel: ErrorCorrectionLevel::Quartile,
            size: $pixels,
            margin: 0,
        ))->build()->getDataUri();
    }
}
