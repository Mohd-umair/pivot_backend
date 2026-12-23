<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sidebar: the long list under RECORDS / TOOLS / PPE / ADMINISTRATION headings
 * becomes a few groups that open and close:
 *   Dashboard, Employees, Attendance, Records, PPE, Tools, Admin.
 *
 * Only the shared menu (company_id NULL) changes, and only rows that are still
 * where the app put them: a link or heading an admin moved or renamed stays.
 * No link, label or permission changes, so everyone sees the same pages.
 */
return new class extends Migration
{
    /** Old heading => what it becomes. */
    private const array GROUPS = [
        'RECORDS' => ['label' => 'Records', 'icon' => 'assignment', 'sort_order' => 40],
        'PPE' => ['label' => 'PPE', 'icon' => 'safety_check', 'sort_order' => 50],
        'TOOLS' => ['label' => 'Tools', 'icon' => 'handyman', 'sort_order' => 60],
    ];

    /** Old heading => its place before the change. */
    private const array SECTIONS = ['RECORDS' => 20, 'TOOLS' => 30, 'PPE' => 40];

    private const array ATTENDANCE_ROUTES = ['/attendance/other-site', '/attendance/transfers'];

    public function up(): void
    {
        DB::transaction(function (): void {
            // Items an admin added at the top level keep their order, after the standard ones.
            $this->roots()->where('sort_order', '>', 10)->whereNotIn('label', [...array_keys(self::GROUPS), 'ADMINISTRATION'])
                ->increment('sort_order', 100);

            $records = $this->root('section', 'RECORDS');
            if ($records !== null) {
                $this->rows()->where('parent_id', $records)->where('route', '/employees')
                    ->update(['parent_id' => null, 'sort_order' => 20, 'updated_at' => now()]);

                $attendance = $this->rows()->where('parent_id', $records)->whereIn('route', self::ATTENDANCE_ROUTES)->pluck('id');
                if ($attendance->isNotEmpty()) {
                    $group = $this->insertRoot('group', 'Attendance', 'schedule', 30);
                    DB::table('menu_items')->whereIn('id', $attendance)->update(['parent_id' => $group, 'updated_at' => now()]);
                }
            }

            foreach (self::GROUPS as $heading => $group) {
                $id = $this->root('section', $heading);
                if ($id !== null) {
                    DB::table('menu_items')->where('id', $id)->update(['type' => 'group', ...$group, 'updated_at' => now()]);
                }
            }

            $administration = $this->root('section', 'ADMINISTRATION');
            if ($administration !== null) {
                $this->rows()->where('parent_id', $administration)->where('type', 'group')->where('label', 'Admin')
                    ->update(['parent_id' => null, 'sort_order' => 70, 'updated_at' => now()]);

                // The heading goes only when nothing else is left under it.
                if (DB::table('menu_items')->where('parent_id', $administration)->exists()) {
                    DB::table('menu_items')->where('id', $administration)->update(['sort_order' => 80, 'updated_at' => now()]);
                } else {
                    DB::table('menu_items')->where('id', $administration)->delete();
                }
            }
        });

        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (self::SECTIONS as $heading => $sort) {
                $id = $this->root('group', self::GROUPS[$heading]['label']);
                if ($id !== null) {
                    DB::table('menu_items')->where('id', $id)
                        ->update(['type' => 'section', 'label' => $heading, 'icon' => null, 'sort_order' => $sort, 'updated_at' => now()]);
                }
            }

            $records = $this->root('section', 'RECORDS');
            if ($records !== null) {
                $this->roots()->where('route', '/employees')->update(['parent_id' => $records, 'sort_order' => 10, 'updated_at' => now()]);

                $attendance = $this->root('group', 'Attendance');
                if ($attendance !== null) {
                    DB::table('menu_items')->where('parent_id', $attendance)->update(['parent_id' => $records, 'updated_at' => now()]);
                    DB::table('menu_items')->where('id', $attendance)->delete();
                }
            }

            $admin = $this->root('group', 'Admin');
            if ($admin !== null) {
                $administration = $this->root('section', 'ADMINISTRATION') ?? $this->insertRoot('section', 'ADMINISTRATION', null, 50);
                DB::table('menu_items')->where('id', $admin)->update(['parent_id' => $administration, 'sort_order' => 10, 'updated_at' => now()]);
            }
        });

        MenuService::clearCache();
    }

    /** The shared menu, without deleted rows. */
    private function rows(): Builder
    {
        return DB::table('menu_items')->whereNull('company_id')->whereNull('deleted_at');
    }

    private function roots(): Builder
    {
        return $this->rows()->whereNull('parent_id');
    }

    private function root(string $type, string $label): ?int
    {
        $id = $this->roots()->where('type', $type)->where('label', $label)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    private function insertRoot(string $type, string $label, ?string $icon, int $sort): int
    {
        return DB::table('menu_items')->insertGetId([
            'type' => $type, 'label' => $label, 'icon' => $icon, 'sort_order' => $sort, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};
