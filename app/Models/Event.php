<?php

namespace App\Models;

use App\Enums\CoverStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PhotoStatus;
use App\Enums\SalesOpening;
use App\Enums\SponsorPackageStatus;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Evento deportivo de un organizador (docs/ESPECIFICACION.md §4.1). El
 * slug lo calcula GenerateEventSlug y queda fijo al publicar.
 *
 * @property int $id
 * @property int $organizer_id
 * @property string $name
 * @property string $slug
 * @property int $sport_id
 * @property CarbonImmutable $event_date
 * @property string|null $start_time HH:MM:SS, hora de Colombia
 * @property string $city
 * @property string $venue
 * @property string|null $cover_path
 * @property int|null $cover_width
 * @property int|null $cover_height
 * @property string|null $cover_credit
 * @property CoverStatus|null $cover_status
 * @property string|null $cover_upload_path
 * @property EventStatus $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $cancelled_at cuándo lo canceló el superadmin (1.41)
 * @property int|null $cancelled_by
 * @property string|null $cancellation_reason
 * @property bool $has_minors
 * @property bool $uses_bibs si se leen dorsales; sin ellos se busca por selfie (1.23)
 * @property bool $sponsored el organizador paga por adelantado y los competidores descargan gratis (§3.6, 1.28)
 * @property CarbonImmutable|null $bibs_identification_requested_at cuándo se pidió la identificación por cara (1.11c)
 * @property CarbonImmutable|null $bibs_identified_at cuándo empezó la última que terminó
 * @property CarbonImmutable|null $faces_deleted_at cuándo empezó el borrado de sus datos faciales (1.11d)
 * @property CarbonImmutable|null $face_collection_deleted_at cuándo se confirmó el borrado de su colección
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $organizer
 * @property-read Sport $sport
 * @property-read EventRule|null $rules
 * @property-read Collection<int, EventPhotographer> $enrollments
 * @property-read Collection<int, Photo> $photos
 * @property-read Collection<int, FacePerson> $facePeople
 * @property-read Collection<int, SponsorPackage> $sponsorPackages
 */
#[Fillable(['name', 'sport_id', 'event_date', 'start_time', 'city', 'venue', 'cover_credit', 'has_minors', 'uses_bibs'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'has_minors' => false,
        'uses_bibs' => true,
        'sponsored' => false,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /**
     * El superadmin que lo canceló (1.41).
     *
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return BelongsTo<Sport, $this>
     */
    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    /**
     * @return HasOne<EventRule, $this>
     */
    public function rules(): HasOne
    {
        return $this->hasOne(EventRule::class);
    }

    /**
     * Fecha y hora de inicio, en hora de Colombia. Null si falta la hora.
     */
    public function startsAt(): ?CarbonImmutable
    {
        return $this->start_time === null
            ? null
            : $this->event_date->setTimeFromTimeString($this->start_time);
    }

    /**
     * Si el evento tiene preventa del paquete: el organizador le puso precio
     * (§3.1). Cuándo abre no lo elige él (1.15c); cuándo cierra, sí (1.21).
     */
    public function hasPresale(): bool
    {
        return $this->rules?->presale_package_price !== null;
    }

    /**
     * Cierre de la preventa (§3.1, 1.21): la hora que fijó el organizador o,
     * si no fijó ninguna, el cierre de la subida (1.15c). Nunca después de la
     * subida, aunque la fecha límite se haya movido antes de esa hora. Null
     * sin preventa.
     */
    public function presaleEndsAt(): ?CarbonImmutable
    {
        if (! $this->hasPresale()) {
            return null;
        }

        // Con apertura programada o manual (1.33), la preventa es lo que se
        // vende antes de abrir: termina al abrir las ventas, aunque sea
        // después del cierre de la subida. Null: manual, todavía sin abrir.
        if ($this->salesOpening() !== SalesOpening::Immediate) {
            return $this->rules?->sales_start_at;
        }

        $uploadClosesAt = $this->uploadClosesAt();
        $endsAt = $this->rules?->presale_ends_at;

        return $endsAt !== null && ($uploadClosesAt === null || $endsAt->lessThan($uploadClosesAt))
            ? $endsAt
            : $uploadClosesAt;
    }

    /**
     * La preventa abre sola con la primera foto lista del evento y cierra a
     * la hora que fijó el organizador o con la subida (§3.1, 1.15c, 1.21).
     * Como un paquete solo se vende a quien ya tiene fotos (§3.3), nadie la
     * compra sin fotos.
     */
    public function isPresaleOpen(?CarbonImmutable $at = null): bool
    {
        $at ??= now();
        $endsAt = $this->presaleEndsAt();

        // En el evento patrocinado el paquete es gratis: no hay preventa (§3.6).
        // Sin cierre solo queda la apertura manual sin abrir (1.33): sigue abierta.
        return $this->hasPresale()
            && ! $this->isDraft()
            && ! $this->sponsored
            && ($endsAt === null || $at->lessThan($endsAt))
            && $this->photos()->where('status', PhotoStatus::Ready)->exists();
    }

    /**
     * Precio del paquete en un momento dado: el de preventa mientras esté
     * abierta y, si no, el normal. Lo usa el carrito (tarea 1.13). Null
     * mientras el evento no tenga reglas.
     */
    public function packagePriceAt(?CarbonImmutable $at = null): ?int
    {
        if ($this->rules === null) {
            return null;
        }

        // En el evento patrocinado el paquete es gratis (§3.6).
        if ($this->sponsored) {
            return 0;
        }

        return $this->isPresaleOpen($at)
            ? $this->rules->presale_package_price
            : $this->rules->package_price;
    }

    /**
     * Fotos que el paquete tiene que cubrir para venderse en un momento dado
     * (§3.3, 1.40): las de las reglas. En la preventa basta una, porque es
     * a propósito un paquete incompleto y antes de abrir no hay sueltas; en
     * el evento patrocinado también, porque no hay sueltas y el paquete es
     * gratis. Nunca menos de una: no hay paquetes sin fotos (1.15c).
     */
    public function packageMinPhotosAt(?CarbonImmutable $at = null): int
    {
        if ($this->rules === null || $this->sponsored || $this->isPresaleOpen($at)) {
            return 1;
        }

        return max(1, $this->rules->package_min_photos);
    }

    /**
     * Inscripciones de fotógrafos, en cualquier estado.
     *
     * @return HasMany<EventPhotographer, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(EventPhotographer::class);
    }

    /**
     * Cierre de inscripciones: el que fijó el organizador o, si no fijó
     * ninguno, el día antes del evento hasta la medianoche. Null mientras
     * el evento no tenga reglas.
     */
    public function enrollmentClosesAt(): ?CarbonImmutable
    {
        if ($this->rules === null) {
            return null;
        }

        return $this->rules->enrollment_deadline
            ?? $this->event_date->subDay()->endOfDay();
    }

    /**
     * Si hoy se puede inscribir, aprobar, rechazar o retirar fotógrafos:
     * evento publicado (o ya en venta) y antes del cierre de inscripciones.
     */
    public function isOpenForEnrollment(): bool
    {
        $closesAt = $this->enrollmentClosesAt();

        return in_array($this->status, [EventStatus::Published, EventStatus::Selling], true)
            && $closesAt !== null
            && now()->lessThanOrEqualTo($closesAt);
    }

    /**
     * @return HasMany<Photo, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /**
     * Las personas que encontró la identificación por cara (1.11b).
     *
     * @return HasMany<FacePerson, $this>
     */
    public function facePeople(): HasMany
    {
        return $this->hasMany(FacePerson::class);
    }

    /**
     * Apertura de la subida de fotos: la hora de inicio del evento. Antes no
     * hay fotos de la carrera, y las inscripciones ya cerraron (§4.2). Null
     * si falta la hora.
     */
    public function uploadOpensAt(): ?CarbonImmutable
    {
        return $this->startsAt();
    }

    /**
     * Cierre de la subida: el último segundo del día límite de subida. Null
     * mientras el evento no tenga reglas.
     */
    public function uploadClosesAt(): ?CarbonImmutable
    {
        return $this->rules?->upload_deadline;
    }

    /**
     * Si el evento recibe fotos subidas en ese momento: publicado (o ya en
     * venta) y entre la hora de inicio y el cierre de la subida.
     */
    public function acceptsUploadsAt(?CarbonImmutable $at = null): bool
    {
        $at ??= now();
        $opensAt = $this->uploadOpensAt();
        $closesAt = $this->uploadClosesAt();

        return in_array($this->status, [EventStatus::Published, EventStatus::Selling], true)
            && $opensAt !== null
            && $closesAt !== null
            && $at->greaterThanOrEqualTo($opensAt)
            && $at->lessThanOrEqualTo($closesAt);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Los paquetes prepagados de fotos del evento patrocinado (§3.6, 1.28).
     *
     * @return HasMany<SponsorPackage, $this>
     */
    public function sponsorPackages(): HasMany
    {
        return $this->hasMany(SponsorPackage::class);
    }

    /**
     * Las fotos que quedan del cupo del evento patrocinado (§3.6): las de
     * sus paquetes menos las confirmadas de todos sus fotógrafos (una
     * duplicada que el pipeline descarta libera su lugar). Null: el evento
     * no es patrocinado, no tiene cupo.
     */
    public function sponsoredPhotosLeft(): ?int
    {
        if (! $this->sponsored) {
            return null;
        }

        return max(0, $this->sponsoredPhotosQuota() - $this->sponsoredPhotosUsed());
    }

    /**
     * Las fotos de sus paquetes aprobados: uno esperando pago o en revisión
     * no cuenta (1.28b).
     */
    public function sponsoredPhotosQuota(): int
    {
        return (int) $this->sponsorPackages()->approved()->sum('photos');
    }

    public function sponsoredPhotosUsed(): int
    {
        return (int) $this->enrollments()->sum('photos_count');
    }

    /**
     * Por qué el superadmin ya no puede cambiar el modo patrocinado, o null
     * si puede (§3.6): en borrador siempre; publicado, solo mientras no haya
     * fotos subidas y antes de que empiece el evento, porque los fotógrafos
     * se inscribieron con otras condiciones.
     */
    public function sponsoredLockedReason(?CarbonImmutable $at = null): ?string
    {
        if ($this->isDraft()) {
            return null;
        }

        if ($this->status === EventStatus::Closed) {
            return __('This event is closed.');
        }

        if ($this->isCancelled()) {
            return __('This event was cancelled.');
        }

        if ($this->photos()->exists()) {
            return __('The event already has photos: its mode can no longer change.');
        }

        $startsAt = $this->startsAt();

        if ($startsAt === null || ! ($at ?? now())->lessThan($startsAt)) {
            return __('The event already started: its mode can no longer change.');
        }

        return null;
    }

    public function approvedPhotographersCount(): int
    {
        return $this->enrollments()->where('status', EnrollmentStatus::Approved)->count();
    }

    /**
     * Hasta cuánto descuenta el compartido del evento (§3.5, 1.27b), en
     * puntos básicos: el máximo de la regla, pero nunca más que el menor que
     * aceptaron los fotógrafos con fotos en el evento, porque sus fotos se
     * venden con el cupón. Así, subir el máximo solo rige cuando todos lo
     * aceptan. 0: sin compartido del evento.
     */
    public function sharedDiscountCapBps(): int
    {
        $max = $this->rules?->max_shared_discount_bps;

        if ($max === null) {
            return 0;
        }

        $accepted = $this->enrollments()
            ->where('photos_count', '>', 0)
            ->selectRaw('min(coalesce(shared_discount_bps, 0)) as accepted')
            ->value('accepted');

        return $accepted === null ? $max : min($max, (int) $accepted);
    }

    /**
     * Cupos libres para fotógrafos. Null: sin límite.
     */
    public function photographerSpotsLeft(?int $approved = null): ?int
    {
        $max = $this->rules?->max_photographers;

        return $max === null ? null : max(0, $max - ($approved ?? $this->approvedPhotographersCount()));
    }

    public function isDraft(): bool
    {
        return $this->status === EventStatus::Draft;
    }

    /**
     * Cancelado por el superadmin con fotos u órdenes (1.41): sin página
     * pública, sin ventas y en solo lectura para el organizador.
     */
    public function isCancelled(): bool
    {
        return $this->status === EventStatus::Cancelled;
    }

    /**
     * Eventos con página pública (1.12): todos menos los borradores y los
     * cancelados (1.41).
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleToPublic(Builder $query): void
    {
        $query->whereIn('status', [EventStatus::Published, EventStatus::Selling, EventStatus::Closed]);
    }

    /**
     * Si ya pasó el fin de ventas (`sales_end_at`, hasta el último segundo
     * de ese día). Sin fin de ventas, nunca. Las fotos se siguen viendo,
     * pero ya no se venden.
     */
    public function salesEnded(?CarbonImmutable $at = null): bool
    {
        $endsAt = $this->rules?->sales_end_at;

        return $endsAt !== null && ($at ?? now())->greaterThan($endsAt);
    }

    /**
     * Cómo abren las ventas (§3.1, 1.33). Sin reglas, como siempre.
     */
    public function salesOpening(): SalesOpening
    {
        return $this->rules === null ? SalesOpening::Immediate : $this->rules->sales_opening;
    }

    /**
     * Cuándo abren (o abrieron) las ventas: null si abren con cada foto
     * (inmediata) o si son manuales y nadie las ha abierto.
     */
    public function salesOpensAt(): ?CarbonImmutable
    {
        return $this->salesOpening() === SalesOpening::Immediate ? null : $this->rules?->sales_start_at;
    }

    /**
     * Si las ventas ya abrieron (1.33): siempre en la apertura inmediata y,
     * en la programada o la manual, desde `sales_start_at`. Antes solo se
     * vende el paquete en preventa. El fin de ventas es aparte (salesEnded).
     */
    public function salesOpen(?CarbonImmutable $at = null): bool
    {
        if ($this->salesOpening() === SalesOpening::Immediate) {
            return true;
        }

        $opensAt = $this->rules?->sales_start_at;

        return $opensAt !== null && ($at ?? now())->greaterThanOrEqualTo($opensAt);
    }

    /**
     * Si el competidor puede buscar y ver sus fotos (1.33): con las ventas
     * abiertas o, antes, si hay preventa (abre con la primera foto). Sin
     * preventa, la página del evento solo avisa que las fotos vienen pronto.
     */
    public function showsPhotos(?CarbonImmutable $at = null): bool
    {
        return $this->salesOpen($at) || ($this->hasPresale() && ! $this->sponsored);
    }

    /**
     * Si ya no se puede cambiar cómo abren las ventas (1.33): abrir no se
     * deshace. En la programada o la manual, desde que abrieron; en la
     * inmediata, desde la primera orden pagada.
     */
    public function salesOpeningLocked(): bool
    {
        if ($this->salesOpening() !== SalesOpening::Immediate) {
            return $this->salesOpen();
        }

        return $this->orders()->where('status', OrderStatus::Paid)->exists();
    }

    /**
     * Comisión de la plataforma que aplica al evento: la global mientras es
     * borrador y, desde que se publica, la que quedó fija en sus reglas.
     */
    public function platformFeeBps(): int
    {
        return ! $this->isDraft() && $this->rules !== null
            ? $this->rules->platform_fee_bps
            : PlatformSetting::current()->platform_fee_bps;
    }

    /**
     * Precios mínimos del evento (§3.1, §12 decisión 21): los que hacen que
     * la comisión de la plataforma del evento alcance la comisión mínima que
     * fija el admin. El de paquete vale también para la preventa.
     *
     * @return array{photo: int, package: int}
     */
    public function minimumPrices(): array
    {
        $settings = PlatformSetting::current();
        $feeBps = $this->platformFeeBps();

        return [
            'photo' => PlatformSetting::minimumPrice($settings->min_photo_fee, $feeBps),
            'package' => PlatformSetting::minimumPrice($settings->min_package_fee, $feeBps),
        ];
    }

    /**
     * Tope de la comisión del organizador. Un evento publicado conserva la
     * que ya tenía aunque el admin baje el tope después.
     */
    public function organizerFeeCapBps(): int
    {
        $cap = PlatformSetting::current()->max_organizer_fee_bps;

        return $this->isDraft() ? $cap : max($cap, $this->rules->organizer_fee_bps ?? 0);
    }

    /**
     * Si empezó el borrado de sus datos faciales (1.11d): desde ahí el evento
     * no registra caras ni identifica dorsales por cara.
     */
    public function facesDeleted(): bool
    {
        return $this->faces_deleted_at !== null;
    }

    public function hasCover(): bool
    {
        return $this->cover_path !== null;
    }

    /**
     * Lo que falta para publicar, como claves de campo. Vacío: se puede.
     * Los datos básicos y las reglas ya se validan al guardarlos; aquí solo
     * queda que existan, más la portada con su crédito. La hora de inicio
     * falta solo en los eventos creados antes de pedirla.
     *
     * Los precios se revisan otra vez porque el admin pudo subir el mínimo
     * después de guardarlos (§3.1).
     *
     * El evento patrocinado necesita un paquete aprobado, para que nadie se
     * inscriba en un evento sin cupo, y no se publica con un comprobante en
     * revisión ni un pago en proceso: al aprobarse ya no podría pasar a
     * patrocinado (§3.6, 1.28b).
     *
     * @return list<'start_time'|'cover'|'cover_credit'|'rules'|'prices'|'sponsorship'|'sponsorship_pending'>
     */
    public function missingForPublication(): array
    {
        $rules = $this->rules()->first();

        return array_values(array_filter([
            $this->start_time !== null ? null : 'start_time',
            $this->hasCover() ? null : 'cover',
            filled($this->cover_credit) ? null : 'cover_credit',
            $rules !== null ? null : 'rules',
            $rules === null || $this->meetsMinimumPrices($rules) ? null : 'prices',
            ! $this->sponsored || $this->sponsorPackages()->approved()->exists() ? null : 'sponsorship',
            $this->hasPendingSponsorPackage() ? 'sponsorship_pending' : null,
        ]));
    }

    /**
     * Un paquete con el comprobante en revisión, o esperando pago con el
     * pago en proceso en el banco (1.28b).
     */
    public function hasPendingSponsorPackage(): bool
    {
        return $this->sponsorPackages()
            ->where(fn (Builder $packages) => $packages
                ->where('status', SponsorPackageStatus::InReview)
                ->orWhere(fn (Builder $awaiting) => $awaiting
                    ->where('status', SponsorPackageStatus::AwaitingPayment)
                    ->whereHas('payments', fn (Builder $payments) => $payments
                        ->where('status', PaymentStatus::Pending)
                        ->whereNotNull('transaction_id'))))
            ->exists();
    }

    private function meetsMinimumPrices(EventRule $rules): bool
    {
        $minimum = $this->minimumPrices();

        return $rules->photo_price >= $minimum['photo']
            && $rules->package_price >= $minimum['package']
            && ($rules->presale_package_price === null || $rules->presale_package_price >= $minimum['package']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'cover_status' => CoverStatus::class,
            'status' => EventStatus::class,
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'has_minors' => 'boolean',
            'uses_bibs' => 'boolean',
            'sponsored' => 'boolean',
            'bibs_identification_requested_at' => 'datetime',
            'bibs_identified_at' => 'datetime',
            'faces_deleted_at' => 'datetime',
            'face_collection_deleted_at' => 'datetime',
        ];
    }
}
