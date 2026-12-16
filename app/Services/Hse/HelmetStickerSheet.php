<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Contracts\Qr\QrCodeGenerator;
use App\Models\Employee;
use App\Models\HelmetTag;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A4 sheet of helmet stickers (3 x 6 per page): QR, name, employee no, blood
 * group, project. Workers without an active tag get one first. A preview does
 * not stamp printed_at; a print does.
 */
final readonly class HelmetStickerSheet
{
    public const int PER_PAGE = 18;

    public function __construct(
        private HelmetTagIssuer $issuer,
        private QrCodeGenerator $qr,
    ) {}

    /** @param Collection<int, Employee> $employees */
    public function render(Collection $employees, bool $markPrinted): string
    {
        $base = rtrim((string) config('induction.qr_base_url'), '/');

        $stickers = $employees->map(function (Employee $e) use ($base): array {
            $tag = $this->issuer->ensureActiveTag($e);

            return [
                'tag' => $tag,
                'qr' => $this->qr->pngDataUri($base.'/'.$tag->tag_code, 360),
                'full_name' => $e->full_name,
                'employee_no' => $e->employee_no,
                'blood_group' => $e->blood_group?->value,
                'project' => $e->currentProject?->code,
            ];
        });

        $pdf = Pdf::loadView('pdf.helmet-stickers', [
            'pages' => $stickers->chunk(self::PER_PAGE),
            'company' => (string) config('app.name'),
        ])->setPaper('a4', 'portrait')->output();

        if ($markPrinted) {
            HelmetTag::query()
                ->whereIn('id', $stickers->map(fn (array $s): int => $s['tag']->id))
                ->update(['printed_at' => CarbonImmutable::now()]);
        }

        return $pdf;
    }
}
