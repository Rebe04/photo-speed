<?php

namespace Tests\Support;

use Imagick;
use ImagickDraw;
use ImagickPixel;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * JPEG de prueba con contenido distinto por semilla y, si se pide, con EXIF
 * de cámara. PHP no escribe EXIF, así que el segmento APP1 se arma a mano.
 */
class FakeJpeg
{
    /**
     * @param  array{make?: string, model?: string, orientation?: int, exposure?: array{int, int}, fnumber?: array{int, int}, iso?: int, takenAt?: string, subsec?: string, focal?: array{int, int}}  $exif
     */
    public static function make(int $width, int $height, int $seed = 1, array $exif = [], int $quality = 92): string
    {
        $random = new Randomizer(new Mt19937($seed));
        $color = fn (): string => sprintf('rgb(%d, %d, %d)', $random->getInt(0, 255), $random->getInt(0, 255), $random->getInt(0, 255));

        $image = new Imagick;
        $image->newImage($width, $height, new ImagickPixel($color()));

        $draw = new ImagickDraw;

        for ($i = 0; $i < 12; $i++) {
            $draw->setFillColor(new ImagickPixel($color()));
            $x = $random->getInt(0, $width);
            $y = $random->getInt(0, $height);
            $draw->rectangle($x, $y, $x + $random->getInt($width / 10, $width / 2), $y + $random->getInt($height / 10, $height / 2));
        }

        $image->drawImage($draw);
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality($quality);

        $jpeg = $image->getImageBlob();

        return $exif === [] ? $jpeg : substr($jpeg, 0, 2).self::app1($exif).substr($jpeg, 2);
    }

    /**
     * Un color plano: sirve para ver si una versión lleva marca de agua.
     */
    public static function flat(int $width, int $height, string $color = '#8E8C87'): string
    {
        $image = new Imagick;
        $image->newImage($width, $height, new ImagickPixel($color));
        $image->setImageFormat('jpeg');

        return $image->getImageBlob();
    }

    /**
     * @param  array<string, mixed>  $exif
     */
    private static function app1(array $exif): string
    {
        $ifd0 = array_filter([
            [0x010F, 2, $exif['make'] ?? null],
            [0x0110, 2, $exif['model'] ?? null],
            [0x0112, 3, $exif['orientation'] ?? null],
        ], fn (array $entry): bool => $entry[2] !== null);

        $sub = array_values(array_filter([
            [0x829A, 5, $exif['exposure'] ?? null],
            [0x829D, 5, $exif['fnumber'] ?? null],
            [0x8827, 3, $exif['iso'] ?? null],
            [0x9003, 2, $exif['takenAt'] ?? null],
            [0x920A, 5, $exif['focal'] ?? null],
            [0x9291, 2, $exif['subsec'] ?? null],
        ], fn (array $entry): bool => $entry[2] !== null));

        // IFD0 empieza en el byte 8 del TIFF; el IFD de EXIF va justo después.
        $ifd0[] = [0x8769, 4, 0];
        $ifd0 = array_values($ifd0);
        $ifd0Size = self::ifdSize($ifd0);
        $ifd0[count($ifd0) - 1][2] = 8 + $ifd0Size;

        $tiff = 'II'.pack('v', 42).pack('V', 8)
            .self::ifd($ifd0, 8)
            .self::ifd($sub, 8 + $ifd0Size);

        $payload = "Exif\0\0".$tiff;

        return "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
    }

    /**
     * @param  list<array{int, int, mixed}>  $entries
     */
    private static function ifdSize(array $entries): int
    {
        $data = 0;

        foreach ($entries as [, $type, $value]) {
            $length = strlen(self::value($type, $value));
            $data += $length > 4 ? $length + ($length % 2) : 0;
        }

        return 2 + 12 * count($entries) + 4 + $data;
    }

    /**
     * @param  list<array{int, int, mixed}>  $entries
     */
    private static function ifd(array $entries, int $offset): string
    {
        $dataOffset = $offset + 2 + 12 * count($entries) + 4;
        $directory = pack('v', count($entries));
        $data = '';

        foreach ($entries as [$tag, $type, $value]) {
            $bytes = self::value($type, $value);
            $count = match ($type) {
                2 => strlen($bytes),
                5 => 1,
                default => 1,
            };

            if (strlen($bytes) <= 4) {
                $field = str_pad($bytes, 4, "\0");
            } else {
                $field = pack('V', $dataOffset + strlen($data));
                $data .= $bytes.(strlen($bytes) % 2 ? "\0" : '');
            }

            $directory .= pack('vvV', $tag, $type, $count).$field;
        }

        return $directory.pack('V', 0).$data;
    }

    private static function value(int $type, mixed $value): string
    {
        return match ($type) {
            2 => $value."\0",
            3 => pack('v', $value),
            4 => pack('V', $value),
            5 => pack('VV', $value[0], $value[1]),
        };
    }
}
