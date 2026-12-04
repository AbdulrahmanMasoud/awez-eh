<?php

declare(strict_types=1);

namespace App\Domains\Places\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Concerns\InteractsWithMediaCollections;
use App\Domains\Media\Contracts\HasMediaCollections;
use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Policies\PlaceClaimPolicy;
use Database\Factories\PlaceClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A resident says a place with no owner is theirs, with a note and proof: a photo of the shop's
 * sign with them, or of its commercial register. The proof is private, opened only by the admins
 * who decide claims, and deleted 30 days after the decision (DECISIONS 130).
 */
#[Fillable(['note'])]
#[UseFactory(PlaceClaimFactory::class)]
#[UsePolicy(PlaceClaimPolicy::class)]
final class PlaceClaim extends Model implements HasMediaCollections
{
    /** @use HasFactory<PlaceClaimFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMediaCollections;

    public const string PROOF = 'proof';

    public const int PROOF_LIMIT = 3;

    /**
     * A new claim waits for a moderator.
     *
     * @var array<string, mixed>
     */
    #[\Override]
    protected $attributes = [
        'status' => ClaimStatus::Pending->value,
    ];

    public function isPending(): bool
    {
        return $this->status === ClaimStatus::Pending;
    }

    /**
     * @return BelongsTo<Place, $this>
     */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /**
     * The resident who claims the place.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The admin who decided the claim.
     *
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function registerMediaCollections(): void
    {
        $this->addPrivateImageCollection(self::PROOF);
    }

    protected function collectionLimits(MediaSettings $settings): array
    {
        return [self::PROOF => self::PROOF_LIMIT];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ClaimStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
