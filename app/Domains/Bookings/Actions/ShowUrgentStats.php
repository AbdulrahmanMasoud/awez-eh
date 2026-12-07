<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Services\Models\Provider;

/**
 * A craftsman's record with urgent requests: how many they were asked about, how many they
 * answered (an offer or a no), how many offers they made and how many were chosen, and how long
 * they take to answer on average.
 */
final readonly class ShowUrgentStats
{
    /**
     * @return array{received: int, answered: int, offered: int, accepted: int, average_answer_seconds: int|null}
     */
    public function handle(Provider $provider): array
    {
        $row = UrgentDispatch::query()
            ->where('provider_id', $provider->id)
            ->toBase()
            ->selectRaw('count(*) as received')
            ->selectRaw("count(*) filter (where answer in ('offer', 'decline')) as answered")
            ->selectRaw("count(*) filter (where answer = 'offer') as offered")
            ->selectRaw('count(accepted_at) as accepted')
            ->selectRaw("round(avg(extract(epoch from (answered_at - notified_at))) filter (where answer in ('offer', 'decline'))) as average_answer_seconds")
            ->first();

        $number = fn (string $key): ?int => is_numeric($value = $row->{$key} ?? null) ? (int) $value : null;

        return [
            'received' => $number('received') ?? 0,
            'answered' => $number('answered') ?? 0,
            'offered' => $number('offered') ?? 0,
            'accepted' => $number('accepted') ?? 0,
            'average_answer_seconds' => $number('average_answer_seconds'),
        ];
    }
}
