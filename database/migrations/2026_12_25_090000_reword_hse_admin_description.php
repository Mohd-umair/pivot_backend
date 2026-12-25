<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Only "Give PPE" (ppe.issue) gives PPE; the HSE permissions show it. The
 * seeded HSE role text said otherwise. Matched by the seeded text, so a
 * description edited in the Admin UI stays as it is. No permission changes.
 *
 * Deploy: run `php artisan permissions:sync` for the new permission texts.
 */
return new class extends Migration
{
    private const string OLD = 'Project HSE: induction, training, PPE, violations, incidents and helmet QR.';

    private const string NEW = 'Project HSE: induction, training, violations, incidents and helmet QR. Sees the PPE given to a worker.';

    public function up(): void
    {
        DB::table('roles')->where('description', self::OLD)->update(['description' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('roles')->where('description', self::NEW)->update(['description' => self::OLD]);
    }
};
