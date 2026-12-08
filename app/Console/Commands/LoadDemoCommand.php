<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use Database\Seeders\DemoCitySeeder;
use Database\Seeders\DemoContentSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;

/**
 * Loads the demo city (step 4.5), so the owner can show a lived-in app before the launch. In
 * production only while AWEZ_ALLOW_DEMO_CONTENT is on and after a typed confirmation, never on a
 * database that already has listings, and never with the demo admin: made-up accounts are marked
 * `is_demo` (the panel shows "بيانات تجريبية" while any exists) and keep no phone number. Before
 * the public launch the database is started afresh (docs/DEPLOY.md).
 */
#[Signature('awez:demo:load')]
#[Description('Load the made-up demo city (production: only with AWEZ_ALLOW_DEMO_CONTENT and a typed confirmation)')]
final class LoadDemoCommand extends Command
{
    public const string QUESTION = 'This fills the database with made-up people and listings. Type "load demo content" to go on';

    public const string CONFIRMATION = 'load demo content';

    public function handle(): int
    {
        if ($this->hasListings()) {
            $this->components->error('The database already has listings or places: the demo city is loaded only into an empty one.');

            return self::FAILURE;
        }

        if (App::isProduction() && ! $this->productionConfirmed()) {
            return self::FAILURE;
        }

        if (! DemoContentSeeder::allowed()) {
            App::instance(DemoContentSeeder::PRODUCTION_LOAD, true);
        }

        $this->call('db:seed', ['--class' => DemoCitySeeder::class, '--force' => true]);
        $this->components->info('The demo city is loaded. Panel pages show "بيانات تجريبية" while its accounts exist.');

        return self::SUCCESS;
    }

    private function hasListings(): bool
    {
        return Property::query()->exists()
            || Provider::query()->exists()
            || Place::query()->exists()
            || UsedItem::query()->exists();
    }

    private function productionConfirmed(): bool
    {
        if (! Config::boolean('awez.demo.allow_in_production')) {
            $this->components->error('Demo content is refused in production while AWEZ_ALLOW_DEMO_CONTENT is off. Turn it on, load, then turn it off again.');

            return false;
        }

        if ($this->ask(self::QUESTION) !== self::CONFIRMATION) {
            $this->components->error('Not confirmed: nothing was loaded.');

            return false;
        }

        return true;
    }
}
