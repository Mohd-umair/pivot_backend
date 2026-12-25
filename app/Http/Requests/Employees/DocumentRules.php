<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use App\Enums\IdentityDocumentType;
use App\Rules\UniqueDocumentNumber;
use App\Support\BusinessDate;
use Illuminate\Validation\Rule;

/** Rules for one identity document, used standalone and inside the create payload. */
final class DocumentRules
{
    /**
     * @param  string  $prefix  '' or e.g. 'documents.*.'
     * @return array<string, mixed>
     */
    public static function for(string $prefix, ?string $docType, ?int $ignoreId = null, bool $partial = false): array
    {
        $presence = $partial ? 'sometimes' : 'required';

        return [
            "{$prefix}doc_type" => [$presence, Rule::enum(IdentityDocumentType::class)],
            "{$prefix}doc_number" => [$presence, 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9 \-\/.]+$/', new UniqueDocumentNumber($docType, $ignoreId)],
            "{$prefix}provider" => ['nullable', 'string', 'max:150'],
            "{$prefix}issue_date" => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::today()],
            "{$prefix}expiry_date" => ['nullable', 'date_format:Y-m-d', "after_or_equal:{$prefix}issue_date"],
        ];
    }

    /**
     * @param  string  $prefix  '' or e.g. 'contacts.*.'
     * @return array<string, mixed>
     */
    public static function contact(string $prefix, bool $partial = false): array
    {
        $presence = $partial ? 'sometimes' : 'required';
        $phone = 'regex:/^\+?[0-9 ()\-]{6,20}$/';

        return [
            "{$prefix}contact_name" => [$presence, 'string', 'min:2', 'max:150'],
            "{$prefix}relationship" => ['nullable', 'string', 'max:50'],
            "{$prefix}phone" => [$presence, 'string', $phone],
            "{$prefix}alt_phone" => ['nullable', 'string', $phone],
            "{$prefix}is_primary" => ['sometimes', 'boolean'],
        ];
    }
}
