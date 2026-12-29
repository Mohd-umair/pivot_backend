<?php

declare(strict_types=1);

namespace App\Http\Resources\Employees;

use App\Http\Resources\Hse\HelmetTagResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\Employees\EmployeePhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Employee profile (HR part + header data). Identity document NUMBERS are not
 * here: the documents endpoint returns them masked, and revealing one is a
 * separate, logged request.
 *
 * @property Employee $resource
 */
final class EmployeeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $e = $this->resource;
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...(new EmployeeListResource($e))->toArray($request),
            'date_of_birth' => $e->date_of_birth?->toDateString(),
            'nationality' => $e->nationality === null ? null : ['code' => $e->nationality->iso2, 'name' => $e->nationality->name],
            'department' => $e->department === null ? null : ['id' => $e->department->public_id, 'name' => $e->department->name],
            'previous_engagement_note' => $e->previous_engagement_note,
            'other_info' => $e->other_info,
            // Inline data: URI (small re-encoded JPEG): the photo never has a URL of its own.
            'photo' => app(EmployeePhoto::class)->dataUri($e),
            'helmet_tag' => $e->activeHelmetTag === null ? null : HelmetTagResource::summary($e->activeHelmetTag),
            'primary_contact' => $e->emergencyContacts->firstWhere('is_primary', true)?->only(['contact_name', 'relationship', 'phone']),
            'counts' => [
                'documents' => $e->identity_documents_count ?? null,
                'contacts' => $e->emergency_contacts_count ?? null,
            ],
            'created_at' => $e->created_at?->toIso8601String(),
            'updated_at' => $e->updated_at?->toIso8601String(),
            // What the signed-in user may do here, so the UI shows the right buttons.
            'abilities' => [
                'update' => $user?->can('update', $e) ?? false,
                'delete' => $user?->can('delete', $e) ?? false,
                'view_sensitive' => $user?->can('viewSensitive', $e) ?? false,
                'hse_view' => $user?->can('viewHse', $e) ?? false,
                'hse_edit' => $user?->can('editHse', $e) ?? false,
                'ppe_view' => $user?->can('viewPpe', $e) ?? false,
                'ppe_issue' => $user?->can('issuePpe', $e) ?? false,
                'qr_add' => $user?->can('issueQr', $e) ?? false,
                'qr_delete' => $user?->can('revokeQr', $e) ?? false,
                'qr_print' => $user?->can('printQr', $e) ?? false,
                'medical_view' => $user?->can('viewMedical', $e) ?? false,
                'medical_edit' => $user?->can('editMedical', $e) ?? false,
                'medical_summary' => $user?->can('viewMedicalSummary', $e) ?? false,
            ],
        ];
    }
}
