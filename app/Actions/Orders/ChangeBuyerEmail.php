<?php

namespace App\Actions\Orders;

use App\Models\Order;
use App\Models\User;
use App\Notifications\PurchaseReady;
use Illuminate\Support\Facades\Log;

/**
 * Corregir un correo mal escrito en el checkout (tarea 1.26), solo el
 * superadmin y solo en una cuenta que nunca verificó su correo
 * (OrderPolicy::changeBuyerEmail). El correo nuevo reemplaza al de la
 * cuenta, sin verificarlo: lo verifica la persona al usar el enlace. Los
 * enlaces enviados al correo anterior dejan de servir, porque van firmados
 * con él (LoginLink). La orden conserva el correo con que se compró. Le
 * llega el correo de compra al correo nuevo, y queda en el log quién lo
 * cambió, de cuál a cuál.
 */
class ChangeBuyerEmail
{
    public function handle(Order $order, string $email, User $admin): void
    {
        $buyer = $order->buyer;
        $previous = $buyer->email;

        $buyer->forceFill(['email' => $email])->save();

        Log::notice('Super admin corrected a buyer email.', [
            'admin_id' => $admin->id,
            'order_id' => $order->id,
            'user_id' => $buyer->id,
            'from' => $previous,
            'to' => $email,
        ]);

        $buyer->notify(new PurchaseReady($order));
    }
}
