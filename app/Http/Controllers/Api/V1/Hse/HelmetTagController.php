<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hse\HelmetTagListRequest;
use App\Http\Requests\Hse\IssueHelmetTagRequest;
use App\Http\Requests\Hse\PrintStickersRequest;
use App\Http\Resources\Hse\HelmetTagResource;
use App\Http\Resources\Hse\HelmetTagRowResource;
use App\Models\Employee;
use App\Models\HelmetTag;
use App\Models\User;
use App\Services\Hse\HelmetStickerSheet;
use App\Services\Hse\HelmetTagIssuer;
use App\Services\Hse\HelmetTagRoster;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Helmet QR tags (QR & Stickers page): the workers whose tags the user
 * may see, counts per tag state, issue / reissue / revoke one worker's tag,
 * print sticker sheets. The routes name the qr.tags permission of each.
 */
final class HelmetTagController extends Controller
{
    public function __construct(
        private readonly HelmetTagIssuer $issuer,
        private readonly HelmetTagRoster $roster,
    ) {}

    /** Workers on projects where the user holds qr.tags.view, each with their active tag. */
    public function index(HelmetTagListRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return HelmetTagRowResource::collection(
            $this->roster->query($user, $request->filters())->paginate($request->perPage())->withQueryString()
        );
    }

    /** Counts per tag state for the same filters (the tag filter itself is ignored). */
    public function summary(HelmetTagListRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $this->roster->summary($user, $request->filters())]);
    }

    /** "Select all that match": ids of the first workers a sticker sheet can hold. */
    public function ids(HelmetTagListRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->roster->selectable($user, $request->filters(), PrintStickersRequest::MAX);

        return response()->json(['data' => [...$result, 'limit' => PrintStickersRequest::MAX]]);
    }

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
        Gate::authorize('revokeQr', $employee);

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
