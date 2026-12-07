<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\UserReportKind;
use App\Domains\Marketplace\Actions\TakeDownUsedItem;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Support\ModeratedReportKind;
use App\Domains\Moderation\Support\ReportableKinds;
use App\Domains\Places\Actions\TakeDownPlace;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Actions\TakeDownProperty;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Support\ReplyReportKind;
use App\Domains\Requests\Support\RequestReportKind;
use App\Domains\Reviews\Support\ReviewReportKind;
use App\Domains\Services\Actions\TakeDownProvider;
use App\Domains\Services\Models\Provider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * What residents can report, and what a moderator's move against each is: every kind goes
 * through its own domain's Action (take down, close, hide, suspend). A new kind is one line here.
 */
final class ModerationServiceProvider extends ServiceProvider
{
    #[\Override]
    public function register(): void
    {
        $this->app->singleton(function (Application $app): ReportableKinds {
            $kinds = new ReportableKinds;

            $kinds->register(
                new ModeratedReportKind(
                    Property::class,
                    static fn (Property $property): string => $property->title,
                    static fn (Property $property, User $moderator, string $reason): Property => $app->make(TakeDownProperty::class)->handle($property, $moderator, $reason),
                ),
                new ModeratedReportKind(
                    Provider::class,
                    static fn (Provider $provider): string => $provider->display_name,
                    static fn (Provider $provider, User $moderator, string $reason): Provider => $app->make(TakeDownProvider::class)->handle($provider, $moderator, $reason),
                ),
                new ModeratedReportKind(
                    Place::class,
                    static fn (Place $place): string => $place->name,
                    static fn (Place $place, User $moderator, string $reason): Place => $app->make(TakeDownPlace::class)->handle($place, $moderator, $reason),
                ),
                new ModeratedReportKind(
                    UsedItem::class,
                    static fn (UsedItem $item): string => $item->title,
                    static fn (UsedItem $item, User $moderator, string $reason): UsedItem => $app->make(TakeDownUsedItem::class)->handle($item, $moderator, $reason),
                ),
                $app->make(RequestReportKind::class),
                $app->make(ReplyReportKind::class),
                $app->make(ReviewReportKind::class),
                $app->make(UserReportKind::class),
            );

            return $kinds;
        });
    }
}
