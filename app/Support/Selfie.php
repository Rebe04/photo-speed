<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Encoders\JpegEncoder;
use Throwable;

/**
 * El selfie que sube el titular (docs/ESPECIFICACION.md §6): «borrar mis
 * datos» (1.11d) y la búsqueda (1.12b). No se guarda: se lee en memoria, se
 * reduce para Rekognition y se descarta. El archivo temporal de la subida lo
 * borra PHP al terminar el request.
 */
class Selfie
{
    /** Lado largo: como la versión para OCR de las fotos del evento. */
    public const int SIZE = EventPhoto::OCR_SIZE;

    /** Peso máximo de la subida, en KB: una foto del celular sin reducir. */
    public const int MAX_KB = 20 * 1024;

    /**
     * Reglas de validación del archivo: una imagen del carrete o de la cámara.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KB];
    }

    /**
     * Los bytes que se le mandan a Rekognition: JPEG, derecho según el EXIF
     * y sin metadatos, por debajo de su límite de 5 MB.
     */
    public static function bytes(UploadedFile $file): string
    {
        try {
            $image = Images::manager()->decodePath($file->getRealPath());
        } catch (Throwable) {
            throw ValidationException::withMessages(['selfie' => __('We could not read the photo. Try another one.')]);
        }

        $image->scaleDown(self::SIZE, self::SIZE);

        return (string) $image->encode(new JpegEncoder(quality: 85, strip: true));
    }
}
