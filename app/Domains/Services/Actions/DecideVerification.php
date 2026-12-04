<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Enums\VerificationAction;
use App\Domains\Services\Events\ProviderVerificationDecided;
use App\Domains\Services\Exceptions\VerificationNotAllowed;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\VerificationFlow;
use App\Domains\Services\Support\VerificationLog;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A moderator's decision on a verification request, under a row lock, with the admin log's entry
 * (who, when, the reason) and the event after commit. ApproveVerification and RejectVerification
 * call it; who may decide is the caller's policy check.
 */
final readonly class DecideVerification
{
    public function __construct(private VerificationFlow $flow) {}

    public function handle(Provider $provider, VerificationAction $action, User $moderator, ?string $reason = null): Provider
    {
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);

        if ($action === VerificationAction::Reject && $reason === null) {
            throw new ReasonRequired;
        }

        DB::transaction(function () use ($provider, $action, $moderator, $reason): void {
            $locked = Provider::query()->whereKey($provider->id)->lockForUpdate()->sole();
            $from = $locked->verification;
            $to = $this->flow->next($from, $action) ?? throw new VerificationNotAllowed($from);
            $now = Date::now();

            $locked->forceFill([
                'verification' => $to,
                'verified_at' => $to === ProviderVerification::Verified ? $now : null,
                'verification_decided_at' => $now,
                'verification_decided_by' => $moderator->id,
                'verification_rejection_reason' => $reason,
            ])->save();

            AdminLog::record(
                $to === ProviderVerification::Verified ? VerificationLog::APPROVED : VerificationLog::REJECTED,
                $locked,
                $moderator,
                $reason,
                ['verification' => $from->value],
                ['verification' => $to->value],
            );

            event(new ProviderVerificationDecided($locked->id, $to, $reason));
        });

        return $provider->refresh();
    }
}
