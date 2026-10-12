<?php

namespace App\Payments;

use App\Enums\PaymentStatus;

/**
 * Lo que la pasarela dice de una transacción, por su aviso firmado o
 * consultada desde el servidor (docs/ESPECIFICACION.md §9). Nunca sale del
 * navegador.
 */
final readonly class PaymentUpdate
{
    /**
     * @param  array<string, mixed>  $payload  la transacción tal como llegó
     */
    public function __construct(
        public string $reference,
        public string $transactionId,
        public PaymentStatus $status,
        public int $amountInCents,
        public string $currency,
        public ?string $method,
        public array $payload,
    ) {}
}
