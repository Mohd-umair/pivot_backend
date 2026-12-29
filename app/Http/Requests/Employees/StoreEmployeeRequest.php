<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use App\Enums\IdentityDocumentType;
use App\Models\EmployeeIdentityDocument;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * New employee: Personal + IDs + Emergency + Assignment in one atomic call
 * (the four steps of the add stepper). Needs employees.list.add on the target
 * project, and the Add permission of documents and contacts when they are sent.
 */
final class StoreEmployeeRequest extends FormRequest
{
    use EmployeeHrFields;

    private ?Project $project = null;

    public function authorize(): bool
    {
        $user = $this->user();
        $project = $this->project();

        // Unknown project: let validation answer 422 rather than a misleading 403.
        if (! $user instanceof User || $project === null) {
            return $user instanceof User;
        }

        return $user->can('employees.list.add', $project)
            && ($this->input('documents', []) === [] || $user->can('employees.documents.add', $project))
            && ($this->input('contacts', []) === [] || $user->can('employees.contacts.add', $project));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'employee_no' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\/]+$/', Rule::unique('employees', 'employee_no')],
            ...$this->hrRules('required'),
            'project' => ['required', 'string', Rule::exists('projects', 'public_id')->whereNull('deleted_at')],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:+1 year'],
            'documents' => ['sometimes', 'array', 'max:4'],
            'documents.*' => ['array:doc_type,doc_number,provider,issue_date,expiry_date'],
            ...DocumentRules::for('documents.*.', null),
            'documents.*.doc_type' => ['required', 'distinct', Rule::enum(IdentityDocumentType::class)],
            'contacts' => ['sometimes', 'array', 'max:5'],
            'contacts.*' => ['array:contact_name,relationship,phone,alt_phone,is_primary'],
            ...DocumentRules::contact('contacts.*.'),
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var array<int, array<string, mixed>> $documents */
            $documents = (array) $this->input('documents', []);
            foreach ($documents as $i => $doc) {
                $type = IdentityDocumentType::tryFrom((string) ($doc['doc_type'] ?? ''));
                $number = $doc['doc_number'] ?? null;
                if ($type !== null && is_string($number) && EmployeeIdentityDocument::query()->whereDocNumber($type, $number)->exists()) {
                    $validator->errors()->add("documents.{$i}.doc_number", 'This document number is already registered to an employee.');
                }
            }
        }];
    }

    public function project(): ?Project
    {
        $id = $this->input('project');

        return $this->project ??= is_string($id) ? Project::query()->where('public_id', $id)->first() : null;
    }

    public function startDate(): CarbonImmutable
    {
        $date = $this->validated('start_date') ?? $this->validated('joining_date');

        return is_string($date)
            ? CarbonImmutable::parse($date)
            : CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();
    }

    /** @return list<array{doc_type: string, doc_number: string, provider?: string|null, issue_date?: string|null, expiry_date?: string|null}> */
    public function documents(): array
    {
        /** @var list<array{doc_type: string, doc_number: string, provider?: string|null, issue_date?: string|null, expiry_date?: string|null}> $docs */
        $docs = array_values((array) $this->validated('documents', []));

        return $docs;
    }

    /** @return list<array{contact_name: string, relationship?: string|null, phone: string, alt_phone?: string|null, is_primary?: bool}> */
    public function contacts(): array
    {
        /** @var list<array{contact_name: string, relationship?: string|null, phone: string, alt_phone?: string|null, is_primary?: bool}> $contacts */
        $contacts = array_values((array) $this->validated('contacts', []));

        return $contacts;
    }
}
