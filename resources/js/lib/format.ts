import type { Exif, Focal } from '@/types/media';

const longDate = new Intl.DateTimeFormat('es-CO', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

const shortDate = new Intl.DateTimeFormat('es-CO', {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});

const monthPeriod = new Intl.DateTimeFormat('es-CO', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

/** «octubre de 2026» a partir de AAAA-MM. */
export function formatMonthPeriod(period: string): string {
    return monthPeriod.format(new Date(`${period}-01T00:00:00Z`));
}

/** «domingo 4 de octubre de 2026». Las fechas de evento llegan como AAAA-MM-DD. */
export function formatEventDate(date: string): string {
    return longDate.format(new Date(`${date}T00:00:00Z`)).replace(',', '');
}

/**
 * «sábado 14 de noviembre de 2026» a partir de un cierre ISO en hora de
 * Colombia. Un cierre que cubre el día entero (23:59:59) muestra solo la
 * fecha; uno con hora fija (la subida o el fin de ventas, 1.32), también la
 * hora: «sábado 14 de noviembre de 2026, 6:00 p. m.».
 */
export function formatDeadline(iso: string): string {
    return iso.slice(11, 19) === '23:59:59'
        ? formatEventDate(iso.slice(0, 10))
        : formatDateTime(iso);
}

/**
 * «domingo 15 de noviembre de 2026, 6:00 a. m.» a partir de un ISO en hora
 * de Colombia (con su desfase o sin él).
 */
export function formatDateTime(iso: string): string {
    return `${formatEventDate(iso.slice(0, 10))}, ${formatCameraTime(iso, false)}`;
}

/** «4 oct». */
export function formatShortDate(date: string): string {
    return shortDate.format(new Date(`${date.slice(0, 10)}T00:00:00Z`));
}

/** «6:25:59 a. m.» (o «6:25 a. m.») a partir de una hora local sin zona. */
export function formatCameraTime(
    takenAt: string | null,
    withSeconds = true,
): string | null {
    if (!takenAt) {
        return null;
    }

    const [hours, minutes, seconds] = takenAt
        .slice(11, 19)
        .split(':')
        .map(Number);
    const suffix = hours < 12 ? 'a. m.' : 'p. m.';
    const hour12 = hours % 12 === 0 ? 12 : hours % 12;

    const time = `${hour12}:${String(minutes).padStart(2, '0')}`;

    return withSeconds
        ? `${time}:${String(seconds).padStart(2, '0')} ${suffix}`
        : `${time} ${suffix}`;
}

/** Línea del visor: «f/3.5 · 1/320 s · ISO 500 · 85 mm». */
export function exposureLine(exif: Exif, withCamera = false): string {
    return [
        exif.aperture,
        exif.shutter,
        exif.iso ? `ISO ${exif.iso}` : null,
        exif.focalLength,
        withCamera ? exif.camera : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

/** object-position que acerca el punto focal al centro del recorte. */
export function focalPosition([x, y]: Focal): string {
    return `${Math.round(x * 100)}% ${Math.round(y * 100)}%`;
}

const copFormat = new Intl.NumberFormat('es-CO', {
    style: 'currency',
    currency: 'COP',
    maximumFractionDigits: 0,
});

const thousandsFormat = new Intl.NumberFormat('es-CO', {
    maximumFractionDigits: 0,
});

const percentFormat = new Intl.NumberFormat('es-CO', {
    maximumFractionDigits: 2,
});

/**
 * «$45.000». El dinero siempre llega en pesos enteros. Sin el espacio que
 * pone Intl tras el signo: en las cifras mono ocupa lo que un dígito y
 * separa el signo del número.
 */
export function formatCop(value: number): string {
    return copFormat.format(value).replace(/\$\s/u, '$');
}

/** «45.000», sin símbolo (campos de dinero). */
export function formatThousands(value: number): string {
    return thousandsFormat.format(value);
}

/** «12,5%» a partir de puntos básicos (1250). */
export function formatBps(bps: number): string {
    return `${percentFormat.format(bps / 100)}%`;
}

/** «12,5» a partir de puntos básicos, para un campo de porcentaje. */
export function bpsToPercentInput(bps: number): string {
    return percentFormat.format(bps / 100).replace(/\./g, '');
}

/**
 * Puntos básicos a partir de lo que se escribe en un campo de porcentaje
 * («12,5» o «12.5»). Null si no es un número con hasta dos decimales.
 */
export function percentInputToBps(text: string): number | null {
    const normalized = text.trim().replace(',', '.');

    if (!/^\d{1,3}(\.\d{0,2})?$/.test(normalized)) {
        return null;
    }

    return Math.round(Number(normalized) * 100);
}

const megabytesFormat = new Intl.NumberFormat('es-CO', {
    maximumFractionDigits: 1,
});

/** «12,4 MB» a partir de bytes. */
export function formatMegabytes(bytes: number): string {
    return `${megabytesFormat.format(bytes / 1024 / 1024)} MB`;
}

/** Hoy en Colombia, como «2026-10-12», para un campo de fecha. */
export function todayInBogota(): string {
    return new Date().toLocaleDateString('en-CA', {
        timeZone: 'America/Bogota',
    });
}

/**
 * Lo que cobró la pasarela, en centavos: «$45.000» si fue en pesos, o con
 * su moneda si no («USD 45,00»).
 */
export function formatCharged(charged: {
    cents: number;
    currency: string;
}): string {
    if (charged.currency === 'COP') {
        return formatCop(Math.floor(charged.cents / 100));
    }

    return `${charged.currency} ${percentFormat.format(charged.cents / 100)}`;
}
