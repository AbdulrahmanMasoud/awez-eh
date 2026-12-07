<?php

declare(strict_types=1);

use App\Domains\Identity\Models\DeviceToken;
use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Notifications\ReportReviewed;
use App\Domains\Notifications\Actions\ListNotifications;
use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\Notifications\Models\NotificationMute;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\RecordingPushDriver;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00', 'UTC'));
    $this->user = User::factory()->create();
    $this->other = User::factory()->create();
});

function tell(User $user, int $times = 1): void
{
    for ($number = 0; $number < $times; $number++) {
        test()->travel(1)->seconds();
        $user->notify(new ReportReviewed((string) Str::uuid7()));
    }
}

it('needs a sign-in', function (string $method, string $uri): void {
    $this->json($method, $uri)->assertUnauthorized();
})->with([
    ['GET', '/api/v1/me/notifications'],
    ['POST', '/api/v1/me/notifications/read'],
    ['GET', '/api/v1/me/notification-preferences'],
    ['PATCH', '/api/v1/me/notification-preferences'],
]);

it('lists my notifications, newest first, with the route and what the kind carries', function (): void {
    $reportId = (string) Str::uuid7();
    $this->user->notify(new ReportReviewed($reportId));
    tell($this->user);
    tell($this->other, 2);

    $response = $this->actingAs($this->user, 'sanctum')->getJson('/api/v1/me/notifications')->assertOk()->assertJsonCount(2, 'data');

    $response->assertJsonPath('data.1.type', 'report_reviewed')
        ->assertJsonPath('data.1.group', 'account')
        ->assertJsonPath('data.1.title', 'راجعنا بلاغك')
        ->assertJsonPath('data.1.route', "/reports/{$reportId}")
        ->assertJsonPath('data.1.data', ['report_id' => $reportId, 'subject_id' => $reportId])
        ->assertJsonPath('data.1.read_at', null)
        ->assertJsonPath('data.1.created_at', '2026-12-12T10:00:00Z')
        ->assertJsonPath('data.0.created_at', '2026-12-12T10:00:01Z');

    expect(array_keys($response->json('data.0')))->toBe(['id', 'type', 'group', 'title', 'body', 'route', 'data', 'read_at', 'created_at']);
});

it('reads them in pages by cursor, in a fixed number of queries', function (): void {
    tell($this->user, ListNotifications::PAGE_SIZE + 3);
    $this->actingAs($this->user, 'sanctum');

    DB::enableQueryLog();
    $first = $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonCount(ListNotifications::PAGE_SIZE, 'data');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $second = $this->getJson('/api/v1/me/notifications?cursor='.$first->json('meta.next_cursor'))->assertOk()->assertJsonCount(3, 'data');

    expect($queries)->toBeLessThanOrEqual(3)
        ->and($second->json('meta.next_cursor'))->toBeNull()
        ->and(array_intersect(array_column($first->json('data'), 'id'), array_column($second->json('data'), 'id')))->toBe([]);
});

it('counts the unread ones in my account', function (): void {
    tell($this->user, 3);
    tell($this->other);
    $this->user->notifications()->first()->markAsRead();

    $this->actingAs($this->user, 'sanctum')->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.unread_notifications', 2);
});

it('marks some as read: mine only, once, and says how many are left', function (): void {
    tell($this->user, 3);
    tell($this->other);
    [$first, $second] = $this->user->notifications()->pluck('id')->all();
    $theirs = $this->other->notifications()->sole()->id;

    $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/me/notifications/read', ['ids' => [$first, $theirs]])
        ->assertOk()->assertExactJson(['data' => ['unread' => 2]]);

    $readAt = DB::table('notifications')->where('id', $first)->value('read_at');
    $this->travel(1)->hours();

    $this->postJson('/api/v1/me/notifications/read', ['ids' => [$first, $second]])->assertOk()->assertJsonPath('data.unread', 1);

    expect(DB::table('notifications')->where('id', $first)->value('read_at'))->toBe($readAt)
        ->and($this->other->unreadNotifications()->count())->toBe(1);
});

it('marks all of mine as read, and nobody else\'s', function (): void {
    tell($this->user, 3);
    tell($this->other, 2);

    $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/me/notifications/read', ['all' => true])->assertOk()->assertJsonPath('data.unread', 0);

    expect($this->other->unreadNotifications()->count())->toBe(2);
});

it('refuses a read with neither ids nor all, with ids that are not ids, or with too many', function (array $body, string $field): void {
    $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/me/notifications/read', $body)
        ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => [$field]]);
})->with([
    'nothing' => [[], 'ids'],
    'all is false' => [['all' => false], 'all'],
    'not ids' => [['ids' => ['abc']], 'ids.0'],
    'empty' => [['ids' => []], 'ids'],
    'too many' => [['ids' => array_map(static fn (): string => (string) Str::uuid(), range(1, 101))], 'ids'],
]);

it('shows every group with its push on until I mute it', function (): void {
    NotificationMute::factory()->for($this->other)->create(['group' => 'bookings']);

    $this->actingAs($this->user, 'sanctum')->getJson('/api/v1/me/notification-preferences')
        ->assertOk()
        ->assertExactJson(['data' => ['push' => ['listings' => true, 'requests' => true, 'bookings' => true, 'reviews' => true, 'account' => true]]]);
});

it('mutes and unmutes the groups I name and leaves the others, mine only', function (): void {
    NotificationMute::factory()->for($this->other)->create(['group' => 'requests']);
    $this->actingAs($this->user, 'sanctum');

    $this->patchJson('/api/v1/me/notification-preferences', ['push' => ['bookings' => false, 'reviews' => false]])
        ->assertOk()->assertJsonPath('data.push', ['listings' => true, 'requests' => true, 'bookings' => false, 'reviews' => false, 'account' => true]);

    // The same again writes nothing more; one comes back on, the other stays.
    $this->patchJson('/api/v1/me/notification-preferences', ['push' => ['bookings' => false, 'reviews' => true]])
        ->assertOk()->assertJsonPath('data.push.bookings', false)->assertJsonPath('data.push.reviews', true);

    expect(NotificationMute::query()->whereBelongsTo($this->user)->pluck('group')->map->value->all())->toBe(['bookings'])
        ->and(NotificationMute::query()->whereBelongsTo($this->other)->count())->toBe(1);
});

it('pushes again once a group is unmuted, and always keeps the notification', function (): void {
    $push = new RecordingPushDriver;
    $this->app->instance(PushDriver::class, $push);
    DeviceToken::factory()->for($this->user)->create();
    $this->actingAs($this->user, 'sanctum');

    $this->patchJson('/api/v1/me/notification-preferences', ['push' => ['account' => false]])->assertOk();
    tell($this->user);
    $this->patchJson('/api/v1/me/notification-preferences', ['push' => ['account' => true]])->assertOk();
    tell($this->user);

    expect($this->user->notifications()->count())->toBe(2)
        ->and($push->sent)->toHaveCount(1);
});

it('refuses preferences with no push, an unknown group, or a value that is not yes or no', function (array $body, string $field): void {
    $this->actingAs($this->user, 'sanctum')->patchJson('/api/v1/me/notification-preferences', $body)
        ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => [$field]]);
})->with([
    'nothing' => [[], 'push'],
    'unknown group' => [['push' => ['news' => false]], 'push'],
    'not a boolean' => [['push' => ['bookings' => 'maybe']], 'push.bookings'],
]);

it('takes the push token of the PWA', function (): void {
    $token = $this->user->createToken('Chrome')->plainTextToken;

    $this->withToken($token)->putJson('/api/v1/me/device-token', ['token' => 'web-push-token', 'platform' => 'web'])
        ->assertSuccessful()->assertJsonPath('data.platform', 'web');

    expect(DeviceToken::query()->sole()->platform->value)->toBe('web');
});
