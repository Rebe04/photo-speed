<?php

namespace App\Enums;

/**
 * Cómo descuenta un cupón del total de la orden (§3.5, 1.27): un porcentaje
 * (en puntos básicos) o un monto fijo en pesos enteros.
 */
enum CouponDiscountType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
}
