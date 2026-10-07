<?php

namespace App\Support\Demo;

use Illuminate\Support\Facades\File;

/**
 * Catálogo curado de la demo (/styleguide, solo en local).
 *
 * Aquí viven las decisiones: qué foto va en cada sección, sus dorsales, su
 * punto focal y sus recortes. Las imágenes no se versionan: `php artisan
 * demo:build` lee los originales de public/demo/originales y escribe los
 * derivados y public/demo/manifest.json, que es lo que consumen las páginas.
 */
class DemoCatalog
{
    /**
     * Recuadro del dorsal en el recorte «bib» de la foto de «Así de rápido»,
     * en fracciones: [izquierda, arriba, ancho, alto].
     *
     * @var list<float>
     */
    public const array HOW_BIB_BOX = [0.37, 0.71, 0.25, 0.21];

    public const PHOTOGRAPHER = 'Esteban Benítez';

    public const MANIFEST_PATH = 'demo/manifest.json';

    /** Contenido provisional del inicio real, generado por demo:build. */
    public const HOME_CONTENT_PATH = 'demo/home.json';

    /** Anchos de los derivados con marca de agua (galería, resultados y vista ampliada). */
    public const PREVIEW_WIDTHS = [360, 540, 720, 1080, 1440];

    /** Anchos de los derivados limpios (hero, portada e «Instantes»). */
    public const CLEAN_WIDTHS = [360, 540, 720, 1080, 1440, 2000];

    /** Anchos de los recortes («Cómo funciona», detalle). */
    public const CROP_WIDTHS = [360, 540, 720];

    /** Asignación de fotos a secciones (aprobada por el fotógrafo). */
    public const SECTIONS = [
        'hero' => 'mmm-08',
        'cover' => 'mmm-04',
        'how' => 'mmm-14',
        'moments' => ['mmm-07', 'mmm-09', 'mmm-05', 'mmm-12', 'mmm-03', 'mmm-15'],
    ];

    /**
     * Recuadro del dorsal de la foto de «Así de rápido» en la foto entera,
     * como lo guarda DetectBibsJob (proporciones de 0 a 1). Sale de
     * HOW_BIB_BOX y del recorte «bib».
     *
     * @return array{left: float, top: float, width: float, height: float}
     */
    public static function howBibBoxInPhoto(): array
    {
        // Recorte en % del original: [arriba, derecha, abajo, izquierda].
        [$top, $right, $bottom, $left] = self::photos()[self::SECTIONS['how']]['crops']['bib'] ?? [0, 0, 0, 0];
        $cropWidth = (100 - $left - $right) / 100;
        $cropHeight = (100 - $top - $bottom) / 100;
        [$boxLeft, $boxTop, $boxWidth, $boxHeight] = self::HOW_BIB_BOX;

        return [
            'left' => round($left / 100 + $boxLeft * $cropWidth, 4),
            'top' => round($top / 100 + $boxTop * $cropHeight, 4),
            'width' => round($boxWidth * $cropWidth, 4),
            'height' => round($boxHeight * $cropHeight, 4),
        ];
    }

    /** Dorsales con ráfaga, para la búsqueda de ejemplo. */
    public const DEMO_BIBS = ['612', '1534'];

    /**
     * Fotos de Esteban Benítez en la Media Maratón del Meta (4 de octubre de 2026).
     *
     * focal: punto focal [x, y] en fracción del ancho y el alto.
     * crops: recortes con nombre, [arriba, derecha, abajo, izquierda] en % del original.
     * clean: true si la foto también se usa sin marca de agua en piezas de marca.
     *
     * @return array<string, array{file: string, bibs: list<string>, focal: array{float, float}, alt: string, clean?: bool, crops?: array<string, array{int, int, int, int}>}>
     */
    public static function photos(): array
    {
        $burst612 = 'Dos corredoras del 21K con ropa rosada; a la izquierda, el dorsal 612';
        $companion = 'Corredora del 21K con mangas rosadas sonriendo';
        $runner1534 = 'Corredora del 10K con visera blanca y el pulgar arriba';

        return [
            'mmm-01' => ['file' => 'mmm-01.jpg', 'bibs' => [], 'focal' => [0.55, 0.45], 'alt' => 'Corredora con los brazos en alto y el celular en la mano'],
            'mmm-02' => ['file' => 'mmm-02.jpg', 'bibs' => ['3427'], 'focal' => [0.62, 0.42], 'alt' => 'Corredora del 10K haciendo la V de la victoria'],
            'mmm-03' => ['file' => 'mmm-03.jpg', 'bibs' => ['3441'], 'focal' => [0.47, 0.30], 'alt' => 'Corredora sonriendo con la cordillera de fondo', 'clean' => true],
            'mmm-04' => ['file' => 'mmm-04.jpg', 'bibs' => ['617', '575'], 'focal' => [0.51, 0.47], 'alt' => 'Corredor del 21K al frente del pelotón en la avenida arborizada', 'clean' => true],
            'mmm-05' => ['file' => 'mmm-05.jpg', 'bibs' => ['688'], 'focal' => [0.58, 0.52], 'alt' => 'Corredora del 21K concentrada en el recorrido', 'clean' => true],
            'mmm-06' => ['file' => 'mmm-06.jpg', 'bibs' => [], 'focal' => [0.52, 0.40], 'alt' => 'Corredora saludando con la mano en alto'],
            'mmm-07' => ['file' => 'mmm-07.jpg', 'bibs' => ['3434'], 'focal' => [0.49, 0.48], 'alt' => 'Corredor con los dos brazos arriba en la avenida', 'clean' => true],
            'mmm-08' => ['file' => 'mmm-08.jpg', 'bibs' => ['1917'], 'focal' => [0.46, 0.55], 'alt' => 'Corredor con prótesis de pierna levantando el puño a media zancada', 'clean' => true],
            'mmm-09' => ['file' => 'mmm-09.jpg', 'bibs' => ['1044'], 'focal' => [0.48, 0.50], 'alt' => 'Corredor sonriendo con los dos índices arriba y los pies en el aire', 'clean' => true],
            'mmm-10' => ['file' => 'mmm-10.jpg', 'bibs' => ['3416'], 'focal' => [0.45, 0.40], 'alt' => 'Corredora con trenza haciendo la V'],
            'mmm-11' => ['file' => 'mmm-11.jpg', 'bibs' => ['2089'], 'focal' => [0.42, 0.45], 'alt' => 'Corredor señalándose la sien con gafas de espejo'],
            'mmm-12' => ['file' => 'mmm-12.jpg', 'bibs' => ['1016', '3302'], 'focal' => [0.50, 0.40], 'alt' => 'Dos corredores abrazados con el pulgar arriba', 'clean' => true],
            'mmm-13' => ['file' => 'mmm-13.jpg', 'bibs' => ['2028', '2041'], 'focal' => [0.52, 0.40], 'alt' => 'Corredora con trenzas y brillantina sonriendo'],
            'mmm-14' => ['file' => 'mmm-14.jpg', 'bibs' => ['2381'], 'focal' => [0.53, 0.38], 'alt' => 'Corredor con el pulgar arriba y el dorsal 2381 bien visible', 'clean' => true, 'crops' => ['bib' => [12, 15, 48, 25]]],
            'mmm-15' => ['file' => 'mmm-15.jpg', 'bibs' => ['2160'], 'focal' => [0.50, 0.45], 'alt' => 'Medias con aves del llano y zapatillas de colores a media zancada', 'crops' => ['detail' => [80, 22, 0, 22]]],
            'mmm-612-a' => ['file' => 'Est-DSC05705.jpg', 'bibs' => ['612'], 'focal' => [0.45, 0.45], 'alt' => $burst612],
            'mmm-612-b' => ['file' => 'Est-DSC05706.jpg', 'bibs' => ['612'], 'focal' => [0.45, 0.45], 'alt' => $burst612],
            'mmm-612-c' => ['file' => 'Est-DSC05707.jpg', 'bibs' => ['612'], 'focal' => [0.45, 0.45], 'alt' => $burst612],
            'mmm-612-d' => ['file' => 'Est-DSC05708.jpg', 'bibs' => ['612'], 'focal' => [0.45, 0.45], 'alt' => $burst612],
            'mmm-612-e' => ['file' => 'Est-DSC05709.jpg', 'bibs' => ['612'], 'focal' => [0.45, 0.45], 'alt' => $burst612],
            'mmm-612-f' => ['file' => 'Est-DSC05710.jpg', 'bibs' => ['612'], 'focal' => [0.55, 0.40], 'alt' => 'Corredora del 21K con el dorsal 612 sonriendo'],
            'mmm-21k-a' => ['file' => 'Est-DSC05712.jpg', 'bibs' => [], 'focal' => [0.45, 0.40], 'alt' => $companion],
            'mmm-21k-b' => ['file' => 'Est-DSC05714.jpg', 'bibs' => [], 'focal' => [0.48, 0.40], 'alt' => $companion],
            'mmm-21k-c' => ['file' => 'Est-DSC05715.jpg', 'bibs' => [], 'focal' => [0.50, 0.40], 'alt' => $companion],
            'mmm-21k-d' => ['file' => 'Est-DSC05716.jpg', 'bibs' => [], 'focal' => [0.52, 0.40], 'alt' => $companion],
            'mmm-21k-e' => ['file' => 'Est-DSC05717.jpg', 'bibs' => [], 'focal' => [0.48, 0.40], 'alt' => $companion],
            'mmm-1534-a' => ['file' => 'Est-DSC07044.jpg', 'bibs' => ['1534'], 'focal' => [0.55, 0.40], 'alt' => $runner1534],
            'mmm-1534-b' => ['file' => 'Est-DSC07045.jpg', 'bibs' => ['1534'], 'focal' => [0.50, 0.40], 'alt' => $runner1534],
            'mmm-1534-c' => ['file' => 'Est-DSC07046.jpg', 'bibs' => ['1534'], 'focal' => [0.50, 0.40], 'alt' => $runner1534],
            'mmm-1534-d' => ['file' => 'Est-DSC07047.jpg', 'bibs' => ['1534'], 'focal' => [0.50, 0.40], 'alt' => $runner1534],
            'mmm-1534-e' => ['file' => 'Est-DSC07048.jpg', 'bibs' => ['1534'], 'focal' => [0.55, 0.40], 'alt' => $runner1534],
            'mmm-1534-f' => ['file' => 'Est-DSC07049.jpg', 'bibs' => ['1534'], 'focal' => [0.50, 0.40], 'alt' => $runner1534],
        ];
    }

    /**
     * Fotos de Unsplash. Se enlazan directamente (hotlinking), como piden sus
     * condiciones de uso; demo:build solo guarda sus metadatos y registra la descarga.
     *
     * @return array<string, array{sport: string, alt: string}>
     */
    public static function stock(): array
    {
        return [
            'L0q7im5B9cQ' => ['sport' => 'Ciclismo', 'alt' => 'Ciclista de ruta nítido sobre un fondo barrido por el movimiento'],
            '_IEUzefgku0' => ['sport' => 'Patinaje', 'alt' => 'Patinador de velocidad con traje de competencia a media zancada'],
            'r-krWscXjvQ' => ['sport' => 'Fútbol', 'alt' => 'Futbolista rematando el balón en el aire en una cancha amateur'],
            'q4tScOAuIm8' => ['sport' => 'Natación', 'alt' => 'Nadador de estilo libre en plena brazada, con el agua salpicando'],
            'XcvocqxlQ-A' => ['sport' => 'Triatlón', 'alt' => 'Triatletas nadando en aguas abiertas, vistos desde arriba'],
        ];
    }

    /**
     * El evento real de la demo. Los precios son valores de ejemplo.
     *
     * @return array<string, mixed>
     */
    public static function mainEvent(): array
    {
        return [
            'slug' => 'media-maraton-del-meta-2026',
            'name' => 'Media Maratón del Meta',
            'sport' => 'Running',
            'date' => '2026-10-04',
            'city' => 'Villavicencio, Meta',
            'distances' => ['21K', '10K'],
            'photographers' => [self::PHOTOGRAPHER],
            'bibRange' => [1, 3500],
            'photoPrice' => 12000,
            'packagePrice' => 45000,
            'faceSearchEnabled' => true,
        ];
    }

    /**
     * Eventos de otros deportes: nombres ficticios con fotos de stock.
     *
     * @return list<array{slug: string, name: string, sport: string, date: string, city: string, photoCount: int, stock: string}>
     */
    public static function otherEvents(): array
    {
        return [
            ['slug' => 'clasica-ciclistica-del-llano', 'name' => 'Clásica Ciclística del Llano', 'sport' => 'Ciclismo', 'date' => '2026-09-27', 'city' => 'Villavicencio, Meta', 'photoCount' => 1240, 'stock' => 'L0q7im5B9cQ'],
            ['slug' => 'liga-futbol-8-interbarrios', 'name' => 'Liga de Fútbol 8 Interbarrios · Fecha 12', 'sport' => 'Fútbol', 'date' => '2026-09-26', 'city' => 'Bogotá', 'photoCount' => 386, 'stock' => 'r-krWscXjvQ'],
            ['slug' => 'copa-abierta-natacion-orinoquia', 'name' => 'Copa Abierta de Natación Orinoquía', 'sport' => 'Natación', 'date' => '2026-09-20', 'city' => 'Yopal, Casanare', 'photoCount' => 912, 'stock' => 'q4tScOAuIm8'],
            ['slug' => 'gran-premio-patinaje-de-carreras', 'name' => 'Gran Premio de Patinaje de Carreras', 'sport' => 'Patinaje', 'date' => '2026-09-13', 'city' => 'Cali, Valle del Cauca', 'photoCount' => 1718, 'stock' => '_IEUzefgku0'],
            ['slug' => 'triatlon-sprint-sochagota', 'name' => 'Triatlón Sprint Sochagota', 'sport' => 'Triatlón', 'date' => '2026-08-30', 'city' => 'Paipa, Boyacá', 'photoCount' => 654, 'stock' => 'XcvocqxlQ-A'],
        ];
    }

    /**
     * El manifiesto generado por demo:build, o null si todavía no se generó.
     *
     * @return array{photos: array<string, array<string, mixed>>, stock: array<string, array<string, mixed>>}|null
     */
    public static function manifest(): ?array
    {
        $path = public_path(self::MANIFEST_PATH);

        if (! File::exists($path)) {
            return null;
        }

        /** @var array{photos: array<string, array<string, mixed>>, stock: array<string, array<string, mixed>>} $manifest */
        $manifest = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        return $manifest;
    }
}
