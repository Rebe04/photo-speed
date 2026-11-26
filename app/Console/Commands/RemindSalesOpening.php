<?php

namespace App\Console\Commands;

use App\Enums\EventStatus;
use App\Enums\SalesOpening;
use App\Models\EventRule;
use App\Notifications\SalesNotOpened;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Avisa al organizador cuando la subida cerró y sus ventas manuales siguen
 * sin abrir (§3.1, 1.33). Una vez por evento: `sales_opening_reminded_at`.
 */
#[Signature('sales:remind-opening')]
#[Description('Avisa al organizador cuya subida cerró con las ventas manuales todavía sin abrir')]
class RemindSalesOpening extends Command
{
    public function handle(): int
    {
        $count = 0;

        EventRule::query()
            ->with('event.organizer')
            ->where('sales_opening', SalesOpening::Manual->value)
            ->whereNull('sales_start_at')
            ->whereNull('sales_opening_reminded_at')
            ->where('upload_deadline', '<', now())
            ->whereHas('event', fn (Builder $events) => $events->whereIn('status', [EventStatus::Published, EventStatus::Selling]))
            ->each(function (EventRule $rules) use (&$count): void {
                $rules->event->organizer->notify(new SalesNotOpened($rules->event));
                $rules->forceFill(['sales_opening_reminded_at' => now()])->save();
                $count++;
            });

        $this->info("Avisos enviados: {$count}.");

        return self::SUCCESS;
    }
}
