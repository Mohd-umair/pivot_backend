<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hse\IssueHelmetTagRequest;
use App\Http\Requests\Hse\PrintStickersRequest;
use App\Http\Resources\Hse\HelmetTagResource;
use App\Models\Employee;
use App\Models\HelmetTag;
use App\Models\User;
use App\Services\Hse\HelmetStickerSheet;
use App\Services\Hse\HelmetTagIssuer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Helmet QR tags: issue / reissue / revoke one worker's tag, print sticker sheets. Needs qr.manage. */
final class HelmetTagController extends Controller
{
    public function __construct(private readonly HelmetTagIssuer $issuer) {}

    /** Issues a tag, or a new code when the worker already has one (the old tag stops working). */
    public function issue(IssueHelmetTagRequest $request, Employee $employee): JsonResponse
    {
        $hadTag = HelmetTag::query()->where('employee_id', $employee->id)->active()->exists();
        $tag = $hadTag
            ? $this->issuer->reissue($employee, $request->oldTagBecomes())
            : $this->issuer->ensureActiveTag($employee);

        return (new HelmetTagResource($tag))->response()->setStatusCode(201);
    }

    public function revoke(Employee $employee): Response
    {
        Gate::authorize('manageQr', $employee);

        if ($this->issuer->revoke($employee) === null) {
            throw ValidationException::withMessages(['tag' => 'This worker has no active helmet tag.']);
        }

        return response()->noContent();
    }

    /** A4 sticker sheet as PDF. "preview" leaves printed_at alone; "print" stamps it. Logged as an export. */
    public function print(PrintStickersRequest $request, HelmetStickerSheet $sheet, SensitiveAccessLogger $log): Response
    {
        $employees = $request->employees();
        $pdf = $sheet->render($employees, $request->isPrint());

        /** @var User $user */
        $user = $request->user();
        $log->record(SensitiveAction::Export, $user, null, $request, [
            'kind' => 'helmet_stickers',
            'mode' => $request->validated('mode'),
            'count' => $employees->count(),
        ]);

        $name = 'helmet-stickers-'.CarbonImmutable::now()->format('Ymd-Hi').'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->isPrint() ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
