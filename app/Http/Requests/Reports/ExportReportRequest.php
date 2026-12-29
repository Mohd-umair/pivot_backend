<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Http\Requests\Employees\IndexEmployeesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters of an Excel export: the employee list's own filters, so an export
 * from the grid contains exactly what the grid shows (all pages of it).
 * The route already requires the export's permission; rows are limited further to the
 * projects where the user holds it (ReportExporter).
 */
final class ExportReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // each route names its own permission
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return IndexEmployeesRequest::filterRules();
    }

    /**
     * @return array{search?: string|null, project?: list<string>, contract_type?: list<string>, position?: list<string>, status?: list<string>, compliance?: string|null, tag?: string|null, with_tag?: bool|string, sort?: string|null, direction?: string|null}
     */
    public function filters(): array
    {
        /** @var array{search?: string|null, project?: list<string>, contract_type?: list<string>, position?: list<string>, status?: list<string>, compliance?: string|null, tag?: string|null, with_tag?: bool|string, sort?: string|null, direction?: string|null} */
        return $this->validated();
    }
}
