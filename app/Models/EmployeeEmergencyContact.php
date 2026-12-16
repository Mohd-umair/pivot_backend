<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\EmployeeEmergencyContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Who to call in an emergency; several per employee, one primary (shown on the scan card). */
#[Fillable(['employee_id', 'contact_name', 'relationship', 'phone', 'alt_phone', 'is_primary'])]
class EmployeeEmergencyContact extends Model
{
    /** @use HasFactory<EmployeeEmergencyContactFactory> */
    use AuditsChanges, HasFactory, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_primary' => false];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    protected function auditLogName(): string
    {
        return 'employees';
    }
}
