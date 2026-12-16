<?php

declare(strict_types=1);

namespace App\Http\Requests\Files;

use App\Enums\FileCategory;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeIdentityDocument;
use App\Models\HealthRegister;
use App\Services\Files\FileAttachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Upload a file and attach it to one employee record in one step (no orphan
 * uploads): the photo, an identity document, a certificate or the health
 * register. PDF / JPG / PNG, checked by content, at most
 * induction.files.max_upload_kb. Each category needs the edit right of its
 * part (hr.edit, hse.edit, medical.edit) on the employee's project.
 */
final class StoreFileRequest extends FormRequest
{
    private const array CATEGORIES = ['photo', 'identity_document', 'certificate', 'health_register'];

    private ?FileAttachment $target = null;

    public function authorize(): bool
    {
        return true; // per category and employee, in after()
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isPhoto = $this->input('category') === FileCategory::Photo->value;
        $maxKb = (int) config('induction.files.max_upload_kb', 5120);

        return [
            'file' => [
                'required', 'file', "max:{$maxKb}",
                $isPhoto ? 'mimes:jpg,jpeg,png' : 'mimes:pdf,jpg,jpeg,png',
                $isPhoto ? 'mimetypes:image/jpeg,image/png' : 'mimetypes:application/pdf,image/jpeg,image/png',
            ],
            'category' => ['required', 'string', Rule::in(self::CATEGORIES)],
            'employee' => ['required', 'string', 'ulid'],
            'side' => ['sometimes', 'string', Rule::in(['front', 'back'])],
            'record' => [
                Rule::requiredIf(in_array($this->input('category'), ['identity_document', 'certificate'], true)),
                'nullable', 'string', 'ulid',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.mimes' => 'Upload a PDF, JPG or PNG file.',
            'file.mimetypes' => 'Upload a PDF, JPG or PNG file.',
            'file.max' => 'The file is larger than :max KB.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $category = FileCategory::from((string) $this->input('category'));
            if ($category !== FileCategory::IdentityDocument && $this->input('side') === 'back') {
                $validator->errors()->add('side', 'A back image is only supported for passport documents.');

                return;
            }

            // ProjectScope: an employee outside the user's projects is "not found".
            $employee = Employee::query()->where('public_id', (string) $this->input('employee'))->first();
            if ($employee === null) {
                $validator->errors()->add('employee', 'Employee not found.');

                return;
            }

            Gate::authorize(FileAttachment::abilities($category)[1], $employee);

            $record = $this->record($category, $employee);
            if ($record === null) {
                $validator->errors()->add('record', $category === FileCategory::HealthRegister
                    ? 'Open the health register before attaching its copy.'
                    : 'Record not found on this employee.');

                return;
            }

            $column = $category === FileCategory::Photo ? 'photo_file_id' : 'file_id';
            if ($category === FileCategory::IdentityDocument) {
                if (! $record instanceof EmployeeIdentityDocument) {
                    $validator->errors()->add('record', 'Identity document not found.');

                    return;
                }

                $side = (string) $this->input('side', 'front');
                if ($side === 'back' && $record->doc_type->value !== 'passport') {
                    $validator->errors()->add('side', 'Only passport documents support a back image.');

                    return;
                }
                if ($record->doc_type->value === 'passport' && ! str_starts_with((string) $this->file('file')?->getMimeType(), 'image/')) {
                    $validator->errors()->add('file', 'Passport front and back copies must be JPG or PNG images.');

                    return;
                }
                if ($side === 'back') {
                    $column = 'back_file_id';
                }
            }

            $this->target = new FileAttachment($category, $employee, $record, $column);
        }];
    }

    public function category(): FileCategory
    {
        return FileCategory::from((string) $this->validated('category'));
    }

    public function target(): FileAttachment
    {
        return $this->target ?? throw new \LogicException('Validated request has no target.');
    }

    private function record(FileCategory $category, Employee $employee): ?Model
    {
        $id = (string) $this->input('record');

        return match ($category) {
            FileCategory::Photo => $employee,
            FileCategory::IdentityDocument => EmployeeIdentityDocument::query()->whereBelongsTo($employee)->where('public_id', $id)->first(),
            FileCategory::Certificate => EmployeeCertificate::query()->whereBelongsTo($employee)->where('public_id', $id)->first(),
            FileCategory::HealthRegister => HealthRegister::query()->whereBelongsTo($employee)->first(),
            default => null,
        };
    }
}
