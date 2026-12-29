# Pivot backend (Laravel): notes for Claude and developers

## Rule: keep the in-app help in step with the code

Every page of the app has a help (?) popup, and the top bar has a global help.
They tell the signed-in user what THEY can do, built from their permissions by
`GET /api/v1/me/help` from **`config/help.php`**.

**Whenever functionality changes, update the help in the same pull request:**

- A new page or screen: add a page to `config/help.php` (title, route, intro,
  actions), and give the frontend route `data: { help: '<key>' }` with the same key.
- A new action, or an action that moves, is removed, or needs a different
  permission: add, edit or remove its line on the matching page.
- A new permission in `config/permissions.php`: use it in at least one help action
  (a test fails if a catalog permission appears nowhere in the help).
- A renamed or removed permission: fix every help action that names it (a test
  fails if help names a permission the catalog does not have).

Help text is plain English for site staff and never shows "HR / HSE / Medical"
labels. Each action is a short heading (`text`) plus `steps`: numbered how-to
lines written for someone who has never used the app (where to click, using the
button names exactly as they read on screen, what to type), and an optional
`result` (what they see when it worked). A test fails if an action has no steps.
When a button is renamed or moved, fix the steps that name it. Only list what a user CAN do; the API
leaves out what they cannot.

Tests: `tests/Feature/Help/HelpApiTest.php`.

## Standing rules

- Roles are data (created in the Admin UI). Code never checks a role name; it
  checks permissions only. The permission catalog lives in `config/permissions.php`.
- Permissions are module > feature > action, key `module.feature.action` (e.g.
  `qr.tags.print`); "edit" covers update. How to add one is written at the top of
  `config/permissions.php`. After any catalog change run `php artisan permissions:typescript
  <frontend>/src/app/core/auth/permissions.generated.ts`. To split or rename a permission,
  move the roles in a migration with `PermissionReplacer`, so nobody gains or loses access.
- Permissions can be granted per project; admin permissions count only company-wide.
- Services are grouped by domain: `app/Services/<Domain>/`. Interfaces in
  `app/Contracts/<Domain>/` are bound in `App\Providers\DomainServiceProvider`.
- Tables carry `created_by` / `updated_by` / `deleted_by` (use the `TracksAuthor`
  trait) and soft deletes. Public ids are ULIDs (`HasPublicId`).
- Controllers stay thin; validation in FormRequests; JSON through Resources.
