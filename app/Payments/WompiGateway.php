<?php

namespace App\Payments;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Wompi (Bancolombia): Nequi, PSE, tarjetas y botón Bancolombia
 * (docs/ESPECIFICACION.md §9, tarea 1.14). El comprador paga en su Web
 * Checkout, y el resultado llega por el evento `transaction.updated`.
 *
 * @see https://docs.wompi.co/docs/colombia/widget-checkout-web/
 * @see https://docs.wompi.co/docs/colombia/eventos/
 */
class WompiGateway implements PaymentGateway
{
    public const string CHECKOUT_URL = 'https://checkout.wompi.co/p/';

    private const array STATUSES = [
        'PENDING' => PaymentStatus::Pending,
        'APPROVED' => PaymentStatus::Approved,
        'DECLINED' => PaymentStatus::Declined,
        'VOIDED' => PaymentStatus::Voided,
        'ERROR' => PaymentStatus::Error,
    ];

    /**
     * @param  array{public_key: string|null, private_key: string|null, events_secret: string|null, integrity_secret: string|null}  $config
     */
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'wompi';
    }

    public function createCheckout(Payment $payment): string
    {
        $amountInCents = $payment->amount * 100;
        // El mismo texto va en la firma y en el formulario.
        $expiresAt = $payment->expires_at->utc()->format('Y-m-d\TH:i:s.v\Z');

        return self::CHECKOUT_URL.'?'.http_build_query([
            'public-key' => $this->config['public_key'],
            'currency' => 'COP',
            'amount-in-cents' => $amountInCents,
            'reference' => $payment->reference,
            'expiration-time' => $expiresAt,
            'signature:integrity' => hash('sha256', $payment->reference.$amountInCents.'COP'.$expiresAt.$this->config['integrity_secret']),
            'redirect-url' => route('orders.show', $payment->order_id),
            'customer-data:email' => $payment->order->buyer_email,
        ]);
    }

    public function handleWebhook(Request $request): ?PaymentUpdate
    {
        $event = $request->json()->all();
        $properties = data_get($event, 'signature.properties');
        $checksum = data_get($event, 'signature.checksum');
        $timestamp = data_get($event, 'timestamp');
        $secret = (string) $this->config['events_secret'];

        if (! is_array($properties) || ! is_string($checksum) || ! is_scalar($timestamp) || $secret === '') {
            throw new InvalidWebhook('Wompi event without signature.');
        }

        // Los valores de las propiedades que dice el evento, en su orden, más
        // el timestamp y el secreto de eventos.
        $signed = implode('', array_map(fn (mixed $property): string => (string) data_get($event['data'] ?? [], (string) $property), $properties));

        if (! hash_equals(hash('sha256', $signed.$timestamp.$secret), strtolower($checksum))) {
            throw new InvalidWebhook('Wompi event with a wrong checksum.');
        }

        if (data_get($event, 'event') !== 'transaction.updated') {
            return null;
        }

        $transaction = data_get($event, 'data.transaction');

        return is_array($transaction) ? $this->update($transaction) : null;
    }

    public function findTransaction(Payment $payment, ?string $transactionId = null): ?PaymentUpdate
    {
        $transactionId ??= $payment->transaction_id;

        try {
            if ($transactionId !== null) {
                $response = $this->api()->get('transactions/'.rawurlencode($transactionId));
                $transactions = [$response->json('data')];
            } else {
                $response = $this->api()->get('transactions', ['reference' => $payment->reference]);
                $transactions = (array) $response->json('data');
            }
        } catch (ConnectionException $exception) {
            Log::warning('Wompi did not answer.', ['payment' => $payment->id, 'error' => $exception->getMessage()]);

            return null;
        }

        if ($response->notFound()) {
            return null;
        }

        if ($response->failed()) {
            Log::warning('Wompi refused the transaction query.', ['payment' => $payment->id, 'status' => $response->status()]);

            return null;
        }

        $updates = array_values(array_filter(array_map(
            fn (mixed $transaction): ?PaymentUpdate => is_array($transaction) ? $this->update($transaction) : null,
            $transactions,
        )));

        // Una aprobada manda sobre cualquier otra de la misma referencia.
        foreach ($updates as $update) {
            if ($update->status === PaymentStatus::Approved) {
                return $update;
            }
        }

        return $updates[0] ?? null;
    }

    /**
     * @param  array<mixed>  $transaction
     */
    private function update(array $transaction): ?PaymentUpdate
    {
        $status = self::STATUSES[$transaction['status'] ?? ''] ?? null;

        if ($status === null || ! is_string($transaction['id'] ?? null) || ! is_string($transaction['reference'] ?? null)) {
            return null;
        }

        /** @var array<string, mixed> $transaction */
        return new PaymentUpdate(
            reference: $transaction['reference'],
            transactionId: $transaction['id'],
            status: $status,
            amountInCents: (int) ($transaction['amount_in_cents'] ?? 0),
            currency: (string) ($transaction['currency'] ?? ''),
            method: is_string($transaction['payment_method_type'] ?? null) ? $transaction['payment_method_type'] : null,
            payload: $transaction,
        );
    }

    private function api(): PendingRequest
    {
        $production = str_starts_with((string) $this->config['public_key'], 'pub_prod_');

        return Http::baseUrl($production ? 'https://production.wompi.co/v1/' : 'https://sandbox.wompi.co/v1/')
            ->withToken((string) $this->config['private_key'])
            ->acceptJson()
            ->timeout(5);
    }
}
