import type { Picture } from '@/types/demo';

/**
 * Configuración del hero de la página de inicio.
 *
 * - `photo`: foto de respaldo cuando la página no recibe una (fuera de la
 *   demo). La foto real llega por props; su crédito siempre es visible.
 * - `exposure`: datos de exposición de respaldo para la línea del visor.
 * - `showStats`: muestra el contador de fotos y eventos (NumberRoll). Se deja
 *   apagado hasta que las cifras sean lo bastante grandes para sumar
 *   confianza; para activarlo, ponlo en true y pasa `stats` al hero.
 */
export const heroConfig: {
    photo: Picture;
    exposure: string;
    showStats: boolean;
} = {
    photo: {
        src: '/brand/hero-placeholder.webp',
        srcSet: '/brand/hero-placeholder.webp 1600w',
        width: 1600,
        height: 1000,
        maxWidth: 1600,
        alt: 'Imagen de ejemplo con desenfoque de movimiento. Aquí irá la foto de un evento tomada por un fotógrafo local.',
        credit: { author: 'Nombre del fotógrafo' },
    },
    exposure: 'f/2.8 · 1/2000 s · ISO 400',
    showStats: false,
};
