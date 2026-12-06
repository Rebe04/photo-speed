<?php

namespace App\Support;

use App\Enums\BeneficiaryType;
use App\Enums\PayoutMethod;
use App\Models\Payout;
use App\Models\PayoutLine;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * El PDF del resumen de una liquidación (docs/ESPECIFICACION.md §3.4, tarea
 * 1.44): lo que se le liquida a la persona en un corte, por evento y rol,
 * con el costo de transferencia, lo que recibe y hasta cuándo llega.
 *
 * No se guarda: se arma cada vez con las líneas guardadas al crear la
 * liquidación (`payout_lines`), que no cambian, así que sale igual. Solo
 * las liquidaciones de un corte (1.42 en adelante) tienen resumen.
 */
final class SettlementStatement
{
    /** Días hábiles después del corte en que llega el pago, a más tardar. */
    public const int PAYMENT_BUSINESS_DAYS = 5;

    /**
     * El momento del corte que la creó.
     */
    public static function cutAt(Payout $payout): CarbonImmutable
    {
        return CarbonImmutable::parse($payout->settlementRun->cutoff_at ?? $payout->created_at);
    }

    /**
     * El día en que le llega el pago, a más tardar.
     */
    public static function payBy(Payout $payout): CarbonImmutable
    {
        return BusinessDays::add(self::cutAt($payout), self::PAYMENT_BUSINESS_DAYS);
    }

    /**
     * «liquidacion-2026-12-15.pdf».
     */
    public static function filename(Payout $payout): string
    {
        return 'liquidacion-'.self::cutAt($payout)->toDateString().'.pdf';
    }

    /**
     * A dónde se transfiere, enmascarada: «Nequi terminado en 4321».
     */
    public static function maskedDestination(Payout $payout): string
    {
        $destination = $payout->destinationDetails();
        $last4 = Str::substr($destination['number'], -4);

        return $payout->method === PayoutMethod::Nequi
            ? __('Nequi ending in :last4', ['last4' => $last4])
            : __(':bank account ending in :last4', ['bank' => $destination['bank'], 'last4' => $last4]);
    }

    /**
     * Lo que muestra resources/views/pdf/settlement-statement.blade.php.
     *
     * @return array<string, mixed>
     */
    public static function data(Payout $payout): array
    {
        $payout->loadMissing(['beneficiary:id,name', 'settlementRun', 'lines.event:id,name,event_date']);

        $lines = $payout->lines
            ->sortBy([
                fn (PayoutLine $a, PayoutLine $b): int => $a->event->event_date <=> $b->event->event_date,
                fn (PayoutLine $a, PayoutLine $b): int => $a->event->name <=> $b->event->name,
                fn (PayoutLine $a, PayoutLine $b): int => $a->beneficiary_type->value <=> $b->beneficiary_type->value,
            ])
            ->map(fn (PayoutLine $line): array => [
                'event' => $line->event->name,
                'date' => $line->event->event_date->translatedFormat('j M Y'),
                'role' => $line->beneficiary_type === BeneficiaryType::Photographer ? 'Fotógrafo' : 'Organizador',
                'photos' => $line->photos,
                'packages' => $line->packages,
                'amount' => Money::format($line->amount),
            ])
            ->values()
            ->all();

        return [
            'logo' => 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents(public_path('brand/photospeed-logo-on-light.svg'))),
            'number' => $payout->id,
            'name' => $payout->beneficiary->name,
            'cutAt' => self::cutAt($payout)->translatedFormat('j \d\e F \d\e Y, g:i a'),
            'kind' => $payout->settlementRun?->kind->label(),
            'lines' => $lines,
            'photos' => $payout->lines->sum('photos'),
            'packages' => $payout->lines->sum('packages'),
            'amount' => Money::format($payout->amount),
            'transferFee' => $payout->transfer_fee > 0 ? Money::format($payout->transfer_fee) : null,
            'transferAmount' => Money::format($payout->transferAmount()),
            'destination' => self::maskedDestination($payout),
            'payBy' => self::payBy($payout)->translatedFormat('l j \d\e F \d\e Y'),
        ];
    }

    /**
     * Los bytes del PDF.
     */
    public static function pdf(Payout $payout): string
    {
        // Solo los caracteres usados de la fuente: con ella entera pesa casi 1 MB.
        return Pdf::loadView('pdf.settlement-statement', self::data($payout))
            ->setPaper('letter')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();
    }
}
