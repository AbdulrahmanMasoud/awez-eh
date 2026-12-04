<?php

declare(strict_types=1);

namespace App\Filament\Resources\Providers\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Filament\Resources\Providers\ProviderResource;
use App\Filament\Support\ModerationFields;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every craftsman, with a tab per status and, for those who decide them, طلبات التوثيق: the
 * verification requests waiting, oldest first.
 */
final class ListProviders extends ListRecords
{
    public const string VERIFICATION_TAB = 'verification';

    #[\Override]
    protected static string $resource = ProviderResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = ModerationFields::statusTabs(Provider::class);
        $admin = Filament::auth()->user();

        if ($admin instanceof User && $admin->mayAdminister(AdminPermissions::for('Verify', 'Provider'))) {
            $tabs[self::VERIFICATION_TAB] = Tab::make(__('admin.providers.verification_requests'))
                ->badge(fn (): int => Provider::query()->where('verification', ProviderVerification::Pending)->where('status', '!=', ContentStatus::Archived)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->where('verification', ProviderVerification::Pending)
                    // A closed profile's request is not worth a moderator's time.
                    ->where('status', '!=', ContentStatus::Archived)
                    ->reorder('verification_requested_at'));
        }

        return $tabs;
    }
}
