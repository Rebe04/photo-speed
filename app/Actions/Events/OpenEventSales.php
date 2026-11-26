<?php

namespace App\Actions\Events;

use App\Enums\SalesOpening;
use App\Models\Event;
use App\Models\EventRule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Abrir ventas» (§3.1, 1.33): en la apertura manual, o antes de la hora en
 * la programada. Desde ese momento se venden las fotos sueltas y el paquete
 * a su precio normal; la preventa termina. No cierra la subida y no se
 * puede deshacer. Queda en el log quién las abrió.
 */
class OpenEventSales
{
    /**
     * @throws ValidationException si las ventas abren solas con cada foto o ya abrieron.
     */
    public function handle(Event $event, User $by): EventRule
    {
        return DB::transaction(function () use ($event, $by): EventRule {
            /** @var EventRule $rules */
            $rules = EventRule::query()->where('event_id', $event->id)->lockForUpdate()->firstOrFail();

            if ($rules->sales_opening === SalesOpening::Immediate
                || ($rules->sales_start_at !== null && $rules->sales_start_at->lessThanOrEqualTo(now()))) {
                throw ValidationException::withMessages(['sales' => __('Sales for this event are already open.')]);
            }

            $rules->sales_start_at = now();
            $rules->save();

            Log::notice('Event sales opened.', [
                'event_id' => $event->id,
                'user_id' => $by->id,
                'mode' => $rules->sales_opening->value,
            ]);

            return $rules;
        });
    }
}
