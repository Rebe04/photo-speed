<?php

namespace App\Jobs;

use App\Enums\PhotoStatus;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Support\EventPhoto;
use App\Support\Images;
use App\Support\Media;
use App\Support\PerceptualHash;
use App\Support\PhotoExif;
use App\Support\Watermark;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\DB;
use Imagick;
use ImagickException;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;

/**
 * Primer paso del pipeline de una foto confirmada (docs/ESPECIFICACION.md §5):
 * lee el EXIF, calcula el phash, descarta la foto si ya estaba subida y
 * genera el thumb, las vistas previas con marca de agua y la versión para
 * leer dorsales. La deja en `processed` y encola DetectBibsJob.
 *
 * Es idempotente: solo toma fotos en `uploaded` y escribe siempre en las
 * mismas rutas, así que un reintento sobrescribe lo que haya quedado a medias.
 * Si falla la infraestructura después de los reintentos, la foto se queda en
 * `uploaded` (es válida) y `photos:requeue-stuck` la vuelve a encolar.
 */
#[DeleteWhenMissingModels]
class ProcessPhotoJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Distancia máxima entre phash para considerar dos fotos la misma imagen.
     * Solo cuenta si además se tomaron en el mismo instante (ver isDuplicate()).
     */
    public const int DUPLICATE_DISTANCE = 2;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** Menos que `retry_after` de Redis (90 s), para que otro worker no la tome a medias. */
    public int $timeout = 60;

    /** Un job por foto: `photos:requeue-stuck` no le suma otro mientras espera turno. */
    public int $uniqueFor = 3600;

    public function __construct(public Photo $photo)
    {
        $this->onQueue('images');
    }

    public function uniqueId(): string
    {
        return (string) $this->photo->id;
    }

    public function handle(): void
    {
        $photo = $this->photo->fresh(['event.rules']);

        if ($photo === null || $photo->status !== PhotoStatus::Uploaded) {
            return;
        }

        $disk = Media::disk();
        $local = $this->download($disk, $photo->original_path);

        try {
            $this->process($photo, $disk, $local);
        } finally {
            @unlink($local);
        }
    }

    private function process(Photo $photo, Filesystem $disk, string $local): void
    {
        $info = @getimagesize($local);
        $original = $info !== false && $info[2] === IMAGETYPE_JPEG ? $this->decode($local, $info[0], $info[1]) : null;

        if ($original === null) {
            // No es un JPEG legible: no le cuesta una foto al fotógrafo. El
            // original se conserva para revisar qué llegó.
            $this->release($photo, PhotoStatus::Failed);

            return;
        }

        $exif = PhotoExif::read($local);
        // Medidas del original, giradas según el EXIF como la imagen decodificada.
        [$width, $height] = ($original->width() > $original->height()) === ($info[0] > $info[1])
            ? [$info[0], $info[1]]
            : [$info[1], $info[0]];

        $photo->exif = $exif;
        $photo->taken_at = $exif['takenAt'] !== null ? CarbonImmutable::parse($exif['takenAt'], config('app.timezone')) : null;
        $photo->width = $width;
        $photo->height = $height;
        $photo->phash = PerceptualHash::of($original->core()->native());

        if (! $this->claim($photo)) {
            $disk->delete($photo->original_path);

            return;
        }

        $base = EventPhoto::derivativeBase($photo->original_path);
        $public = ['visibility' => 'public', 'CacheControl' => 'public, max-age=31536000, immutable'];

        // Thumb sin marca de agua: lo ve el fotógrafo al revisar sus fotos.
        $thumb = $this->scaleShortSide(clone $original, EventPhoto::THUMB_SIZE);
        $thumb->sharpen(3);
        $disk->put(EventPhoto::thumbPath($base), $this->webp($thumb, Images::QUALITY_SMALL), $public);

        // La marca se graba una vez en la vista previa mayor y las demás
        // salen de ella, así todas llevan la misma.
        $sizes = EventPhoto::previewSizesFor(max($original->width(), $original->height()));
        $preview = $this->scaleLongSide(clone $original, max($sizes));
        $preview->sharpen(3);
        Watermark::apply($preview, $photo->event->rules?->watermark() ?? (string) config('app.name'), $photo->id);

        foreach (array_reverse($sizes) as $size) {
            $variant = $this->scaleLongSide(clone $preview, $size);
            $disk->put(
                EventPhoto::previewPath($base, $size),
                $this->webp($variant, $size >= 1080 ? Images::QUALITY_LARGE : Images::QUALITY_SMALL),
                $public,
            );
        }

        // Para leer dorsales (1.10): sin marca de agua, privada y sin el original de alta resolución.
        $ocr = $this->scaleLongSide(clone $original, EventPhoto::OCR_SIZE);
        $disk->put(
            EventPhoto::ocrPath($photo->original_path),
            (string) $ocr->encode(new JpegEncoder(quality: 85, strip: true)),
            ['visibility' => 'private'],
        );

        $photo->forceFill([
            'thumb_path' => EventPhoto::thumbPath($base),
            'preview_path' => $base,
            'ocr_path' => EventPhoto::ocrPath($photo->original_path),
            'status' => PhotoStatus::Processed,
        ])->save();

        DetectBibsJob::dispatch($photo);
    }

    /**
     * Guarda el phash y los datos de la foto, o la descarta si es un
     * duplicado. Con la inscripción bloqueada: si dos copias se procesan a la
     * vez, la segunda ve el phash de la primera.
     *
     * @return bool false si la foto quedó descartada como duplicada.
     */
    private function claim(Photo $photo): bool
    {
        return DB::transaction(function () use ($photo): bool {
            $enrollment = $this->lockEnrollment($photo);

            if ($this->isDuplicate($photo)) {
                $photo->status = PhotoStatus::Duplicate;
                $photo->save();
                $this->releaseQuota($enrollment);

                return false;
            }

            $photo->save();

            return true;
        });
    }

    /**
     * La misma foto ya subida por este fotógrafo en el evento: se ve igual
     * (phash casi idéntico) y se tomó en el mismo instante, con fracciones de
     * segundo. Una ráfaga se parece mucho pero cada cuadro tiene su instante,
     * así que no se descarta.
     */
    private function isDuplicate(Photo $photo): bool
    {
        $subsec = $photo->exif['subsec'] ?? null;

        return Photo::query()
            ->where('event_id', $photo->event_id)
            ->where('photographer_id', $photo->photographer_id)
            ->whereKeyNot($photo->id)
            ->whereNotNull('phash')
            ->whereNotIn('status', [PhotoStatus::Duplicate, PhotoStatus::Failed])
            ->when(
                $photo->taken_at === null,
                fn ($query) => $query->whereNull('taken_at'),
                fn ($query) => $query->where('taken_at', $photo->taken_at),
            )
            ->get(['id', 'phash', 'exif'])
            ->contains(fn (Photo $other): bool => ($other->exif['subsec'] ?? null) === $subsec
                && PerceptualHash::distance((string) $other->phash, (string) $photo->phash) <= self::DUPLICATE_DISTANCE);
    }

    private function release(Photo $photo, PhotoStatus $status): void
    {
        DB::transaction(function () use ($photo, $status): void {
            $enrollment = $this->lockEnrollment($photo);
            $photo->status = $status;
            $photo->save();
            $this->releaseQuota($enrollment);
        });
    }

    private function lockEnrollment(Photo $photo): ?EventPhotographer
    {
        return EventPhotographer::query()
            ->where('event_id', $photo->event_id)
            ->where('user_id', $photo->photographer_id)
            ->lockForUpdate()
            ->first();
    }

    private function releaseQuota(?EventPhotographer $enrollment): void
    {
        if ($enrollment !== null && $enrollment->photos_count > 0) {
            $enrollment->decrement('photos_count');
        }
    }

    /**
     * Copia el original a un archivo temporal: el EXIF se lee de un archivo
     * y así no se carga entero en memoria.
     */
    private function download(Filesystem $disk, string $path): string
    {
        $stream = $disk->readStream($path);

        if ($stream === null) {
            throw new RuntimeException("The original {$path} could not be read.");
        }

        $local = (string) tempnam(sys_get_temp_dir(), 'photo-');
        $target = fopen($local, 'wb');

        if ($target === false) {
            throw new RuntimeException('The temporary file could not be opened.');
        }

        stream_copy_to_stream($stream, $target);
        fclose($target);
        fclose($stream);

        return $local;
    }

    /**
     * Decodifica solo como JPEG (nunca deja que ImageMagick adivine el
     * formato) y a escala reducida: libjpeg entrega directamente una versión
     * de 1/2, 1/4 u 1/8 que alcanza para la versión de dorsales, en vez de
     * los cientos de MB que ocupa un original de 45 MP.
     */
    private function decode(string $local, int $width, int $height): ?ImageInterface
    {
        try {
            $native = new Imagick;
            $scale = EventPhoto::OCR_SIZE / max($width, $height);

            // Sin la pista, libjpeg también agrandaría las fotos pequeñas.
            if ($scale < 1) {
                $native->setOption('jpeg:size', ((int) ceil($width * $scale)).'x'.((int) ceil($height * $scale)));
            }

            $native->readImage('jpeg:'.$local);
        } catch (ImagickException) {
            return null;
        }

        return Images::manager()->decode($native);
    }

    private function scaleLongSide(ImageInterface $image, int $size): ImageInterface
    {
        return $image->width() >= $image->height()
            ? $image->scaleDown(width: $size)
            : $image->scaleDown(height: $size);
    }

    private function scaleShortSide(ImageInterface $image, int $size): ImageInterface
    {
        return $image->width() <= $image->height()
            ? $image->scaleDown(width: $size)
            : $image->scaleDown(height: $size);
    }

    private function webp(ImageInterface $image, int $quality): string
    {
        Images::stripMetadataKeepingProfile($image);

        return (string) $image->encode(new WebpEncoder(quality: $quality, strip: false));
    }
}
