<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Identity\Support\AdminLog;
use App\Filament\Pages\SignInSettingsPage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\IdTokens;
use Tests\Support\WhatsappWebhook;

beforeEach(function (): void {
    Date::setTestNow('2026-12-15 18:00:00');
    config([
        'awez.sign_in.google.client_ids' => [IdTokens::GOOGLE_CLIENT_ID],
        'awez.sign_in.apple.client_ids' => [],
        'awez.whatsapp.number' => null,
        'awez.whatsapp.app_secret' => null,
        'awez.whatsapp.verify_token' => null,
    ]);
    SignInSettings::fake([
        'google' => true,
        'apple' => false,
        'phone' => true,
        'confirmation' => 'static_code',
        'static_code_hash' => null,
        'static_code_length' => null,
        'static_code_numbers' => [],
        'static_code_any_number' => false,
        'static_code_until' => null,
    ]);
});

it('turns the static code on for the team, logged without the code and with the numbers masked', function (): void {
    $admin = actingAsAdmin();
    $this->get(SignInSettingsPage::getUrl())->assertOk()->assertSee('إعدادات الدخول');

    Livewire::test(SignInSettingsPage::class)
        ->fillForm([
            'static_code' => '73519284',
            'static_code_numbers' => ['01011111111', '+20 122 222 2222'],
            // Typed in Cairo time, stored in UTC.
            'static_code_until' => '2026-12-29 20:00:00',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = resolve(SignInSettings::class);
    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();
    $stored = json_encode($entry->toArray(), JSON_THROW_ON_ERROR);

    expect(Hash::check('73519284', (string) $settings->static_code_hash))->toBeTrue()
        ->and($settings->static_code_length)->toBe(8)
        ->and($settings->static_code_numbers)->toBe(['+201011111111', '+201222222222'])
        ->and($settings->static_code_until)->toBe('2026-12-29T18:00:00Z')
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->properties->get('settings'))->toBe('sign_in')
        ->and($entry->attribute_changes?->get('attributes'))->toHaveKey('static_code', 'set')
        ->and($stored)->not->toContain('73519284')
        ->and($stored)->not->toContain((string) $settings->static_code_hash)
        ->and($stored)->not->toContain('1011111111');
});

it('keeps the code when the field is left empty, and never shows it', function (): void {
    actingAsAdmin();
    SignInSettings::fake(['google' => true, 'apple' => false, 'phone' => true, 'confirmation' => 'static_code', 'static_code_any_number' => false, 'static_code_hash' => Hash::make('73519284'), 'static_code_length' => 8, 'static_code_numbers' => ['+201011111111'], 'static_code_until' => '2026-12-20T18:00:00Z']);

    Livewire::test(SignInSettingsPage::class)
        ->assertSchemaStateSet(['static_code' => null])
        ->fillForm(['static_code_until' => '2026-12-22 18:00:00'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('73519284', (string) resolve(SignInSettings::class)->static_code_hash))->toBeTrue();
});

it('keeps at least one way to sign in', function (): void {
    actingAsAdmin();

    Livewire::test(SignInSettingsPage::class)
        ->fillForm(['google' => false, 'apple' => false, 'phone' => false])
        ->call('save')
        ->assertHasFormErrors(['google']);

    expect(resolve(SignInSettings::class)->google)->toBeTrue()
        ->and(Activity::query()->count())->toBe(0);
});

it('refuses Google or Apple on without their client ids', function (): void {
    actingAsAdmin();
    config(['awez.sign_in.google.client_ids' => []]);

    Livewire::test(SignInSettingsPage::class)
        ->fillForm(['google' => true, 'apple' => true, 'static_code' => '123456', 'static_code_numbers' => ['01011111111'], 'static_code_until' => '2026-12-20 18:00:00'])
        ->call('save')
        ->assertHasFormErrors(['google', 'apple']);

    expect(resolve(SignInSettings::class)->apple)->toBeFalse();
});

it('refuses confirmation on WhatsApp before WhatsApp is set up, and takes it once it is', function (): void {
    actingAsAdmin();

    Livewire::test(SignInSettingsPage::class)
        ->fillForm(['confirmation' => 'whatsapp_inbound'])
        ->call('save')
        ->assertHasFormErrors(['confirmation']);

    WhatsappWebhook::configure();
    SignInSettings::fake(['google' => true, 'apple' => false, 'phone' => true, 'confirmation' => 'static_code', 'static_code_hash' => null, 'static_code_numbers' => [], 'static_code_any_number' => false, 'static_code_until' => null]);

    Livewire::test(SignInSettingsPage::class)
        ->fillForm(['confirmation' => 'whatsapp_inbound'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(resolve(SignInSettings::class)->confirmation)->toBe('whatsapp_inbound');
});

it('asks the static code for a code, numbers or "any number", and an end within 30 days', function (): void {
    actingAsAdmin();

    Livewire::test(SignInSettingsPage::class)
        ->fillForm(['static_code' => '12a45', 'static_code_numbers' => [], 'static_code_any_number' => false, 'static_code_until' => '2027-01-20 18:00:00'])
        ->call('save')
        ->assertHasFormErrors(['static_code', 'static_code_numbers', 'static_code_until']);

    Livewire::test(SignInSettingsPage::class)
        ->fillForm(['static_code_numbers' => ['01011111111'], 'static_code_until' => '2026-12-20 18:00:00'])
        ->call('save')
        ->assertHasFormErrors(['static_code']);

    Livewire::test(SignInSettingsPage::class)
        ->fillForm(['static_code' => '123456', 'static_code_numbers' => ['0482222222'], 'static_code_until' => '2026-12-14 18:00:00'])
        ->call('save')
        ->assertHasFormErrors(['static_code_numbers', 'static_code_until']);

    expect(resolve(SignInSettings::class)->static_code_hash)->toBeNull();
});

it('warns in red when any number may use the code', function (): void {
    actingAsAdmin();

    Livewire::test(SignInSettingsPage::class)
        ->fillForm(['static_code_any_number' => true])
        ->assertSee(__('admin.sign_in_settings.any_number_warning'));
});

it('keeps إعدادات الدخول from the other roles', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(SignInSettingsPage::getUrl())->assertForbidden();
})->with([AdminRole::Moderator, AdminRole::Sales, AdminRole::DataEntry]);
