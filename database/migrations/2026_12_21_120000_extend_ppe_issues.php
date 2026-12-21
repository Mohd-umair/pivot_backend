<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| PPE issues get a reason (and what the worker pays, copied from the reason
| at the time) and remarks; each line gets its variant (colour, size,
| labour/staff), the date it expires (issue date + the item's validity) and
| the date it came back. Existing lines get their expiry filled in.
| Guarded, so a half-run migrate (MySQL does not roll back DDL) can run again.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppe_issues', function (Blueprint $table): void {
            if (! Schema::hasColumn('ppe_issues', 'ppe_reason_id')) {
                $table->foreignId('ppe_reason_id')->nullable()->after('issued_on')->constrained('ppe_reasons')->restrictOnDelete();
            }
            if (! Schema::hasColumn('ppe_issues', 'deduction_amount')) {
                $table->decimal('deduction_amount', 8, 2)->nullable()->after('ppe_reason_id'); // NULL = worker does not pay
            }
            if (! Schema::hasColumn('ppe_issues', 'remarks')) {
                $table->string('remarks', 255)->nullable()->after('deduction_amount');
            }
        });

        Schema::table('ppe_issue_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('ppe_issue_items', 'ppe_item_variant_id')) {
                $table->foreignId('ppe_item_variant_id')->nullable()->after('ppe_item_id')->constrained('ppe_item_variants')->restrictOnDelete();
            }
            if (! Schema::hasColumn('ppe_issue_items', 'expires_on')) {
                $table->date('expires_on')->nullable()->after('size'); // NULL = never expires
            }
            if (! Schema::hasColumn('ppe_issue_items', 'returned_on')) {
                $table->date('returned_on')->nullable()->after('expires_on');
            }
        });

        // One line per item + variant + size. Add the new key before dropping the old one:
        // MySQL needs an index starting with ppe_issue_id for its foreign key.
        if (! Schema::hasIndex('ppe_issue_items', 'ppe_issue_items_line_unique')) {
            Schema::table('ppe_issue_items', function (Blueprint $table): void {
                $table->unique(['ppe_issue_id', 'ppe_item_id', 'ppe_item_variant_id', 'size'], 'ppe_issue_items_line_unique');
            });
        }
        if (Schema::hasIndex('ppe_issue_items', 'ppe_issue_items_ppe_issue_id_ppe_item_id_size_unique')) {
            Schema::table('ppe_issue_items', function (Blueprint $table): void {
                $table->dropUnique('ppe_issue_items_ppe_issue_id_ppe_item_id_size_unique');
            });
        }
        Schema::table('ppe_issue_items', function (Blueprint $table): void {
            if (! Schema::hasIndex('ppe_issue_items', 'ppe_issue_items_expires_on_index')) {
                $table->index('expires_on'); // expiry alerts and the Expiring PPE page
            }
        });

        $this->fillExpiry();
    }

    public function down(): void
    {
        Schema::table('ppe_issue_items', function (Blueprint $table): void {
            $table->dropIndex('ppe_issue_items_expires_on_index');
            $table->unique(['ppe_issue_id', 'ppe_item_id', 'size']);
        });
        Schema::table('ppe_issue_items', function (Blueprint $table): void {
            $table->dropUnique('ppe_issue_items_line_unique');
            $table->dropConstrainedForeignId('ppe_item_variant_id');
            $table->dropColumn(['expires_on', 'returned_on']);
        });
        Schema::table('ppe_issues', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ppe_reason_id');
            $table->dropColumn(['deduction_amount', 'remarks']);
        });
    }

    /** Lines recorded before validity existed: issue date + the item's validity days. */
    private function fillExpiry(): void
    {
        DB::table('ppe_issue_items as l')
            ->join('ppe_issues as i', 'i.id', '=', 'l.ppe_issue_id')
            ->join('ppe_items as p', 'p.id', '=', 'l.ppe_item_id')
            ->whereNull('l.expires_on')
            ->whereNotNull('p.validity_days')
            ->select(['l.id', 'i.issued_on', 'p.validity_days'])
            // By id: the update removes rows from the whereNull filter, which would make chunk() skip rows.
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('ppe_issue_items')->where('id', $row->id)->update([
                        'expires_on' => CarbonImmutable::parse($row->issued_on)->addDays((int) $row->validity_days)->toDateString(),
                    ]);
                }
            }, 'l.id', 'id');
    }
};
