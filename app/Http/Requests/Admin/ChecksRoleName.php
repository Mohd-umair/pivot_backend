<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Resources\DeletedRoleResource;
use App\Models\Role;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Deleted roles are kept (soft delete) for the audit trail, so their names stay
 * taken. When the name belongs to a deleted role, the 422 says so and carries
 * that role as `deleted_role`, so the screen can offer to restore it.
 */
trait ChecksRoleName
{
    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.unique' => 'A role with this name already exists. Choose a different name.'];
    }

    protected function failedValidation(Validator $validator): void
    {
        $deleted = isset($validator->failed()['name']['Unique'])
            ? Role::onlyTrashed()->with('permissions:id')->where('name', $this->string('name')->toString())->first()
            : null;

        if ($deleted === null) {
            parent::failedValidation($validator);

            return;
        }

        $message = "A role named \"{$deleted->name}\" was deleted. Restore it, or choose a different name.";
        $validator->errors()->forget('name');
        $validator->errors()->add('name', $message);

        throw new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => $validator->errors()->toArray(),
            'deleted_role' => new DeletedRoleResource($deleted),
        ], 422));
    }
}
