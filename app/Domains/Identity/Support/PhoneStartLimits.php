<?php

declare(strict_types=1);

namespace App\Domains\Identity\Support;

use App\Domains\Identity\Exceptions\TooManyAttempts;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\User;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * The rate limits on starting to prove a number (step 1.4), shared by confirming one and signing
 * in with one (step 4.5): per number, per account when there is one, and per address, counted on
 * the rows themselves, so a replaced start still counts.
 */
final readonly class PhoneStartLimits
{
    public function __construct(private Config $config) {}

    /**
     * @throws TooManyAttempts
     */
    public function enforce(?User $user, ?PhoneNumber $phone, string $ipAddress, CarbonImmutable $now): void
    {
        // With no number yet (WhatsApp tells us the sender's), the account and the address are
        // counted; with no account yet (a sign-in), the number and the address.
        $scopes = [
            ...($phone instanceof PhoneNumber ? ['phone' => ['phone', $phone->e164()]] : []),
            ...($user instanceof User ? ['user' => ['user_id', $user->getKey()]] : []),
            'ip' => ['ip_address', $ipAddress],
        ];

        $retryAfter = null;
        $reached = null;

        foreach ($scopes as $scope => [$column, $value]) {
            /** @var list<array{max: int, minutes: int}> $limits */
            $limits = $this->config->array("awez.phone_verification.rate_limits.{$scope}");

            foreach ($limits as $limitConfig) {
                $limit = RateLimit::fromConfig($limitConfig);
                $seconds = $limit->retryAfterSeconds($this->recentStarts($column, $value, $limit, $now), $now);

                if ($seconds !== null && $seconds > ($retryAfter ?? 0)) {
                    $retryAfter = $seconds;
                    $reached = "{$scope}: {$limit->max} in {$limit->minutes} minutes";
                }
            }
        }

        if ($retryAfter !== null && $reached !== null) {
            throw new TooManyAttempts($retryAfter, $reached);
        }
    }

    /**
     * The latest starts in the limit's window: no more than it allows are needed.
     *
     * @return list<CarbonImmutable>
     */
    private function recentStarts(string $column, mixed $value, RateLimit $limit, CarbonImmutable $now): array
    {
        $starts = PhoneVerification::query()
            ->where($column, $value)
            ->where('created_at', '>', $limit->windowStart($now))
            ->latest()
            ->limit($limit->max)
            ->get(['created_at'])
            ->map(fn (PhoneVerification $verification): CarbonImmutable => $verification->created_at ?? $now)
            ->all();

        return array_values($starts);
    }
}
