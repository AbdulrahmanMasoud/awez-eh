<?php

declare(strict_types=1);

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use Filament\Resources\Pages\ListRecords;

final class ListLeads extends ListRecords
{
    #[\Override]
    protected static string $resource = LeadResource::class;
}
