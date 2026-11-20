<?php

namespace App\Http\Controllers\Organizer;

use App\Actions\Payments\SyncPayment;
use App\Actions\Sponsorship\BuySponsorPackage;
use App\Actions\Sponsorship\GetEventSponsorship;
use App\Actions\Sponsorship\StartSponsorPackagePayment;
use App\Enums\PaymentStatus;
use App\Enums\SponsorPackageStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\BuySponsorPackageRequest;
use App\Http\Requests\Organizer\SponsorReceiptUploadRequest;
use App\Models\Event;
use App\Models\SponsorPackage;
use App\Models\User;
use App\Support\Media;
use App\Support\SponsorReceipts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * La pestaña «Patrocinio» del evento del organizador (docs/ESPECIFICACION.md
 * §3.6, tarea 1.28b): compra los paquetes de fotos de su evento patrocinado,
 * en línea o con el comprobante de una transferencia, y ve su cupo.
 */
class EventSponsorshipController extends Controller
{
    /** Cada cuánto se vuelve a preguntar a la pasarela, como en la orden. */
    private const int SYNC_EVERY_SECONDS = 5;

    private const int RECEIPT_UPLOAD_MINUTES = 15;

    public function index(Request $request, Event $event, GetEventSponsorship $sponsorship, SyncPayment $sync): Response
    {
        Gate::authorize('buySponsorPackages', $event);

        $this->sync($request, $event, $sync);
        $photos = $request->integer('fotos') ?: null;

        return Inertia::render('organizer/events/sponsorship', $sponsorship->handle($event->refresh(), $photos));
    }

    public function store(BuySponsorPackageRequest $request, Event $event, BuySponsorPackage $buy): SymfonyResponse
    {
        /** @var User $organizer */
        $organizer = $request->user();

        if ($request->string('method')->toString() === 'online') {
            return Inertia::location($buy->online($event, $organizer, $request->integer('photos'), $request->string('quote')->toString()));
        }

        $buy->transfer($event, $organizer, $request->integer('photos'), $request->string('quote')->toString(), $request->string('receipt_path')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Receipt sent. We will email you when we review it.')]);

        return to_route('organizer.events.sponsorship.index', $event);
    }

    /**
     * Pagar otra vez un paquete que quedó sin pagar.
     */
    public function pay(Event $event, SponsorPackage $package, StartSponsorPackagePayment $start): SymfonyResponse
    {
        Gate::authorize('buySponsorPackages', $event);
        abort_unless($package->event_id === $event->id, 404);

        return Inertia::location($start->handle($package));
    }

    /**
     * URL prefirmada para subir el comprobante directo al disco de medios,
     * privado, como las fotos.
     */
    public function receiptUrl(SponsorReceiptUploadRequest $request, Event $event): JsonResponse
    {
        $contentType = $request->string('content_type')->toString();
        $path = SponsorReceipts::newPath($event, $contentType);

        ['url' => $url, 'headers' => $headers] = Media::disk()->temporaryUploadUrl(
            $path,
            now()->addMinutes(self::RECEIPT_UPLOAD_MINUTES),
            ['ContentType' => $contentType],
        );

        return response()->json(['path' => $path, 'url' => $url, 'headers' => $headers]);
    }

    /**
     * Al volver de la pasarela (`?id=`), o mientras la pestaña espera, se le
     * pregunta por el último intento del último paquete esperando pago.
     */
    private function sync(Request $request, Event $event, SyncPayment $sync): void
    {
        $package = $event->sponsorPackages()->where('status', SponsorPackageStatus::AwaitingPayment)->latest('id')->first();
        $payment = $package?->latestPayment()->first();

        if ($payment === null || $payment->status !== PaymentStatus::Pending
            || $payment->checked_at?->isAfter(now()->subSeconds(self::SYNC_EVERY_SECONDS))) {
            return;
        }

        $sync->handle($payment, $request->string('id')->trim()->toString() ?: null);
    }
}
