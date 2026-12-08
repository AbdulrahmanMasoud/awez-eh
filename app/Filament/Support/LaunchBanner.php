<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Notifications\Enums\PushDriverName;
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\HtmlString;

/**
 * The line at the top of every panel page while a temporary launch switch is on (step 4.5): the
 * static code and its end, push off, Google off, demo content present. So nobody forgets one
 * before the public launch. Admins only: the sign-in page shows nothing.
 */
final readonly class LaunchBanner
{
    public function __construct(
        private SignInSettings $settings,
        private Config $config,
    ) {}

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        return array_values(array_filter([
            $this->staticCodeLine(),
            $this->config->get('awez.push.driver') === PushDriverName::None->value ? (string) __('admin.launch_banner.push_off') : null,
            $this->settings->google ? null : (string) __('admin.launch_banner.google_off'),
            User::query()->where('is_demo', true)->exists() ? (string) __('admin.launch_banner.demo') : null,
        ]));
    }

    public function render(): Htmlable
    {
        $lines = $this->lines();

        if ($lines === []) {
            return new HtmlString('');
        }

        // Inline styles: the theme's build only holds the classes Filament's own views use.
        $items = implode('', array_map(fn (string $line): string => '<li>'.e($line).'</li>', $lines));

        return new HtmlString(
            '<div data-launch-banner role="status" style="background:#FFC93C;color:#14201A;padding:.5rem 1rem;font-size:.875rem;font-weight:600">'
            .'<ul style="display:flex;flex-wrap:wrap;gap:.25rem 1.5rem;margin:0;padding:0;list-style:none">'.$items.'</ul></div>'
        );
    }

    private function staticCodeLine(): ?string
    {
        // The development `log` driver confirms numbers there: the settings' choice is not in use.
        if ($this->config->get('awez.phone_verification.driver') === PhoneVerificationDriver::Log->value
            || $this->settings->confirmationDriver() !== PhoneVerificationDriver::StaticCode) {
            return null;
        }

        $now = CarbonImmutable::instance(Date::now());
        $until = $this->settings->staticCodeUntil();

        if (! $this->settings->staticCodeWorks($now) || ! $until instanceof CarbonImmutable) {
            return (string) __('admin.launch_banner.static_code_unset');
        }

        $local = $until->setTimezone($this->config->string('awez.display_timezone'));
        $meridiem = (string) __($local->hour < 12 ? 'admin.launch_banner.am' : 'admin.launch_banner.pm');

        return (string) __('admin.launch_banner.static_code', ['until' => $local->format((string) __('admin.launch_banner.date_format')).' '.$meridiem]);
    }
}
