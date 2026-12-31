<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\AccessOptionsController;
use App\Http\Controllers\Api\V1\Admin\AlertRuleController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\EmployeeLookupController;
use App\Http\Controllers\Api\V1\Admin\MenuItemController;
use App\Http\Controllers\Api\V1\Admin\PermissionController;
use App\Http\Controllers\Api\V1\Admin\ProjectController as AdminProjectController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\SettingController;
use App\Http\Controllers\Api\V1\Admin\UserAssignmentController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceDeviceController;
use App\Http\Controllers\Api\V1\Attendance\DailyAttendanceController;
use App\Http\Controllers\Api\V1\Attendance\OtherSiteController;
use App\Http\Controllers\Api\V1\Attendance\SiteTransferRequestController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\Employees\EmployeeAssignmentController;
use App\Http\Controllers\Api\V1\Employees\EmployeeContactController;
use App\Http\Controllers\Api\V1\Employees\EmployeeController;
use App\Http\Controllers\Api\V1\Employees\EmployeeDocumentController;
use App\Http\Controllers\Api\V1\Employees\EmployeeHistoryController;
use App\Http\Controllers\Api\V1\Employees\EmployeeOptionsController;
use App\Http\Controllers\Api\V1\Erp\ErpSyncController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\FileController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\HelpController;
use App\Http\Controllers\Api\V1\Hse\CertificateRegisterController;
use App\Http\Controllers\Api\V1\Hse\EmployeeCertificateController;
use App\Http\Controllers\Api\V1\Hse\EmployeeInductionController;
use App\Http\Controllers\Api\V1\Hse\EmployeePpeIssueController;
use App\Http\Controllers\Api\V1\Hse\EmployeeViolationController;
use App\Http\Controllers\Api\V1\Hse\HelmetTagController;
use App\Http\Controllers\Api\V1\Hse\HseOptionsController;
use App\Http\Controllers\Api\V1\Hse\IncidentController;
use App\Http\Controllers\Api\V1\Hse\InductionFiltersController;
use App\Http\Controllers\Api\V1\Hse\InductionRegisterController;
use App\Http\Controllers\Api\V1\Imports\ImportController;
use App\Http\Controllers\Api\V1\Manpower\AttendanceProblemController;
use App\Http\Controllers\Api\V1\Manpower\ManpowerMonthController;
use App\Http\Controllers\Api\V1\Manpower\ManpowerReportController;
use App\Http\Controllers\Api\V1\Manpower\SupplierTimesheetController;
use App\Http\Controllers\Api\V1\Manpower\SupplierWorkerController;
use App\Http\Controllers\Api\V1\Manpower\TeamApprovalController;
use App\Http\Controllers\Api\V1\Manpower\TeamController;
use App\Http\Controllers\Api\V1\Manpower\ZoneController;
use App\Http\Controllers\Api\V1\Me\NotificationController;
use App\Http\Controllers\Api\V1\Medical\EmployeeDiseaseController;
use App\Http\Controllers\Api\V1\Medical\EmployeeScreeningController;
use App\Http\Controllers\Api\V1\Medical\HealthRegisterController;
use App\Http\Controllers\Api\V1\Medical\MedicalOptionsController;
use App\Http\Controllers\Api\V1\Medical\MedicalSummaryController;
use App\Http\Controllers\Api\V1\Medical\MedicalWorklistController;
use App\Http\Controllers\Api\V1\Medical\MedicalWorklistFiltersController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OrgChart\ChartDesignationController;
use App\Http\Controllers\Api\V1\OrgChart\ChartSetupController;
use App\Http\Controllers\Api\V1\OrgChart\OrgChartController;
use App\Http\Controllers\Api\V1\OrgChart\StaffRequirementController;
use App\Http\Controllers\Api\V1\Ppe\EmployeePpeStatusController;
use App\Http\Controllers\Api\V1\Ppe\PpeAllotmentController;
use App\Http\Controllers\Api\V1\Ppe\PpeBulkIssueController;
use App\Http\Controllers\Api\V1\Ppe\PpeExpiringController;
use App\Http\Controllers\Api\V1\Ppe\PpeImportController;
use App\Http\Controllers\Api\V1\Ppe\PpeItemController;
use App\Http\Controllers\Api\V1\Ppe\PpeItemVariantController;
use App\Http\Controllers\Api\V1\Ppe\PpeKitController;
use App\Http\Controllers\Api\V1\Ppe\PpeMonthlyController;
use App\Http\Controllers\Api\V1\Ppe\PpeReasonController;
use App\Http\Controllers\Api\V1\Ppe\PpeRegisterController;
use App\Http\Controllers\Api\V1\Ppe\PpeRegisterImportController;
use App\Http\Controllers\Api\V1\Ppe\PpeWorkerController;
use App\Http\Controllers\Api\V1\Ppe\SubcontractorPpeIssueController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ScanController;
use Illuminate\Support\Facades\Route;

/*
| Versioned JSON API: /api/v1/...
| Default-deny: everything except health and login requires an active,
| authenticated user; feature routes add `can:<permission>` on top.
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('health', HealthController::class)->name('health')->middleware('throttle:api');

    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    // Helmet scan: public (a finder without an account sees name, photo, project);
    // a signed-in user with qr.tags.scan sees the emergency card. Every scan is logged.
    Route::get('scan/{code}', ScanController::class)
        ->where('code', '[A-Za-z0-9]{8,40}')
        ->middleware('throttle:scan')
        ->name('scan');

    Route::middleware(['auth:sanctum', 'auth.session', 'active', 'password.fresh', 'throttle:api'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::put('auth/password', [AuthController::class, 'changePassword'])->name('auth.password');

        // Sidebar menu from the menu_items table, filtered by the user's permissions.
        Route::get('me/menu', MenuController::class)->name('me.menu');

        // In-app help: what the user can do, per page and overall (config/help.php).
        Route::get('me/help', [HelpController::class, 'index'])->name('me.help');
        Route::get('me/help/{page}', [HelpController::class, 'show'])->where('page', '[a-z0-9.\-]{1,60}')->name('me.help.page');

        // The bell: the user's own in-app alerts (database notifications).
        Route::get('me/notifications', [NotificationController::class, 'index'])->name('me.notifications.index');
        Route::get('me/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('me.notifications.unread-count');
        Route::post('me/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('me.notifications.read-all');
        Route::post('me/notifications/{notification}/read', [NotificationController::class, 'markRead'])
            ->whereUuid('notification')->name('me.notifications.read');
        Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::get('dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');
        Route::get('dashboard/alerts', [DashboardController::class, 'alerts'])->name('dashboard.alerts');

        /*
        | Employees (HR part). employees.list.view is the entry ticket; ProjectScope limits
        | rows to the user's projects and each action checks its own permission on the
        | employee. Child records resolve only under their own employee (scopeBindings).
        */
        Route::middleware('can:employees.list.view')->group(function (): void {
            Route::get('employees/options', EmployeeOptionsController::class)->name('employees.options');
            Route::post('employees/transfers', [EmployeeAssignmentController::class, 'bulk'])->name('employees.transfers');
            Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
            Route::get('employees/photos', [EmployeeController::class, 'photos'])->name('employees.photos');
            Route::get('employees/summary', [EmployeeController::class, 'summary'])->name('employees.summary');
            Route::post('employees', [EmployeeController::class, 'store'])->name('employees.store');
            Route::get('employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
            Route::patch('employees/{employee}/hr', [EmployeeController::class, 'updateHr'])->name('employees.hr');
            Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
            Route::get('employees/{employee}/history', EmployeeHistoryController::class)->name('employees.history');

            Route::scopeBindings()->group(function (): void {
                Route::get('employees/{employee}/documents', [EmployeeDocumentController::class, 'index'])->name('employees.documents.index');
                Route::post('employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->name('employees.documents.store');
                Route::patch('employees/{employee}/documents/{identityDocument}', [EmployeeDocumentController::class, 'update'])->name('employees.documents.update');
                Route::delete('employees/{employee}/documents/{identityDocument}', [EmployeeDocumentController::class, 'destroy'])->name('employees.documents.destroy');
                Route::post('employees/{employee}/documents/{identityDocument}/reveal', [EmployeeDocumentController::class, 'reveal'])
                    ->middleware('throttle:sensitive')
                    ->name('employees.documents.reveal');

                Route::get('employees/{employee}/emergency-contacts', [EmployeeContactController::class, 'index'])->name('employees.contacts.index');
                Route::post('employees/{employee}/emergency-contacts', [EmployeeContactController::class, 'store'])->name('employees.contacts.store');
                Route::patch('employees/{employee}/emergency-contacts/{emergencyContact}', [EmployeeContactController::class, 'update'])->name('employees.contacts.update');
                Route::delete('employees/{employee}/emergency-contacts/{emergencyContact}', [EmployeeContactController::class, 'destroy'])->name('employees.contacts.destroy');

                Route::get('employees/{employee}/assignments', [EmployeeAssignmentController::class, 'index'])->name('employees.assignments.index');
                Route::post('employees/{employee}/assignments', [EmployeeAssignmentController::class, 'store'])->name('employees.assignments.store');

                // HSE part of one worker: each action has its own permission (safety.<feature>.<action>), checked on the worker's project.
                foreach ([
                    'inductions' => [EmployeeInductionController::class, 'induction'],
                    'certificates' => [EmployeeCertificateController::class, 'certificate'],
                    'ppe-issues' => [EmployeePpeIssueController::class, 'ppeIssue'],
                    'violations' => [EmployeeViolationController::class, 'violation'],
                ] as $path => [$controller, $param]) {
                    Route::get("employees/{employee}/{$path}", [$controller, 'index'])->name("employees.{$path}.index");
                    Route::post("employees/{employee}/{$path}", [$controller, 'store'])->name("employees.{$path}.store");
                    Route::patch("employees/{employee}/{$path}/{{$param}}", [$controller, 'update'])->name("employees.{$path}.update");
                    Route::delete("employees/{employee}/{$path}/{{$param}}", [$controller, 'destroy'])->name("employees.{$path}.destroy");
                }
                Route::get('employees/{employee}/incidents', [IncidentController::class, 'forEmployee'])->name('employees.incidents.index');

                // Each PPE item's status for this worker (ppe.given.view or safety.worker-ppe.view, checked per employee).
                Route::get('employees/{employee}/ppe-status', EmployeePpeStatusController::class)->name('employees.ppe-status');

                // Fitness results only (medical.summary.view, checked per employee).
                Route::get('employees/{employee}/medical-summary', MedicalSummaryController::class)->name('employees.medical-summary');

                /*
                | Medical part (Phase 4): own endpoints, never mixed into the employee
                | resource. Each action needs its own permission on the worker's project; reads are
                | logged.
                */
                foreach ([
                    'screenings' => [EmployeeScreeningController::class, 'medicalScreening'],
                    'diseases' => [EmployeeDiseaseController::class, 'disease'],
                ] as $path => [$controller, $param]) {
                    Route::get("employees/{employee}/{$path}", [$controller, 'index'])->name("employees.{$path}.index");
                    Route::post("employees/{employee}/{$path}", [$controller, 'store'])->name("employees.{$path}.store");
                    Route::patch("employees/{employee}/{$path}/{{$param}}", [$controller, 'update'])->name("employees.{$path}.update");
                    Route::delete("employees/{employee}/{$path}/{{$param}}", [$controller, 'destroy'])->name("employees.{$path}.destroy");
                }
                Route::get('employees/{employee}/health-register', [HealthRegisterController::class, 'show'])->name('employees.health-register.show');
                Route::put('employees/{employee}/health-register', [HealthRegisterController::class, 'update'])->name('employees.health-register.update');
            });

            Route::get('medical/options', MedicalOptionsController::class)->middleware('can:medical.diseases.view')->name('medical.options');
            Route::middleware('can:medical.screenings.view')->group(function (): void {
                Route::get('medical/worklist', MedicalWorklistController::class)->name('medical.worklist');
                Route::get('medical/worklist/filters', MedicalWorklistFiltersController::class)->name('medical.worklist.filters');
            });

            /*
            | Attachments (Phase 4). Private disk, no public URLs: upload attaches
            | to one record; download checks that record's right and is logged.
            */
            Route::post('files', [FileController::class, 'store'])->middleware('throttle:uploads')->name('files.store');
            Route::get('files/{file}', [FileController::class, 'show'])->name('files.show');
            Route::delete('files/{file}', [FileController::class, 'destroy'])->name('files.destroy');

            /*
            | HSE registers (Phase 3). Rows are limited to the user's projects;
            | writing checks the action's permission on the project in the request.
            */
            Route::get('hse/options', HseOptionsController::class)->name('hse.options');
            Route::get('inductions/register', [InductionRegisterController::class, 'index'])->name('inductions.register');
            Route::get('inductions/register/filters', InductionFiltersController::class)->middleware('can:safety.inductions.view')->name('inductions.register.filters');
            Route::post('inductions/sessions', [InductionRegisterController::class, 'session'])->name('inductions.sessions');
            Route::get('certificates', [CertificateRegisterController::class, 'index'])->name('certificates.index');
            Route::apiResource('incidents', IncidentController::class);

            /*
            | Helmet QR (Phase 5). The permission on some project opens the door;
            | each worker is checked against their own project (EmployeePolicy).
            */
            Route::middleware('can:qr.tags.view')->group(function (): void {
                Route::get('helmet-tags', [HelmetTagController::class, 'index'])->name('helmet-tags.index');
                Route::get('helmet-tags/summary', [HelmetTagController::class, 'summary'])->name('helmet-tags.summary');
                Route::get('helmet-tags/ids', [HelmetTagController::class, 'ids'])->middleware('can:qr.tags.print')->name('helmet-tags.ids');
                Route::post('employees/{employee}/helmet-tag', [HelmetTagController::class, 'issue'])->middleware('can:qr.tags.add')->name('employees.helmet-tag.issue');
                Route::delete('employees/{employee}/helmet-tag', [HelmetTagController::class, 'revoke'])->middleware('can:qr.tags.delete')->name('employees.helmet-tag.revoke');
                Route::post('helmet-tags/print', [HelmetTagController::class, 'print'])->middleware('can:qr.tags.print')->name('helmet-tags.print');
            });

            /*
            | Excel exports (Phase 6) with the employee list's filters. Rows are
            | limited to projects where the user holds the export's permission; each
            | export is logged in sensitive_access_logs.
            */
            Route::middleware('throttle:exports')->group(function (): void {
                Route::get('exports/employees.xlsx', [ExportController::class, 'employees'])->middleware('can:employees.list.export')->name('exports.employees');
                Route::get('exports/compliance.xlsx', [ExportController::class, 'compliance'])->middleware('can:safety.compliance.export')->name('exports.compliance');
            });
        });

        /*
        | Excel import. The HR file spans every project, so running it needs
        | employees.list.import company-wide (ImportPolicy), not just on one project.
        */
        Route::middleware('can:employees.list.import')->group(function (): void {
            Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
            Route::post('imports', [ImportController::class, 'store'])->middleware('throttle:uploads')->name('imports.store');
            Route::get('imports/{importBatch}', [ImportController::class, 'show'])->name('imports.show');
            Route::post('imports/{importBatch}/analyse', [ImportController::class, 'analyse'])->name('imports.analyse');
            Route::post('imports/{importBatch}/confirm', [ImportController::class, 'confirm'])->name('imports.confirm');
            Route::get('imports/{importBatch}/errors', [ImportController::class, 'errors'])->name('imports.errors');
        });

        /*
        | PPE register: every item given, on projects where the user holds
        | ppe.given.view, the Excel file .export (PpeRegisterRequest). The file
        | follows the site form PR-029-01-F02 and is logged like other exports.
        */
        Route::get('ppe/register', [PpeRegisterController::class, 'index'])->name('ppe.register.index');
        Route::get('ppe/register.xlsx', [PpeRegisterController::class, 'export'])->middleware('throttle:exports')->name('ppe.register.export');

        /*
        | Issue PPE to one or many workers at once: the workers the user may
        | give PPE to (ppe.given.add on their project, checked by the
        | requests), what the chosen ones hold, and saving for all of them.
        */
        Route::get('ppe/workers', [PpeWorkerController::class, 'index'])->name('ppe.workers.index');
        Route::get('ppe/workers/ids', [PpeWorkerController::class, 'ids'])->name('ppe.workers.ids');
        Route::get('ppe/workers/filters', [PpeWorkerController::class, 'filters'])->name('ppe.workers.filters');
        Route::post('ppe/workers/held', [PpeBulkIssueController::class, 'held'])->name('ppe.workers.held');
        Route::post('ppe/workers/sizes', [PpeBulkIssueController::class, 'sizes'])->name('ppe.workers.sizes');
        Route::post('ppe/bulk-issues', [PpeBulkIssueController::class, 'store'])->name('ppe.bulk-issues.store');
        Route::post('ppe/bulk-issues.xlsx', [PpeBulkIssueController::class, 'export'])->middleware('throttle:exports')->name('ppe.bulk-issues.export');

        /*
        | Expiring PPE: what workers hold that has expired or expires soon, by
        | their current project (ppe.reports.view / export, PpeExpiringRequest).
        */
        Route::get('ppe/expiring', [PpeExpiringController::class, 'index'])->name('ppe.expiring.index');
        Route::get('ppe/expiring.xlsx', [PpeExpiringController::class, 'export'])->middleware('throttle:exports')->name('ppe.expiring.export');

        /*
        | Monthly PPE report: what was given in a month (per item, reason and
        | project) and the deductions, plus one Excel file with all of it
        | (ppe.reports.view / export, PpeMonthlyRequest).
        */
        Route::get('ppe/monthly', [PpeMonthlyController::class, 'summary'])->name('ppe.monthly.summary');
        Route::get('ppe/monthly/deductions', [PpeMonthlyController::class, 'deductions'])->name('ppe.monthly.deductions');
        Route::get('ppe/monthly.xlsx', [PpeMonthlyController::class, 'export'])->middleware('throttle:exports')->name('ppe.monthly.export');

        /*
        | Import of old site PPE registers (Excel, one row per item given).
        | Upload: ppe.given.import somewhere; preview and confirm: on the
        | chosen project (StorePpeRegisterImportRequest, AnalysePpeRegisterImportRequest,
        | controller). Only the uploader's own imports resolve.
        */
        Route::middleware('can:ppe.given.import')->group(function (): void {
            Route::post('ppe/register-imports', [PpeRegisterImportController::class, 'store'])->middleware('throttle:uploads')->name('ppe.register-imports.store');
            Route::get('ppe/register-imports/{importBatch}', [PpeRegisterImportController::class, 'show'])->name('ppe.register-imports.show');
            Route::post('ppe/register-imports/{importBatch}/analyse', [PpeRegisterImportController::class, 'analyse'])->name('ppe.register-imports.analyse');
            Route::post('ppe/register-imports/{importBatch}/confirm', [PpeRegisterImportController::class, 'confirm'])->name('ppe.register-imports.confirm');
            Route::get('ppe/register-imports/{importBatch}/errors.xlsx', [PpeRegisterImportController::class, 'errors'])->middleware('throttle:exports')->name('ppe.register-imports.errors');
        });

        /*
        | PPE for subcontractor workers (company + worker name / ID, no employee).
        | ppe.subcontractors.view, .add, .edit and .delete, on the project.
        */
        Route::get('ppe/subcontractor-issues', [SubcontractorPpeIssueController::class, 'index'])->name('ppe.subcontractor-issues.index');
        Route::get('ppe/subcontractors', [SubcontractorPpeIssueController::class, 'companies'])->name('ppe.subcontractors.index');
        Route::post('ppe/subcontractor-issues', [SubcontractorPpeIssueController::class, 'store'])->name('ppe.subcontractor-issues.store');
        Route::patch('ppe/subcontractor-issues/{ppeIssue}', [SubcontractorPpeIssueController::class, 'update'])->name('ppe.subcontractor-issues.update');
        Route::delete('ppe/subcontractor-issues/{ppeIssue}', [SubcontractorPpeIssueController::class, 'destroy'])->name('ppe.subcontractor-issues.destroy');

        /*
        | PPE the central store sends to projects, and each project's stock
        | (allotted - given). Reading: ppe.stock.view on the project
        | (PpeAllotmentListRequest). Writing counts company-wide only.
        */
        Route::get('ppe/allotments', [PpeAllotmentController::class, 'index'])->name('ppe.allotments.index');
        Route::get('ppe/stock', [PpeAllotmentController::class, 'stock'])->name('ppe.stock');
        Route::post('ppe/allotments', [PpeAllotmentController::class, 'store'])->middleware('can:ppe.stock.add')->name('ppe.allotments.store');
        Route::patch('ppe/allotments/{ppeAllotment}', [PpeAllotmentController::class, 'update'])->middleware('can:ppe.stock.edit')->name('ppe.allotments.update');
        Route::delete('ppe/allotments/{ppeAllotment}', [PpeAllotmentController::class, 'destroy'])->middleware('can:ppe.stock.delete')->name('ppe.allotments.destroy');

        /*
        | PPE setup, shared by every project: these permissions count only
        | company-wide (catalog flag).
        */
        Route::prefix('ppe')->name('ppe.')->group(function (): void {
            // Items and their variants (colour, size, labour/staff, ERP code).
            Route::get('items', [PpeItemController::class, 'index'])->middleware('can:ppe.items.view')->name('items.index');
            Route::post('items', [PpeItemController::class, 'store'])->middleware('can:ppe.items.add')->name('items.store');
            Route::patch('items/{ppeItem}', [PpeItemController::class, 'update'])->middleware('can:ppe.items.edit')->name('items.update');
            Route::delete('items/{ppeItem}', [PpeItemController::class, 'destroy'])->middleware('can:ppe.items.delete')->name('items.destroy');
            Route::scopeBindings()->group(function (): void {
                Route::post('items/{ppeItem}/variants', [PpeItemVariantController::class, 'store'])->middleware('can:ppe.items.add')->name('items.variants.store');
                Route::patch('items/{ppeItem}/variants/{variant}', [PpeItemVariantController::class, 'update'])->middleware('can:ppe.items.edit')->name('items.variants.update');
                Route::delete('items/{ppeItem}/variants/{variant}', [PpeItemVariantController::class, 'destroy'])->middleware('can:ppe.items.delete')->name('items.variants.destroy');
            });

            // Why PPE is given and whether the worker pays (deduction).
            Route::get('reasons', [PpeReasonController::class, 'index'])->middleware('can:ppe.reasons.view')->name('reasons.index');
            Route::post('reasons', [PpeReasonController::class, 'store'])->middleware('can:ppe.reasons.add')->name('reasons.store');
            Route::patch('reasons/{ppeReason}', [PpeReasonController::class, 'update'])->middleware('can:ppe.reasons.edit')->name('reasons.update');
            Route::delete('reasons/{ppeReason}', [PpeReasonController::class, 'destroy'])->middleware('can:ppe.reasons.delete')->name('reasons.destroy');

            // Standard kits: a named list of items that fills the Issue PPE form in one click.
            Route::get('kits', [PpeKitController::class, 'index'])->middleware('can:ppe.kits.view')->name('kits.index');
            Route::post('kits', [PpeKitController::class, 'store'])->middleware('can:ppe.kits.add')->name('kits.store');
            Route::patch('kits/{ppeKit}', [PpeKitController::class, 'update'])->middleware('can:ppe.kits.edit')->name('kits.update');
            Route::delete('kits/{ppeKit}', [PpeKitController::class, 'destroy'])->middleware('can:ppe.kits.delete')->name('kits.destroy');

            // Excel import of items and ERP codes, with column mapping: upload -> analyse (preview) -> confirm.
            Route::middleware('can:ppe.items.import')->group(function (): void {
                Route::post('imports', [PpeImportController::class, 'store'])->middleware('throttle:uploads')->name('imports.store');
                Route::get('imports/{importBatch}', [PpeImportController::class, 'show'])->name('imports.show');
                Route::post('imports/{importBatch}/analyse', [PpeImportController::class, 'analyse'])->name('imports.analyse');
                Route::post('imports/{importBatch}/confirm', [PpeImportController::class, 'confirm'])->name('imports.confirm');
            });
        });

        // Who worked on a day: in, out and hours from the punches (view only).
        Route::get('attendance/daily', DailyAttendanceController::class)->middleware('can:attendance.daily.view')->name('attendance.daily');

        // A foreman's own team (per project).
        Route::middleware('can:manpower.team.view')->prefix('manpower/team')->name('manpower.team.')->group(function (): void {
            Route::get('options', [TeamController::class, 'options'])->name('options');
            Route::get('', [TeamController::class, 'show'])->name('show');
            Route::post('', [TeamController::class, 'store'])->middleware('can:manpower.team.edit')->name('store');
            Route::delete('', [TeamController::class, 'destroy'])->middleware('can:manpower.team.edit')->name('destroy');
            Route::post('send', [TeamController::class, 'send'])->middleware('can:manpower.team.send')->name('send');
        });

        // The engineer's check of the days foremen sent (per project).
        Route::middleware('can:manpower.approvals.view')->prefix('manpower/approvals')->name('manpower.approvals.')->group(function (): void {
            Route::get('options', [TeamApprovalController::class, 'options'])->name('options');
            Route::get('', [TeamApprovalController::class, 'index'])->name('index');
            Route::get('{teamDay}', [TeamApprovalController::class, 'show'])->name('show');
            Route::post('{teamDay}', [TeamApprovalController::class, 'decide'])->middleware('can:manpower.approvals.approve')->name('decide');
        });

        // The timekeeper's list of attendance problems (per project).
        Route::middleware('can:manpower.issues.view')->prefix('manpower/problems')->name('manpower.problems.')->group(function (): void {
            Route::get('options', [AttendanceProblemController::class, 'options'])->name('options');
            Route::get('', [AttendanceProblemController::class, 'index'])->name('index');
            Route::post('', [AttendanceProblemController::class, 'store'])->middleware('can:manpower.issues.add')->name('store');
            Route::delete('{correction}', [AttendanceProblemController::class, 'destroy'])->middleware('can:manpower.issues.delete')->name('destroy');
        });

        // The Daily Manpower Report of a project, and its absent list (per project).
        Route::middleware('can:manpower.report.view')->prefix('manpower/report')->name('manpower.report.')->group(function (): void {
            Route::get('options', [ManpowerReportController::class, 'options'])->name('options');
            Route::get('/', [ManpowerReportController::class, 'show'])->name('show');
            Route::get('export.xlsx', [ManpowerReportController::class, 'export'])->middleware('can:manpower.report.export')->name('export');
            Route::get('absent', [ManpowerReportController::class, 'absent'])->middleware('can:manpower.absent.view')->name('absent');
            Route::post('absent', [ManpowerReportController::class, 'confirm'])->middleware('can:manpower.absent.confirm')->name('confirm');
        });

        // Monthly timesheets of labour suppliers against our attendance (per project).
        Route::middleware('can:manpower.timesheets.view')->prefix('manpower/timesheets')->name('manpower.timesheets.')->group(function (): void {
            Route::get('options', [SupplierTimesheetController::class, 'options'])->name('options');
            Route::get('/', [SupplierTimesheetController::class, 'index'])->name('index');
            Route::get('template.xlsx', [SupplierTimesheetController::class, 'template'])->name('template');
            Route::post('/', [SupplierTimesheetController::class, 'store'])->middleware(['can:manpower.timesheets.import', 'throttle:uploads'])->name('store');
            Route::post('settle', [SupplierTimesheetController::class, 'settle'])->middleware('can:manpower.timesheets.settle')->name('settle');
        });

        // The manpower record of a month, confirmed by the site (per project).
        Route::middleware('can:manpower.month.view')->prefix('manpower/month')->name('manpower.month.')->group(function (): void {
            Route::get('options', [ManpowerMonthController::class, 'options'])->name('options');
            Route::get('/', [ManpowerMonthController::class, 'show'])->name('show');
            Route::get('export.xlsx', [ManpowerMonthController::class, 'export'])->middleware(['can:manpower.month.export', 'throttle:exports'])->name('export');
            Route::post('confirm', [ManpowerMonthController::class, 'confirm'])->middleware('can:manpower.month.confirm')->name('confirm');
            Route::post('reopen', [ManpowerMonthController::class, 'reopen'])->middleware('can:manpower.month.reopen')->name('reopen');
        });

        // Zones of a project, and the workers of labour suppliers (per project).
        Route::prefix('manpower')->name('manpower.')->group(function (): void {
            Route::get('options', [SupplierWorkerController::class, 'options'])->name('options'); // for either page, checked inside
            Route::get('zones', [ZoneController::class, 'index'])->middleware('can:manpower.zones.view')->name('zones.index');
            Route::get('zones/places', [ZoneController::class, 'places'])->middleware('can:manpower.zones.view')->name('zones.places');
            Route::post('zones', [ZoneController::class, 'store'])->middleware('can:manpower.zones.add')->name('zones.store');
            Route::match(['put', 'patch'], 'zones/{zone}', [ZoneController::class, 'update'])->middleware('can:manpower.zones.edit')->name('zones.update');
            Route::delete('zones/{zone}', [ZoneController::class, 'destroy'])->middleware('can:manpower.zones.delete')->name('zones.destroy');
            Route::get('supplier-workers/template.xlsx', [SupplierWorkerController::class, 'template'])->middleware('can:manpower.supplier-workers.import')->name('supplier-workers.template');
            Route::post('supplier-workers/import', [SupplierWorkerController::class, 'import'])->middleware(['can:manpower.supplier-workers.import', 'throttle:uploads'])->name('supplier-workers.import');
            Route::get('supplier-workers', [SupplierWorkerController::class, 'index'])->middleware('can:manpower.supplier-workers.view')->name('supplier-workers.index');
            Route::post('supplier-workers', [SupplierWorkerController::class, 'store'])->middleware('can:manpower.supplier-workers.add')->name('supplier-workers.store');
            Route::match(['put', 'patch'], 'supplier-workers/{supplierWorker}', [SupplierWorkerController::class, 'update'])->middleware('can:manpower.supplier-workers.edit')->name('supplier-workers.update');
            Route::delete('supplier-workers/{supplierWorker}', [SupplierWorkerController::class, 'destroy'])->middleware('can:manpower.supplier-workers.delete')->name('supplier-workers.destroy');
        });

        // The organisation chart of a project, and its packages, towers and departments (per project).
        Route::prefix('org-chart')->name('org-chart.')->group(function (): void {
            Route::middleware('can:org-chart.chart.view')->group(function (): void {
                Route::get('/', [OrgChartController::class, 'show'])->name('show');
                Route::get('projects', [OrgChartController::class, 'projects'])->name('projects');
                Route::get('structure', [OrgChartController::class, 'structure'])->name('structure');
                Route::get('photos', [OrgChartController::class, 'photos'])->name('photos');
                Route::get('people', [OrgChartController::class, 'people'])->middleware('can:org-chart.chart.edit')->name('people');
                Route::post('members', [OrgChartController::class, 'place'])->middleware('can:org-chart.chart.edit')->name('members.place');
                Route::delete('members/{member}', [OrgChartController::class, 'remove'])->middleware('can:org-chart.chart.edit')->name('members.remove');
                Route::delete('members/{member}/person', [OrgChartController::class, 'vacate'])->middleware('can:org-chart.chart.edit')->name('members.vacate');
                Route::get('positions', [OrgChartController::class, 'positions'])->middleware('can:org-chart.chart.edit')->name('positions');
                Route::get('candidates', [OrgChartController::class, 'candidates'])->middleware(['can:org-chart.chart.edit', 'can:org-chart.candidates.view'])->name('candidates');
                Route::post('posts', [OrgChartController::class, 'storePost'])->middleware('can:org-chart.chart.edit')->name('posts.store');
                Route::put('posts/{member}', [OrgChartController::class, 'updatePost'])->middleware('can:org-chart.chart.edit')->name('posts.update');
                Route::get('list.xlsx', [OrgChartController::class, 'template'])->middleware(['can:org-chart.chart.import', 'throttle:exports'])->name('list');
                Route::post('import', [OrgChartController::class, 'import'])->middleware(['can:org-chart.chart.import', 'throttle:uploads'])->name('import');
            });
            Route::middleware('can:org-chart.towers.view')->group(function (): void {
                Route::get('setup', [ChartSetupController::class, 'index'])->name('setup');
                foreach (['package' => 'Package', 'tower' => 'Tower', 'section' => 'Section'] as $part => $name) {
                    Route::post("{$part}s", [ChartSetupController::class, "store{$name}"])->middleware('can:org-chart.towers.add')->name("{$part}s.store");
                    Route::match(['put', 'patch'], "{$part}s/{{$part}}", [ChartSetupController::class, "update{$name}"])->middleware('can:org-chart.towers.edit')->name("{$part}s.update");
                    Route::delete("{$part}s/{{$part}}", [ChartSetupController::class, "destroy{$name}"])->middleware('can:org-chart.towers.delete')->name("{$part}s.destroy");
                }
            });
            Route::get('designations', [ChartDesignationController::class, 'index'])->middleware('can:org-chart.designations.view')->name('designations.index');
            Route::put('designations/{position}', [ChartDesignationController::class, 'update'])->middleware('can:org-chart.designations.edit')->name('designations.update');
            Route::post('designations/draft', [ChartDesignationController::class, 'draft'])->middleware('can:org-chart.designations.edit')->name('designations.draft');
            Route::get('requirement', [StaffRequirementController::class, 'show'])->middleware('can:org-chart.requirement.view')->name('requirement.show');
            Route::put('requirement', [StaffRequirementController::class, 'update'])->middleware('can:org-chart.requirement.edit')->name('requirement.update');
        });

        // Workers punching at another site than their current project (view only).
        Route::middleware('can:attendance.other-site.view')->group(function (): void {
            Route::get('attendance/other-site', [OtherSiteController::class, 'index'])->name('attendance.other-site.index');
            Route::get('attendance/other-site.xlsx', [OtherSiteController::class, 'export'])->middleware(['can:attendance.other-site.export', 'throttle:exports'])->name('attendance.other-site.export');
        });

        // Workers punching at another site: OK (transfers them) or Reject, by the new site's approver.
        Route::middleware('can:attendance.transfer-requests.view')->prefix('attendance/transfer-requests')->name('attendance.transfer-requests.')->group(function (): void {
            Route::get('/', [SiteTransferRequestController::class, 'index'])->name('index');
            Route::post('{id}/approve', [SiteTransferRequestController::class, 'approve'])->middleware('can:attendance.transfer-requests.approve')->whereUlid('id')->name('approve');
            Route::post('{id}/reject', [SiteTransferRequestController::class, 'reject'])->middleware('can:attendance.transfer-requests.approve')->whereUlid('id')->name('reject');
        });

        Route::prefix('admin')->name('admin.')->group(function (): void {
            Route::middleware('can:admin.roles.view')->group(function (): void {
                Route::get('permissions', PermissionController::class)->name('permissions.index');
                Route::post('roles/{role}/clone', [RoleController::class, 'clone'])->middleware('can:admin.roles.add')->name('roles.clone');
                Route::post('roles/{deletedRole}/restore', [RoleController::class, 'restore'])->middleware('can:admin.roles.add')->whereUlid('deletedRole')->name('roles.restore');
                Route::get('roles', [RoleController::class, 'index'])->middleware('can:admin.roles.view')->name('roles.index');
                Route::post('roles', [RoleController::class, 'store'])->middleware('can:admin.roles.add')->name('roles.store');
                Route::match(['put', 'patch'], 'roles/{role}', [RoleController::class, 'update'])->middleware('can:admin.roles.edit')->name('roles.update');
                Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('can:admin.roles.delete')->name('roles.destroy');
                Route::get('roles/{role}', [RoleController::class, 'show'])->name('roles.show');
                Route::get('roles/{role}/history', [RoleController::class, 'history'])->name('roles.history');
            });

            Route::middleware('can:admin.users.view')->group(function (): void {
                Route::get('access-options', AccessOptionsController::class)->name('access-options');
                Route::get('employee-lookup', EmployeeLookupController::class)->middleware('can:admin.users.add')->name('employee-lookup');
                Route::get('users', [UserController::class, 'index'])->middleware('can:admin.users.view')->name('users.index');
                Route::post('users', [UserController::class, 'store'])->middleware('can:admin.users.add')->name('users.store');
                Route::match(['put', 'patch'], 'users/{user}', [UserController::class, 'update'])->middleware('can:admin.users.edit')->name('users.update');
                Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
                Route::post('users/{user}/status', [UserController::class, 'status'])->middleware('can:admin.users.status')->name('users.status');
                Route::post('users/{user}/password-reset', [UserController::class, 'resetPassword'])->middleware('can:admin.users.reset-password')->name('users.password-reset');
                Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->middleware('can:admin.users.unlock')->name('users.unlock');

                Route::scopeBindings()->middleware('can:admin.users.assign')->group(function (): void {
                    Route::post('users/{user}/assignments', [UserAssignmentController::class, 'store'])->name('users.assignments.store');
                    Route::patch('users/{user}/assignments/{roleAssignment}', [UserAssignmentController::class, 'update'])->name('users.assignments.update');
                    Route::delete('users/{user}/assignments/{roleAssignment}', [UserAssignmentController::class, 'destroy'])->name('users.assignments.destroy');
                });
            });

            // Business settings and alert rules (Phase 6).
            Route::get('settings', [SettingController::class, 'index'])->middleware('can:admin.settings.view')->name('settings.index');
            Route::put('settings', [SettingController::class, 'update'])->middleware('can:admin.settings.edit')->name('settings.update');
            Route::get('alert-rules/preview', [AlertRuleController::class, 'preview'])->middleware('can:admin.alert-rules.view')->name('alert-rules.preview');
            Route::get('alert-rules', [AlertRuleController::class, 'index'])->middleware('can:admin.alert-rules.view')->name('alert-rules.index');
            Route::post('alert-rules', [AlertRuleController::class, 'store'])->middleware('can:admin.alert-rules.add')->name('alert-rules.store');
            Route::match(['put', 'patch'], 'alert-rules/{alertRule}', [AlertRuleController::class, 'update'])->middleware('can:admin.alert-rules.edit')->name('alert-rules.update');
            Route::delete('alert-rules/{alertRule}', [AlertRuleController::class, 'destroy'])->middleware('can:admin.alert-rules.delete')->name('alert-rules.destroy');

            // Projects and departments (Admin > Projects). No delete: a finished project is closed.
            Route::get('projects', [AdminProjectController::class, 'index'])->middleware('can:admin.projects.view')->name('projects.index');
            Route::post('projects', [AdminProjectController::class, 'store'])->middleware('can:admin.projects.add')->name('projects.store');
            Route::match(['put', 'patch'], 'projects/{project}', [AdminProjectController::class, 'update'])->middleware('can:admin.projects.edit')->name('projects.update');

            // Menu Manager (Admin > Settings > Menu): edits menu_items rows.
            Route::middleware('can:admin.menu.view')->group(function (): void {
                Route::get('menu-items', [MenuItemController::class, 'index'])->name('menu-items.index');
                Route::get('menu-items/options', [MenuItemController::class, 'options'])->name('menu-items.options');
                Route::get('menu-items/trashed', [MenuItemController::class, 'trashed'])->name('menu-items.trashed');
                Route::put('menu-items/reorder', [MenuItemController::class, 'reorder'])->middleware('can:admin.menu.edit')->name('menu-items.reorder');
                Route::post('menu-items', [MenuItemController::class, 'store'])->middleware('can:admin.menu.add')->name('menu-items.store');
                Route::put('menu-items/{menuItem}', [MenuItemController::class, 'update'])->middleware('can:admin.menu.edit')->whereNumber('menuItem')->name('menu-items.update');
                Route::delete('menu-items/{menuItem}', [MenuItemController::class, 'destroy'])->middleware('can:admin.menu.delete')->whereNumber('menuItem')->name('menu-items.destroy');
                Route::post('menu-items/{menuItem}/restore', [MenuItemController::class, 'restore'])->middleware('can:admin.menu.add')->whereNumber('menuItem')->name('menu-items.restore');
            });

            // ERP employee sync (Admin > ERP sync): runs, their problems, "Sync now".
            Route::middleware('can:admin.erp.view')->group(function (): void {
                Route::get('erp-sync/runs', [ErpSyncController::class, 'index'])->name('erp-sync.runs.index');
                Route::post('erp-sync/runs', [ErpSyncController::class, 'store'])->middleware(['can:admin.erp.sync', 'throttle:6,1'])->name('erp-sync.runs.store');
                Route::get('erp-sync/runs/{erpSyncRun}', [ErpSyncController::class, 'show'])->name('erp-sync.runs.show');
                Route::get('erp-sync/runs/{erpSyncRun}/errors', [ErpSyncController::class, 'errors'])->name('erp-sync.runs.errors');
                Route::get('erp-sync/runs/{erpSyncRun}/errors.xlsx', [ErpSyncController::class, 'export'])->middleware(['can:admin.erp.export', 'throttle:exports'])->name('erp-sync.runs.errors.export');
            });

            // Punch devices (Admin > Punch devices): the project(s) each stands on, "Update now".
            Route::middleware('can:attendance.devices.view')->prefix('attendance')->name('attendance.')->group(function (): void {
                Route::get('devices', [AttendanceDeviceController::class, 'index'])->name('devices.index');
                Route::post('devices/suggestions', [AttendanceDeviceController::class, 'suggestions'])->middleware('can:attendance.devices.edit')->name('devices.suggestions');
                Route::patch('devices/{attendanceDevice}', [AttendanceDeviceController::class, 'update'])->middleware('can:attendance.devices.edit')->name('devices.update');
                Route::post('sync', [AttendanceDeviceController::class, 'sync'])->middleware(['can:attendance.devices.sync', 'throttle:6,1'])->name('sync');
            });

            // Audit viewer (Phase 6): changes and sensitive access.
            Route::middleware('can:admin.audit.view')->group(function (): void {
                Route::get('audit-logs/options', [AuditLogController::class, 'options'])->name('audit-logs.options');
                Route::get('audit-logs/activity', [AuditLogController::class, 'activity'])->name('audit-logs.activity');
                Route::get('audit-logs/access', [AuditLogController::class, 'access'])->name('audit-logs.access');
            });
        });
    });
});
