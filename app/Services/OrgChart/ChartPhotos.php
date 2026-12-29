<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Models\Employee;
use App\Services\Employees\EmployeePhoto;
use GdImage;
use Illuminate\Support\Facades\Cache;

/**
 * Small photos for the boxes of a chart. A chart has hundreds of people, so
 * the full photo (up to 1 MB) is made small once and remembered.
 */
final readonly class ChartPhotos
{
    private const int SIDE = 112; // shown at 40 to 56 px, sharp on phones too

    public function __construct(private EmployeePhoto $photos) {}

    public function small(Employee $employee): ?string
    {
        $fileId = $employee->getAttribute('photo_file_id');
        if ($fileId === null) {
            return null;
        }

        // A new photo is a new file, so an old one is never shown again.
        return Cache::remember("org-chart.photo.{$fileId}", now()->addDays(30), fn (): string => $this->make($employee)) ?: null;
    }

    private function make(Employee $employee): string
    {
        $full = $this->photos->dataUri($employee);
        if ($full === null || ! function_exists('imagecreatefromstring')) {
            return (string) $full;
        }

        $image = @imagecreatefromstring((string) base64_decode(substr($full, strpos($full, ',') + 1), true));
        if (! $image instanceof GdImage) {
            return ''; // not a readable picture: the initials are shown
        }

        // The middle square, slightly up: faces are in the upper part of a portrait.
        $side = min(imagesx($image), imagesy($image));
        $small = imagecreatetruecolor(self::SIDE, self::SIDE);
        imagefill($small, 0, 0, (int) imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $image, 0, 0, intdiv(imagesx($image) - $side, 2), intdiv(imagesy($image) - $side, 4), self::SIDE, self::SIDE, $side, $side);
        ob_start();
        imagejpeg($small, null, 80);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }
}
