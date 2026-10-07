<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Contenido de la página de inicio (provisional)
    |--------------------------------------------------------------------------
    |
    | Archivo JSON con las fotos del hero, «Así de rápido» e «Instantes». Es
    | provisional: lo reemplaza el gestor de contenidos. La ruta es relativa a
    | public/ o absoluta. En local, `php artisan demo:build` genera
    | public/demo/home.json con las fotos de la demo.
    |
    | Sin archivo, o con una sección incompleta, esa sección usa su respaldo
    | del repositorio: el hero queda como visor sobre grafito sin foto, «Así de
    | rápido» muestra solo los pasos e «Instantes» se oculta.
    |
    | Forma (la misma de las props de welcome.tsx; cada foto con src, srcSet,
    | width, height, alt y credit.author obligatorios):
    |
    |   {
    |     "hero": {"image": {...}, "exposure": "f/3.5 · 1/320 s", "focal": [0.5, 0.5], "caption": "..."},
    |     "how": {"image": {...}, "bib": "2381", "bibBox": [left, top, width, height]},
    |     "moments": [{...}, {...}]
    |   }
    |
    | `bibBox` ubica los corchetes sobre el dorsal, en fracciones de la foto.
    |
    */

    'home_content' => env('PHOTOSPEED_HOME_CONTENT'),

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
