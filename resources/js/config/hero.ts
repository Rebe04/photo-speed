/**
 * Configuración del hero de la página de inicio.
 *
 * - `photo`: una foto real de un fotógrafo local, con su crédito visible.
 *   Mientras no la tengamos, se usa un placeholder abstracto.
 * - `showStats`: muestra el contador de fotos y eventos (NumberRoll). Se deja
 *   apagado hasta que las cifras sean lo bastante grandes para sumar
 *   confianza; para activarlo, ponlo en true y pasa `stats` al hero.
 */
export const heroConfig = {
    photo: {
        src: '/brand/hero-placeholder.webp',
        alt: 'Imagen de ejemplo con desenfoque de movimiento. Aquí irá la foto de un evento tomada por un fotógrafo local.',
        credit: 'Nombre del fotógrafo',
    },
    showStats: false,
} as const;
