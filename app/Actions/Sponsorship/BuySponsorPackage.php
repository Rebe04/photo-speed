<?php

namespace App\Actions\Sponsorship;

use App\Enums\SponsorPackageSource;
use App\Enums\SponsorPackageStatus;
use App\Enums\SponsorPaymentMethod;
use App\Models\Event;
use App\Models\PlatformSetting;
use App\Models\SponsorPackage;
use App\Models\User;
use App\Notifications\SponsorReceiptSubmitted;
use App\Support\Media;
use App\Support\SponsorReceipts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * El organizador compra un paquete de fotos para su evento patrocinado
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28b), al precio que vio:
 *
 * - En línea: el paquete queda esperando pago y se abre la pasarela
 *   (StartSponsorPackagePayment). Se aprueba cuando la pasarela aprueba.
 * - Por transferencia, si Comisiones las acepta: con el comprobante ya
 *   subido, queda en revisión y se avisa al superadmin.
 *
 * El modo patrocinado se activa con el primer paquete aprobado.
 */
class BuySponsorPackage
{
    public function __construct(
        private readonly PriceSponsorPackage $price,
        private readonly StartSponsorPackagePayment $startPayment,
    ) {}

    /**
     * La página de la pasarela.
     *
     * @throws ValidationException si no puede comprar o el precio cambió.
     */
    public function online(Event $event, User $organizer, int $photos, string $quote): string
    {
        $package = $this->create($event, $organizer, $photos, $quote, SponsorPaymentMethod::Online, SponsorPackageSource::Online, SponsorPackageStatus::AwaitingPayment);

        return $this->startPayment->handle($package);
    }

    /**
     * @throws ValidationException si no puede comprar, el precio cambió, no
     *                             se aceptan transferencias o falta el comprobante.
     */
    public function transfer(Event $event, User $organizer, int $photos, string $quote, string $receiptPath): SponsorPackage
    {
        if (! PlatformSetting::current()->sponsored_accepts_transfers) {
            throw ValidationException::withMessages(['method' => __('Pay online: we no longer receive transfers.')]);
        }

        $disk = Media::disk();

        if (! SponsorReceipts::belongsTo($receiptPath, $event) || ! $disk->exists($receiptPath)) {
            throw ValidationException::withMessages(['receipt' => __('Upload the receipt of the transfer.')]);
        }

        if ($disk->size($receiptPath) > SponsorReceipts::MAX_BYTES) {
            $disk->delete($receiptPath);

            throw ValidationException::withMessages(['receipt' => __('The receipt can weigh up to :size MB.', ['size' => SponsorReceipts::MAX_BYTES / 1024 / 1024])]);
        }

        $package = $this->create($event, $organizer, $photos, $quote, SponsorPaymentMethod::Transfer, SponsorPackageSource::Transfer, SponsorPackageStatus::InReview, $receiptPath);

        $superAdmins = config('photospeed.super_admins', []);

        if ($superAdmins !== []) {
            Notification::route('mail', $superAdmins)->notify(new SponsorReceiptSubmitted($package));
        }

        return $package;
    }

    private function create(Event $event, User $organizer, int $photos, string $quote, SponsorPaymentMethod $method, SponsorPackageSource $source, SponsorPackageStatus $status, ?string $receiptPath = null): SponsorPackage
    {
        return DB::transaction(function () use ($event, $organizer, $photos, $quote, $method, $source, $status, $receiptPath): SponsorPackage {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);
            $reason = SponsorPackageGuard::reason($event);

            if ($reason !== null) {
                throw ValidationException::withMessages(['photos' => $reason]);
            }

            $price = $this->price->handle($photos);

            if (PriceSponsorPackage::quote($event, $price) !== $quote) {
                throw ValidationException::withMessages(['photos' => __('The price changed. Check it before paying.')]);
            }

            $package = new SponsorPackage([
                'photos' => $price['photos'],
                'amount' => $price['amount'],
                'method' => $method,
            ]);
            $package->event_id = $event->id;
            $package->status = $status;
            $package->source = $source;
            $package->discount_bps = $price['discountBps'];
            $package->receipt_path = $receiptPath;
            $package->created_by = $organizer->id;
            $package->save();

            Log::notice('Organizer bought a sponsor package.', [
                'user_id' => $organizer->id,
                'event' => $event->id,
                'sponsor_package' => $package->id,
                'photos' => $package->photos,
                'amount' => $package->amount,
                'source' => $source->value,
            ]);

            return $package;
        });
    }
}
