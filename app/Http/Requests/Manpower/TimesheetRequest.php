<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Models\LabourSupplier;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** The supplier timesheets of a month (GET), one from Excel (POST: save=0 only checks it), or a settled difference (POST settle). */
final class TimesheetRequest extends MonthlyRequest
{
    protected function permission(): string
    {
        return match (true) {
            $this->routeIs('*.store') => 'manpower.timesheets.import',
            $this->routeIs('*.settle') => 'manpower.timesheets.settle',
            default => 'manpower.timesheets.view',
        };
    }

    /** @return array<string, mixed> */
    protected function changeRules(): array
    {
        return [
            'supplier' => ['required', 'string', Rule::exists('labour_suppliers', 'public_id')->where('company_id', $this->user()?->company_id)],
            ...($this->routeIs('*.settle') ? [
                'punch_no' => ['required', 'string', 'max:30'],
                'differences' => ['required', 'integer', 'min:1'],
                'reason' => ['required', 'string', 'max:500'],
            ] : [
                'file' => ['required', 'file', 'mimes:xlsx', 'max:5120'],
                'save' => ['required', 'boolean'],
            ]),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'supplier.required' => 'Choose the supplier.',
            'supplier.exists' => 'Choose the supplier.',
            'file.mimes' => 'Upload the timesheet as an Excel .xlsx file.',
            'reason.required' => 'Write the reason.',
        ];
    }

    public function supplier(): LabourSupplier
    {
        return LabourSupplier::query()->withTrashed()->where('public_id', $this->string('supplier')->toString())->firstOrFail();
    }

    public function upload(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }
}
