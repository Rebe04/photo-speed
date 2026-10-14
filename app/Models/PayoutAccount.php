<?php

namespace App\Models;

use App\Enums\BankAccountType;
use App\Enums\DocumentType;
use App\Enums\PayoutMethod;
use App\Support\Banks;
use Carbon\CarbonImmutable;
use Database\Factories\PayoutAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Cuenta donde cobra un usuario (fotógrafo u organizador). Una por usuario.
 *
 * `details` va cifrado en la base de datos y solo sale completo hacia el
 * navegador del admin, que hace las transferencias (destination(), 1.18):
 * las demás pantallas reciben summary(). El titular siempre es el mismo
 * usuario; se guarda una copia de su nombre y documento al momento de
 * registrar la cuenta.
 *
 * Forma de `details`:
 *  - bank_transfer: bank, account_type, account_number, holder_name,
 *    holder_document_type, holder_document_number
 *  - nequi: phone, holder_name, holder_document_type, holder_document_number
 *
 * @property int $id
 * @property int $user_id
 * @property PayoutMethod $method
 * @property array<string, string> $details
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable(['method', 'details'])]
#[Hidden(['details'])]
class PayoutAccount extends Model
{
    /** @use HasFactory<PayoutAccountFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Datos enmascarados para mostrar en pantalla.
     *
     * @return array{
     *     method: string,
     *     bank: string|null,
     *     accountType: string|null,
     *     last4: string,
     *     holderName: string,
     *     holderDocument: string,
     *     updatedAt: string|null,
     * }
     */
    public function summary(): array
    {
        $details = $this->details;
        $isBank = $this->method === PayoutMethod::BankTransfer;
        $number = $isBank ? $details['account_number'] : $details['phone'];

        return [
            'method' => $this->method->value,
            'bank' => $isBank ? Banks::name($details['bank']) : null,
            'accountType' => $isBank ? BankAccountType::from($details['account_type'])->value : null,
            'last4' => Str::substr($number, -4),
            'holderName' => $details['holder_name'],
            'holderDocument' => DocumentType::from($details['holder_document_type'])->label()
                .' ••••'.Str::substr($details['holder_document_number'], -4),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Datos completos, solo para el admin: los necesita para hacer la
     * transferencia (1.18). Sirven también para la copia que guarda cada
     * liquidación (Payout::$destination).
     *
     * @param  array<string, string>  $details
     * @return array{
     *     method: string,
     *     bank: string|null,
     *     accountType: string|null,
     *     number: string,
     *     holderName: string,
     *     holderDocument: string,
     * }
     */
    public static function destination(PayoutMethod $method, array $details): array
    {
        $isBank = $method === PayoutMethod::BankTransfer;

        return [
            'method' => $method->value,
            'bank' => $isBank ? Banks::name($details['bank']) : null,
            'accountType' => $isBank ? BankAccountType::from($details['account_type'])->value : null,
            'number' => $isBank ? $details['account_number'] : $details['phone'],
            'holderName' => $details['holder_name'],
            'holderDocument' => DocumentType::from($details['holder_document_type'])->label()
                .' '.$details['holder_document_number'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PayoutMethod::class,
            'details' => 'encrypted:array',
        ];
    }
}
