<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Deploy\ProductionChecks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;

/**
 * Run by every container of the production image before it starts its part (docker/start): a
 * setting that would let anyone in, or leave residents unable to sign in or confirm a number,
 * stops the deploy with its name instead of failing later, quietly.
 */
#[Signature('awez:check-production')]
#[Description('Refuse a production start with unsafe or missing settings')]
final class CheckProductionCommand extends Command
{
    public function handle(Repository $config): int
    {
        if (! $this->laravel->isProduction()) {
            $this->components->info('Not production (APP_ENV='.$this->laravel->environment().'): nothing to check.');

            return self::SUCCESS;
        }

        $problems = new ProductionChecks($config)->problems();

        if ($problems === []) {
            $this->components->info('Production settings: nothing to fix.');

            return self::SUCCESS;
        }

        $this->components->error('Production cannot start with these settings:');
        $this->components->bulletList($problems);

        return self::FAILURE;
    }
}
