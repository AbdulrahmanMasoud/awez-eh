<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\Notifications\Drivers\FcmPushDriver;
use App\Domains\Notifications\Drivers\LogPushDriver;
use App\Domains\Notifications\Drivers\NonePushDriver;
use App\Domains\Notifications\Enums\PushDriverName;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Kreait\Firebase\Contract\Messaging;

final class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The Firebase service account comes from our own configuration (a path, its JSON, or its
        // JSON in base64), so `.env` has one place for it and it is never in the repository.
        Config::set('firebase.projects.app.credentials', Config::get('awez.push.firebase_credentials'));

        $this->app->bind(fn (Application $app): PushDriver => match (PushDriverName::from(Config::string('awez.push.driver'))) {
            PushDriverName::Log => new LogPushDriver($app->make(LogManager::class)->channel('push')),
            PushDriverName::Fcm => new FcmPushDriver($app->make(Messaging::class)),
            PushDriverName::None => new NonePushDriver,
        });
    }
}
