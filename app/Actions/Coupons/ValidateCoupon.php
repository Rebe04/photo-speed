<?php

namespace App\Actions\Coupons;

use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Si un código sirve para esta compra (docs/ESPECIFICACION.md §3.5, tarea
 * 1.27): existe y está activo, es de este evento o de todos, está vigente
 * (hora de Colombia), le quedan usos, la cuenta no gastó los suyos y, si es
 * personal, la compra es de su correo.
 *
 * En el resumen de pago la cuenta y el correo se conocen solo con sesión;
 * sin ella, el código personal y los usos por cuenta se revisan al confirmar
 * (CreateOrder), cuando ya se sabe el correo, con el cupón bloqueado.
 */
class ValidateCoupon
{
    /**
     * @throws ValidationException con el motivo en `coupon`
     */
    public function handle(string $code, Event $event, ?User $buyer): Coupon
    {
        $code = Coupon::normalizeCode($code);
        $coupon = $code === '' ? null : Coupon::query()->where('code', $code)->first();

        if ($coupon === null) {
            throw $this->fail(__('That code does not exist. Check how it is written.'));
        }

        $this->check($coupon, $event, $buyer);

        return $coupon;
    }

    /**
     * @param  User|null  $buyer  quien compra, si ya se sabe: con sesión o al confirmar
     *
     * @throws ValidationException con el motivo en `coupon`
     */
    public function check(Coupon $coupon, Event $event, ?User $buyer): void
    {
        // Los competidores no pagan: no hay nada que descontar (§3.6, 1.28).
        if ($event->sponsored) {
            throw $this->fail(__('In this event the photos are free.'));
        }

        if ($coupon->isDisabled()) {
            throw $this->fail(__('That code is no longer active.'));
        }

        if ($coupon->event_id !== null && $coupon->event_id !== $event->id) {
            throw $this->fail(__('That code is not for this event.'));
        }

        if ($coupon->starts_at !== null && $coupon->starts_at->isFuture()) {
            throw $this->fail(__('That code works from :date.', ['date' => $coupon->starts_at->translatedFormat('j \d\e F, g:i a')]));
        }

        if ($coupon->ends_at !== null && ! $coupon->ends_at->isFuture()) {
            throw $this->fail(__('That code expired.'));
        }

        if ($coupon->max_uses !== null && $coupon->takenOrders()->count() >= $coupon->max_uses) {
            throw $this->fail(__('That code has no uses left.'));
        }

        if ($buyer === null) {
            return;
        }

        if ($coupon->isPersonal() && mb_strtolower(trim($buyer->email)) !== $coupon->email) {
            throw $this->fail(__('That code is personal and is not for :email.', ['email' => $buyer->email]));
        }

        $taken = $coupon->takenOrders()->where('buyer_id', $buyer->id)->get(['id', 'status']);

        if ($taken->count() >= $coupon->max_uses_per_buyer) {
            // Una orden sin pagar aparta el uso mientras no vence: se dice,
            // para que el comprador la pague o sepa por qué (§3.5).
            throw $this->fail($taken->contains('status', OrderStatus::Pending)
                ? __('You have an unpaid order with that code: pay it from the order page, or the code works again when it expires.')
                : __('You already used that code.'));
        }
    }

    private function fail(string $message): ValidationException
    {
        return ValidationException::withMessages(['coupon' => $message]);
    }
}
