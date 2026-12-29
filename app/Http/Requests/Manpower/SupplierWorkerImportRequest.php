<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Models\Project;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Supplier workers from Excel: save=0 only checks the file, save=1 saves it. */
final class SupplierWorkerImportRequest extends FormRequest
{
    private ?Project $project = null;

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();
        $this->project = $access->project($user, $this->string('project')->toString(), 'manpower.supplier-workers.import');

        return true; // an unknown project is a validation error
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'project' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->project === null) {
                    $fail('Choose a project you may set up.');
                }
            }],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:5120'],
            'save' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['file.mimes' => 'Upload the list as an Excel .xlsx file.'];
    }

    public function project(): Project
    {
        /** @var Project */
        return $this->project;
    }

    public function upload(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }
}
