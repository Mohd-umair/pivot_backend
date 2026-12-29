<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Contracts\Auth\PermissionResolver;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Filters every query to the projects where the signed-in user may view
 * employees. A company-wide assignment (project NULL) sees all projects.
 *
 * Fails closed: an HTTP request without a user sees nothing. Console
 * commands and queued jobs (no user) see everything, by design.
 *
 * @implements Scope<Model>
 */
final class ProjectScope implements Scope
{
    public const string PERMISSION = 'employees.list.view';

    public function __construct(private readonly string $column = 'current_project_id') {}

    /** @param Builder<covariant Model> $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            if (! app()->runningInConsole()) {
                $builder->whereRaw('1 = 0');
            }

            return;
        }

        $projectIds = app(PermissionResolver::class)
            ->for($user)
            ->projectIdsWith(self::PERMISSION);

        if ($projectIds === null) {
            return; // company-wide
        }

        $builder->whereIn($model->qualifyColumn($this->column), $projectIds);
    }
}
