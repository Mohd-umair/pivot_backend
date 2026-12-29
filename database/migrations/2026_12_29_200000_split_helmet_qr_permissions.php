<?php

declare(strict_types=1);

use App\Services\Auth\PermissionReplacer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permissions become module > feature > action. Helmet QR is the first module:
 * "Manage helmet QR" is split into view, add, delete and print. Each role keeps
 * exactly what it could do; what it held is kept in role_permission_backups.
 *
 * Deploy: backend and frontend together, then `php artisan permissions:sync`.
 */
return new class extends Migration
{
    private const string BATCH = 'qr';

    /** @var array<string, list<string>> */
    private const array MAP = [
        'qr.manage' => ['qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'],
        'qr.scan' => ['qr.tags.scan'],
    ];

    /** @var array<string, string> */
    private const array MENU = ['qr.manage' => 'qr.tags.view', 'qr.scan' => 'qr.tags.scan'];

    public function up(): void
    {
        // No foreign key: the record stays even if a role is removed for good.
        Schema::create('role_permission_backups', function (Blueprint $table): void {
            $table->id();
            $table->string('batch', 40)->index();
            $table->unsignedBigInteger('role_id');
            $table->string('permission', 125);
            $table->timestamp('created_at')->nullable();
        });

        app(PermissionReplacer::class)->replace(self::BATCH, self::MAP, self::MENU);
    }

    public function down(): void
    {
        app(PermissionReplacer::class)->restore(self::BATCH, self::MAP, self::MENU);
        Schema::dropIfExists('role_permission_backups');
    }
};
