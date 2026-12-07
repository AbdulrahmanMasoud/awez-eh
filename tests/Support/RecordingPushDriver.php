<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\Notifications\Data\PushMessage;
use RuntimeException;

/**
 * Stands in for the push service: keeps what it was asked to send. Nothing leaves the machine.
 */
final class RecordingPushDriver implements PushDriver
{
    /** @var list<array{message: PushMessage, tokens: list<string>}> */
    public array $sent = [];

    /** @var list<string> the tokens the service will report as unknown */
    public array $unknown = [];

    public bool $down = false;

    public function send(PushMessage $message, array $tokens): array
    {
        if ($this->down) {
            throw new RuntimeException('The push service cannot be reached.');
        }

        $this->sent[] = ['message' => $message, 'tokens' => $tokens];

        return array_values(array_intersect($tokens, $this->unknown));
    }
}
