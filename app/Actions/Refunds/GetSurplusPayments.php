<?php

namespace App\Actions\Refunds;

use App\Models\Payment;
use App\Models\User;

/**
 * Props de resources/js/pages/admin/finances/refunds.tsx (tarea 1.18b): los
 * pagos aprobados que no pagaron su orden, y los de las órdenes deshechas
 * (retracto, 1.19c), para devolverlos a mano. Primero
 * los que falta devolver, el más viejo primero; luego los devueltos, el más
 * reciente primero.
 */
class GetSurplusPayments
{
    public const int PER_PAGE = 30;

    /**
     * @return array<string, mixed>
     */
    public function handle(User $admin): array
    {
        $payments = Payment::query()
            ->whereNotNull('refund_due_at')
            ->with([
                'order:id,buyer_id,buyer_email,event_id,status', 'order.event:id,name', 'order.buyer:id,name,email,phone', 'refunder:id,name',
                // El de un paquete de un evento patrocinado lo pagó su organizador (1.28b).
                'sponsorPackage:id,event_id,photos', 'sponsorPackage.event:id,name,organizer_id', 'sponsorPackage.event.organizer:id,name,email,phone',
            ])
            ->orderByRaw('refunded_at is not null')
            ->orderByRaw('case when refunded_at is null then refund_due_at end asc')
            ->orderByDesc('refunded_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);

        return [
            'payments' => array_values(array_map(fn (Payment $payment): array => [
                ...self::present($payment),
                'order' => $payment->order === null ? null : [
                    'id' => $payment->order_id,
                    'status' => $payment->order->status->value,
                    'event' => $payment->order->event->name,
                ],
                'package' => $payment->sponsorPackage === null ? null : [
                    'id' => $payment->sponsor_package_id,
                    'photos' => $payment->sponsorPackage->photos,
                    'event' => $payment->sponsorPackage->event->name,
                ],
                'buyer' => $payment->order !== null ? [
                    'name' => $payment->order->buyer->name,
                    'email' => $payment->order->buyer->email,
                    'orderEmail' => $payment->order->buyer_email,
                    'phone' => $payment->order->buyer->phone,
                ] : [
                    'name' => $payment->payer()->name,
                    'email' => $payment->payer()->email,
                    'orderEmail' => $payment->payer()->email,
                    'phone' => $payment->payer()->phone,
                ],
                'canRefund' => $admin->can('refund', $payment),
            ], $payments->items())),
            'pending' => Payment::query()->whereNotNull('refund_due_at')->whereNull('refunded_at')->count(),
            'pagination' => [
                'currentPage' => $payments->currentPage(),
                'lastPage' => $payments->lastPage(),
                'prevUrl' => $payments->previousPageUrl(),
                'nextUrl' => $payments->nextPageUrl(),
            ],
        ];
    }

    /**
     * Un pago sobrante como lo ve el admin, con el tipo SurplusPayment de
     * React. Necesita `refunder` cargado.
     *
     * @return array<string, mixed>
     */
    public static function present(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'reason' => $payment->surplus_reason?->value,
            'charged' => ['cents' => (int) $payment->charged_cents, 'currency' => (string) $payment->charged_currency],
            'method' => $payment->method,
            'gateway' => $payment->gateway,
            'transactionId' => $payment->transaction_id,
            'reference' => $payment->reference,
            'dueAt' => $payment->refund_due_at?->toIso8601String(),
            'refundedAt' => $payment->refunded_at?->toIso8601String(),
            'refundReference' => $payment->refund_reference,
            'refundedBy' => $payment->refunder?->name,
        ];
    }
}
