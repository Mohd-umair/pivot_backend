<?php

declare(strict_types=1);

/*
| The PPE pages are for the PPE permissions only, same as their sidebar links.
| An HSE user who types the address (or calls the API) gets 403; the PPE of one
| worker stays on the employee profile for them, read only.
*/

use App\Models\Project;

beforeEach(function () {
    $this->project = Project::factory()->create(['code' => 'P165']);
    $this->hse = userWith([...EMPLOYEES_VIEW, ...SAFETY_EDIT], $this->project);
});

it('refuses every PPE page to a user with only HSE permissions', function (string $method, string $path) {
    $path = str_replace('{project}', $this->project->public_id, $path);

    $this->actingAs($this->hse)->json($method, "/api/v1/ppe/{$path}")->assertForbidden();
})->with([
    'register' => ['GET', 'register'],
    'register Excel' => ['GET', 'register.xlsx'],
    'register import' => ['POST', 'register-imports'],
    'expiring' => ['GET', 'expiring'],
    'expiring Excel' => ['GET', 'expiring.xlsx'],
    'monthly report' => ['GET', 'monthly'],
    'monthly deductions' => ['GET', 'monthly/deductions'],
    'monthly Excel' => ['GET', 'monthly.xlsx'],
    'subcontractor PPE' => ['GET', 'subcontractor-issues'],
    'subcontractor names' => ['GET', 'subcontractors'],
    'give subcontractor PPE' => ['POST', 'subcontractor-issues'],
    'allotments' => ['GET', 'allotments'],
    'stock' => ['GET', 'stock?project={project}'],
    'workers to give PPE to' => ['GET', 'workers'],
    'worker ids' => ['GET', 'workers/ids'],
    'worker filters' => ['GET', 'workers/filters'],
    'what workers hold' => ['POST', 'workers/held'],
    'last sizes' => ['POST', 'workers/sizes'],
    'give PPE to many' => ['POST', 'bulk-issues'],
    'given list Excel' => ['POST', 'bulk-issues.xlsx'],
    'items' => ['GET', 'items'],
    'reasons' => ['GET', 'reasons'],
    'kits' => ['GET', 'kits'],
]);

it('leaves the PPE pages out of the help of an HSE user', function () {
    $keys = $this->actingAs($this->hse)->getJson('/api/v1/me/help')->assertOk()->json('data.pages.*.key');

    expect($keys)->toContain('inductions')
        ->and(array_filter($keys, fn (string $key) => str_starts_with($key, 'ppe.')))->toBe([]);
});

it('tells an HSE user they can see PPE on a profile, not give it', function () {
    $actions = fn (array $permissions) => collect($this->actingAs(userWith($permissions, $this->project))
        ->getJson('/api/v1/me/help')->assertOk()->json('data.pages'))
        ->flatMap(fn (array $page) => array_column($page['actions'], 'text'));

    expect($actions(['employees.list.view', ...SAFETY_EDIT]))
        ->toContain('See the PPE given to the worker.')->not->toContain('Give PPE to the worker.')
        ->and($actions(['employees.list.view', 'ppe.issue']))->toContain('Give PPE to the worker.');
});
