<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\IdentityDocumentType;
use App\Models\EmployeeIdentityDocument;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A document number may be registered once per document type. Checked with
 * the blind index, so the comparison never decrypts anything and ignores
 * spaces, dashes and case ("784-1990-…" = "784 1990 …").
 */
final readonly class UniqueDocumentNumber implements ValidationRule
{
    public function __construct(private ?string $docType, private ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = IdentityDocumentType::tryFrom((string) $this->docType);
        if ($type === null || ! is_string($value) || trim($value) === '') {
            return; // the type / required rules report those problems
        }

        $taken = EmployeeIdentityDocument::query()
            ->whereDocNumber($type, $value)
            ->when($this->ignoreId !== null, fn ($q) => $q->whereKeyNot($this->ignoreId))
            ->exists();

        if ($taken) {
            $fail('This document number is already registered to an employee.');
        }
    }
}
