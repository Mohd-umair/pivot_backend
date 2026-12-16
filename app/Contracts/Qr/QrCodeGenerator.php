<?php

declare(strict_types=1);

namespace App\Contracts\Qr;

/** Turns text (a scan URL) into a QR image. */
interface QrCodeGenerator
{
    /** A PNG data: URI, $pixels wide, with no quiet zone (the sticker layout adds it). */
    public function pngDataUri(string $data, int $pixels = 300): string;
}
