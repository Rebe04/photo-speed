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
     * El descuento de un cupón repartido entre los ítems según su precio
     * (§3.5), como la comisión de la pasarela, para que cada ítem registre
     * su reparto. Lo que sobra del redondeo va a los ítems más caros, sin
     * pasar nunca del precio de uno.
     *
     * @param  array<int, int>  $prices  el precio de cada ítem, por su id
     * @return array<int, int> la parte del descuento de cada ítem, por su id
     */
    public static function allocateDiscount(array $prices, int $discount): array
    {
        $total = array_sum($prices);
        $discount = min(max(0, $discount), $total);

        if ($discount === 0) {
            return array_map(fn (): int => 0, $prices);
        }

        $shares = array_map(fn (int $price): int => intdiv($discount * $price, $total), $prices);
        $left = $discount - array_sum($shares);
        arsort($prices);

        foreach ($prices as $id => $price) {
            if ($left === 0) {
                break;
            }

            $add = min($left, $price - $shares[$id]);
            $shares[$id] += $add;
            $left -= $add;
        }

        return $shares;
    }

    /**
     * El reparto de un ítem con un cupón de la plataforma (§3.5): el
     * organizador y los fotógrafos cobran como a precio completo, con la
     * comisión que la pasarela habría cobrado sin el descuento, y la
     * plataforma se queda con lo que queda del neto cobrado, que puede ser
     * negativo: ella pone el descuento.
     *
     * @param  int  $price  el precio completo del ítem
     * @param  int  $fullFee  su parte de la comisión de la pasarela a precio completo
     * @param  int  $charged  lo que se cobró por el ítem, con el descuento
     * @param  int  $fee  su parte de la comisión que la pasarela cobró de verdad
     * @return array{platform: int, organizer: int, photographers: int}
     */
    public static function splitPlatformFunded(int $price, int $fullFee, int $charged, int $fee, int $platformBps, int $organizerBps): array
    {
        $full = self::split($price, $fullFee, $platformBps, $organizerBps);

        return [
            'platform' => max(0, $charged - $fee) - $full['organizer'] - $full['photographers'],
            'organizer' => $full['organizer'],
            'photographers' => $full['photographers'],
        ];
    }

    /**
     * El reparto a precio completo de cada ítem de una orden, con la
     * comisión que la pasarela habría cobrado sin el descuento, repartida
     * según su precio: lo que cada parte habría ganado sin cupón (§3.5).
     *
     * @param  array<int, int>  $prices  el precio completo de cada ítem, por su id
     * @return array<int, array{platform: int, organizer: int, photographers: int}>
     */
    public static function fullPriceSplits(array $prices, int $platformBps, int $organizerBps): array
    {
        $fees = self::allocateFee($prices, self::gatewayFee(array_sum($prices)));
        $splits = [];

        foreach ($prices as $id => $price) {
            $splits[$id] = self::split($price, $fees[$id], $platformBps, $organizerBps);
        }

        return $splits;
    }

    /**
     * El reparto de un ítem con un cupón del organizador (§3.5, 1.27b): la
     * plataforma y los fotógrafos cobran como a precio completo y el
     * organizador se queda con lo que queda del neto cobrado. El tope por
     * orden (Coupon::capFor) no lo deja en negativo; si el redondeo de un
     * ítem lo bajara de cero, ese peso sale de la plataforma.
     *
     * @param  array{platform: int, organizer: int, photographers: int}  $full  el reparto a precio completo (fullPriceSplits)
     * @param  int  $charged  lo que se cobró por el ítem, con el descuento
     * @param  int  $fee  su parte de la comisión que la pasarela cobró de verdad
     * @return array{platform: int, organizer: int, photographers: int}
     */
    public static function splitOrganizerFunded(array $full, int $charged, int $fee): array
    {
        $organizer = max(0, $charged - $fee) - $full['platform'] - $full['photographers'];

        return [
            'platform' => $full['platform'] + min(0, $organizer),
            'organizer' => max(0, $organizer),
            'photographers' => $full['photographers'],
        ];
    }

    /**
     * El reparto de un ítem con el compartido del evento (§3.5, 1.27b): la
     * plataforma cobra como a precio completo y el resto del neto cobrado
     * se reparte entre el organizador y los fotógrafos en proporción a lo
     * que habrían ganado a precio completo, cada uno redondeado hacia abajo
     * y nunca más que eso. El residuo va a la plataforma.
     *
     * @param  array{platform: int, organizer: int, photographers: int}  $full  el reparto a precio completo (fullPriceSplits)
     * @param  int  $charged  lo que se cobró por el ítem, con el descuento
     * @param  int  $fee  su parte de la comisión que la pasarela cobró de verdad
     * @return array{platform: int, organizer: int, photographers: int}
     */
    public static function splitEventShared(array $full, int $charged, int $fee): array
    {
        $net = max(0, $charged - $fee);
        $rest = max(0, $net - $full['platform']);
        $pool = $full['organizer'] + $full['photographers'];

        if ($pool === 0) {
            return ['platform' => $net, 'organizer' => 0, 'photographers' => 0];
        }

        $organizer = min($full['organizer'], intdiv($rest * $full['organizer'], $pool));
        $photographers = min($full['photographers'], intdiv($rest * $full['photographers'], $pool));

        return [
            'platform' => $net - $organizer - $photographers,
            'organizer' => $organizer,
            'photographers' => $photographers,
        ];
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
}
