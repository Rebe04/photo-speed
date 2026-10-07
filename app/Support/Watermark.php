<?php

namespace App\Support;

use Imagick;
use ImagickDraw;
use ImagickPixel;
use Intervention\Image\Interfaces\ImageInterface;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Marca de agua de las vistas previas (docs/BRAND.md §8).
 *
 * Se graba en la imagen y está hecha para que sea difícil de quitar con IA:
 *
 * - Cubre toda la foto con un mosaico diagonal del texto del evento y pone
 *   el logo grande sobre el centro, donde suele estar el competidor.
 * - Cada trazo es de dos tonos (relleno claro con borde oscuro), así se ve
 *   sobre el cielo y sobre la sombra, y no se aísla por brillo.
 * - El ángulo, el desfase de las filas y la posición del logo cambian en
 *   cada foto (según la semilla). Una marca idéntica en muchas fotos se
 *   puede estimar promediándolas y luego restar; una que varía, no.
 *
 * La semilla hace que la misma foto dé siempre la misma marca, para que
 * reprocesarla no cambie su vista previa.
 */
class Watermark
{
    /** Alto del texto del mosaico, en fracción del lado corto. */
    private const float TILE_FONT = 0.036;

    /** Opacidades: relleno claro y borde oscuro del mosaico y del logo. */
    private const float TILE_FILL = 0.34;

    private const float TILE_EDGE = 0.20;

    private const float LOGO_FILL = 0.62;

    private const float LOGO_EDGE = 0.40;

    private const float REC_DOT = 0.75;

    private const string FONT = 'brand/fonts/archivo-expanded-extrabold.ttf';

    private const string LOGO = 'brand/photospeed-logo-on-dark.svg';

    /** @var array{width: float, paths: list<string>, dot: array{float, float, float}}|null */
    private static ?array $logo = null;

    public static function apply(ImageInterface $image, string $text, int $seed): void
    {
        $native = $image->core()->native();

        if (! $native instanceof Imagick) {
            throw new RuntimeException('The watermark needs the Imagick driver.');
        }

        $random = new Randomizer(new Mt19937($seed));
        $width = $native->getImageWidth();
        $height = $native->getImageHeight();

        self::drawTiles($native, $width, $height, mb_strtoupper(trim($text)), $random);
        self::drawLogo($native, $width, $height, $random);
    }

    /**
     * Mosaico del texto en filas desfasadas sobre una retícula girada. El
     * texto se dibuja y se gira una sola vez y luego se estampa: dibujar y
     * girar el mosaico completo tarda segundos por foto.
     */
    private static function drawTiles(Imagick $image, int $width, int $height, string $text, Randomizer $random): void
    {
        $fontSize = max(12.0, min($width, $height) * self::TILE_FONT);
        $angle = $random->getFloat(20, 34);
        $tile = self::textTile($text, $fontSize, -$angle);

        $step = $tile['textWidth'] + $fontSize * 3;
        $rowHeight = $fontSize * 3.2;
        $offset = $random->getFloat(0, $step);
        $shift = $random->getFloat(0.3, 0.6) * $step;

        // Recorre la retícula en sus propios ejes (u a lo largo del texto, v
        // entre filas) y la lleva a la foto girándola alrededor del centro.
        $radians = deg2rad(-$angle);
        [$cos, $sin] = [cos($radians), sin($radians)];
        $reach = hypot($width, $height) / 2 + $step;
        $tileWidth = $tile['image']->getImageWidth();
        $tileHeight = $tile['image']->getImageHeight();

        for ($row = (int) floor(-$reach / $rowHeight); $row * $rowHeight <= $reach; $row++) {
            $v = $row * $rowHeight;
            // Cada fila arranca en otro punto, para que las columnas no se alineen.
            $start = fmod($offset + $row * $shift, $step) - $reach - $step;

            for ($u = $start; $u <= $reach; $u += $step) {
                $x = $width / 2 + $u * $cos - $v * $sin;
                $y = $height / 2 + $u * $sin + $v * $cos;

                if ($x < -$tileWidth / 2 || $x > $width + $tileWidth / 2 || $y < -$tileHeight / 2 || $y > $height + $tileHeight / 2) {
                    continue;
                }

                $image->compositeImage(
                    $tile['image'],
                    Imagick::COMPOSITE_OVER,
                    (int) round($x - $tileWidth / 2),
                    (int) round($y - $tileHeight / 2),
                );
            }
        }

        $tile['image']->clear();
    }

    /**
     * El texto del mosaico, de dos tonos y ya girado.
     *
     * @return array{image: Imagick, textWidth: float}
     */
    private static function textTile(string $label, float $fontSize, float $angle): array
    {
        $textDraw = static function (string $color) use ($fontSize): ImagickDraw {
            $draw = new ImagickDraw;
            $draw->setFont(resource_path(self::FONT));
            $draw->setFontSize($fontSize);
            $draw->setTextAntialias(true);
            $draw->setGravity(Imagick::GRAVITY_CENTER);
            $draw->setFillColor(new ImagickPixel($color));

            return $draw;
        };

        // Primero el borde oscuro, después el relleno claro encima.
        $edge = $textDraw('rgba(17, 17, 17, '.self::TILE_EDGE.')');
        $edge->setStrokeColor(new ImagickPixel('rgba(17, 17, 17, '.self::TILE_EDGE.')'));
        $edge->setStrokeWidth($fontSize * 0.1);
        $fill = $textDraw('rgba(245, 244, 241, '.self::TILE_FILL.')');

        $tile = new Imagick;
        $metrics = $tile->queryFontMetrics($fill, $label);
        $tile->newImage(
            (int) ceil($metrics['textWidth'] + $fontSize),
            (int) ceil($metrics['textHeight'] + $fontSize),
            new ImagickPixel('transparent'),
        );
        $tile->setImageFormat('png');

        $edge->annotation(0, 0, $label);
        $fill->annotation(0, 0, $label);
        $tile->drawImage($edge);
        $tile->drawImage($fill);

        $tile->rotateImage(new ImagickPixel('transparent'), $angle);

        return ['image' => $tile, 'textWidth' => $metrics['textWidth']];
    }

    /**
     * Logo grande, horizontal (las reglas de marca no permiten girarlo), cerca
     * del centro y movido un poco en cada foto.
     */
    private static function drawLogo(Imagick $image, int $width, int $height, Randomizer $random): void
    {
        $logo = self::logo();
        $logoWidth = min($width * 0.82, $height * 0.9);
        $scale = $logoWidth / $logo['width'];
        $logoHeight = 32 * $scale;

        $x = ($width - $logoWidth) / 2 + $random->getFloat(-0.04, 0.04) * $width;
        $y = ($height - $logoHeight) / 2 + $random->getFloat(-0.08, 0.08) * $height;

        $draw = new ImagickDraw;
        $draw->translate($x, $y);
        $draw->scale($scale, $scale);
        $draw->setFillRule(Imagick::FILLRULE_NONZERO);

        // Primero el borde oscuro, después el relleno claro encima.
        $draw->setStrokeColor(new ImagickPixel('rgba(17, 17, 17, '.self::LOGO_EDGE.')'));
        $draw->setStrokeWidth(1.6);
        $draw->setFillColor(new ImagickPixel('rgba(17, 17, 17, '.self::LOGO_EDGE.')'));
        self::logoShapes($draw, $logo);

        $draw->setStrokeOpacity(0);
        $draw->setFillColor(new ImagickPixel('rgba(245, 244, 241, '.self::LOGO_FILL.')'));
        self::logoPaths($draw, $logo['paths']);

        // El punto REC siempre es rojo (docs/BRAND.md §7).
        $draw->setFillColor(new ImagickPixel('rgba(255, 59, 48, '.self::REC_DOT.')'));
        [$cx, $cy, $r] = $logo['dot'];
        $draw->circle($cx, $cy, $cx + $r, $cy);

        $image->drawImage($draw);
    }

    /**
     * @param  array{width: float, paths: list<string>, dot: array{float, float, float}}  $logo
     */
    private static function logoShapes(ImagickDraw $draw, array $logo): void
    {
        self::logoPaths($draw, $logo['paths']);

        [$cx, $cy, $r] = $logo['dot'];
        $draw->circle($cx, $cy, $cx + $r, $cy);
    }

    /**
     * Dibuja los trazos del SVG del logo. Solo usa comandos absolutos M, L,
     * H, V, Q y Z (así los genera fontkit, docs/BRAND.md §7).
     *
     * @param  list<string>  $paths
     */
    private static function logoPaths(ImagickDraw $draw, array $paths): void
    {
        foreach ($paths as $path) {
            preg_match_all('/([MLHVQZ])([^MLHVQZ]*)/', $path, $commands, PREG_SET_ORDER);

            $draw->pathStart();

            foreach ($commands as [, $command, $arguments]) {
                $numbers = array_map('floatval', preg_split('/[\s,]+/', trim($arguments), flags: PREG_SPLIT_NO_EMPTY) ?: []);

                match ($command) {
                    'M' => self::eachPair($numbers, 2, function (array $n, int $i) use ($draw): void {
                        // Como en SVG, los pares que siguen a un M son líneas.
                        $i === 0 ? $draw->pathMoveToAbsolute($n[0], $n[1]) : $draw->pathLineToAbsolute($n[0], $n[1]);
                    }),
                    'L' => self::eachPair($numbers, 2, fn (array $n) => $draw->pathLineToAbsolute($n[0], $n[1])),
                    'H' => self::eachPair($numbers, 1, fn (array $n) => $draw->pathLineToHorizontalAbsolute($n[0])),
                    'V' => self::eachPair($numbers, 1, fn (array $n) => $draw->pathLineToVerticalAbsolute($n[0])),
                    'Q' => self::eachPair($numbers, 4, fn (array $n) => $draw->pathCurveToQuadraticBezierAbsolute($n[0], $n[1], $n[2], $n[3])),
                    'Z' => $draw->pathClose(),
                };
            }

            $draw->pathFinish();
        }
    }

    /**
     * @param  list<float>  $numbers
     * @param  int<1, max>  $size
     * @param  callable(list<float>, int): mixed  $callback
     */
    private static function eachPair(array $numbers, int $size, callable $callback): void
    {
        foreach (array_chunk($numbers, $size) as $index => $chunk) {
            $callback($chunk, $index);
        }
    }

    /**
     * Trazos y punto REC del logo, leídos del SVG de marca.
     *
     * @return array{width: float, paths: list<string>, dot: array{float, float, float}}
     */
    private static function logo(): array
    {
        if (self::$logo !== null) {
            return self::$logo;
        }

        $svg = (string) file_get_contents(public_path(self::LOGO));

        preg_match('/viewBox="0 0 ([\d.]+) [\d.]+"/', $svg, $viewBox);
        preg_match_all('/<path[^>]*\sd="([^"]+)"/', $svg, $paths);
        preg_match('/<circle[^>]*cx="([\d.]+)"[^>]*cy="([\d.]+)"[^>]*r="([\d.]+)"/', $svg, $dot);

        if ($viewBox === [] || $paths[1] === [] || $dot === []) {
            throw new RuntimeException('The brand logo SVG could not be read.');
        }

        return self::$logo = [
            'width' => (float) $viewBox[1],
            'paths' => $paths[1],
            'dot' => [(float) $dot[1], (float) $dot[2], (float) $dot[3]],
        ];
    }
}
