<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Contracts;

use App\Domains\Notifications\Data\PushMessage;

interface PushDriver
{
    /**
     * Sends one message to an account's devices. A failure to reach the service throws, so the
     * job tries again.
     *
     * @param  list<string>  $tokens
     * @return list<string> the tokens the service no longer knows: they are deleted
     */
    public function send(PushMessage $message, array $tokens): array;
}
