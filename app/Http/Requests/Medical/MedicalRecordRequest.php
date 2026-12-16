<?php

declare(strict_types=1);

namespace App\Http\Requests\Medical;

use App\Http\Requests\Hse\HseRecordRequest;
use App\Models\Employee;

/**
 * Base for one medical record of the route's employee. Same POST / PATCH
 * conventions and helpers as the HSE records, but needs medical.edit on the
 * employee's project.
 */
abstract class MedicalRecordRequest extends HseRecordRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee && ($this->user()?->can('editMedical', $employee) ?? false);
    }
}
