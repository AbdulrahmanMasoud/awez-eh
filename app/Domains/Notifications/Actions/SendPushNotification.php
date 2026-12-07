<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Actions;

use App\Domains\Identity\Actions\ForgetDeviceTokens;
use App\Domains\Identity\Models\User;
use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\Notifications\Data\PushMessage;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;
use App\Domains\Notifications\Support\NotificationPreferences;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Pushes a stored notification to its account's devices, once.
 *
 * The row is claimed first (`pushed_at`, set only while it is empty), so a second run, or two
 * workers at once, send nothing more. If the service cannot be reached the claim is given back
 * and the error is thrown again, for the job to retry. Devices the service no longer knows are
 * forgotten.
 *
 * Nothing is pushed when the account muted the notification's group or has no device: the
 * database row is what the app lists either way.
 */
final readonly class SendPushNotification
{
    public function __construct(
        private PushDriver $driver,
        private NotificationPreferences $preferences,
        private ForgetDeviceTokens $forgetDeviceTokens,
    ) {}

    public function handle(string $notificationId): bool
    {
        $notification = DatabaseNotification::query()->find($notificationId);
        $user = $notification?->notifiable;

        if (! $notification instanceof DatabaseNotification || ! $user instanceof User) {
            return false;
        }

        $message = $this->message($notification);
        $group = NotificationGroup::tryFrom($this->text($notification, 'group'));

        $muted = $group instanceof NotificationGroup
            && $this->text($notification, AppNotification::IGNORES_MUTES) !== '1'
            && $this->preferences->muted($user, $group);

        if (! $message instanceof PushMessage || $muted) {
            return false;
        }

        /** @var list<string> $tokens */
        $tokens = $user->deviceTokens()->orderBy('id')->pluck('token')->all();

        if ($tokens === [] || ! $this->claim($notificationId)) {
            return false;
        }

        try {
            $gone = $this->driver->send($message, $tokens);
        } catch (Throwable $exception) {
            DatabaseNotification::query()->whereKey($notificationId)->update(['pushed_at' => null]);

            throw $exception;
        }

        $this->forgetDeviceTokens->handle($gone);

        return true;
    }

    private function claim(string $notificationId): bool
    {
        return DatabaseNotification::query()->whereKey($notificationId)->whereNull('pushed_at')->update(['pushed_at' => Date::now()]) === 1;
    }

    private function message(DatabaseNotification $notification): ?PushMessage
    {
        $title = $this->text($notification, 'title');

        if ($title === '') {
            return null;
        }

        return new PushMessage(
            title: $title,
            body: $this->text($notification, 'body'),
            kind: $this->text($notification, 'type'),
            subjectId: $this->text($notification, 'subject_id'),
            route: $this->text($notification, 'route'),
            notificationId: $notification->id,
        );
    }

    private function text(DatabaseNotification $notification, string $key): string
    {
        $value = $notification->data[$key] ?? null;

        return is_string($value) ? $value : '';
    }
}
