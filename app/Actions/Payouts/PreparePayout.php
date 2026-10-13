<?php

namespace App\Actions\Payouts;

use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\PayoutStatus;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Models\User;
use App\Support\LedgerBalances;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Primer paso de una liquidación (docs/ESPECIFICACION.md §3.4, tarea 1.18):
 * el borrador reserva todas las partes disponibles del usuario, como
 * fotógrafo y como organizador, y fija el monto y la cuenta a la que se
 * transfiere. Así el monto no cambia mientras el admin hace la
 * transferencia, aunque se liberen otras partes.
 *
 * Los ajustes de una devolución (montos negativos, 1.15b) entran igual: si
 * la parte que cancelan ya se pagó, se descuentan de esta. Si el total no
 * es positivo, no hay nada que pagar y las partes esperan a la siguiente.
 *
 * Solo se liquida a quien está verificado en cada rol del que tiene partes
 * (fotógrafo verificado, organizador aprobado): la verificación comprueba
 * que la cuenta de pago es suya (§2.2). Mientras tanto, su saldo espera.
 */
class PreparePayout
{
    /**
     * @throws ValidationException si ya hay un borrador, no tiene cuenta de pago o no hay nada que pagar
     */
    public function handle(User $beneficiary, User $admin): Payout
    {
        return DB::transaction(function () use ($beneficiary, $admin): Payout {
            // Una liquidación a la vez por usuario.
            $beneficiary = User::query()->whereKey($beneficiary->id)->lockForUpdate()->firstOrFail();

            if (Payout::query()->whereBelongsTo($beneficiary, 'beneficiary')->where('status', PayoutStatus::Draft)->exists()) {
                throw self::refuse(__('There is already a payout prepared for this person. Register it or cancel it first.'));
            }

            $account = $beneficiary->payoutAccount()->first();

            if ($account === null) {
                throw self::refuse(__('This person has no payout account yet.'));
            }

            // En orden, para no cruzar bloqueos con otra escritura del libro.
            $entries = self::payable($beneficiary->id)->orderBy('id')->lockForUpdate()->get(['id', 'beneficiary_type', 'amount']);

            $roles = $entries->map(fn (LedgerEntry $entry): BeneficiaryType => $entry->beneficiary_type)->unique()->all();

            if (! self::verified($beneficiary, $roles)) {
                throw self::refuse(__('This person is not verified yet. Their balance waits until they are.'));
            }

            $amount = (int) $entries->sum('amount');

            if ($amount <= 0) {
                throw self::refuse(__('This person has nothing available to pay.'));
            }

            $payout = new Payout;
            $payout->forceFill([
                'beneficiary_id' => $beneficiary->id,
                'amount' => $amount,
                'method' => $account->method,
                'destination' => $account->details,
                'status' => PayoutStatus::Draft,
                'created_by' => $admin->id,
            ])->save();

            LedgerEntry::query()->whereKey($entries->modelKeys())->update([
                'payout_id' => $payout->id,
                'status' => LedgerEntryStatus::Available,
                'updated_at' => now(),
            ]);

            return $payout;
        });
    }

    /**
     * Las partes del usuario que ya cumplieron su retención y no están en
     * ninguna liquidación. La comisión de un paquete sin repartir espera
     * (LedgerBalances::held()).
     *
     * @return Builder<LedgerEntry>
     */
    public static function payable(int $beneficiaryId): Builder
    {
        return LedgerEntry::query()
            ->where('beneficiary_id', $beneficiaryId)
            ->whereIn('beneficiary_type', [BeneficiaryType::Photographer, BeneficiaryType::Organizer])
            ->whereNull('payout_id')
            ->where('status', '!=', LedgerEntryStatus::Paid)
            ->where('available_at', '<=', now())
            ->whereRaw('not '.LedgerBalances::held());
    }

    /**
     * Si está verificado en cada rol del que se le pagan partes.
     *
     * @param  array<int, BeneficiaryType>  $roles
     */
    public static function verified(User $user, array $roles): bool
    {
        $user->loadMissing(['photographerProfile', 'organizerProfile']);

        foreach ($roles as $role) {
            $verified = match ($role) {
                BeneficiaryType::Photographer => (bool) $user->photographerProfile?->isVerified(),
                BeneficiaryType::Organizer => (bool) $user->organizerProfile?->isApproved(),
                BeneficiaryType::Platform => false,
            };

            if (! $verified) {
                return false;
            }
        }

        return true;
    }

    private static function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['payout' => $message]);
    }
}
