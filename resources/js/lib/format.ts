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
