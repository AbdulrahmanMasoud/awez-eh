<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Operations\Actions\BackUpDatabase;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

/**
 * The nightly backup, run by the scheduler in production and by hand at any time
 * (docs/DEPLOY.md, Backups).
 */
#[Signature('awez:backup-database')]
#[Description('Dump the database to the backups disk with its manifest, and delete the backups past their keep')]
final class BackUpDatabaseCommand extends Command
{
    public function handle(BackUpDatabase $backUpDatabase): int
    {
        $manifest = $backUpDatabase->handle();

        $this->components->twoColumnDetail('Backup', $manifest->dump);
        $this->components->twoColumnDetail('Size', (string) Number::fileSize($manifest->size_bytes, 1));
        $this->components->twoColumnDetail('Tables', (string) count($manifest->tables));
        $this->components->twoColumnDetail('Rows', Number::format($manifest->rows()) ?: '0');
        $this->components->twoColumnDetail('SHA-256', $manifest->sha256);

        return self::SUCCESS;
    }
}
