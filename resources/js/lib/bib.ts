/**
 * Dorsales como se imprimen en el evento (docs/ESPECIFICACION.md §3.1, 1.34).
 * El servidor los guarda y compara sin ceros («5»); con cifras fijas se
 * muestran con ellos («005»). Como App\Support\BibNumber.
 */

/** «5» con 3 cifras es «005»; sin cifras fijas, igual. */
export function formatBib(
    bib: string | number,
    digits: number | null | undefined,
): string {
    return String(bib).padStart(digits ?? 0, '0');
}

/**
 * Si lo que leyó el OCR tiene menos cifras que los dorsales del evento,
 * contando sus ceros: con 3 cifras, el «6» suelto no es el 006.
 */
export function isShortReading(
    detectedText: string | null,
    digits: number | null | undefined,
): boolean {
    if (!detectedText || !digits) {
        return false;
    }

    const read = detectedText.match(/\d+/)?.[0] ?? '';

    return read !== '' && read.length < digits;
}
