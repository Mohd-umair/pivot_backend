<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Exports\PpeRegisterExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeRegisterRequest;
use App\Http\Resources\Ppe\PpeRegisterLineResource;
use App\Models\User;
use App\Services\Ppe\PpeRegister;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The PPE register (every item given, newest first) and its Excel file in the site form's layout. */
final class PpeRegisterController extends Controller
{
    public function __construct(private readonly PpeRegister $register) {}

    public function index(PpeRegisterRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();

        return PpeRegisterLineResource::collection(
            $this->register->query($user, $request->permission(), $filters)->paginate($request->perPage())->withQueryString()
        )->additional(['totals' => $this->register->totals($user, $request->permission(), $filters)]);
    }

    public function export(PpeRegisterRequest $request, SensitiveAccessLogger $log): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();

        $log->record(SensitiveAction::Export, $user, null, $request, [
            'export' => 'ppe_register',
            'filters' => array_filter($filters, static fn (mixed $v): bool => $v !== null && $v !== false && $v !== ''),
            'rows' => $this->register->totals($user, $request->permission(), $filters)['lines'],
        ]);

        $today = Carbon::now((string) config('induction.timezone'))->format('Y-m-d');

        return Excel::download(new PpeRegisterExport($this->register->query($user, $request->permission(), $filters)), "ppe-register-{$today}.xlsx");
    }
}
