<?php

declare(strict_types=1);

// Tests run in the `testing` environment, so Scramble's local-only shortcut is off.

it('hides the API docs from guests outside local', function () {
    $this->get('/docs/api.json')->assertForbidden();
});

it('hides the API docs from users without company-wide settings.manage', function () {
    $user = activeUser();
    assignRole($user, makeRole(['employees.view'], 'Viewer'));

    $this->actingAs($user)->get('/docs/api.json')->assertForbidden();
});

it('serves the API docs to company-wide admins', function () {
    $this->actingAs(superAdmin())->get('/docs/api.json')
        ->assertOk()
        ->assertJsonPath('info.title', 'Pivot Induction Records API')
        ->assertJsonPath('servers.0.url', url('/api/v1'));
});
