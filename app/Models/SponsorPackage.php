<?php

namespace App\Models;

use App\Enums\SponsorPackageSource;
use App\Enums\SponsorPackageStatus;
use App\Enums\SponsorPaymentMethod;
use Carbon\CarbonImmutable;
use Database\Factories\SponsorPackageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Un paquete prepagado de fotos de un evento patrocinado
 * (docs/ESPECIFICACION.md §3.6, tareas 1.28 y 1.28b): lo da el superadmin,
 * o lo compra el organizador en línea o con una transferencia. La suma de
 * las fotos de los aprobados es el cupo del evento; las que no se usan se
 * pierden.
 *
 * @property int $id
 * @property int $event_id
 * @property int $photos
 * @property int $amount COP; en línea o por transferencia, el precio cotizado
 * @property SponsorPaymentMethod $method
 * @property string|null $reference
 * @property SponsorPackageStatus $status
 * @property SponsorPackageSource $source
 * @property int $discount_bps el descuento del paquete predefinido, si lo era
 * @property string|null $receipt_path el comprobante de la transferencia, privado
 * @property string|null $rejection_reason
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $approved_at
 * @property int $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read User $creator
 * @property-read User|null $reviewer
 * @property-read Payment|null $latestPayment
 */
#[Fillable(['photos', 'amount', 'method', 'reference'])]
class SponsorPackage extends Model
{
    /** @use HasFactory<SponsorPackageFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'approved',
        'source' => 'admin',
        'discount_bps' => 0,
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Los intentos de pago en línea (1.28b).
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function isApproved(): bool
    {
        return $this->status === SponsorPackageStatus::Approved;
    }

    /**
     * Los que cuentan para el cupo.
     *
     * @param  Builder<self>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', SponsorPackageStatus::Approved);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'photos' => 'integer',
            'amount' => 'integer',
            'discount_bps' => 'integer',
            'method' => SponsorPaymentMethod::class,
            'status' => SponsorPackageStatus::class,
            'source' => SponsorPackageSource::class,
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }
}
