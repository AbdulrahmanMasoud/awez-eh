<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Models\Place;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use LogicException;

/**
 * The demo city without the demo admin: content, interactions and, when `awez.demo.photos` is
 * on, photos. DatabaseSeeder runs it in local and testing; `awez:demo:load` runs it in
 * production (step 4.5), where the made-up phone numbers are removed afterwards: a random number
 * may be a real person's, and "show number" would hand it out.
 */
final class DemoCitySeeder extends Seeder
{
    public function run(): void
    {
        if (! DemoContentSeeder::allowed()) {
            throw new LogicException('Demo content is made up: it is seeded in local and testing, or through awez:demo:load.');
        }

        $this->call([DemoContentSeeder::class, DemoInteractionSeeder::class]);

        if (Config::boolean('awez.demo.photos')) {
            $this->call(DemoPhotosSeeder::class);
        }

        if (App::isProduction()) {
            User::query()->where('is_demo', true)->update(['phone' => null, 'phone_verified_at' => null]);
            // awez:demo:load refuses a database with listings or places: every place here is made up.
            Place::query()->update(['phone' => null, 'whatsapp' => null]);
        }
    }
}
