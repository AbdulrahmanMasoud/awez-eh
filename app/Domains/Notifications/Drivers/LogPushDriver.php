<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Drivers;

use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\Notifications\Data\PushMessage;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

/**
 * Writes what would be sent, one line per device, with the token masked (invariant 8). For
 * local runs and until the Firebase project exists.
 *
 * A token that starts with `invalid` is reported as one the service no longer knows, so a real
 * run can watch it being deleted.
 */
final readonly class LogPushDriver implements PushDriver
{
    public const string INVALID_PREFIX = 'invalid';

    private const int SHOWN_CHARACTERS = 6;

    public function __construct(private LoggerInterface $log) {}

    public function send(PushMessage $message, array $tokens): array
    {
        $unknown = [];

        foreach ($tokens as $token) {
            if (str_starts_with($token, self::INVALID_PREFIX)) {
                $unknown[] = $token;

                continue;
            }

            $this->log->info('Push to {token}: {title} | {body} | {route}', [
                'token' => self::mask($token),
                'title' => $message->title,
                'body' => $message->body,
                'route' => $message->route,
                'kind' => $message->kind,
            ]);
        }

        return $unknown;
    }

    public static function mask(string $token): string
    {
        return Str::limit($token, self::SHOWN_CHARACTERS, '…');
    }
}
