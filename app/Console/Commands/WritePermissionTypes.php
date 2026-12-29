<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\Auth\PermissionCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('permissions:typescript {file? : File to write, e.g. ../frontend/src/app/core/auth/permissions.generated.ts. Without it the text is printed.}')]
#[Description('The frontend\'s list of permission keys, made from config/permissions.php. Run it when the catalog changes.')]
final class WritePermissionTypes extends Command
{
    public function handle(PermissionCatalog $catalog): int
    {
        $lines = array_map(static fn (string $key): string => "  | '{$key}'", $catalog->keys());
        $text = "// Made by `php artisan permissions:typescript` in the backend repo. Do not edit by hand.\n"
            ."export type Permission =\n".implode("\n", $lines).";\n";

        $file = $this->argument('file');
        if (! is_string($file) || $file === '') {
            $this->output->write($text);

            return self::SUCCESS;
        }
        if (! File::isDirectory(dirname($file))) {
            $this->components->error('There is no folder '.dirname($file).'.');

            return self::FAILURE;
        }
        File::put($file, $text);
        $this->components->info(count($lines)." permissions written to {$file}.");

        return self::SUCCESS;
    }
}
