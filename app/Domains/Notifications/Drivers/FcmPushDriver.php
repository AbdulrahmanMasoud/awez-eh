<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Drivers;

use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\Notifications\Data\PushMessage;
use Kreait\Firebase\Contract\Messaging;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

/**
 * Firebase Cloud Messaging, for the PWA (web push) and later the native apps. The message is
 * the channel's own `FcmMessage`, sent to at most `FcmChannel::TOKENS_PER_REQUEST` devices a
 * call. A token Firebase reports as unknown or malformed is returned to be deleted; any other
 * failure of a single device is left for the next notification.
 */
final readonly class FcmPushDriver implements PushDriver
{
    public function __construct(private Messaging $messaging) {}

    public function send(PushMessage $message, array $tokens): array
    {
        $fcm = FcmMessage::create()
            ->notification(FcmNotification::create()->title($message->title)->body($message->body))
            ->data($message->payload());

        $gone = [];

        foreach (array_chunk($tokens, FcmChannel::TOKENS_PER_REQUEST) as $chunk) {
            $report = $this->messaging->sendMulticast($fcm, $chunk);

            $gone = [...$gone, ...$report->unknownTokens(), ...$report->invalidTokens()];
        }

        return array_values(array_unique($gone));
    }
}
