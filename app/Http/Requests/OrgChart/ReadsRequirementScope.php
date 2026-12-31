<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\ProjectPackage;
use App\Services\OrgChart\RequirementScope;
use Illuminate\Validation\Validator;

/**
 * The `package` of a staff requirement request: the id of a package of the project,
 * "none" for the posts that are in no package, or left out for the whole project.
 *
 * @mixin ChartRequest
 */
trait ReadsRequirementScope
{
    private ?RequirementScope $scope = null;

    /** @return array<string, list<string>> */
    protected function scopeRules(): array
    {
        return ['package' => ['sometimes', 'nullable', 'string', 'max:26']];
    }

    protected function readScope(Validator $validator): void
    {
        $package = $this->input('package');
        if (! is_string($package) || $package === '') {
            return;
        }
        if ($package === 'none') {
            $this->scope = RequirementScope::package(null);

            return;
        }
        $found = ProjectPackage::query()->where('project_id', $this->project()->id)->where('public_id', $package)->first();
        if ($found === null) {
            $validator->errors()->add('package', 'Choose a package of this project.');

            return;
        }
        $this->scope = RequirementScope::package($found);
    }

    public function scope(): RequirementScope
    {
        return $this->scope ?? RequirementScope::whole();
    }
}
