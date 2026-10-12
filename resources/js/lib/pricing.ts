/** El precio mínimo nunca baja de aquí (PlatformSetting::MIN_PRICE). */
const MIN_PRICE = 1000;

/**
 * Precio con el que la comisión de la plataforma alcanza la comisión mínima,
 * redondeado hacia arriba a la centena. Igual que
 * PlatformSetting::minimumPrice() (§3.1, §12 decisión 21).
 */
export function minimumPrice(
    minimumFee: number,
    platformFeeBps: number,
): number {
    if (minimumFee <= 0 || platformFeeBps <= 0) {
        return MIN_PRICE;
    }

    const price = Math.ceil((minimumFee * 10000) / platformFeeBps);

    return Math.max(MIN_PRICE, Math.ceil(price / 100) * 100);
}
