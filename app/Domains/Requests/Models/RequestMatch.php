<?php

declare(strict_types=1);

namespace App\Domains\Requests\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Enums\MatchReason;
use App\Domains\Requests\Policies\RequestMatchPolicy;
use Database\Factories\RequestMatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request shown to an account that can answer it, once per request and account. Written by
 * MatchRequest only; `notified_at` is claimed before the notification goes, `seen_at` is set
 * when the account first reads its feed.
 */
#[Fillable([])]
#[UseFactory(RequestMatchFactory::class)]
#[UsePolicy(RequestMatchPolicy::class)]
final class RequestMatch extends Model
{
    /** @use HasFactory<RequestMatchFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return BelongsTo<ServiceRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    /**
     * The account the request was shown to.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => MatchReason::class,
            'matched_at' => 'datetime',
            'notified_at' => 'datetime',
            'seen_at' => 'datetime',
        ];
    }
}
