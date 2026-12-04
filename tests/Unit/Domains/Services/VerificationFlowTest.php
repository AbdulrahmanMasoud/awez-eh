<?php

declare(strict_types=1);

use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Enums\VerificationAction;
use App\Domains\Services\Support\VerificationFlow;

mutates(VerificationFlow::class);

/**
 * The whole specification, written apart from the flow: every status and action, and where it leads.
 */
dataset('verification moves', function (): array {
    $allowed = [
        'unverified:request' => ProviderVerification::Pending,
        'rejected:request' => ProviderVerification::Pending,
        'pending:approve' => ProviderVerification::Verified,
        'pending:reject' => ProviderVerification::Rejected,
    ];

    $moves = [];

    foreach (ProviderVerification::cases() as $from) {
        foreach (VerificationAction::cases() as $action) {
            $key = "{$from->value}:{$action->value}";
            $moves[$key] = [$from, $action, $allowed[$key] ?? null];
        }
    }

    return $moves;
});

it('moves a verification only as the specification says', function (ProviderVerification $from, VerificationAction $action, ?ProviderVerification $to): void {
    $flow = new VerificationFlow;

    expect($flow->next($from, $action))->toBe($to)
        ->and($flow->allows($from, $action))->toBe($to instanceof ProviderVerification);
})->with('verification moves');
