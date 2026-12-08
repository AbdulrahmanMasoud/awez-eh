<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Settings\SignInSettings;
use App\Filament\Pages\Dashboard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Tests\Support\SignInSwitches;

beforeEach(function (): void {
    Date::setTestNow('2026-12-15 18:00:00');
    SignInSettings::fake(['google' => true, 'apple' => true, 'phone' => true, 'confirmation' => 'whatsapp_inbound', 'static_code_hash' => null, 'static_code_until' => null]);
    config(['awez.push.driver' => 'fcm']);
});

it('shows nothing while every switch is in its launch position', function (): void {
    actingAsAdmin();

    $this->get(Dashboard::getUrl())->assertOk()->assertDontSee('data-launch-banner', escape: false);
});

it('names each temporary switch on every panel page, so nobody forgets it before the launch', function (): void {
    actingAsAdmin();
    SignInSwitches::staticCode(until: CarbonImmutable::parse('2026-12-29 18:00:00'), methods: ['google' => false]);
    config(['awez.push.driver' => 'none']);
    User::factory()->create(['is_demo' => true]);

    $this->get(Dashboard::getUrl())
        ->assertOk()
        ->assertSee('data-launch-banner', escape: false)
        // Cairo's time: 20:00 on the 29th.
        ->assertSee('الدخول بكود ثابت شغال لحد 29/12/2026 8:00 م')
        ->assertSee('الإشعارات متوقفة (مفيش Firebase)')
        ->assertSee('الدخول بجوجل متوقف')
        ->assertSee('بيانات تجريبية');
});

it('is not shown before an admin signs in', function (): void {
    config(['awez.push.driver' => 'none']);

    $this->get('/admin/login')->assertOk()->assertDontSee('الإشعارات متوقفة');
});
