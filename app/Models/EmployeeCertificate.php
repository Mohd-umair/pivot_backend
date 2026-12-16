<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\EmployeeCertificateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A third-party certificate held by an employee; unlimited per employee, history kept.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $certificate_type_id
 * @property string|null $certificate_no
 * @property string|null $provider
 * @property Carbon|null $issued_on
 * @property Carbon|null $expires_on
 * @property-read CertificateType $certificateType
 * @property-read Employee|null $employee
 */
#[Fillable(['employee_id', 'certificate_type_id', 'certificate_no', 'provider', 'issued_on', 'expires_on', 'file_id'])]
class EmployeeCertificate extends Model
{
    /** @use HasFactory<EmployeeCertificateFactory> */
    use AuditsChanges, HasFactory, HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'expires_on' => 'date',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<CertificateType, $this> */
    public function certificateType(): BelongsTo
    {
        return $this->belongsTo(CertificateType::class)->withTrashed();
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    protected function auditLogName(): string
    {
        return 'hse';
    }
}
