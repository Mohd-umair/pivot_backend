<?php

declare(strict_types=1);

use App\Models\Project;
use App\Support\ProjectGroup;

function groupOf(string $code, string $name, bool $headOffice = false): string
{
    return ProjectGroup::of(new Project(['code' => $code, 'name' => $name, 'is_head_office' => $headOffice]));
}

it('puts offices and support units under departments', function (string $code, string $name): void {
    expect(groupOf($code, $name))->toBe('department');
})->with([
    ['HO', 'Head Office'],
    ['CEO', "CEO's office"],
    ['CEO', 'CEO’s  Office'],
    ['CEO', 'CEO OFFICE'],
    ['FIN', 'Finance'],
    ['FIN', 'FINANCE & RISK MANAGEMENT'],
    ['020', 'SCAFFOLDING DEPARTMENT'],
    ['STORES-DEPARTMENT', 'STORES DEPARTMENT'],
    ['PMV-WORKSHOP', 'PMV WORKSHOP'],
    ['PMTN', 'PMTN - MAINTENANCE'],
]);

it('keeps sites, camps and unknown locations under projects', function (string $code, string $name): void {
    expect(groupOf($code, $name))->toBe('project');
})->with([
    ['P172C', '272 Villas/Town Houses in Bali Cluster 01 at DAMAC Islands'],
    ['P300', 'New Head Office'],
    ['P-301', 'Finance Department'],
    ['X1', 'MALLSIDE HOTEL & BRANDED RESIDENSES'],
    ['X2', 'Office Tower at Reem'],
    ['X3', 'Finance House Tower'],
    ['X4', 'AL QASEEM CAMP DUBAI'],
    ['X5', 'PIDL - IDLE'],
    ['X6', 'IT Park Villas'],
]);

it('lets the code lists and the head office flag decide first', function (): void {
    config(['projects.department_codes' => ['x9'], 'projects.project_codes' => ['fin']]);

    expect(groupOf('X9', 'Idle'))->toBe('department')
        ->and(groupOf('FIN', 'Finance'))->toBe('project')
        ->and(groupOf('MAIN', 'Main building', headOffice: true))->toBe('department');
});
