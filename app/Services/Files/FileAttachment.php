<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Enums\FileCategory;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a file hangs: the record and column that point at it, and the
 * employee whose permissions decide who may see or change it.
 */
final readonly class FileAttachment
{
    public function __construct(
        public FileCategory $category,
        public Employee $employee,
        public Model $record,
        public string $column,
    ) {}

    /** Permission needed to download the file. */
    public function viewPermission(): string
    {
        return self::permissions($this->category)['view'];
    }

    /** Permission needed to replace or remove the file. */
    public function editPermission(): string
    {
        return self::permissions($this->category)['edit'];
    }

    /**
     * Permissions per category. `add` is enough for the first copy of a
     * new record; a copy that is already there needs `edit`. ID copies are as sensitive as the
     * numbers on them; health registers are medical data.
     *
     * @return array{view: string, add: string, edit: string}
     */
    public static function permissions(FileCategory $category): array
    {
        return match ($category) {
            FileCategory::Photo => ['view' => 'employees.list.view', 'add' => 'employees.list.add', 'edit' => 'employees.list.edit'],
            FileCategory::IdentityDocument => ['view' => 'employees.documents.reveal', 'add' => 'employees.documents.add', 'edit' => 'employees.documents.edit'],
            FileCategory::Certificate => ['view' => 'safety.certificates.view', 'add' => 'safety.certificates.add', 'edit' => 'safety.certificates.edit'],
            FileCategory::HealthRegister => ['view' => 'medical.register.view', 'add' => 'medical.register.edit', 'edit' => 'medical.register.edit'],
            // Imports and logos are not employee attachments: never served here.
            FileCategory::Import, FileCategory::Logo => ['view' => 'deny', 'add' => 'deny', 'edit' => 'deny'],
        };
    }
}
