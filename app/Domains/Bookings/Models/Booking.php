<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Models;

use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Policies\BookingPolicy;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Concerns\InteractsWithMediaCollections;
use App\Domains\Media\Contracts\HasMediaCollections;
use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Reviews\Models\Review;
use App\Domains\Services\Models\Trade;
use App\Support\Casts\MoneyCast;
use App\Support\Casts\PointCast;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A viewing of a property or a craftsman's visit. Its status changes through BookingStateMachine,
 * and every change is a BookingEvent.
 */
#[Fillable(['scheduled_at', 'address_note', 'location', 'note', 'estimated_price', 'is_urgent'])]
#[UseFactory(BookingFactory::class)]
#[UsePolicy(BookingPolicy::class)]
final class Booking extends Model implements HasMediaCollections
{
    /** The statuses of a booking that is not over. */
    public const array OPEN = [BookingStatus::Requested, BookingStatus::Confirmed, BookingStatus::OnTheWay, BookingStatus::InProgress];

    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMediaCollections;

    /** What the resident shows of an urgent job. */
    public const string PHOTOS = 'photos';

    /**
     * The property to view, or the craftsman who visits.
     *
     * @return MorphTo<Model, $this>
     */
    public function bookable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resident_id');
    }

    /**
     * The owner or the craftsman; none for a brokered viewing, which the platform runs.
     *
     * @return BelongsTo<User, $this>
     */
    public function counterpart(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counterpart_id');
    }

    /**
     * The booking's events, oldest first. Not `events`: Rector reads `->events` as Eloquent's old
     * $events property and renames it.
     *
     * @return HasMany<BookingEvent, $this>
     */
    public function timeline(): HasMany
    {
        return $this->hasMany(BookingEvent::class)->oldest();
    }

    /**
     * The reply to a request this booking came from, if it came from one.
     *
     * @return BelongsTo<RequestReply, $this>
     */
    public function requestReply(): BelongsTo
    {
        return $this->belongsTo(RequestReply::class);
    }

    /**
     * Not over yet: asked for, confirmed, or under way.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), self::OPEN);
    }

    /**
     * The trade an urgent request asks for.
     *
     * @return BelongsTo<Trade, $this>
     */
    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }

    /**
     * The craftsmen asked about an urgent request, in the order they were asked.
     *
     * @return HasMany<UrgentDispatch, $this>
     */
    public function dispatches(): HasMany
    {
        return $this->hasMany(UrgentDispatch::class)->orderBy('round')->orderBy('distance_m')->orderBy('id');
    }

    /** An urgent request no craftsman was chosen for: it has a trade and nobody to visit yet. */
    public function isUnassignedUrgent(): bool
    {
        return $this->is_urgent && $this->bookable_id === null;
    }

    /** Still waiting for craftsmen to offer, or for the resident to choose one. */
    public function isSeekingCraftsman(): bool
    {
        return $this->isUnassignedUrgent() && $this->status === BookingStatus::Requested;
    }

    /**
     * Urgent requests still waiting for a craftsman.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function seekingCraftsman(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_urgent'), true)
            ->whereNull($query->qualifyColumn('bookable_id'))
            ->where($query->qualifyColumn('status'), BookingStatus::Requested);
    }

    public function registerMediaCollections(): void
    {
        $this->addImageCollection(self::PHOTOS);
    }

    /** As many photos as a request ("what do you want") may carry. */
    protected function collectionLimits(MediaSettings $settings): array
    {
        return [self::PHOTOS => $settings->request_photos];
    }

    public function isBrokeredViewing(): bool
    {
        return $this->kind === BookingKind::PropertyViewing && $this->counterpart_id === null;
    }

    /**
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => BookingKind::class,
            'scheduled_at' => 'datetime',
            'location' => PointCast::class,
            'estimated_price' => MoneyCast::class,
            'is_urgent' => 'boolean',
            'status' => BookingStatus::class,
            'outcome_due_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
