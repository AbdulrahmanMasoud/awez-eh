<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Models;

use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Policies\UrgentDispatchPolicy;
use App\Domains\Services\Models\Provider;
use App\Support\Casts\MoneyCast;
use Carbon\CarbonImmutable;
use Database\Factories\UrgentDispatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A craftsman asked about an urgent request, once: in which round, how far they were, and what
 * they answered. An offer says when they would arrive and, unless the price waits for the
 * inspection, for how much.
 *
 * @property CarbonImmutable $notified_at
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable|null $accepted_at
 * @property UrgentAnswer|null $answer
 */
#[Fillable([])]
#[UseFactory(UrgentDispatchFactory::class)]
#[UsePolicy(UrgentDispatchPolicy::class)]
final class UrgentDispatch extends Model
{
    /** @use HasFactory<UrgentDispatchFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function isOffer(): bool
    {
        return $this->answer === UrgentAnswer::Offer;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'round' => 'integer',
            'distance_m' => 'integer',
            'notified_at' => 'immutable_datetime',
            'answered_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'answer' => UrgentAnswer::class,
            'eta_minutes' => 'integer',
            'price' => MoneyCast::class,
        ];
    }
}
