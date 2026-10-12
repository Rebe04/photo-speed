<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * La pasarela de pagos (docs/ESPECIFICACION.md §9). Detrás de esta interfaz
 * para poder cambiarla o sumar otra. La verdad de un pago la da la pasarela,
 * por su aviso firmado o consultada desde el servidor; nunca el navegador.
 */
interface PaymentGateway
{
    /** El nombre que queda en `payments.gateway` y `orders.gateway`. */
    public function name(): string;

    /** La página de la pasarela donde el comprador paga este intento. */
    public function createCheckout(Payment $payment): string;

    /**
     * El aviso de la pasarela. Null si es válido pero no es de una
     * transacción (otro tipo de evento).
     *
     * @throws InvalidWebhook si la firma no corresponde.
     */
    public function handleWebhook(Request $request): ?PaymentUpdate;

    /**
     * Pregunta a la pasarela por el intento: por la transacción, si se
     * conoce, o por su referencia. Null si no la conoce o no respondió.
     */
    public function findTransaction(Payment $payment, ?string $transactionId = null): ?PaymentUpdate;
}
