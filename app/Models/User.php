<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\Role;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property DocumentType|null $document_type
 * @property string|null $document_number
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PhotographerProfile|null $photographerProfile
 * @property-read OrganizerProfile|null $organizerProfile
 * @property-read PayoutAccount|null $payoutAccount
 * @property-read Collection<int, Event> $events
 * @property-read Collection<int, EventPhotographer> $enrollments
 * @property string|null $terms_version la de los términos que aceptó al crear la cuenta (§2.1)
 * @property Carbon|null $terms_accepted_at
 * @property string|null $photographer_terms_version la de los términos para fotógrafos que aceptó (1.3b)
 * @property Carbon|null $photographer_terms_accepted_at
 * @property-read Collection<int, Photo> $photos
 * @property-read Collection<int, Order> $orders
 * @property Carbon|null $disabled_at la deshabilitó el admin (1.25): no puede entrar
 * @property string|null $disabled_reason
 * @property int|null $disabled_by
 * @property-read User|null $disabledBy
 */
#[Fillable(['name', 'email', 'password', 'phone', 'document_type', 'document_number'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'phone', 'document_type', 'document_number'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * @return HasOne<PhotographerProfile, $this>
     */
    public function photographerProfile(): HasOne
    {
        return $this->hasOne(PhotographerProfile::class);
    }

    /**
     * @return HasOne<OrganizerProfile, $this>
     */
    public function organizerProfile(): HasOne
    {
        return $this->hasOne(OrganizerProfile::class);
    }

    /**
     * @return HasOne<PayoutAccount, $this>
     */
    public function payoutAccount(): HasOne
    {
        return $this->hasOne(PayoutAccount::class);
    }

    /**
     * Eventos que organiza.
     *
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'organizer_id');
    }

    /**
     * Inscripciones como fotógrafo.
     *
     * @return HasMany<EventPhotographer, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(EventPhotographer::class);
    }

    /**
     * Fotos que subió como fotógrafo.
     *
     * @return HasMany<Photo, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class, 'photographer_id');
    }

    /**
     * Órdenes que compró (1.13).
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'buyer_id');
    }

    /**
     * El admin que la deshabilitó (1.25).
     *
     * @return BelongsTo<User, $this>
     */
    public function disabledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disabled_by');
    }

    /**
     * Deshabilitada por el admin (1.25): no puede entrar (EnsureAccountIsEnabled).
     */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /**
     * Admin con el correo verificado en PHOTOSPEED_SUPER_ADMINS: puede
     * aprobar lo suyo y deshabilitar a otros admins (config/photospeed.php).
     */
    public function isSuperAdmin(): bool
    {
        /** @var list<string> $emails */
        $emails = config('photospeed.super_admins', []);

        return $this->hasVerifiedEmail()
            && in_array(mb_strtolower($this->email), $emails, true)
            && $this->hasRole(Role::Admin);
    }

    /**
     * Solo los fotógrafos verificados por el admin se inscriben a eventos
     * (docs/ESPECIFICACION.md §2.2).
     */
    public function isVerifiedPhotographer(): bool
    {
        return $this->hasRole(Role::Photographer) && (bool) $this->photographerProfile?->isVerified();
    }

    public function hasIdentityDocument(): bool
    {
        return $this->document_type !== null && filled($this->document_number);
    }

    /**
     * Una vez el admin verificó al fotógrafo o aprobó al organizador, el
     * documento queda fijo: es con lo que se comprobó la identidad y el
     * titular de la cuenta de pago. Cambiarlo requiere soporte.
     */
    public function identityIsLocked(): bool
    {
        return (bool) $this->photographerProfile?->isVerified()
            || (bool) $this->organizerProfile?->isApproved();
    }

    /**
     * Los correos de la cuenta van en la cola, como los demás avisos: Laravel
     * los envía en el request y un SMTP que no responde lo deja colgado.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'document_type' => DocumentType::class,
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'photographer_terms_accepted_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }
}
