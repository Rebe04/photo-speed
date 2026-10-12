<?php

namespace App\Support;

/**
 * Las cuentas del reparto de una venta (docs/ESPECIFICACION.md §3.2, tarea
 * 1.15), en pesos enteros. Lo que el redondeo deja suelto queda para la
 * plataforma, para que la suma cuadre exacta.
 */
final class Revenue
{
    /**
     * La comisión de la pasarela por cobrar ese total, con la tarifa del
     * contrato (`photospeed.gateway_fee`): un porcentaje más un fijo, y el
     * IVA sobre los dos, al peso más cercano. Wompi no la informa en la
     * transacción (§12, decisión 2).
     */
    public static function gatewayFee(int $amount): int
    {
        $tariff = config('photospeed.gateway_fee');

        // En cien millonésimas de peso: bps × bps.
        $fee = ($amount * (int) $tariff['rate_bps'] + (int) $tariff['fixed'] * 10_000) * (10_000 + (int) $tariff['vat_bps']);

        return min($amount, intdiv($fee + 50_000_000, 100_000_000));
    }

    /**
     * La comisión de una orden repartida entre sus ítems, según su precio.
     * Lo que sobra del redondeo va al ítem más caro.
     *
     * @param  array<int, int>  $prices  el precio de cada ítem, por su id
     * @return array<int, int> la parte de la comisión de cada ítem, por su id
     */
    public static function allocateFee(array $prices, int $fee): array
    {
        if ($prices === []) {
            return [];
        }

        $total = array_sum($prices);

        if ($total === 0) {
            return array_map(fn (): int => 0, $prices);
        }

        $shares = array_map(fn (int $price): int => intdiv($fee * $price, $total), $prices);
        $largest = array_search(max($prices), $prices, true);
        $shares[$largest] += $fee - array_sum($shares);

        return $shares;
    }

    /**
     * El reparto de un ítem (§3.2): el neto es el precio menos su parte de
     * la comisión de la pasarela; de él salen el organizador y los
     * fotógrafos, cada uno redondeado hacia abajo, y la plataforma se queda
     * con el resto.
     *
     * @return array{platform: int, organizer: int, photographers: int}
     */
    public static function split(int $price, int $gatewayFee, int $platformBps, int $organizerBps): array
    {
        $net = max(0, $price - $gatewayFee);
        $organizer = intdiv($net * $organizerBps, 10_000);
        $photographers = intdiv($net * max(0, 10_000 - $platformBps - $organizerBps), 10_000);

        return [
            'platform' => $net - $organizer - $photographers,
            'organizer' => $organizer,
            'photographers' => $photographers,
        ];
    }

    /**
     * La parte de los fotógrafos de un paquete, en proporción a las fotos
     * que aportó cada uno (§3.2), redondeada hacia abajo.
     *
     * @param  array<int, int>  $photos  cuántas fotos aportó cada fotógrafo, por su id
     * @return array{shares: array<int, int>, residue: int} la parte de cada uno, por su id, y lo que sobra para la plataforma
     */
    public static function byPhotos(int $pool, array $photos): array
    {
        $total = array_sum($photos);

        if ($total === 0) {
            return ['shares' => [], 'residue' => $pool];
        }

        $shares = array_map(fn (int $count): int => intdiv($pool * $count, $total), $photos);

        return ['shares' => $shares, 'residue' => $pool - array_sum($shares)];
    }

    /**
     * La devolución de un paquete sin fotos (§3.3, 1.15b): lo pagado menos
     * la comisión de la plataforma calculada sobre lo pagado, porque el
     * servicio se prestó. La comisión se redondea hacia abajo. La de la
     * pasarela no se le descuenta al comprador.
     */
    public static function emptyPackageRefund(int $price, int $platformBps): int
    {
        return $price - intdiv($price * $platformBps, 10_000);
    }
}
