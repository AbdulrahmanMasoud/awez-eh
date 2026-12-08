<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingNews;
use App\Domains\Bookings\Enums\UrgentNews;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Notifications\BookingUpdated;
use App\Domains\Bookings\Notifications\UrgentUpdate;
use App\Domains\Identity\Models\DeviceToken;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Notifications\UsedItemReviewed;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Notifications\ReportReviewed;
use App\Domains\Notifications\Actions\SendPushNotification;
use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\Notifications\Drivers\FcmPushDriver;
use App\Domains\Notifications\Drivers\LogPushDriver;
use App\Domains\Notifications\Drivers\NonePushDriver;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Jobs\SendPush;
use App\Domains\Notifications\Models\NotificationMute;
use App\Domains\Notifications\Notifications\AppNotification;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Notifications\PlaceClaimReviewed;
use App\Domains\Places\Notifications\PlaceReviewed;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Notifications\PropertyReviewed;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Notifications\NewMatchingRequest;
use App\Domains\Requests\Notifications\NewReplyToRequest;
use App\Domains\Requests\Notifications\RequestClosedByAdmin;
use App\Domains\Reviews\Notifications\ReviewReceived;
use App\Domains\Reviews\Notifications\ReviewReplyReceived;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Notifications\AvailabilityEnded;
use App\Domains\Services\Notifications\ProviderReviewed;
use App\Domains\Services\Notifications\ProviderVerificationReviewed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Messaging;
use Tests\Support\RecordingPushDriver;

beforeEach(function (): void {
    $this->push = new RecordingPushDriver;
    $this->app->instance(PushDriver::class, $this->push);
});

/**
 * Every notification class the code sends, each with the type, group and route it must carry
 * and the translation its title comes from.
 *
 * @return array{AppNotification, string, string, string, string}
 */
function notificationCase(string $name): array
{
    $id = (string) Str::uuid7();

    return match ($name) {
        'property approved' => [new PropertyReviewed($p = Property::factory()->create()->id, ContentAction::Approve, null), 'property_approve', 'listings', "/properties/{$p}", 'real_estate.notifications.approve.title'],
        'property rejected' => [new PropertyReviewed($p = Property::factory()->create()->id, ContentAction::Reject, 'صور مش واضحة'), 'property_reject', 'listings', "/properties/{$p}", 'real_estate.notifications.reject.title'],
        'property taken down' => [new PropertyReviewed($p = Property::factory()->create()->id, ContentAction::TakeDown, 'مخالف'), 'property_take_down', 'listings', "/properties/{$p}", 'real_estate.notifications.take_down.title'],
        'provider approved' => [new ProviderReviewed($p = Provider::factory()->create()->id, ContentAction::Approve, null), 'provider_approve', 'listings', "/providers/{$p}", 'services.notifications.approve.title'],
        'place approved' => [new PlaceReviewed($p = Place::factory()->create()->id, ContentAction::Approve, null), 'place_approve', 'listings', "/places/{$p}", 'places.notifications.approve.title'],
        'used item approved' => [new UsedItemReviewed($p = UsedItem::factory()->create()->id, ContentAction::Approve, null), 'used_item_approve', 'listings', "/used-items/{$p}", 'marketplace.notifications.approve.title'],
        'verification decided' => [new ProviderVerificationReviewed($id, ProviderVerification::Verified, null), 'provider_verification_verified', 'listings', '/me/provider', 'services.verification_notifications.verified.title'],
        'claim decided' => [new PlaceClaimReviewed((string) Str::uuid7(), $id, 'صيدلية الشفاء', ClaimStatus::Approved, null), 'place_claim_approved', 'listings', "/places/{$id}", 'places.claim_notifications.approved.title'],
        'request matched' => [new NewMatchingRequest($r = ServiceRequest::factory()->create()->id), 'request_matched', 'requests', "/requests/{$r}", 'requests.notifications.matched.title'],
        'reply received' => [new NewReplyToRequest(($reply = RequestReply::factory()->create())->request_id, $reply->id), 'request_replied', 'requests', "/requests/{$reply->request_id}", 'requests.notifications.replied.title'],
        'request closed' => [new RequestClosedByAdmin($id, 'مكرر'), 'request_closed_by_admin', 'requests', "/requests/{$id}", 'requests.notifications.closed_by_admin.title'],
        'report reviewed' => [new ReportReviewed($id), 'report_reviewed', 'account', "/reports/{$id}", 'moderation.notifications.report_reviewed.title'],
        'review received' => [new ReviewReceived($id, $p = (string) Str::uuid7(), 4), 'review_received', 'reviews', "/providers/{$p}/reviews", 'reviews.notifications.received.title'],
        'review answered' => [new ReviewReplyReceived($id, $b = (string) Str::uuid7(), 'أحمد السباك'), 'review_answered', 'reviews', "/bookings/{$b}", 'reviews.notifications.answered.title'],
        'urgent offered' => [new UrgentUpdate($b = Booking::factory()->urgent()->create()->id, UrgentNews::Offered), 'urgent_offered', 'bookings', "/urgent/{$b}", 'bookings.urgent.notifications.offered.title'],
        'urgent accepted' => [new UrgentUpdate($b = Booking::factory()->urgent()->create()->id, UrgentNews::Accepted), 'urgent_accepted', 'bookings', "/bookings/{$b}", 'bookings.urgent.notifications.accepted.title'],
        'urgent taken' => [new UrgentUpdate(Booking::factory()->urgent()->create()->id, UrgentNews::Taken), 'urgent_taken', 'bookings', '/me/provider/urgent', 'bookings.urgent.notifications.taken.title'],
        'urgent withdrawn' => [new UrgentUpdate(Booking::factory()->urgent()->create()->id, UrgentNews::Withdrawn), 'urgent_withdrawn', 'bookings', '/me/provider/urgent', 'bookings.urgent.notifications.withdrawn.title'],
        'urgent asked' => [new UrgentUpdate($b = Booking::factory()->urgent()->create()->id, UrgentNews::Asked), 'urgent_asked', 'bookings', "/me/provider/urgent/{$b}", 'bookings.urgent.notifications.asked.title'],
        'availability ended' => [new AvailabilityEnded($id, 8), 'provider_availability_ended', 'bookings', '/me/provider', 'services.availability_notifications.ended.title'],
        // Nobody took the urgent request: the app opens the screen to write an ordinary one.
        'urgent_unanswered' => [new BookingUpdated(Booking::factory()->create()->id, BookingNews::UrgentUnanswered), 'booking_urgent_unanswered', 'bookings', '/requests/new', 'bookings.notifications.urgent_unanswered.title'],
        default => [new BookingUpdated($b = Booking::factory()->create()->id, BookingNews::from($name)), "booking_{$name}", 'bookings', "/bookings/{$b}", "bookings.notifications.{$name}.title"],
    };
}

dataset('notifications', [
    'property approved', 'property rejected', 'property taken down', 'provider approved', 'place approved', 'used item approved',
    'verification decided', 'claim decided', 'request matched', 'reply received', 'request closed', 'report reviewed',
    'review received', 'review answered', 'urgent offered', 'urgent accepted', 'urgent taken', 'urgent withdrawn', 'availability ended',
    ...array_map(static fn (BookingNews $news): string => $news->value, BookingNews::cases()),
]);

function withDevice(User $user, string $token = 'device-token-of-the-resident'): User
{
    DeviceToken::factory()->for($user)->create(['token' => $token]);

    return $user;
}

it('is kept in the database and pushed once, in the account\'s language, with the type, the id and the route', function (string $name, string $locale): void {
    $user = withDevice(User::factory()->create(['locale' => $locale]));
    [$notification, $type, $group, $route, $title] = notificationCase($name);

    $user->notify($notification);

    $stored = $user->notifications()->sole();
    $expectedTitle = trans($title, [], $locale);

    expect($stored->data)->toMatchArray(['type' => $type, 'group' => $group, 'route' => $route, 'title' => $expectedTitle, 'subject_id' => $notification->subjectId()])
        ->and($expectedTitle)->not->toBe($title)
        ->and($stored->data['body'])->toBeString()->not->toBe('')->not->toContain('notifications.')
        ->and($this->push->sent)->toHaveCount(1);

    $message = $this->push->sent[0]['message'];

    expect($this->push->sent[0]['tokens'])->toBe(['device-token-of-the-resident'])
        ->and($message->title)->toBe($expectedTitle)
        ->and($message->body)->toBe($stored->data['body'])
        ->and($message->payload())->toBe(['kind' => $type, 'id' => $notification->subjectId(), 'route' => $route, 'notification_id' => $stored->id]);
})->with('notifications')->with(['ar', 'en']);

it('pushes an urgent job to a craftsman even with bookings muted, with its type and route', function (): void {
    $user = withDevice(User::factory()->create());
    [$notification, $type, $group, $route] = notificationCase('urgent asked');
    NotificationMute::factory()->for($user)->create(['group' => $group]);

    $user->notify($notification);

    expect($user->notifications()->sole()->data)->toMatchArray(['type' => $type, 'group' => $group, 'route' => $route])
        ->and($this->push->sent)->toHaveCount(1)
        ->and($this->push->sent[0]['message']->payload()['route'])->toBe($route);
});

it('writes the notification and pushes nothing when its group is muted', function (string $name): void {
    $user = withDevice(User::factory()->create());
    [$notification, , $group] = notificationCase($name);
    NotificationMute::factory()->for($user)->create(['group' => $group]);

    $user->notify($notification);

    expect($user->notifications()->count())->toBe(1)
        ->and($this->push->sent)->toBe([])
        ->and($user->notifications()->sole()->getAttribute('pushed_at'))->toBeNull();
})->with('notifications');

it('says Arabic and English differently', function (): void {
    [$arabic, $english] = [withDevice(User::factory()->create(['locale' => 'ar']), 'a'), withDevice(User::factory()->create(['locale' => 'en']), 'b')];
    $booking = Booking::factory()->create();

    $arabic->notify(new BookingUpdated($booking->id, BookingNews::Confirmed));
    $english->notify(new BookingUpdated($booking->id, BookingNews::Confirmed));

    expect($this->push->sent[0]['message']->title)->toBe('الحجز اتأكد')
        ->and($this->push->sent[1]['message']->title)->toBe('Booking confirmed');
});

it('pushes a notification once, however often the job runs', function (): void {
    $user = withDevice(User::factory()->create());
    $user->notify(new ReportReviewed((string) Str::uuid7()));
    $id = $user->notifications()->sole()->id;

    $again = resolve(SendPushNotification::class)->handle($id);
    new SendPush($id)->handle(resolve(SendPushNotification::class));

    expect($again)->toBeFalse()
        ->and($this->push->sent)->toHaveCount(1)
        ->and($user->notifications()->sole()->getAttribute('pushed_at'))->not->toBeNull();
});

it('gives the claim back when the service cannot be reached, so the next try sends', function (): void {
    $user = withDevice(User::factory()->create());
    $this->push->down = true;

    expect(fn () => $user->notify(new ReportReviewed((string) Str::uuid7())))->toThrow(RuntimeException::class);

    $id = $user->notifications()->sole()->id;
    expect(DB::table('notifications')->where('id', $id)->value('pushed_at'))->toBeNull();

    $this->push->down = false;

    expect(resolve(SendPushNotification::class)->handle($id))->toBeTrue()
        ->and($this->push->sent)->toHaveCount(1);
});

it('sends to every device of the account and forgets the ones the service no longer knows', function (): void {
    $user = withDevice(withDevice(User::factory()->create(), 'phone'), 'old-browser');
    $other = withDevice(User::factory()->create(), 'someone-else');
    $this->push->unknown = ['old-browser'];

    $user->notify(new ReportReviewed((string) Str::uuid7()));

    expect($this->push->sent[0]['tokens'])->toEqualCanonicalizing(['phone', 'old-browser'])
        ->and($user->deviceTokens()->pluck('token')->all())->toBe(['phone'])
        ->and($other->deviceTokens()->count())->toBe(1);
});

it('pushes nothing to an account with no device, and leaves the notification unclaimed', function (): void {
    $user = User::factory()->create();

    $user->notify(new ReportReviewed((string) Str::uuid7()));

    expect($this->push->sent)->toBe([])
        ->and($user->notifications()->sole()->getAttribute('pushed_at'))->toBeNull();
});

it('does nothing for a notification that is gone', function (): void {
    expect(resolve(SendPushNotification::class)->handle((string) Str::uuid()))->toBeFalse();
});

it('queues the push on the notifications queue with the notification\'s id', function (): void {
    Queue::fake();
    $user = withDevice(User::factory()->create());

    $user->notify(new ReportReviewed((string) Str::uuid7()));

    Queue::assertPushedOn('notifications', SendPush::class, fn (SendPush $job): bool => $job->notificationId === $user->notifications()->sole()->id);
});

it('pushes only after the commit: a change that is rolled back pushes nothing', function (): void {
    $user = withDevice(User::factory()->create());

    try {
        DB::transaction(function () use ($user): void {
            $user->notify(new ReportReviewed((string) Str::uuid7()));

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
        // The transaction is gone, and the notification with it.
    }

    expect($user->notifications()->count())->toBe(0)
        ->and($this->push->sent)->toBe([]);

    DB::transaction(fn () => $user->notify(new ReportReviewed((string) Str::uuid7())));

    expect($this->push->sent)->toHaveCount(1);
});

it('has a group for every case the app can mute', function (): void {
    expect(NotificationGroup::values())->toBe(['listings', 'requests', 'bookings', 'reviews', 'account']);

    foreach (['ar', 'en'] as $locale) {
        foreach (NotificationGroup::cases() as $group) {
            expect(trans("notifications.groups.{$group->value}", [], $locale))->not->toContain('notifications.');
        }
    }
});

it('takes its driver from the configuration', function (string $driver, string $class): void {
    $this->app->forgetInstance(PushDriver::class);
    $this->app->instance(Messaging::class, Mockery::mock(Messaging::class));
    config(['awez.push.driver' => $driver]);

    expect(resolve(PushDriver::class))->toBeInstanceOf($class);
})->with([
    ['log', LogPushDriver::class],
    ['fcm', FcmPushDriver::class],
    ['none', NonePushDriver::class],
]);

it('keeps notifications in the app and sends nothing while push is off', function (): void {
    $this->app->forgetInstance(PushDriver::class);
    config(['awez.push.driver' => 'none']);
    Log::spy();
    $user = withDevice(User::factory()->create(), 'abcdef-the-rest-of-the-token');

    $user->notify(new ReportReviewed((string) Str::uuid7()));

    expect($user->notifications()->count())->toBe(1)
        ->and($user->deviceTokens()->count())->toBe(1);
    Log::shouldNotHaveReceived('channel', ['push']);
});

it('writes the log driver\'s lines to the push log, never the whole token', function (): void {
    $this->app->forgetInstance(PushDriver::class);
    config(['awez.push.driver' => 'log']);
    Log::shouldReceive('channel')->with('push')->andReturnSelf();
    Log::shouldReceive('info')->once()->withArgs(fn (string $message, array $context): bool => $context['token'] === 'abcdef…' && $context['route'] !== '');
    $user = withDevice(User::factory()->create(), 'abcdef-the-rest-of-the-token');

    $user->notify(new ReportReviewed((string) Str::uuid7()));
});
