<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Support\Facades\Date;

/**
 * Marks every open request past its `expires_at` as expired, in one UPDATE. A second run finds
 * none left.
 */
final readonly class ExpireDueRequests
{
    /**
     * @return int How many requests expired now.
     */
    public function handle(): int
    {
        return ServiceRequest::query()
            ->where('status', RequestStatus::Open)
            ->where('expires_at', '<=', Date::now())
            ->update(['status' => RequestStatus::Expired]);
    }
}
