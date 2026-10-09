<?php

namespace App\Console\Commands;

use App\Actions\Faces\DeleteEventFaceData;
use App\Models\Event;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

#[Signature('faces:delete-expired')]
#[Description('Borra la colección de Rekognition y las caras de los eventos que cumplieron su plazo de retención')]
class DeleteExpiredFaceData extends Command
{
    /**
     * Los datos faciales de un evento se guardan
     * `photospeed.face_data_retention_days` días desde el fin de ventas o,
     * sin fin de ventas, desde el cierre de la subida (docs/ESPECIFICACION.md
     * §6, tarea 1.11d). También vuelve a los eventos cuyo borrado no terminó
     * (falta la confirmación de la colección) o que todavía tienen caras: un
     * job que las registró mientras se borraban. Se programa en
     * routes/console.php.
     */
    public function handle(DeleteEventFaceData $delete): int
    {
        $expiredAt = now()->subDays((int) config('photospeed.face_data_retention_days'));
        $deleted = 0;
        $failed = 0;

        Event::query()
            ->whereHas('rules', fn (Builder $rules) => $rules
                ->where('sales_end_at', '<=', $expiredAt)
                ->orWhere(fn (Builder $rules) => $rules->whereNull('sales_end_at')->where('upload_deadline', '<=', $expiredAt)))
            ->where(fn (Builder $query) => $query
                ->whereNull('face_collection_deleted_at')
                ->orWhereHas('photos.faceDetections'))
            ->lazyById()
            ->each(function (Event $event) use ($delete, &$deleted, &$failed): void {
                try {
                    $delete->handle($event);
                    $deleted++;
                } catch (Throwable $exception) {
                    // Un evento que falla no detiene a los demás; mañana se intenta de nuevo.
                    report($exception);
                    $failed++;
                }
            });

        $this->components->info("Se borraron los datos faciales de {$deleted} eventos.");

        if ($failed > 0) {
            $this->components->error("No se pudieron borrar los de {$failed} eventos.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
