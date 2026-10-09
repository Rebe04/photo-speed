<?php

namespace App\Jobs;

use App\Actions\Faces\IdentifyBibsByFace;
use App\Models\Event;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Identificación por cara y dorsal de un evento (docs/ESPECIFICACION.md
 * §5.1, tarea 1.11c). El dorsal de una persona depende de todas sus fotos,
 * así que corre sobre el evento completo, no foto por foto.
 *
 * Se pide con request() cada vez que una foto termina de registrar sus caras
 * o el organizador o el admin cambian un dorsal (1.11). Espera unos minutos
 * para juntar muchas fotos en una sola vuelta: mientras espera no se le suma
 * otra, y lo que llegue mientras corre deja encolada la siguiente. Si el job
 * se pierde, `photos:requeue-stuck` lo vuelve a encolar.
 */
#[DeleteWhenMissingModels]
class IdentifyBibsByFaceJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Segundos que espera para juntar las fotos que van llegando. */
    public const int DELAY_SECONDS = 120;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** Menos que `retry_after` de Redis (90 s), para que otro worker no la tome a medias. */
    public int $timeout = 60;

    /**
     * Si el job se pierde mientras espera, el candado se suelta solo antes
     * de que `photos:requeue-stuck` lo busque.
     */
    public int $uniqueFor = 900;

    public function __construct(public Event $event)
    {
        // En la cola de imágenes: sus workers tienen la memoria para cargar
        // un evento grande.
        $this->onQueue('images');
        $this->delay(self::DELAY_SECONDS);
    }

    /**
     * Pedir una vuelta para el evento. Queda anotado cuándo se pidió, para
     * rescatarla si el job se pierde. Un evento con los datos faciales
     * borrados (1.11d) no la pide.
     */
    public static function request(int $eventId): void
    {
        $event = Event::query()->find($eventId);

        if ($event === null || $event->facesDeleted()) {
            return;
        }

        Event::query()->whereKey($eventId)->toBase()->update(['bibs_identification_requested_at' => now()]);

        self::dispatch($event);
    }

    public function uniqueId(): string
    {
        return (string) $this->event->id;
    }

    public function handle(IdentifyBibsByFace $identify): void
    {
        // Un evento grande no alcanza a escribirse en una vuelta: sigue en la próxima.
        if (! $identify->handle($this->event)) {
            self::request($this->event->id);
        }
    }
}
