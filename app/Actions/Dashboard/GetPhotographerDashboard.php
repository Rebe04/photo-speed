<?php

namespace App\Actions\Dashboard;

use App\Enums\BeneficiaryType;
use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Enums\OrderItemType;
use App\Models\Event;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Models\PhotographerProfile;
use App\Models\User;
use App\Support\PhotoSales;
use App\Support\PhotoThumb;
use App\Support\SettlementSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Props del panel del fotógrafo (resources/js/pages/photographer/dashboard.tsx,
 * tarea 1.17): su saldo, lo del mes y las últimas ventas de su evento más
 * reciente. Nada del comprador (§12, decisión 22), tampoco el dorsal del
 * paquete, que lo identificaría.
 */
class GetPhotographerDashboard
{
    /** Ventas de la lista de las últimas. */
    public const int RECENT_SALES = 8;

    /**
     * @return array{
     *     period: string,
     *     event: array{slug: string, name: string, date: string}|null,
     *     balances: array{pending: int, available: int, settling: int, paid: int},
     *     settlingBy: string|null,
     *     nextCut: string,
     *     month: array{sales: int, net: int, photos: int},
     *     sales: list<array<string, mixed>>,
     *     uploadUrl: string|null,
     *     rankingUrl: string|null,
     *     application: array{status: string, rejectionReason: string|null}|null,
     * }
     */
    public function handle(User $photographer): array
    {
        $monthStart = now()->startOfMonth();
        $event = $this->event($photographer);
        $approved = $event !== null && $event->enrollments()
            ->where('user_id', $photographer->id)
            ->where('status', EnrollmentStatus::Approved)
            ->exists();

        return [
            'period' => $monthStart->format('Y-m'),
            'event' => $event === null ? null : [
                'slug' => $event->slug,
                'name' => $event->name,
                'date' => $event->event_date->toDateString(),
            ],
            'balances' => PhotoSales::balances(PhotoSales::ledger(BeneficiaryType::Photographer, $photographer->id)),
            // Lo que ya entró a un corte llega a más tardar ese día (1.43).
            'settlingBy' => PhotoSales::settlingBy(PhotoSales::ledger(BeneficiaryType::Photographer, $photographer->id)),
            // Lo disponible se le liquida en el próximo corte (§3.4, 1.43).
            'nextCut' => SettlementSchedule::next()->toIso8601String(),
            'month' => $this->month($photographer, $monthStart),
            'sales' => $event === null ? [] : $this->recentSales($photographer, $event),
            'uploadUrl' => $this->uploadUrl($photographer, $event, $approved),
            'rankingUrl' => $approved ? route('photographer.events.ranking', $event) : null,
            'application' => $this->application($photographer),
        ];
    }

    /**
     * Su postulación mientras no esté verificado, para el aviso de arriba del
     * panel (1.3b): sin verificar no se inscribe en eventos.
     *
     * @return array{status: string, rejectionReason: string|null}|null
     */
    private function application(User $photographer): ?array
    {
        $profile = $photographer->photographerProfile;
        $status = PhotographerProfile::applicationStatus($profile);

        if ($status === 'verified') {
            return null;
        }

        return [
            'status' => $status,
            'rejectionReason' => $status === 'rejected' ? $profile?->rejection_reason : null,
        ];
    }

    /**
     * El evento de su última venta o, si todavía no vende, el más reciente
     * en el que está aprobado.
     */
    private function event(User $photographer): ?Event
    {
        $eventId = PhotoSales::query()
            ->where('photographer_id', $photographer->id)
            ->orderByDesc('sold_at')
            ->value('event_id');

        if ($eventId !== null) {
            return Event::query()->whereKey($eventId)->first();
        }

        return Event::query()
            ->where('status', '!=', EventStatus::Draft)
            ->whereHas('enrollments', fn ($enrollments) => $enrollments
                ->where('user_id', $photographer->id)
                ->where('status', EnrollmentStatus::Approved))
            ->orderByDesc('event_date')
            ->first();
    }

    /**
     * El subidor del evento donde puede subir fotos ahora: el del panel si
     * su subida está abierta, o si no el de otro evento donde está aprobado
     * y la subida está abierta (el que cierra primero).
     */
    private function uploadUrl(User $photographer, ?Event $event, bool $approved): ?string
    {
        if ($event !== null && $approved && $event->acceptsUploadsAt()) {
            return route('photographer.events.photos.create', $event);
        }

        $open = Event::query()
            ->whereIn('status', [EventStatus::Published, EventStatus::Selling])
            ->whereHas('enrollments', fn ($enrollments) => $enrollments
                ->where('user_id', $photographer->id)
                ->where('status', EnrollmentStatus::Approved))
            ->with('rules')
            ->get()
            ->filter(fn (Event $candidate): bool => $candidate->acceptsUploadsAt())
            ->sortBy(fn (Event $candidate) => $candidate->uploadClosesAt())
            ->first();

        return $open === null ? null : route('photographer.events.photos.create', $open);
    }

    /**
     * @return array{sales: int, net: int, photos: int}
     */
    private function month(User $photographer, CarbonImmutable $start): array
    {
        $sold = PhotoSales::query()
            ->where('photographer_id', $photographer->id)
            ->where('sold_at', '>=', $start)
            ->selectRaw('count(*) as photos, count(distinct order_item_id) as sales')
            ->first();

        $net = PhotoSales::ledger(BeneficiaryType::Photographer, $photographer->id)
            ->where('ledger_entries.created_at', '>=', $start)
            ->sum('ledger_entries.amount');

        return [
            'sales' => (int) ($sold->sales ?? 0),
            'net' => (int) $net,
            'photos' => (int) ($sold->photos ?? 0),
        ];
    }

    /**
     * Las últimas ventas del evento: cada foto suelta y cada paquete al que
     * aportó fotos, con lo que recibió por ellos.
     *
     * @return list<array<string, mixed>>
     */
    private function recentSales(User $photographer, Event $event): array
    {
        $sales = PhotoSales::query()
            ->where('photographer_id', $photographer->id)
            ->where('event_id', $event->id)
            ->groupBy('order_item_id', 'type')
            ->selectRaw('order_item_id, type, count(*) as photos, min(photo_id) as photo_id, max(sold_at) as sold_at')
            ->orderByDesc('sold_at')
            ->orderByDesc('order_item_id')
            ->limit(self::RECENT_SALES)
            ->get();

        $itemIds = $sales->pluck('order_item_id')->all();
        $net = PhotoSales::ledger(BeneficiaryType::Photographer, $photographer->id)
            ->whereIn('ledger_entries.order_item_id', $itemIds)
            ->groupBy('ledger_entries.order_item_id')
            ->selectRaw('ledger_entries.order_item_id, sum(ledger_entries.amount) as amount')
            ->pluck('amount', 'order_item_id');
        $photos = Photo::query()->whereKey($sales->pluck('photo_id')->all())->get()->keyBy('id');
        $coupons = $this->coupons($itemIds, $net->all());

        return array_values($sales->map(fn (stdClass $sale): array => [
            'id' => (int) $sale->order_item_id,
            'thumb' => PhotoThumb::of($photos[$sale->photo_id]),
            'type' => $sale->type,
            'photos' => (int) $sale->photos,
            'net' => (int) ($net[$sale->order_item_id] ?? 0),
            'coupon' => $coupons[$sale->order_item_id] ?? null,
            'soldAt' => CarbonImmutable::parse($sale->sold_at)->toIso8601String(),
        ])->all());
    }

    /**
     * El cupón de cada venta y cuánto le costó (§3.5, 1.27b): lo que pusieron
     * los fotógrafos del descuento en ese ítem, frente a lo que habrían
     * ganado a precio completo. En un paquete, su parte de eso según lo que
     * recibió de él.
     *
     * @param  array<mixed>  $itemIds
     * @param  array<int, mixed>  $net  lo que recibió de cada ítem, por su id
     * @return array<int, array{code: string, cost: int}>
     */
    private function coupons(array $itemIds, array $net): array
    {
        $items = OrderItem::query()
            ->whereKey($itemIds)
            ->whereHas('order', fn ($orders) => $orders->whereNotNull('coupon_id'))
            ->where('discount', '>', 0)
            ->with('order.coupon:id,code')
            ->get(['id', 'order_id', 'type', 'photographers_cost']);

        if ($items->isEmpty()) {
            return [];
        }

        $entries = DB::table('ledger_entries')
            ->whereIn('order_item_id', $items->modelKeys())
            ->where('beneficiary_type', BeneficiaryType::Photographer->value)
            ->groupBy('order_item_id')
            ->selectRaw('order_item_id, sum(amount) as pool')
            ->pluck('pool', 'order_item_id');

        $coupons = [];

        foreach ($items as $item) {
            $code = $item->order->coupon?->code;

            if ($code === null) {
                continue;
            }

            $pool = (int) ($entries[$item->id] ?? 0);
            $mine = (int) ($net[$item->id] ?? 0);
            $cost = $item->type === OrderItemType::Photo || $pool === 0
                ? $item->photographers_cost
                : intdiv($item->photographers_cost * $mine, $pool);

            $coupons[$item->id] = ['code' => $code, 'cost' => $cost];
        }

        return $coupons;
    }
}
