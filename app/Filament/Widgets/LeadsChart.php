<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Filament\Dashboard\DashboardFigures;
use Filament\Facades\Filament;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Number;

/**
 * العملاء المحتملين on the dashboard: leads a week for the last 8 weeks, chats and booked
 * viewings stacked, the current week in the brand's colour and the earlier ones muted, with the
 * totals of both above (ADMIN_PANEL.md). Whatever the dashboard's period: the chart is its own
 * 8 weeks. For the admins who may read the leads.
 */
final class LeadsChart extends ChartWidget
{
    /** The panel's green and its accent for the current week; the same, faded, for the earlier ones. */
    private const array CHATS = ['current' => '#0B6B37', 'earlier' => 'rgba(11, 107, 55, 0.3)'];

    private const array VIEWINGS = ['current' => '#FFC93C', 'earlier' => 'rgba(255, 201, 60, 0.4)'];

    #[\Override]
    protected static ?int $sort = 4;

    #[\Override]
    protected ?string $pollingInterval = null;

    #[\Override]
    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::for('ViewAny', 'Lead'));
    }

    public function getHeading(): string
    {
        return (string) __('admin.dashboard.leads.heading');
    }

    public function getDescription(): string
    {
        $weeks = new DashboardFigures()->leadsByWeek();

        return __('admin.dashboard.leads.totals', [
            'chats' => Number::format(array_sum(array_column($weeks, 'chats'))),
            'viewings' => Number::format(array_sum(array_column($weeks, 'viewings'))),
        ]).' · '.__('admin.dashboard.leads.help');
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $weeks = new DashboardFigures()->leadsByWeek();

        return [
            'labels' => array_map(fn (array $week): string => $week['starts']->settings(['locale' => app()->getLocale()])->translatedFormat('j M'), $weeks),
            'datasets' => [
                ['label' => (string) __('admin.dashboard.leads.chats'), 'data' => array_column($weeks, 'chats'), 'backgroundColor' => $this->shades(self::CHATS, count($weeks)), 'borderWidth' => 0],
                ['label' => (string) __('admin.dashboard.leads.viewings'), 'data' => array_column($weeks, 'viewings'), 'backgroundColor' => $this->shades(self::VIEWINGS, count($weeks)), 'borderWidth' => 0],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => ['stacked' => true],
                // Leads are whole people.
                'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
        ];
    }

    /**
     * A colour per week: the last one, the current week, stands out.
     *
     * @param  array{current: string, earlier: string}  $colours
     * @return list<string>
     */
    private function shades(array $colours, int $weeks): array
    {
        return $weeks === 0 ? [] : [...array_fill(0, $weeks - 1, $colours['earlier']), $colours['current']];
    }
}
