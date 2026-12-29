<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\HelmetTagStatus;
use App\Enums\SensitiveAction;
use App\Events\TagScanned;
use App\Http\Resources\Employees\ComplianceSummary;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\HelmetTag;
use App\Models\User;
use App\Services\Compliance\ComplianceWindow;
use App\Services\Employees\EmployeePhoto;
use App\Support\Auth\ComplianceVisibility;
use Illuminate\Http\Request;

/**
 * Answers a helmet scan. Three outcomes, every one logged (qr_scan):
 *  - invalid: unknown, lost or revoked code;
 *  - limited: anyone without qr.tags.scan on the worker's project sees only
 *    name, photo and project (enough to return a helmet, not to profile someone);
 *  - full:    the emergency card. The medical-alert flag is added only for
 *    holders of medical.diseases.view; the diagnosis itself is never shown.
 */
final readonly class HelmetScanService
{
    public function __construct(
        private SensitiveAccessLogger $log,
        private ComplianceWindow $window,
        private EmployeePhoto $photos,
    ) {}

    /** @return array<string, mixed>|null null = invalid tag */
    public function scan(string $code, ?User $user, Request $request): ?array
    {
        $tag = HelmetTag::query()
            ->where('tag_code', strtolower($code))
            ->where('status', HelmetTagStatus::Active->value)
            ->first();
        // A scan is public: the worker is found regardless of the scanner's projects.
        $employee = $tag === null ? null : Employee::query()->withoutGlobalScopes()
            ->with(['currentProject:id,public_id,code,name', 'position:id,public_id,title'])
            ->find($tag->employee_id);

        if ($tag === null || $employee === null) {
            $this->log->record(SensitiveAction::QrScan, $user, null, $request, [
                'result' => 'invalid',
                'code' => substr(strtolower($code), 0, 40),
            ]);

            return null;
        }

        $full = $user !== null && $user->can('scanCard', $employee);
        $medical = $full && $user->can('medical.diseases.view', $employee);

        $this->log->record(SensitiveAction::QrScan, $user, $employee, $request, array_filter([
            'result' => $full ? 'full' : 'limited',
            'tag' => $tag->public_id,
            'medical_flag_shown' => $medical ?: null,
        ]));
        TagScanned::dispatch($tag, $user, $full ? 'full' : 'limited');

        return $full ? $this->card($employee, $medical) : $this->limited($employee, $user !== null);
    }

    /** @return array<string, mixed> */
    private function limited(Employee $employee, bool $signedIn): array
    {
        return [
            'access' => 'limited',
            'employee' => [
                'full_name' => $employee->full_name,
                'photo' => $this->photos->dataUri($employee),
                'project' => $this->project($employee),
            ],
            'message' => $signedIn
                ? 'You do not have access to the emergency card for this project. In an emergency, call the site HSE officer.'
                : 'This helmet belongs to a Pivot Engineering worker. Sign in to see the emergency card. In an emergency, call the site HSE officer.',
        ];
    }

    /** @return array<string, mixed> */
    private function card(Employee $employee, bool $medical): array
    {
        $employee->load([
            // The scanner may hold qr.tags.scan without employees.list.view: skip ProjectScope here.
            'compliance' => fn ($q) => $q->withoutGlobalScopes(),
            'emergencyContacts' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('id'),
        ]);
        $contact = $employee->emergencyContacts->first();
        $compliance = ComplianceSummary::of($employee->compliance, ComplianceVisibility::everything());

        return [
            'access' => 'full',
            'employee' => [
                'id' => $employee->public_id,
                'full_name' => $employee->full_name,
                'employee_no' => $employee->employee_no,
                'status' => $employee->status->value,
                'photo' => $this->photos->dataUri($employee),
                'project' => $this->project($employee),
                'position' => $employee->position?->title,
                'blood_group' => $employee->blood_group?->value,
                'primary_contact' => $contact === null ? null : [
                    'contact_name' => $contact->contact_name,
                    'relationship' => $contact->relationship,
                    'phone' => $contact->phone,
                    'alt_phone' => $contact->alt_phone,
                ],
                'induction' => [
                    'status' => $compliance['induction_status'] ?? null,
                    'last_on' => $compliance['last_induction_on'] ?? null,
                    'next_due' => $compliance['next_refresher_due'] ?? null,
                ],
                'certificates' => $this->validCertificates($employee),
                'medical_alert' => $medical
                    ? $employee->diseases()->where('is_active', true)->exists()
                    : null,
            ],
        ];
    }

    /**
     * Certificates valid today (no expiry, or expiring today or later), newest
     * expiry first, one per certificate type.
     *
     * @return list<array{type: string, expires_on: string|null, status: string|null}>
     */
    private function validCertificates(Employee $employee): array
    {
        $today = $this->window->today();

        return array_values($employee->certificates()
            ->with('certificateType:id,name')
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', $today->toDateString()))
            ->orderByRaw('expires_on IS NULL DESC')
            ->orderByDesc('expires_on')
            ->get()
            ->unique('certificate_type_id')
            ->map(fn (EmployeeCertificate $c): array => [
                'type' => $c->certificateType->name,
                'expires_on' => $c->expires_on?->toDateString(),
                'status' => $c->expires_on === null ? null : $this->window->status($c->expires_on->toImmutable())->value,
            ])
            ->all());
    }

    /** @return array{code: string, name: string}|null */
    private function project(Employee $employee): ?array
    {
        $p = $employee->currentProject;

        return $p === null ? null : ['code' => $p->code, 'name' => $p->name];
    }
}
