<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Hero de la página de inicio
    |--------------------------------------------------------------------------
    |
    | Foto del visor del inicio. Sin `src` (o sin `alt` o sin `credit`), el
    | hero muestra el respaldo que vive en el repositorio: el visor sobre
    | grafito, sin foto. El crédito es obligatorio porque siempre se muestra
    | (docs/BRAND.md §8).
    |
    | `src` y `srcset` pueden ser rutas de /public o URLs absolutas (Spaces).
    | `width` y `height` son los del original: dan la proporción.
    | `exposure` es la línea del visor: «f/3.5 · 1/320 s · ISO 500 · 85 mm».
    | `focal` es el punto focal [x, y] en fracción del ancho y el alto.
    |
    */

    'hero' => [
        'src' => env('PHOTOSPEED_HERO_SRC'),
        'srcset' => env('PHOTOSPEED_HERO_SRCSET'),
        'width' => (int) env('PHOTOSPEED_HERO_WIDTH', 1600),
        'height' => (int) env('PHOTOSPEED_HERO_HEIGHT', 2400),
        'alt' => env('PHOTOSPEED_HERO_ALT'),
        'credit' => env('PHOTOSPEED_HERO_CREDIT'),
        'exposure' => env('PHOTOSPEED_HERO_EXPOSURE'),
        'caption' => env('PHOTOSPEED_HERO_CAPTION'),
        'focal' => [0.5, 0.5],
    ],

    /*
    |--------------------------------------------------------------------------
    | Contador del inicio
    |--------------------------------------------------------------------------
    |
    | Muestra en el hero las fotos publicadas y los eventos (NumberRoll). Se
    | deja apagado hasta que las cifras sean lo bastante grandes para sumar
    | confianza. Aunque esté encendido, no se muestra mientras las cifras
    | estén en cero.
    |
    */

    'show_home_stats' => (bool) env('PHOTOSPEED_SHOW_HOME_STATS', false),

];
