<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Models\Employee;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Base for adding (POST) or changing (PATCH) one safety or medical record of the
 * route's employee. Each record type names its permission. The API speaks lookup
 * public ids; payload() turns them into internal ids.
 */
abstract class HseRecordRequest extends FormRequest
{
    /** The permission this request needs on the employee's project. */
    abstract protected function permission(): string;

    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee && ($this->user()?->can($this->permission(), $employee) ?? false);
    }

    /** PATCH sends only what changed; POST must send every required field. */
    protected function isUpdate(): bool
    {
        return $this->isMethod('PATCH');
    }

    protected function required(): string
    {
        return $this->isUpdate() ? 'sometimes' : 'required';
    }

    /** An active, not deleted lookup row, by public id. */
    protected static function lookup(string $table): Exists
    {
        return Rule::exists($table, 'public_id')->whereNull('deleted_at')->where('is_active', true);
    }

    /**
     * Dates are calendar days; a record cannot be dated after today (in Dubai).
     *
     * @return list<string>
     */
    protected static function pastDate(): array
    {
        return ['date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.BusinessDate::today()];
    }

    /**
     * Replace "<field>" (public id) with "<column>" (internal id) in the validated data.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array{0: string, 1: string}>  $map  field => [table, column]
     * @return array<string, mixed>
     */
    protected static function resolveLookups(array $data, array $map): array
    {
        foreach ($map as $field => [$table, $column]) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            unset($data[$field]);
            $data[$column] = is_string($value) && $value !== ''
                ? (int) DB::table($table)->where('public_id', $value)->value('id')
                : null;
        }

        return $data;
    }

    /**
     * Trim text fields; empty text becomes null.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    protected static function cleanText(array $data, array $fields): array
    {
        foreach ($fields as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field])) {
                $text = trim($data[$field]);
                $data[$field] = $text === '' ? null : $text;
            }
        }

        return $data;
    }
}
