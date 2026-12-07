<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Operations\Actions\DrillRestore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

/**
 * The restore drill (docs/DEPLOY.md, Backups). `bin/restore-drill` runs it beside the stack
 * with a throwaway PostgreSQL; RESTORE_DB_* name the database it may empty and fill.
 */
#[Signature('awez:restore-drill')]
#[Description('Restore the latest backup into a throwaway database and compare every table with its manifest')]
final class RestoreDrillCommand extends Command
{
    public function handle(DrillRestore $drillRestore): int
    {
        $result = $drillRestore->handle();
        $manifest = $result->manifest;

        $this->components->twoColumnDetail('Backup', "{$manifest->dump} (taken {$manifest->taken_at})");
        $this->components->twoColumnDetail('Size', (string) Number::fileSize($manifest->size_bytes, 1));
        $this->components->twoColumnDetail('Restored in', $result->restore_seconds.' s');
        $this->components->twoColumnDetail('Tables in the manifest', (string) count($manifest->tables));
        $this->components->twoColumnDetail('Rows in the manifest', Number::format($manifest->rows()) ?: '0');

        if ($result->passed()) {
            $this->components->info('Every table was restored with the rows its manifest counts.');

            return self::SUCCESS;
        }

        $this->components->error('The restored database differs from the manifest:');

        foreach ($result->differences as $table => $difference) {
            $this->components->twoColumnDetail($table, sprintf('expected %d, restored %s', $difference['expected'], $difference['restored'] ?? 'no table'));
        }

        return self::FAILURE;
    }
}
