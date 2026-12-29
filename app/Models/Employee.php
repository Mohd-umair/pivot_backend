<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auth\OwnedByProject;
use App\Enums\BloodGroup;
use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\HelmetTagStatus;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use App\Models\Scopes\ProjectScope;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One central record per employee (HR part). HSE and Medical parts live in
 * their own child tables so each team's permissions map to their own data.
 *
 * @property int $id
 * @property string $public_id
 * @property string $employee_no
 * @property string $full_name
 * @property ContractType $contract_type
 * @property EmployeeStatus $status
 * @property BloodGroup|null $blood_group
 * @property int|null $current_project_id
 * @property int $company_id
 * @property int|null $position_id
 * @property int|null $department_id
 * @property int|null $nationality_id
 * @property Carbon|null $date_of_birth
 * @property Carbon|null $joining_date
 * @property string|null $previous_engagement_note
 * @property string|null $other_info
 * @property string|null $erp_row_hash fingerprint of the ERP row last applied (ERP sync)
 * @property Carbon|null $erp_synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[ScopedBy(ProjectScope::class)]
#[Fillable([
    'company_id', 'employee_no', 'full_name', 'contract_type', 'date_of_birth', 'joining_date',
    'nationality_id', 'department_id', 'position_id', 'current_project_id', 'blood_group', 'status',
    'previous_engagement_note', 'other_info',
])]
class Employee extends Model implements OwnedByProject
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, HasPublicId, LogsActivity, SoftDeletes, TracksAuthor;

    public function permissionProjectId(): ?int
    {
        return $this->current_project_id;
    }

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'contract_type' => ContractType::class,
            'status' => EmployeeStatus::class,
            'blood_group' => BloodGroup::class,
            'date_of_birth' => 'date',
            'joining_date' => 'date',
            'erp_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function currentProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'current_project_id');
    }

    /** @return BelongsTo<Position, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class)->withTrashed();
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    /** @return BelongsTo<Nationality, $this> */
    public function nationality(): BelongsTo
    {
        return $this->belongsTo(Nationality::class)->withTrashed();
    }

    /** @return HasMany<EmployeeAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }

    /* ---- HR part ---- */

    /** @return HasMany<EmployeeIdentityDocument, $this> */
    public function identityDocuments(): HasMany
    {
        return $this->hasMany(EmployeeIdentityDocument::class);
    }

    /** @return HasMany<EmployeeEmergencyContact, $this> */
    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmployeeEmergencyContact::class);
    }

    /* ---- HSE part ---- */

    /** @return HasMany<HelmetTag, $this> */
    public function helmetTags(): HasMany
    {
        return $this->hasMany(HelmetTag::class);
    }

    /** @return HasOne<HelmetTag, $this> */
    public function activeHelmetTag(): HasOne
    {
        return $this->hasOne(HelmetTag::class)->where('status', HelmetTagStatus::Active->value)->latestOfMany('issued_at');
    }

    /** @return HasMany<Induction, $this> */
    public function inductions(): HasMany
    {
        return $this->hasMany(Induction::class);
    }

    /** @return HasMany<EmployeeCertificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(EmployeeCertificate::class);
    }

    /** @return HasMany<PpeIssue, $this> */
    public function ppeIssues(): HasMany
    {
        return $this->hasMany(PpeIssue::class);
    }

    /** @return HasMany<HseViolation, $this> */
    public function violations(): HasMany
    {
        return $this->hasMany(HseViolation::class);
    }

    /** @return BelongsToMany<Incident, $this> */
    public function incidents(): BelongsToMany
    {
        return $this->belongsToMany(Incident::class, 'incident_employees')
            ->wherePivotNull('deleted_at')
            ->withPivot(['injury_type_id', 'lost_days'])
            ->withTimestamps();
    }

    /* ---- Medical part (restricted: only load behind the medical permissions) ---- */

    /** @return HasMany<MedicalScreening, $this> */
    public function medicalScreenings(): HasMany
    {
        return $this->hasMany(MedicalScreening::class);
    }

    /** @return HasMany<EmployeeDisease, $this> */
    public function diseases(): HasMany
    {
        return $this->hasMany(EmployeeDisease::class);
    }

    /** @return HasOne<HealthRegister, $this> */
    public function healthRegister(): HasOne
    {
        return $this->hasOne(HealthRegister::class);
    }

    /* ---- Computed ---- */

    /** @return HasOne<EmployeeCompliance, $this> */
    public function compliance(): HasOne
    {
        return $this->hasOne(EmployeeCompliance::class, 'employee_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('employees');
    }
}
