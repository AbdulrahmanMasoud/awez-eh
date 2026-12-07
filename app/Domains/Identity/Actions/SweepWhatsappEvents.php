<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Jobs\ProcessWhatsappEvent;
use App\Domains\Identity\Models\WhatsappEvent;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Date;

/**
 * The housekeeping of stored WhatsApp messages: one whose job never ran (the queue was down
 * when it arrived) is queued again, and those older than the days we keep them are deleted.
 * Safe to run at any time and as often as wanted.
 */
final readonly class SweepWhatsappEvents
{
    /** A message this old with no outcome was not picked up. */
    private const int STUCK_AFTER_MINUTES = 5;

    public function __construct(private Config $config) {}

    /**
     * @return array{queued: int, deleted: int}
     */
    public function handle(): array
    {
        $now = CarbonImmutable::instance(Date::now());
        $queued = 0;

        WhatsappEvent::query()
            ->whereNull('processed_at')
            ->where('received_at', '<=', $now->subMinutes(self::STUCK_AFTER_MINUTES))
            ->lazyById()
            ->each(function (WhatsappEvent $event) use (&$queued): void {
                ProcessWhatsappEvent::dispatch($event->id);
                $queued++;
            });

        $deleted = WhatsappEvent::query()
            ->where('received_at', '<', $now->subDays($this->config->integer('awez.whatsapp.keep_days')))
            ->delete();

        return ['queued' => $queued, 'deleted' => is_int($deleted) ? $deleted : 0];
    }
}
