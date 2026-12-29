<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Employee;
use App\Models\User;
use App\Services\Admin\UserAdministrationService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** No password field: the server issues a one-time password the user must change. */
final class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin.users.add') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
        foreach (['designation', 'employee_no'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key)) ?: null]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            // Unique across soft-deleted users too: the column has a unique index.
            'email' => ['required', 'string', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'designation' => ['nullable', 'string', 'max:255'],
            // Optional: some users are not in the employee list.
            'employee_no' => ['nullable', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail): void {
                $problem = app(UserAdministrationService::class)->employeeProblem($this->employee());
                if ($problem !== null) {
                    $fail($problem);
                }
            }],
        ];
    }

    /** The employee whose ID was typed, or null when none was typed or found. */
    public function employee(): ?Employee
    {
        $no = $this->input('employee_no');
        /** @var User $actor */
        $actor = $this->user();

        return is_string($no) ? app(UserAdministrationService::class)->findEmployee($actor, $no) : null;
    }
}
