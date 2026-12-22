<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Contracts\Security\BlindIndexer;
use App\Models\Employee;
use App\Models\EmployeeEmergencyContact;
use App\Models\EmployeeIdentityDocument;
use App\Support\Audit\ActingUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saves the ID documents and emergency contacts of a chunk of imported
 * employees. New ones are inserted in bulk (a list brings up to four per
 * employee; the import itself is the audit entry), changes to existing ones
 * go through the models and are audited as usual.
 *
 * @phpstan-import-type Problem from RowMapper
 * @phpstan-import-type Document from RowMapper
 *
 * @phpstan-type Item array{row_no: int, employee_id: int, documents: list<Document>, phones: list<string>, contact_name: string|null}
 */
final class ImportedRecords
{
    private const string DEFAULT_CONTACT = 'Emergency contact';

    /** @var array<int, string|null> employee id => employee number */
    private array $ownerNumbers = [];

    public function __construct(private readonly BlindIndexer $index) {}

    /**
     * @param  list<Item>  $items
     * @return array<int, list<Problem>> row number => values that were not saved
     */
    public function save(array $items): array
    {
        $this->saveContacts($items);

        return $this->saveDocuments($items);
    }

    /**
     * @param  list<Item>  $items
     * @return array<int, list<Problem>>
     */
    private function saveDocuments(array $items): array
    {
        $hashes = [];
        foreach ($items as $i => $item) {
            foreach ($item['documents'] as $d => $doc) {
                $hashes[$i][$d] = $this->index->hash($doc['type']->value, $doc['number']);
            }
        }
        if ($hashes === []) {
            return [];
        }

        /** @var array<string, EmployeeIdentityDocument|int> $owners type|hash => the document, or the employee id of one added now */
        $owners = [];
        /** @var array<string, EmployeeIdentityDocument> $current employee|type => the newest document */
        $current = [];
        // A deleted document still holds its number (unique index).
        foreach (array_chunk(array_merge(...$hashes), 1000) as $chunk) {
            foreach (EmployeeIdentityDocument::withTrashed()->whereIn('doc_number_hash', $chunk)->get() as $doc) {
                $owners[$doc->doc_type->value.'|'.$doc->doc_number_hash] = $doc;
            }
        }
        foreach (array_chunk(array_column($items, 'employee_id'), 1000) as $chunk) {
            foreach (EmployeeIdentityDocument::query()->whereIn('employee_id', $chunk)->orderBy('id')->get() as $doc) {
                $current[$doc->employee_id.'|'.$doc->doc_type->value] = $doc;
            }
        }

        $problems = [];
        $insert = [];
        foreach ($items as $i => $item) {
            foreach ($item['documents'] as $d => $doc) {
                $key = $doc['type']->value.'|'.$hashes[$i][$d];
                $owner = $owners[$key] ?? null;
                if ($owner !== null) {
                    $ownerId = $owner instanceof EmployeeIdentityDocument ? $owner->employee_id : $owner;
                    if ($ownerId !== $item['employee_id']) {
                        $problems[$item['row_no']][] = ['column' => $doc['type']->label(), 'message' => $this->takenBy($ownerId), 'skips' => false];
                    } elseif ($owner instanceof EmployeeIdentityDocument) {
                        $this->refresh($owner, $doc['expiry']);
                    }

                    continue;
                }

                $old = $current[$item['employee_id'].'|'.$doc['type']->value] ?? null;
                if ($old !== null && $old->file_id === null && $old->back_file_id === null) {
                    $old->update(['doc_number' => $doc['number'], 'issue_date' => null, 'expiry_date' => $doc['expiry']]);
                    $owners[$key] = $old;

                    continue;
                }
                // The scan of an existing document belongs to its old number: keep both.
                $insert[] = $this->documentRow($item['employee_id'], $doc, $hashes[$i][$d]);
                $owners[$key] = $item['employee_id'];
            }
        }
        $this->insert('employee_identity_documents', $insert);

        return $problems;
    }

    /**
     * Names the employee who holds the number (employee number only, never
     * the ID number), so the clash can be found: often the same person under
     * an old employee number.
     */
    private function takenBy(int $employeeId): string
    {
        $no = $this->ownerNumbers[$employeeId] ??= Employee::query()->withoutGlobalScopes()->withTrashed()->whereKey($employeeId)->value('employee_no');

        return $no === null
            ? 'This number is already registered to another employee.'
            : "This number is already registered to employee {$no}.";
    }

    private function refresh(EmployeeIdentityDocument $document, ?string $expiry): void
    {
        if ($document->trashed()) {
            $document->restore();
        }
        if ($expiry !== null && $document->expiry_date?->toDateString() !== $expiry) {
            $document->update(['expiry_date' => $expiry]);
        }
    }

    /**
     * @param  Document  $doc
     * @return array<string, mixed>
     */
    private function documentRow(int $employeeId, array $doc, string $hash): array
    {
        // Through the model, so its encrypted cast applies.
        $model = new EmployeeIdentityDocument([
            'employee_id' => $employeeId,
            'doc_type' => $doc['type'],
            'doc_number' => $doc['number'],
            'expiry_date' => $doc['expiry'],
        ]);

        return [...$model->getAttributes(), 'doc_number_hash' => $hash];
    }

    /** @param list<Item> $items */
    private function saveContacts(array $items): void
    {
        $items = array_filter($items, fn (array $i): bool => $i['phones'] !== []);
        $existing = [];
        foreach (array_chunk(array_column($items, 'employee_id'), 1000) as $chunk) {
            foreach (EmployeeEmergencyContact::query()->whereIn('employee_id', $chunk)->get() as $contact) {
                $existing[$contact->employee_id][] = $contact;
            }
        }

        $digits = fn (?string $phone): string => preg_replace('/\D/', '', (string) $phone) ?? '';
        $insert = [];
        foreach ($items as $item) {
            $name = $item['contact_name'] ?? self::DEFAULT_CONTACT;
            $values = ['phone' => $item['phones'][0], 'alt_phone' => $item['phones'][1] ?? null];
            $sameName = null;
            foreach ($existing[$item['employee_id']] ?? [] as $contact) {
                if (in_array($digits($values['phone']), [$digits($contact->phone), $digits($contact->alt_phone)], true)) {
                    continue 2; // already there
                }
                if (mb_strtolower($contact->contact_name) === mb_strtolower($name)) {
                    $sameName = $contact;
                }
            }
            if ($sameName !== null) {
                $sameName->update($values);

                continue;
            }
            $insert[] = [
                'employee_id' => $item['employee_id'],
                'contact_name' => $name,
                ...$values,
                'is_primary' => ! isset($existing[$item['employee_id']]),
            ];
        }
        $this->insert('employee_emergency_contacts', $insert);
    }

    /** @param list<array<string, mixed>> $rows */
    private function insert(string $table, array $rows): void
    {
        $common = ['created_by' => ActingUser::id(), 'updated_by' => ActingUser::id(), 'created_at' => now(), 'updated_at' => now()];
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->insert(array_map(fn (array $row): array => [...$row, ...$common, 'public_id' => (string) Str::ulid()], $chunk));
        }
    }
}
