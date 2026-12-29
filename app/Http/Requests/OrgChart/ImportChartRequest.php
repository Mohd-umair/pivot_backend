<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use Illuminate\Http\UploadedFile;

/** A chart from Excel: save=0 only checks the file, save=1 saves it. */
final class ImportChartRequest extends ChartRequest
{
    protected function permission(): string
    {
        return 'org-chart.chart.import';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->isMethod('GET') ? [] : [
            'file' => ['required', 'file', 'mimes:xlsx', 'max:5120'],
            'save' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['file.mimes' => 'Upload the list as an Excel .xlsx file.'];
    }

    public function upload(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }
}
