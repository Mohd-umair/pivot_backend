<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Security\BlindIndexer;
use App\Enums\IdentityDocumentType;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\EmployeeIdentityDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Passport / residence visa / Emirates ID / medical insurance of an employee.
 *
 * doc_number is encrypted at rest (encrypted cast). doc_number_hash is a keyed
 * blind index, recomputed on every save, used for exact search and for
 * UNIQUE(doc_type, doc_number_hash). Neither is ever written to the audit log.
 *
 * @property int $id
 * @property int $employee_id
 * @property IdentityDocumentType $doc_type
 * @property string $doc_number
 * @property string $doc_number_hash
 * @property Carbon|null $expiry_date
 * @property Carbon|null $issue_date
 * @property string|null $provider
 * @property int|null $file_id front side, or the only copy
 * @property int|null $back_file_id back side (optional)
 * @property Carbon|null $updated_at
 */
#[Fillable(['employee_id', 'doc_type', 'doc_number', 'provider', 'issue_date', 'expiry_date', 'file_id', 'back_file_id'])]
#[Hidden(['id', 'employee_id', 'doc_number_hash', 'file_id', 'back_file_id'])]
class EmployeeIdentityDocument extends Model
{
    /** @use HasFactory<EmployeeIdentityDocumentFactory> */
    use AuditsChanges, HasFactory, HasPublicId, SoftDeletes, TracksAuthor;

    protected static function booted(): void
    {
        static::saving(static function (self $doc): void {
            if ($doc->isDirty(['doc_number', 'doc_type'])) {
                $doc->doc_number_hash = app(BlindIndexer::class)->hash($doc->doc_type->value, $doc->doc_number);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'doc_type' => IdentityDocumentType::class,
            'doc_number' => 'encrypted',
            'issue_date' => 'date',
            'expiry_date' => 'date',
        ];
    }

    /**
     * Exact match on a document number without decrypting anything.
     *
     * @param  Builder<EmployeeIdentityDocument>  $query
     */
    public function scopeWhereDocNumber(Builder $query, IdentityDocumentType $type, string $number): void
    {
        $query->where('doc_type', $type->value)
            ->where('doc_number_hash', app(BlindIndexer::class)->hash($type->value, $number));
    }

    /** "784-****-****-1234" style masking for people without employees.documents.reveal. */
    public function maskedNumber(): string
    {
        $plain = app(BlindIndexer::class)->normalize($this->doc_number);
        $visible = 4;

        return strlen($plain) <= $visible
            ? str_repeat('*', strlen($plain))
            : str_repeat('*', strlen($plain) - $visible).substr($plain, -$visible);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function backFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'back_file_id');
    }

    protected function auditLogName(): string
    {
        return 'employees';
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['doc_number', 'doc_number_hash'];
    }
}
