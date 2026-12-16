<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Events\EmployeeCreated;
use App\Models\Employee;
use App\Models\EmployeeEmergencyContact;
use App\Models\EmployeeIdentityDocument;
use App\Models\Project;
use App\Services\Hse\HelmetTagIssuer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * HR part of the employee record: create (with first assignment, helmet tag,
 * IDs and emergency contacts), update, delete, and the HR sub-records.
 *
 * @phpstan-type DocumentData array{doc_type: string, doc_number: string, provider?: string|null, issue_date?: string|null, expiry_date?: string|null}
 * @phpstan-type ContactData array{contact_name: string, relationship?: string|null, phone: string, alt_phone?: string|null, is_primary?: bool}
 */
final readonly class EmployeeService
{
    public function __construct(
        private EmployeeTransferService $assignments,
        private HelmetTagIssuer $tags,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  employee columns (internal ids already resolved)
     * @param  list<DocumentData>  $documents
     * @param  list<ContactData>  $contacts
     */
    public function create(array $attributes, Project $project, CarbonImmutable $startOn, array $documents = [], array $contacts = []): Employee
    {
        $employee = DB::transaction(function () use ($attributes, $project, $startOn, $documents, $contacts): Employee {
            $employee = Employee::query()->create([...$attributes, 'company_id' => $project->company_id]);

            $this->assignments->start($employee, $project, $startOn);
            $this->tags->ensureActiveTag($employee);

            foreach ($documents as $document) {
                $this->addDocument($employee, $document);
            }
            if ($contacts !== [] && ! in_array(true, array_column($contacts, 'is_primary'), true)) {
                $contacts[0]['is_primary'] = true; // the scan card needs one number to call
            }
            foreach ($contacts as $contact) {
                $this->addContact($employee, $contact);
            }

            return $employee;
        });

        event(new EmployeeCreated($employee));

        return $employee;
    }

    /** @param array<string, mixed> $attributes */
    public function updateHr(Employee $employee, array $attributes): Employee
    {
        $employee->update($attributes);

        return $employee;
    }

    public function delete(Employee $employee): void
    {
        $employee->delete();
    }

    /* ---------- identity documents ---------- */

    /** @param DocumentData $data */
    public function addDocument(Employee $employee, array $data): EmployeeIdentityDocument
    {
        return EmployeeIdentityDocument::query()->create([
            ...$data,
            'doc_number' => strtoupper(trim($data['doc_number'])),
            'employee_id' => $employee->id,
        ]);
    }

    /** @param array<string, mixed> $data */
    public function updateDocument(EmployeeIdentityDocument $document, array $data): EmployeeIdentityDocument
    {
        $document->update($data);

        return $document;
    }

    public function deleteDocument(EmployeeIdentityDocument $document): void
    {
        $document->delete();
    }

    /* ---------- emergency contacts (exactly one primary when any exist) ---------- */

    /** @param ContactData $data */
    public function addContact(Employee $employee, array $data): EmployeeEmergencyContact
    {
        return DB::transaction(function () use ($employee, $data): EmployeeEmergencyContact {
            $isFirst = ! $employee->emergencyContacts()->exists();
            $contact = EmployeeEmergencyContact::query()->create([
                ...$data,
                'employee_id' => $employee->id,
                'is_primary' => $isFirst || ($data['is_primary'] ?? false),
            ]);
            if ($contact->is_primary) {
                $this->demoteOthers($contact);
            }

            return $contact;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateContact(EmployeeEmergencyContact $contact, array $data): EmployeeEmergencyContact
    {
        return DB::transaction(function () use ($contact, $data): EmployeeEmergencyContact {
            // The primary can only be moved, not removed: un-ticking it is ignored.
            if (($data['is_primary'] ?? null) === false && $contact->is_primary) {
                unset($data['is_primary']);
            }
            $contact->update($data);
            if ($contact->is_primary) {
                $this->demoteOthers($contact);
            }

            return $contact;
        });
    }

    public function deleteContact(EmployeeEmergencyContact $contact): void
    {
        DB::transaction(function () use ($contact): void {
            $contact->delete();
            if ($contact->is_primary) {
                EmployeeEmergencyContact::query()
                    ->where('employee_id', $contact->employee_id)
                    ->oldest('id')
                    ->first()
                    ?->update(['is_primary' => true]);
            }
        });
    }

    private function demoteOthers(EmployeeEmergencyContact $primary): void
    {
        EmployeeEmergencyContact::query()
            ->where('employee_id', $primary->employee_id)
            ->whereKeyNot($primary->id)
            ->where('is_primary', true)
            ->get()
            ->each(fn (EmployeeEmergencyContact $c) => $c->update(['is_primary' => false]));
    }
}
