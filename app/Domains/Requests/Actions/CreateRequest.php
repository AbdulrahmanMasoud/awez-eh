<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AttachUploads;
use App\Domains\Requests\Data\NewRequest;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Exceptions\TooManyNewRequests;
use App\Domains\Requests\Exceptions\TooManyOpenRequests;
use App\Domains\Requests\Jobs\MatchRequestToAdvertisers;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Settings\RequestsSettings;
use App\Support\Geo\Point;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A resident writes what they want. The request is open at once: it is not reviewed (reports
 * handle abuse). It needs a confirmed number and stays within the account's limits
 * (RequestsSettings), counted under a lock on the account. Who is told is decided afterwards, on
 * the queue (MatchRequestToAdvertisers); a request of a public area is told to nobody.
 */
final readonly class CreateRequest
{
    private const int DAY_IN_HOURS = 24;

    public function __construct(
        private AttachUploads $attachUploads,
        private RequestsSettings $settings,
    ) {}

    public function handle(User $owner, NewRequest $data): ServiceRequest
    {
        if ($owner->needsPhone()) {
            throw new PhoneRequired;
        }

        $request = DB::transaction(function () use ($owner, $data): ServiceRequest {
            $this->enforceLimits($owner);

            $request = new ServiceRequest([
                'area' => $data->area,
                'trade_id' => $data->tradeId,
                'place_category_id' => $data->placeCategoryId,
                'body' => $data->body,
                'budget' => $data->budget,
                'district_id' => $data->districtId,
                'location' => $data->location,
                'expires_at' => Date::now()->addDays($this->settings->expires_after_days),
            ]);
            $request->forceFill([
                'user_id' => $owner->id,
                'city_id' => $this->cityOf($data),
                'status' => RequestStatus::Open,
            ])->save();

            $this->attachUploads->handle($request, ServiceRequest::PHOTOS, $owner, $data->photos);

            return $request->refresh();
        });

        if (! $request->isPublic()) {
            MatchRequestToAdvertisers::dispatch($request->id)->afterCommit();
        }

        return $request;
    }

    /**
     * The account's row is locked first, so two requests at once cannot pass a limit together.
     */
    private function enforceLimits(User $owner): void
    {
        User::query()->whereKey($owner->id)->lockForUpdate()->first();

        $open = $owner->serviceRequests()->open()->count();
        if ($open >= $this->settings->open_requests_per_account) {
            throw new TooManyOpenRequests($this->settings->open_requests_per_account);
        }

        $today = $owner->serviceRequests()->where('created_at', '>', Date::now()->subHours(self::DAY_IN_HOURS))->count();
        if ($today >= $this->settings->new_requests_per_day) {
            throw new TooManyNewRequests($this->settings->new_requests_per_day);
        }
    }

    /**
     * The district's city, or, for a request with only a pin, the active city whose centre is
     * nearest to it (PostGIS).
     */
    private function cityOf(NewRequest $data): string
    {
        $city = $data->districtId !== null
            ? District::query()->whereKey($data->districtId)->value('city_id')
            : $this->nearestCity($data->location ?? throw new InvalidArgumentException('A request needs a district or a pin.'));

        return is_string($city) ? $city : throw new InvalidArgumentException('A request needs a city.');
    }

    private function nearestCity(Point $pin): mixed
    {
        return City::query()
            ->where('is_active', true)
            ->orderByRaw('center <-> ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography', [$pin->longitude, $pin->latitude])
            ->value('id');
    }
}
