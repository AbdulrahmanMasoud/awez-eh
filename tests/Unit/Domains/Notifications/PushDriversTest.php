<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingNews;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Notifications\Data\PushMessage;
use App\Domains\Notifications\Drivers\FcmPushDriver;
use App\Domains\Notifications\Drivers\LogPushDriver;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\ServerUnavailable;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\SendReport;
use NotificationChannels\Fcm\FcmMessage;
use Psr\Log\AbstractLogger;

function pushMessage(): PushMessage
{
    return new PushMessage('الحجز اتأكد', 'حجزك على «أحمد السباك» اتأكد.', 'booking_confirmed', 'booking-1', '/bookings/booking-1', 'notification-1');
}

it('carries the kind, the id, the route and the notification in the data payload, as strings', function (): void {
    expect(pushMessage()->payload())->toBe([
        'kind' => 'booking_confirmed',
        'id' => 'booking-1',
        'route' => '/bookings/booking-1',
        'notification_id' => 'notification-1',
    ]);
});

it('writes one line per device with the token masked, and reports tokens that start with "invalid"', function (): void {
    $log = new class extends AbstractLogger
    {
        /** @var list<array{string, array<string, mixed>}> */
        public array $lines = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->lines[] = [(string) $message, $context];
        }
    };

    $unknown = new LogPushDriver($log)->send(pushMessage(), ['abcdef1234567890-secret', 'invalid-old-browser', 'short']);

    expect($unknown)->toBe(['invalid-old-browser'])
        ->and($log->lines)->toHaveCount(2)
        ->and($log->lines[0][1])->toBe(['token' => 'abcdef…', 'title' => 'الحجز اتأكد', 'body' => 'حجزك على «أحمد السباك» اتأكد.', 'route' => '/bookings/booking-1', 'kind' => 'booking_confirmed'])
        ->and($log->lines[1][1]['token'])->toBe('short')
        ->and(json_encode($log->lines))->not->toContain('1234567890-secret');
});

it('sends through Firebase with the title, the body and the data, and returns the tokens Firebase no longer knows', function (): void {
    $messaging = Mockery::mock(Messaging::class);
    $messaging->shouldReceive('sendMulticast')->once()->withArgs(function (FcmMessage $message, array $tokens): bool {
        $sent = $message->toArray();

        return $tokens === ['good', 'gone', 'malformed', 'busy']
            && $sent['notification'] === ['title' => 'الحجز اتأكد', 'body' => 'حجزك على «أحمد السباك» اتأكد.']
            && $sent['data'] === pushMessage()->payload();
    })->andReturn(MulticastSendReport::withItems([
        SendReport::success(MessageTarget::with(MessageTarget::TOKEN, 'good'), ['name' => 'projects/awez/messages/1']),
        SendReport::failure(MessageTarget::with(MessageTarget::TOKEN, 'gone'), new NotFound('Requested entity was not found.')),
        SendReport::failure(MessageTarget::with(MessageTarget::TOKEN, 'malformed'), new InvalidMessage('The registration token is not a valid FCM registration token')),
        SendReport::failure(MessageTarget::with(MessageTarget::TOKEN, 'busy'), new ServerUnavailable('Try again later.')),
    ]));

    expect(new FcmPushDriver($messaging)->send(pushMessage(), ['good', 'gone', 'malformed', 'busy']))->toEqualCanonicalizing(['gone', 'malformed']);
});

it('sends to at most 500 devices a call', function (): void {
    $tokens = array_map(static fn (int $number): string => "token-{$number}", range(1, 501));
    $messaging = Mockery::mock(Messaging::class);
    $messaging->shouldReceive('sendMulticast')->twice()->andReturn(MulticastSendReport::withItems([]));

    expect(new FcmPushDriver($messaging)->send(pushMessage(), $tokens))->toBe([]);
});

it('names the news of every move, and of a move by the system', function (BookingStatus $to, BookingActor $actor, ?BookingNews $news): void {
    expect(BookingNews::ofMove($to, $actor))->toBe($news);
})->with([
    [BookingStatus::Requested, BookingActor::Resident, null],
    [BookingStatus::Confirmed, BookingActor::Counterpart, BookingNews::Confirmed],
    [BookingStatus::Declined, BookingActor::Counterpart, BookingNews::Declined],
    [BookingStatus::Declined, BookingActor::Platform, BookingNews::Declined],
    [BookingStatus::Declined, BookingActor::System, BookingNews::Unanswered],
    [BookingStatus::OnTheWay, BookingActor::Counterpart, BookingNews::OnTheWay],
    [BookingStatus::InProgress, BookingActor::Counterpart, BookingNews::Started],
    [BookingStatus::Completed, BookingActor::Counterpart, BookingNews::Completed],
    [BookingStatus::CancelledByResident, BookingActor::Resident, BookingNews::CancelledByResident],
    [BookingStatus::CancelledByCounterpart, BookingActor::Counterpart, BookingNews::CancelledByCounterpart],
    [BookingStatus::NoShow, BookingActor::Counterpart, BookingNews::NoShow],
]);
