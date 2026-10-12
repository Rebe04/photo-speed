<?php

namespace App\Http\Controllers\Payments;

use App\Actions\Payments\ApplyPaymentUpdate;
use App\Http\Controllers\Controller;
use App\Payments\InvalidWebhook;
use App\Payments\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * El aviso de la pasarela (docs/ESPECIFICACION.md §9, tarea 1.14), sin
 * sesión ni CSRF. Se verifica su firma y se aplica las veces que llegue.
 * Responde 200 a todo aviso firmado, también al de una referencia que no es
 * nuestra: si no, la pasarela lo reintenta.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentGateway $gateway, ApplyPaymentUpdate $apply): Response
    {
        try {
            $update = $gateway->handleWebhook($request);
        } catch (InvalidWebhook $exception) {
            Log::warning('Payment webhook refused.', ['error' => $exception->getMessage(), 'ip' => $request->ip()]);

            return response('', 400);
        }

        if ($update !== null) {
            $apply->handle($gateway->name(), $update);
        }

        return response('', 200);
    }
}
